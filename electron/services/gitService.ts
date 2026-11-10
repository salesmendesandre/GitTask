import simpleGit, { SimpleGit } from 'simple-git'
import AdmZip from 'adm-zip'
import path from 'path'
import fs from 'fs'

const EMPTY_REPO_MESSAGE = 'El repositorio está vacío: el alumno todavía no ha subido ningún commit.'

type SyncResult = {
    success: boolean
    message: string
    empty?: boolean          // el repositorio no tiene ningún commit
    rewritten?: boolean      // el historial remoto se ha reescrito (force-push) desde la última actualización
    lostCommits?: number     // commits del historial anterior que ya no están en el remoto
    snapshotPath?: string    // zip guardado antes de actualizar
}

export class GitService {
    private git: SimpleGit
    // Los snapshots se generan de uno en uno para no disparar el uso de memoria al sincronizar muchos repos
    private snapshotQueue: Promise<unknown> = Promise.resolve()

    constructor() {
        process.env.GIT_TERMINAL_PROMPT = '0';
        this.git = simpleGit();
    }

    private sanitizeFolderName(name: string): string {
        return name
            .normalize("NFD").replace(/[\u0300-\u036f]/g, "") // Eliminar acentos
            .replace(/[^a-zA-Z0-9 ]/gi, '') // Eliminar caracteres que no sean letras, números o espacios
            .trim()
            .replace(/\s+/g, '_') // Reemplazar espacios por _
            .toUpperCase(); // Todo en mayúsculas
    }

    /** true si el repositorio local no tiene ninguna rama con commits (clon de un remoto vacío). */
    private async hasNoLocalCommits(git: SimpleGit): Promise<boolean> {
        const heads = await git.raw(['for-each-ref', '--count=1', 'refs/heads']);
        return heads.trim() === '';
    }

    /**
     * Guarda un zip de la carpeta completa del repositorio (ficheros de trabajo y .git) antes de actualizarla.
     * Se guarda en <carpeta de repos>/_snapshots/<ALUMNO>/<ALUMNO>_<fecha>_<commit>.zip
     */
    private createSnapshot(targetPath: string, head: string): Promise<string> {
        const job = this.snapshotQueue.then(async () => {
            const folder = path.basename(targetPath);
            const snapshotDir = path.join(path.dirname(targetPath), '_snapshots', folder);
            fs.mkdirSync(snapshotDir, { recursive: true });

            const d = new Date();
            const pad = (n: number) => String(n).padStart(2, '0');
            const stamp = `${d.getFullYear()}${pad(d.getMonth() + 1)}${pad(d.getDate())}-${pad(d.getHours())}${pad(d.getMinutes())}${pad(d.getSeconds())}`;
            const zipPath = path.join(snapshotDir, `${folder}_${stamp}_${head.slice(0, 7)}.zip`);

            const zip = new AdmZip();
            await zip.addLocalFolderPromise(targetPath, { zipPath: folder });
            await zip.writeZipPromise(zipPath, { overwrite: true });
            console.log(`Snapshot guardado en ${zipPath}`);
            return zipPath;
        });
        this.snapshotQueue = job.catch(() => undefined);
        return job;
    }

    /** Deja constancia en gittask_metadata.json de que el historial del repositorio se reescribió. */
    private recordRewrite(targetPath: string, entry: { detectedAt: string, previousHead: string, newHead: string, lostCommits: number, snapshot: string }) {
        try {
            const metadataPath = path.join(targetPath, 'gittask_metadata.json');
            const metadata = fs.existsSync(metadataPath) ? JSON.parse(fs.readFileSync(metadataPath, 'utf8')) : {};
            metadata.historyRewrites = [...(Array.isArray(metadata.historyRewrites) ? metadata.historyRewrites : []), entry];
            fs.writeFileSync(metadataPath, JSON.stringify(metadata, null, 2), 'utf8');
        } catch (e: any) {
            console.error(`No se pudo registrar la reescritura de historial en ${targetPath}:`, e.message);
        }
    }

