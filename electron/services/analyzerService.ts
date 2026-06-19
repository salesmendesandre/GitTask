export interface AnomalousCommit {
    hash: string;
    date: string;
    message: string;
    insertions: number;
    deletions: number;
    reason: string;
}

export interface AnalysisMetrics {
    totalCommits: number;
    activeDays: number;
    commitsPerDay: Record<string, number>;
    rushPercentage: number;
    rushDetected: boolean;
    authors: string[];
    
    // Nuevas métricas
    totalInsertions: number;
    totalDeletions: number;
    workHoursProfile: {
        morning: number;   // 06:00 - 15:00
        afternoon: number; // 15:00 - 21:00
        evening: number;   // 21:00 - 24:00
        nightOwl: number;  // 00:00 - 06:00
    };
    lowQualityCommits: number;
    anomalousCommits: AnomalousCommit[];
    
    // Lista de commits para el historial
    commits: any[];
}

export class AnalyzerService {
    constructor() { }

    analyzeCommits(commits: readonly any[]): AnalysisMetrics {
        const totalCommits = commits.length;
        const commitsPerDay: Record<string, number> = {};
        const authorSet = new Set<string>();

        let totalInsertions = 0;
        let totalDeletions = 0;
        let lowQualityCommits = 0;
        const anomalousCommits: AnomalousCommit[] = [];
        const processedCommits: any[] = [];
        
        const workHoursProfile = {
            morning: 0,
            afternoon: 0,
            evening: 0,
            nightOwl: 0
        };

        if (totalCommits === 0) {
            return {
                totalCommits: 0,
                activeDays: 0,
                commitsPerDay: {},
                rushPercentage: 0,
                rushDetected: false,
                authors: [],
                totalInsertions: 0,
                totalDeletions: 0,
                workHoursProfile,
                lowQualityCommits: 0,
                anomalousCommits: [],
                commits: []
            };
        }

        commits.forEach(commit => {
            const date = new Date(commit.date);
            const dateString = date.toISOString().split('T')[0];
            commitsPerDay[dateString] = (commitsPerDay[dateString] || 0) + 1;

            if (commit.author_name) {
                authorSet.add(commit.author_name);
            }

            // Horarios de trabajo adaptados (Mañana 06-15, Tarde 15-21, Noche 21-24, Madrugada 00-06)
            const hour = date.getHours();
            if (hour >= 6 && hour < 15) workHoursProfile.morning++;
            else if (hour >= 15 && hour < 21) workHoursProfile.afternoon++;
            else if (hour >= 21 && hour <= 23) workHoursProfile.evening++;
            else workHoursProfile.nightOwl++;

            // Calidad de mensaje
            const msg = commit.message?.trim() || "";
            // Mensajes demasiado cortos o que solo dicen "update", "fix", etc.
            if (msg.length < 10 || /^(update|fix|wip|test|asd)$/i.test(msg)) {
                lowQualityCommits++;
            }

            // Volumen de código
            let ins = 0;
            let del = 0;
            if (commit.diff) {
                ins = commit.diff.insertions || 0;
                del = commit.diff.deletions || 0;
                totalInsertions += ins;
                totalDeletions += del;
            }

            // Anomalías (Commit masivo)
            if (ins > 1000) {
                anomalousCommits.push({
                    hash: commit.hash.substring(0, 7),
                    date: dateString,
                    message: msg,
                    insertions: ins,
                    deletions: del,
                    reason: 'Inserción masiva (>1000 líneas). Posible copiado o commit acumulativo.'
                });
            }

            processedCommits.push({
                hash: commit.hash,
                shortHash: commit.hash.substring(0, 7),
                date: new Date(commit.date).toLocaleString(),
                message: msg,
                author_name: commit.author_name,
                insertions: ins,
                deletions: del
            });
        });

        const activeDays = Object.keys(commitsPerDay).length;

        // Detección de "Rush" (Más del 50% de los commits en las últimas 48 horas)
        const allDates = commits.map(c => new Date(c.date).getTime());
        const maxDate = new Date(Math.max(...allDates));
        const fortyEightHoursBefore = new Date(maxDate.getTime() - (48 * 60 * 60 * 1000));

        const rushCommitsCount = commits.filter(commit => {
            return new Date(commit.date) >= fortyEightHoursBefore;
        }).length;

        const rushPercentage = Math.round((rushCommitsCount / totalCommits) * 100);
        const rushDetected = rushPercentage > 50;

        return {
            totalCommits,
            activeDays,
            commitsPerDay,
            rushPercentage,
            rushDetected,
            authors: Array.from(authorSet),
            totalInsertions,
            totalDeletions,
            workHoursProfile,
            lowQualityCommits,
            anomalousCommits,
            commits: processedCommits
        };
    }

