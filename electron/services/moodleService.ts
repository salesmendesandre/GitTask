import { BrowserWindow } from 'electron'
import axios from 'axios'

export class MoodleService {
    constructor() { }

    async authenticate(domain: string): Promise<string> {
        return new Promise((resolve, reject) => {
            // Normalizar URL
            let baseDomain = domain.trim();
            if (!baseDomain.startsWith('http')) {
                baseDomain = 'https://' + baseDomain;
            }
            baseDomain = baseDomain.replace(/\/$/, ""); // Quitar slash final

            // URL oficial de Moodle para generar tokens en Apps móviles
            const loginUrl = `${baseDomain}/admin/tool/mobile/launch.php?service=moodle_mobile_app&passport=12345&urlscheme=moodlemobile`;

            const authWindow = new BrowserWindow({
                width: 800,
                height: 800,
                show: false,
                autoHideMenuBar: true,
                parent: undefined, // Sin parent para que en macOS sea una ventana normal y se pueda cerrar (con la X)
                modal: false, // Quitar el modal para que se trate como ventana independiente
                alwaysOnTop: true, // Para que no se esconda detrás de la ventana principal
                webPreferences: {
                    nodeIntegration: false,
                    contextIsolation: true,
                    webSecurity: false,
                },
            });

            authWindow.loadURL(loginUrl);
            authWindow.once('ready-to-show', () => {
                authWindow.show();
            });

            let tokenResolved = false;

            const handleRedirect = async (details: { url: string }) => {
                console.log("[Moodle Login Debug] Interceptada URL:", details.url);
                try {
                    const urlStr = details.url;

                    if (urlStr.startsWith('moodlemobile://token=') || urlStr.includes('token=')) {
                        console.log("[Moodle Login Debug] URL con protocolo moodlemobile o token detectado");

                        const parts = urlStr.split('token=');
                        if (parts.length > 1) {
                            const tokenBase64 = parts[1].split('&')[0];
                            tokenResolved = true;
                            authWindow.close();

                            try {
                                const decodedTokenStr = Buffer.from(tokenBase64, 'base64').toString('ascii');
                                console.log("[Moodle Login Debug] Token decodificado puro:", decodedTokenStr);

                                const chunks = decodedTokenStr.split(':::');
                                const possibleTokens = chunks.filter(chunk => /^[a-f0-9]{32}$/i.test(chunk));

                                // Para evitar "Ficha no válida", probamos cuál token es el correcto pegando a la API
                                let finalToken = possibleTokens.length > 0 ? possibleTokens[0] : decodedTokenStr;

                                for (const pToken of possibleTokens) {
                                    try {
                                        // Normalizar url para la prueba
                                        let bDomain = domain.trim();
                                        if (!bDomain.startsWith('http')) bDomain = 'https://' + bDomain;
                                        bDomain = bDomain.replace(/\/$/, "");

                                        const testUrl = `${bDomain}/webservice/rest/server.php?wstoken=${pToken}&wsfunction=core_webservice_get_site_info&moodlewsrestformat=json`;
                                        const siteRes = await axios.get(testUrl);
                                        if (!siteRes.data.exception && siteRes.data.userid) {
                                            console.log("[Moodle Login Debug] Token de Moodle confirmado válido:", pToken);
                                            finalToken = pToken;
                                            break; // Encontramos el que funciona
                                        }
                                    } catch (err) {
                                        // Ignore and try next
                                    }
                                }

                                resolve(finalToken);
                            } catch (e) {
                                resolve(tokenBase64); // Fallback base64 puro
                            }
                        } else {
                            if (!tokenResolved) reject(new Error("No se encontró el token en la respuesta. URL: " + details.url));
                            authWindow.close();
                        }
                    }
                } catch (err) {
                    console.error("[Moodle Login Debug] Error parseando URL de redirección", err);
                }
            };

            // Eliminar restricciones de seguridad (CSP) del servidor que bloquean el POST del SSO (caso-insensible)
            authWindow.webContents.session.webRequest.onHeadersReceived((details, callback) => {
                const responseHeaders = Object.assign({}, details.responseHeaders);
                Object.keys(responseHeaders).forEach(header => {
                    const lowerHeader = header.toLowerCase();
                    if (lowerHeader === 'content-security-policy' || lowerHeader === 'content-security-policy-report-only' || lowerHeader === 'x-webkit-csp') {
                        delete responseHeaders[header];
                    }
                });
                callback({ cancel: false, responseHeaders });
            });

            authWindow.webContents.on('will-navigate', (_event, url) => handleRedirect({ url }));
            authWindow.webContents.on('will-redirect', (_event, url) => handleRedirect({ url }));

            // En macOS/Chromium, intentar navegar a "moodlemobile://" sin app registrada da ERR_UNKNOWN_URL_SCHEME
            // y a veces evita que will-navigate o will-redirect salten. Esta es la forma más fiable de interceptarlo.
            authWindow.webContents.on('did-fail-load', (_event, _errorCode, _errorDescription, validatedURL) => {
                if (validatedURL.startsWith('moodlemobile://')) {
                    handleRedirect({ url: validatedURL });
                }
            });

            authWindow.on('closed', () => {
                if (!tokenResolved) {
                    reject(new Error("La ventana de autenticación fue cerrada antes de completarse."));
                }
            });
        });
    }

