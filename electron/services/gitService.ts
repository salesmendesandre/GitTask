import simpleGit, { SimpleGit } from 'simple-git'
import path from 'path'
import fs from 'fs'

export class GitService {
    private git: SimpleGit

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

    async cloneWithMetadata(repoUrl: string, repoToken: string | null, targetBasePath: string, metadata: any): Promise<{ success: boolean, message: string, path?: string }> {
        const folderName = this.sanitizeFolderName(metadata.fullname);
        const targetPath = path.join(targetBasePath, folderName);

        try {
            // Comprobar si ya existe y tiene metadata (hacer git pull en lugar de ignorar)
            if (fs.existsSync(targetPath)) {
                const metadataPath = path.join(targetPath, 'gittask_metadata.json');
                if (fs.existsSync(metadataPath)) {
                    try {
                        console.log(`Actualizando repositorio existente en ${targetPath}...`);
                        const gitInRepo = simpleGit(targetPath);
                        await gitInRepo.pull();
                        return { success: true, message: "Repositorio actualizado correctamente (git pull).", path: targetPath };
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

            return { success: true, message: "Clonado exitosamente", path: targetPath };
        } catch (error: any) {
            console.error(`Error clonando ${repoUrl}:`, error.message);
            return { success: false, message: error.message };
        }
    }

    async pullRepo(targetPath: string): Promise<{ success: boolean, message: string }> {
        try {
            console.log(`Sincronizando (git pull) en ${targetPath}...`);
            const gitInRepo = simpleGit(targetPath);
            await gitInRepo.pull();
            return { success: true, message: "Repositorio sincronizado correctamente." };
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