    generateFeedback(metrics: AnalysisMetrics): string {
        let feedback = `### 📊 Resumen de Actividad Git\n\n`;

        feedback += `- **Total de Commits:** ${metrics.totalCommits}\n`;
        feedback += `- **Días Activos:** ${metrics.activeDays}\n`;
        feedback += `- **Volumen de Código:** +${metrics.totalInsertions} / -${metrics.totalDeletions} líneas\n`;
        
        if (metrics.authors.length > 0) {
            feedback += `- **Autores Detectados:** ${metrics.authors.join(', ')}\n`;
        }

        feedback += `\n### 💡 Análisis y Observaciones\n\n`;

        if (metrics.totalCommits === 0) {
            feedback += `❌ No se han detectado commits en este repositorio. Parece que no hay progreso registrado con control de versiones o la entrega está vacía.\n`;
        } else {
            if (metrics.activeDays === 1) {
                feedback += `⚠️ **Baja Constancia:** Todo el desarrollo se ha concentrado en un único día. Se recomienda emplear una metodología de trabajo incremental y registrar el progreso poco a poco a lo largo de la tarea.\n\n`;
            } else if (metrics.activeDays >= 3) {
                feedback += `✅ **Buen trabajo de constancia:** Se han registrado actualizaciones en ${metrics.activeDays} días distintos, lo cual demuestra una buena planificación temporal.\n\n`;
            }

            if (metrics.rushDetected) {
                feedback += `⚡ **Alerta de In-Extremis (Rush):** El **${metrics.rushPercentage}%** de los commits se realizaron de forma muy precipitada en las últimas 48 horas de trabajo, lo que indica falta de tiempo en otras fases de la entrega. Intenta organizar mejor los tiempos para futuras tareas.\n\n`;
            } else if (metrics.activeDays > 1) {
                feedback += `✅ **Ritmo Saludable:** El flujo de trabajo no tiene picos críticos de entrega de última hora, indicando buena organización y menos acumulación de estrés final.\n\n`;
            }

            if (metrics.anomalousCommits && metrics.anomalousCommits.length > 0) {
                feedback += `🚨 **Commits Masivos Detectados:** Se detectaron ${metrics.anomalousCommits.length} commit(s) con un número desproporcionado de líneas nuevas (>1000 líneas). Esto puede ser indicativo de código copiado, dependencias sin ignorar o uso inadecuado de Git. Revisa el historial manualmente.\n\n`;
            }

            const lowQualityPercentage = metrics.totalCommits > 0 ? Math.round((metrics.lowQualityCommits / metrics.totalCommits) * 100) : 0;
            if (lowQualityPercentage > 30) {
                feedback += `📝 **Calidad de Mensajes Mejorable:** El ${lowQualityPercentage}% de los commits tienen mensajes muy cortos o poco descriptivos ("update", "fix"). Es importante escribir mensajes claros (ej. usando Conventional Commits) para saber qué cambios se están aplicando.\n\n`;
            } else {
                feedback += `✅ **Mensajes Descriptivos:** En general, la mayoría de los mensajes de commit tienen una longitud y formato adecuados.\n\n`;
            }

            if (metrics.authors && metrics.authors.length > 1) {
                feedback += `⚠️ **Aviso de Múltiples Autores:** Se han detectado ${metrics.authors.length} identificadores de autor diferentes en los commits. Si se trata de un trabajo individual, verifica que estés configurando correctamente \`git config user.name\` en todas tus máquinas de trabajo.\n\n`;
            }
        }

        feedback += `\n---\n*Este reporte ha sido autogenerado por el sistema de Análisis local GitTask.*`;

        return feedback;
    }
}

export const analyzerService = new AnalyzerService()