    async getCourses(domain: string, token: string) {
        let baseDomain = domain.trim();
        if (!baseDomain.startsWith('http')) {
            baseDomain = 'https://' + baseDomain;
        }
        baseDomain = baseDomain.replace(/\/$/, "");

        try {
            console.log(`Getting site info to retrieve user id...`);
            // 1. Obtener la Info del Sitio para sacar el userId
            const siteInfoUrl = `${baseDomain}/webservice/rest/server.php?wstoken=${token}&wsfunction=core_webservice_get_site_info&moodlewsrestformat=json`;
            const siteRes = await axios.get(siteInfoUrl);

            if (siteRes.data.exception) {
                throw new Error(siteRes.data.message || "Error al obtener info del sitio Moodle");
            }

            const userId = siteRes.data.userid;
            if (!userId) {
                throw new Error("No se pudo obtener el ID del usuario.");
            }

            console.log(`User ID found: ${userId}. Getting courses...`);
            // 2. Obtener los cursos del usuario
            const coursesUrl = `${baseDomain}/webservice/rest/server.php?wstoken=${token}&wsfunction=core_enrol_get_users_courses&userid=${userId}&moodlewsrestformat=json`;
            const coursesRes = await axios.get(coursesUrl);

            if (coursesRes.data.exception) {
                throw new Error(coursesRes.data.message || "Error al obtener los cursos");
            }

            return coursesRes.data; // Devuelve un array de cursos
        } catch (error: any) {
            console.error("Error en getCourses:", error);
            throw error;
        }
    }

    async getAssignments(domain: string, token: string, courseId: number) {
        let baseDomain = domain.trim();
        if (!baseDomain.startsWith('http')) {
            baseDomain = 'https://' + baseDomain;
        }
        baseDomain = baseDomain.replace(/\/$/, "");

        try {
            console.log(`Getting assignments for course: ${courseId}`);
            const assignmentsUrl = `${baseDomain}/webservice/rest/server.php?wstoken=${token}&wsfunction=mod_assign_get_assignments&courseids[0]=${courseId}&moodlewsrestformat=json`;
            const assignRes = await axios.get(assignmentsUrl);

            if (assignRes.data.exception) {
                throw new Error(assignRes.data.message || "Error al obtener las tareas");
            }

            // Moodle responde con { courses: [ { id: X, assignments: [...] } ] }
            const coursesData = assignRes.data.courses || [];
            if (coursesData.length > 0) {
                return coursesData[0].assignments || [];
            }
            return [];

        } catch (error: any) {
            console.error("Error en getAssignments:", error);
            throw error;
        }
    }