    /**
     * Actualiza un repositorio ya clonado. Si el clon está vacío comprueba si el alumno ha subido
     * contenido desde entonces: si sigue vacío lo indica (empty), y si ya hay ramas las descarga.
     */
    private async syncExisting(targetPath: string): Promise<SyncResult> {
        const git = simpleGit(targetPath);

        if (await this.hasNoLocalCommits(git)) {
            await git.fetch();
            const remoteBranches = (await git.raw(['for-each-ref', '--format=%(refname:short)', 'refs/remotes/origin']))
                .split('\n')
                .map(b => b.trim())
                .filter(b => b && b !== 'origin' && b !== 'origin/HEAD');

            if (remoteBranches.length === 0) {
                return { success: false, empty: true, message: EMPTY_REPO_MESSAGE };
            }

            // El alumno ha subido contenido después del clonado: se descarga su rama principal
            const preferred = ['origin/main', 'origin/master'].find(b => remoteBranches.includes(b)) || remoteBranches[0];
            await git.checkout(['-B', preferred.replace(/^origin\//, ''), '--track', preferred]);
            return { success: true, message: 'Repositorio actualizado: el alumno ya ha subido contenido.' };
        }

        // Se descarga primero sin tocar la copia local, para comparar antes de actualizar
        await git.fetch(['--prune']);
        const head = (await git.raw(['rev-parse', 'HEAD'])).trim();
        const upstream = await git.raw(['rev-parse', '--verify', '--quiet', '@{u}']).then(o => o.trim()).catch(() => '');

        if (!upstream) {
            // Sin rama remota resoluble (p. ej. la han borrado o renombrado): se deja que git pull informe del error
            await git.pull();
            return { success: true, message: 'Repositorio actualizado correctamente (git pull).' };
        }

        if (head === upstream) {
            return { success: true, message: 'El repositorio ya estaba al día.' };
        }

        // Ancestro común: si es el commit local, solo hay commits nuevos; si no, el historial remoto ha cambiado
        const base = await git.raw(['merge-base', head, upstream]).then(o => o.trim()).catch(() => '');
        if (base === upstream) {
            return { success: true, message: 'El repositorio ya estaba al día.' };
        }
        const rewritten = base !== head;

        // Snapshot de la carpeta tal y como está, antes de modificarla. Si falla, no se actualiza.
        let snapshotPath: string;
        try {
            snapshotPath = await this.createSnapshot(targetPath, head);
        } catch (e: any) {
            throw new Error(`No se pudo guardar el snapshot previo, así que no se ha actualizado: ${e.message}`);
        }

        if (!rewritten) {
            await git.raw(['merge', '--ff-only', upstream]);
            return { success: true, message: 'Repositorio actualizado correctamente.', snapshotPath };
        }

        // Historial reescrito: se cuenta lo que desaparece, se deja constancia y se alinea con el remoto
        const lostCommits = Number((await git.raw(['rev-list', '--count', `${upstream}..${head}`])).trim()) || 0;
        await git.reset(['--hard', upstream]);
        this.recordRewrite(targetPath, {
            detectedAt: new Date().toISOString(),
            previousHead: head,
            newHead: upstream,
            lostCommits,
            snapshot: snapshotPath
        });
        console.log(`Historial reescrito en ${targetPath}: ${lostCommits} commits anteriores ya no están en el remoto.`);
        return {
            success: true,
            rewritten: true,
            lostCommits,
            snapshotPath,
            message: `Historial reescrito: ${lostCommits} ${lostCommits === 1 ? 'commit anterior ya no está' : 'commits anteriores ya no están'} en el remoto. El estado previo se ha guardado en ${snapshotPath}`
        };
    }

    async cloneWithMetadata(repoUrl: string, repoToken: string | null, targetBasePath: string, metadata: any): Promise<SyncResult & { path?: string }> {
        const folderName = this.sanitizeFolderName(metadata.fullname);
        const targetPath = path.join(targetBasePath, folderName);

        try {
            // Comprobar si ya existe y tiene metadata (hacer git pull en lugar de ignorar)
            if (fs.existsSync(targetPath)) {
                const metadataPath = path.join(targetPath, 'gittask_metadata.json');
                if (fs.existsSync(metadataPath)) {
                    try {
                        console.log(`Actualizando repositorio existente en ${targetPath}...`);
                        const result = await this.syncExisting(targetPath);
                        return { ...result, path: targetPath };
                    } catch (pullError: any) {
                        console.error(`Error haciendo pull en ${targetPath}:`, pullError.message);
                        return { success: false, message: `Error al actualizar: ${pullError.message}` };
                    }
                }
            }

            let cloneUrl = repoUrl;
            if (repoToken) {
                try {
                    const urlObj = new URL(repoUrl);
                    urlObj.username = repoToken; // Convierte en https://<token>@url.com
                    cloneUrl = urlObj.toString();
                } catch {
                    // Fallback, intentamos con lo original
                }
            }

            // Simple Git clone
            console.log(`Clonando ${cloneUrl.replace(repoToken || '', '***')} en ${targetPath}...`);
            await this.git.clone(cloneUrl, targetPath);

            // Crear el fichero JSON de metadatos
            const metadataFilePath = path.join(targetPath, 'gittask_metadata.json');
            fs.writeFileSync(metadataFilePath, JSON.stringify(metadata, null, 2), 'utf8');

            // Git clona sin error un repositorio vacío; no cuenta como entrega válida
            if (await this.hasNoLocalCommits(simpleGit(targetPath))) {
                console.log(`Repositorio vacío (sin commits): ${repoUrl}`);
                return { success: false, empty: true, message: EMPTY_REPO_MESSAGE, path: targetPath };
            }

            return { success: true, message: "Clonado exitosamente", path: targetPath };
        } catch (error: any) {
            console.error(`Error clonando ${repoUrl}:`, error.message);
            return { success: false, message: error.message };
        }
    }

    async pullRepo(targetPath: string): Promise<SyncResult> {
        try {
            console.log(`Sincronizando (git pull) en ${targetPath}...`);
            return await this.syncExisting(targetPath);
        } catch (error: any) {
            console.error(`Error haciendo pull en ${targetPath}:`, error.message);
            return { success: false, message: `Error al sincronizar: ${error.message}` };
        }
    }

    async getGitLog(repoPath: string) {
        try {
            console.log(`Extracting logs from ${repoPath}...`);
            const gitInRepo = simpleGit(repoPath);
            const logResult = await gitInRepo.log(['--stat']);
            return { success: true, all: logResult.all };
        } catch (error: any) {
            console.error(`Error extrayendo git log en ${repoPath}:`, error.message);
            return { success: false, message: error.message };
        }
    }

    async getCommitFiles(repoPath: string, hash: string) {
        try {
            const gitInRepo = simpleGit(repoPath);
            // '--name-status' gives us the status (M, A, D, R) and the file path
            // '--format=' hides the commit metadata header
            const output = await gitInRepo.show([hash, '--name-status', '--format=']);
            const lines = output.split('\n').filter(l => l.trim() !== '');
            const files = lines.map(line => {
                const parts = line.split('\t');
                return {
                    status: parts[0][0], // M, A, D, R...
                    path: parts[parts.length - 1] // Handle renames R100 old new
                };
            });
            return { success: true, files };
        } catch (error: any) {
            console.error(`Error extrayendo archivos de ${hash} en ${repoPath}:`, error.message);
            return { success: false, message: error.message };
        }
    }

    async getFileContentAtHash(repoPath: string, hash: string, filePath: string) {
        try {
            const gitInRepo = simpleGit(repoPath);
            let originalContent = '';
            let modifiedContent = '';

            try {
                // Get original content (hash^:filePath)
                originalContent = await gitInRepo.show([`${hash}^:${filePath}`]);
            } catch (e) {
                // If the file is new or it's the first commit, this will fail
            }

            try {
                // Get modified content (hash:filePath)
                modifiedContent = await gitInRepo.show([`${hash}:${filePath}`]);
            } catch (e) {
                // If the file was deleted, this will fail
            }

            return { success: true, originalContent, modifiedContent };
        } catch (error: any) {
            console.error(`Error extrayendo contenido de ${filePath} en ${hash}:`, error.message);
            return { success: false, message: error.message };
        }
    }
}

export const gitService = new GitService()