    private decodeHtmlEntities(text: string): string {
        return text
            .replace(/&nbsp;/gi, ' ')
            .replace(/&lt;/gi, '<')
            .replace(/&gt;/gi, '>')
            .replace(/&quot;/gi, '"')
            .replace(/&#x([0-9a-f]+);/gi, (_m, hex: string) => String.fromCodePoint(parseInt(hex, 16)))
            .replace(/&#(\d+);/g, (_m, dec: string) => String.fromCodePoint(Number(dec)))
            .replace(/&amp;/gi, '&');
    }

    /**
     * Devuelve las URLs de repositorio de una entrega, sin repetir y por orden de preferencia.
     * fromLink indica que la URL solo aparece como destino de un enlace, no en el texto visible.
     * Primero las que el alumno ha escrito (el texto que se ve en Moodle) y después las de los enlaces (href).
     * En un enlace el texto y el destino pueden no coincidir: el editor de Moodle conserva el destino antiguo
     * cuando se pega un enlace y luego se corrige solo el texto.
     */
    private extractRepoUrls(html: string): { url: string, fromLink: boolean }[] {
        const repoUrlRegex = /https?:\/\/(?:www\.)?(?:github\.com|gitlab\.com|bitbucket\.org)\/[^\s<>"']+/gi;
        const clean = (url: string) => url.replace(/[.,;:!?)\]}]+$/, '');
        const findAll = (text: string) => (text.match(repoUrlRegex) || []).map(clean);

        const visibleText = this.decodeHtmlEntities(html.replace(/<\/?[^>]+(>|$)/g, ' '));
        const hrefs = [...html.matchAll(/href\s*=\s*(["'])(.*?)\1/gi)].map(m => this.decodeHtmlEntities(m[2]));

        const candidates = [
            ...findAll(visibleText).map(url => ({ url, fromLink: false })),
            ...hrefs.flatMap(findAll).map(url => ({ url, fromLink: true }))
        ];
        const seen = new Set<string>();
        return candidates.filter(({ url }) => {
            // Misma dirección aunque cambien las mayúsculas, la barra final o el sufijo .git
            const key = url.toLowerCase().replace(/^https?:\/\/(www\.)?/, '').replace(/\/+$/, '').replace(/\.git$/, '');
            if (seen.has(key)) return false;
            seen.add(key);
            return true;
        });
    }

    async getSubmissions(domain: string, token: string, assignmentId: number, courseId: number) {
        let baseDomain = domain.trim();
        if (!baseDomain.startsWith('http')) {
            baseDomain = 'https://' + baseDomain;
        }
        baseDomain = baseDomain.replace(/\/$/, "");

        try {
            console.log(`Getting submissions for assignment: ${assignmentId} and users for course: ${courseId}`);

            // 1. Obtener Enrolled Users para mapear ID -> Nombre
            const usersUrl = `${baseDomain}/webservice/rest/server.php?wstoken=${token}&wsfunction=core_enrol_get_enrolled_users&courseid=${courseId}&moodlewsrestformat=json`;
            const usersRes = await axios.get(usersUrl);
            const userMap = new Map();
            if (Array.isArray(usersRes.data)) {
                usersRes.data.forEach((u: any) => {
                    userMap.set(u.id, u.fullname);
                });
            }

            // 2. Obtener Submissions
            const subUrl = `${baseDomain}/webservice/rest/server.php?wstoken=${token}&wsfunction=mod_assign_get_submissions&assignmentids[0]=${assignmentId}&moodlewsrestformat=json`;
            const subRes = await axios.get(subUrl);

            if (subRes.data.exception) {
                throw new Error(subRes.data.message || "Error al obtener entregas");
            }

            const assignmentsData = subRes.data.assignments || [];
            if (assignmentsData.length === 0) return [];

            const submissions = assignmentsData[0].submissions || [];

            // 3. Procesar texto online buscando URLs de Git
            const parsedResults = submissions.map((sub: any) => {
                let repoUrl = null;
                let textContent = "";

                const onlinetextPlugin = sub.plugins?.find((p: any) => p.type === 'onlinetext');
                if (onlinetextPlugin && onlinetextPlugin.editorfields && onlinetextPlugin.editorfields.length > 0) {
                    textContent = onlinetextPlugin.editorfields[0].text;
                }

                // URLs de repositorio de la entrega: primero las que el alumno ha escrito, después las de los enlaces
                const repoUrls = this.extractRepoUrls(textContent);
                repoUrl = repoUrls[0]?.url || null;

                // Extracción de Token de Git (ej: TOKEN: xxxx, github_pat_xxxx, glpat-xxxx)
                let repoToken = null;
                const textWithoutHtml = textContent.replace(/<\/?[^>]+(>|$)/g, " "); // Limpiar HTML para buscar el token sin tags de por medio
                // El prefijo se busca sin distinguir mayúsculas: los editores suelen autocapitalizarlo ("Github_pat_...").
                const directTokenMatch = textWithoutHtml.match(/(github_pat_[A-Za-z0-9_]+|glpat-[A-Za-z0-9_-]+)/i);
                if (directTokenMatch) {
                    // GitHub y GitLab solo aceptan el prefijo en minúsculas; el resto del token sí distingue mayúsculas.
                    repoToken = directTokenMatch[0].replace(/^(github_pat_|glpat-)/i, (prefix: string) => prefix.toLowerCase());
                } else {
                    const tokenRegex = /token[\s:=]+([A-Za-z0-9_-]+)/i;
                    const tokenMatch = textWithoutHtml.match(tokenRegex);
                    if (tokenMatch) {
                        repoToken = tokenMatch[1];
                    }
                }

                return {
                    id: sub.id,
                    userid: sub.userid,
                    fullname: userMap.get(sub.userid) || `Usuario Desconocido (${sub.userid})`,
                    status: sub.status,
                    repoUrl: repoUrl,
                    // Todas las URLs de repositorio de la entrega; puede haber más de una si un enlace no coincide con su texto
                    repoUrls: repoUrls,
                    repoToken: repoToken,
                    rawTextLength: textContent.length
                };
            });

            return parsedResults;

        } catch (error: any) {
            console.error("Error en getSubmissions:", error);
            throw error;
        }
    }

    /**
     * Devuelve cómo se califica una tarea: escala (con sus ítems), puntos o sin calificación.
     * Para una escala, el valor a enviar en save_grade es el índice 1-based del ítem.
     */
    async getAssignmentGrading(domain: string, token: string, courseId: number, assignmentId: number): Promise<{ type: 'scale' | 'points' | 'none', max: number, scaleItems: string[], duedate: number }> {
        const assignments = await this.getAssignments(domain, token, courseId);
        const asg = assignments.find((a: any) => a.id === assignmentId);
        if (!asg) throw new Error(`No se encontró la tarea ${assignmentId} en el curso ${courseId}`);

        const grade = Number(asg.grade) || 0;
        const duedate = Number(asg.duedate) || 0; // timestamp en segundos; 0 = sin fecha límite
        if (grade === 0) return { type: 'none', max: 0, scaleItems: [], duedate };
        if (grade > 0) return { type: 'points', max: grade, scaleItems: [], duedate };

        // grade < 0 => escala (-scaleid). core_course_get_course_module devuelve los ítems en "scale".
        let baseDomain = domain.trim();
        if (!baseDomain.startsWith('http')) baseDomain = 'https://' + baseDomain;
        baseDomain = baseDomain.replace(/\/$/, "");
        const cmUrl = `${baseDomain}/webservice/rest/server.php?wstoken=${token}&wsfunction=core_course_get_course_module&cmid=${asg.cmid}&moodlewsrestformat=json`;
        const cmRes = await axios.get(cmUrl);
        if (cmRes.data?.exception) {
            throw new Error(this.formatWsError(cmRes.data, "Error al obtener la escala de calificación"));
        }
        const scaleItems: string[] = String(cmRes.data?.cm?.scale || '').split(',').map((x: string) => x.trim()).filter(Boolean);
        return { type: 'scale', max: scaleItems.length, scaleItems, duedate };
    }

    /**
     * Participantes de una tarea (alumnos que pueden entregar), hayan entregado o no.
     * Incluye a quienes nunca han abierto la tarea, que no aparecen en mod_assign_get_submissions.
     */
    async getParticipants(domain: string, token: string, assignmentId: number): Promise<{ id: number, fullname: string, submitted: boolean, grantedextension: boolean }[]> {
        let baseDomain = domain.trim();
        if (!baseDomain.startsWith('http')) baseDomain = 'https://' + baseDomain;
        baseDomain = baseDomain.replace(/\/$/, "");

        const url = `${baseDomain}/webservice/rest/server.php?wstoken=${token}&wsfunction=mod_assign_list_participants&assignid=${assignmentId}&groupid=0&filter=&onlyids=0&includeenrolments=0&moodlewsrestformat=json`;
        const res = await axios.get(url);
        if (res.data?.exception) {
            throw new Error(this.formatWsError(res.data, "Error al obtener los participantes de la tarea"));
        }
        const list = Array.isArray(res.data) ? res.data : [];
        return list.map((u: any) => ({
            id: u.id,
            fullname: u.fullname,
            submitted: !!u.submitted,
            grantedextension: !!u.grantedextension
        }));
    }

    /**
     * Calificaciones actuales de una tarea: userid -> nota del último intento (-1 = sin calificar).
     */
    async getGrades(domain: string, token: string, assignmentId: number): Promise<{ [userid: number]: number }> {
        let baseDomain = domain.trim();
        if (!baseDomain.startsWith('http')) baseDomain = 'https://' + baseDomain;
        baseDomain = baseDomain.replace(/\/$/, "");

        const url = `${baseDomain}/webservice/rest/server.php?wstoken=${token}&wsfunction=mod_assign_get_grades&assignmentids[0]=${assignmentId}&moodlewsrestformat=json`;
        const res = await axios.get(url);
        if (res.data?.exception) {
            throw new Error(this.formatWsError(res.data, "Error al obtener las calificaciones"));
        }

        const grades = res.data?.assignments?.[0]?.grades || [];
        const latest: { [userid: number]: { attempt: number, grade: number } } = {};
        for (const g of grades) {
            const attempt = Number(g.attemptnumber) || 0;
            if (!latest[g.userid] || attempt >= latest[g.userid].attempt) {
                latest[g.userid] = { attempt, grade: Number(g.grade) };
            }
        }
        const result: { [userid: number]: number } = {};
        for (const uid of Object.keys(latest)) result[Number(uid)] = latest[Number(uid)].grade;
        return result;
    }

    /** Mensaje legible a partir de una excepción devuelta por el web service de Moodle (incluye debuginfo si está disponible). */
    private formatWsError(data: any, fallback: string): string {
        const msg = data?.message || fallback;
        return data?.debuginfo ? `${msg} (${data.debuginfo})` : msg;
    }

    async saveFeedback(domain: string, token: string, assignmentId: number, userId: number, feedbackText: string, grade: number = -1): Promise<any> {
        let baseDomain = domain;
        if (!baseDomain.startsWith("http")) {
            baseDomain = "https://" + baseDomain;
        }
        baseDomain = baseDomain.replace(/\/$/, "");

        try {
            const url = `${baseDomain}/webservice/rest/server.php`;
            
            // For webservices we use POST and send data as form-urlencoded.
            const params = new URLSearchParams();
            params.append('wstoken', token);
            params.append('wsfunction', 'mod_assign_save_grade');
            params.append('moodlewsrestformat', 'json');
            
            params.append('assignmentid', assignmentId.toString());
            params.append('userid', userId.toString());
            // mod_assign_save_grade exige grade y applytoall. -1 = sin calificación; en escalas es el índice 1-based del ítem.
            params.append('grade', String(Number.isFinite(grade) ? grade : -1));
            params.append('attemptnumber', '-1');
            params.append('addattempt', '0');
            params.append('workflowstate', 'graded');
            params.append('applytoall', '0');
            // El comentario se guarda en formato HTML (1); conservamos los saltos de línea del texto.
            const feedbackHtml = feedbackText
                .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
                .replace(/\r?\n/g, '<br>');
            // Sin texto no se envía plugindata, para no borrar un comentario anterior.
            if (feedbackText.trim()) {
                params.append('plugindata[assignfeedbackcomments_editor][text]', feedbackHtml);
                params.append('plugindata[assignfeedbackcomments_editor][format]', '1');
            }

            const res = await axios.post(url, params);

            if (res.data && res.data.exception) {
                throw new Error(this.formatWsError(res.data, "Error al guardar el feedback en Moodle"));
            }

            return res.data;
        } catch (error: any) {
            console.error("Error en saveFeedback:", error);
            throw error;
        }
    }

    async saveUserExtension(domain: string, token: string, assignmentId: number, userId: number, extraDays: number): Promise<any> {
        let baseDomain = domain;
        if (!baseDomain.startsWith("http")) {
            baseDomain = "https://" + baseDomain;
        }
        baseDomain = baseDomain.replace(/\/$/, "");

        try {
            const url = `${baseDomain}/webservice/rest/server.php`;
            const params = new URLSearchParams();
            
            // + extraDays en segundos
            const extensionDateTimestamp = Math.floor(Date.now() / 1000) + (extraDays * 24 * 60 * 60);

            params.append('wstoken', token);
            params.append('wsfunction', 'mod_assign_save_user_extensions');
            params.append('moodlewsrestformat', 'json');
            params.append('assignmentid', assignmentId.toString());
            params.append('userids[0]', userId.toString());
            params.append('dates[0]', extensionDateTimestamp.toString());

            const res = await axios.post(url, params);

            if (res.data && res.data.exception) {
                throw new Error(this.formatWsError(res.data, "Error al otorgar extensión en Moodle"));
            }

            return res.data;
        } catch (error: any) {
            console.error("Error en saveUserExtension:", error);
            throw error;
        }
    }
}

export const moodleService = new MoodleService()
