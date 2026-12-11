<script setup lang="ts">
import { ref, onMounted, computed, inject } from 'vue'
import ProgressSpinner from 'primevue/progressspinner'
import Message from 'primevue/message'
import Dialog from 'primevue/dialog'
import Button from 'primevue/button'
import { useCloneState } from '../composables/useCloneState'

const props = defineProps<{
    domain: string;
    token: string;
    courseId: number;
    courseName: string;
    courseImage?: string;
    assignmentId: number;
    assignmentName: string;
}>()

const emit = defineEmits<{
    (e: 'back'): void;
    (e: 'analyze', studentName: string, repoPath: string): void;
}>()

const submissions = ref<any[]>([])
const isLoading = ref(true)
const errorMsg = ref('')
const imageError = ref(false)
const searchQuery = ref('')
const showOnlyFailed = ref(false)

const hasCode = inject('hasCode', ref(false))

// Estado de clonado persistente
const { isCloningAll, cloneStatuses } = useCloneState()

// Computed properties for filtering
const submittedSubmissions = computed(() => {
    return submissions.value.filter(s => s.status === 'submitted')
})

// Entregas que no se han podido clonar: error de git o entregadas sin URL de repositorio
const isCloneFailed = (s: any) => {
    const st = cloneStatuses.value[s.id]?.status
    return st === 'error' || (s.status === 'submitted' && !s.repoUrl)
}

const failedSubmissions = computed(() => submissions.value.filter(isCloneFailed))

const filteredSubmissions = computed(() => {
    let result = submissions.value
    if (showOnlyFailed.value) {
        result = result.filter(isCloneFailed)
    }
    if (searchQuery.value.trim()) {
        const query = searchQuery.value.toLowerCase()
        result = result.filter(s => s.fullname && s.fullname.toLowerCase().includes(query))
    }
    return result
})

const parseStatus = (status: string) => {
    if (status === 'submitted') return { text: 'Entregado', class: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/50 dark:text-emerald-400' }
    if (status === 'new') return { text: 'Borrador', class: 'bg-amber-100 text-amber-700 dark:bg-amber-900/50 dark:text-amber-400' }
    return { text: 'Sin entregar', class: 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-400' }
}

onMounted(async () => {
    await fetchSubmissions()
})

const fetchSubmissions = async () => {
    isLoading.value = true
    errorMsg.value = ''
    try {
        const response = await window.ipcRenderer.invoke(
            'moodle-get-submissions', 
            props.domain, 
            props.token, 
            props.assignmentId, 
            props.courseId
        )
        if (response.success) {
            submissions.value = response.submissions || []
            submissions.value.forEach(s => {
                if (!cloneStatuses.value[s.id]) {
                    cloneStatuses.value[s.id] = { status: 'idle' }
                }
            })
        } else {
            errorMsg.value = response.error || 'Error desconocido al obtener las entregas.'
        }
    } catch (error: any) {
        errorMsg.value = error.message || 'Error inesperado al conectar con el backend.'
    } finally {
        isLoading.value = false
    }
}

const cloneOne = async (sub: any, basePath: string) => {
    cloneStatuses.value[sub.id] = { status: 'cloning' }
    
    const metadata = {
        assignmentId: props.assignmentId,
        assignmentName: props.assignmentName,
        courseId: props.courseId,
        userid: sub.userid,
        fullname: sub.fullname,
        submissionId: sub.id,
        repoUrl: sub.repoUrl,
        hasToken: !!sub.repoToken
    }
    
    const result = await window.ipcRenderer.invoke('git-clone', sub.repoUrl, sub.repoToken, basePath, metadata)
    cloneStatuses.value[sub.id] = { 
        status: result.success ? 'success' : 'error',
        message: result.message,
        targetPath: result.path,
        empty: !!result.empty,
        rewritten: !!result.rewritten
    }
}

// Otras URLs de repositorio que aparecen en la misma entrega, además de la que se está usando.
// Lo habitual es un enlace cuyo destino no coincide con el texto que ha escrito el alumno.
const alternativeUrls = (sub: any): { url: string, fromLink: boolean }[] =>
    (sub.repoUrls || []).filter((u: any) => u.url !== sub.repoUrl)

const useAlternativeUrl = (sub: any, url: string) => {
    sub.repoUrl = url
    // El resultado de clonado anterior correspondía a la otra URL; se conserva lo ya notificado o calificado
    const prev = cloneStatuses.value[sub.id]
    if (prev) cloneStatuses.value[sub.id] = { status: 'idle', notified: prev.notified, graded: prev.graded }
}

const openExternal = (url: string) => window.ipcRenderer.invoke('open-external', url)

// Avisa de los repos cuyo historial se ha reescrito desde la última actualización
const alertRewritten = (subs: any[]) => {
    const rewritten = subs.filter(s => cloneStatuses.value[s.id]?.rewritten)
    if (rewritten.length === 0) return
    alert(`Historial de git reescrito en ${rewritten.length} ${rewritten.length === 1 ? 'repositorio' : 'repositorios'}:\n\n`
        + rewritten.map(s => `- ${s.fullname}: ${cloneStatuses.value[s.id]?.message}`).join('\n\n'))
}

const handleCloneAll = async () => {
    const validSubs = submittedSubmissions.value.filter(s => s.repoUrl)
    if (validSubs.length === 0) return

    const dirResult = await window.ipcRenderer.invoke('select-directory')
    if (!dirResult.success) return

    isCloningAll.value = true
    const clonePromises = validSubs.map(sub => cloneOne(sub, dirResult.path))
    await Promise.all(clonePromises)
    isCloningAll.value = false
    alertRewritten(validSubs)
}

const handleClone = async (sub: any) => {
    if (!sub.repoUrl) return
    const dirResult = await window.ipcRenderer.invoke('select-directory')
    if (!dirResult.success) return
    await cloneOne(sub, dirResult.path)
    alertRewritten([sub])
}

const handleOpenVSCode = async (targetPath: string) => {
    const result = await window.ipcRenderer.invoke('open-vscode', targetPath)
    if (!result.success) {
        alert(result.message || 'Error abriendo VS Code')
    }
}

// Lógica de Feedback Moodle
const showFeedbackDialog = ref(false)
const feedbackTargets = ref<any[]>([])   // entregas a las que se enviará el mensaje (1 o varias)
const isSendingFeedback = ref(false)
const sendProgress = ref({ done: 0, total: 0 })

const feedbackTemplate = `Hola,

No hemos podido clonar el repositorio que has entregado en esta tarea, así que por ahora no es posible corregirla.

Revisa, por favor:
- Que la entrega incluya la URL completa del repositorio (por ejemplo https://github.com/usuario/repositorio).
- Que el token de acceso (github_pat_...) esté completo y no haya caducado.
- Que al crear el token hayas seleccionado ese repositorio y le hayas dado permiso de lectura sobre "Contents".
- Que el repositorio exista con ese nombre y no lo hayas renombrado ni borrado.
- Que el repositorio no esté vacío: tiene que tener al menos un commit subido con git push.

Edita tu entrega en Moodle con la URL y el token correctos.`

// Mensaje para quien ha entregado un repositorio accesible pero sin ningún commit
const emptyRepoTemplate = `Hola,

Hemos podido acceder al repositorio que has entregado en esta tarea, pero está vacío: no tiene ningún commit subido, así que por ahora no es posible corregirla.

Sube tu trabajo al repositorio (git add, git commit y git push) y comprueba en GitHub que los ficheros aparecen.

No hace falta que cambies la URL ni el token de tu entrega.`

// Plantilla adecuada según el motivo del fallo de las entregas a notificar
const templateFor = (subs: any[]) =>
    subs.length > 0 && subs.every(sub => cloneStatuses.value[sub.id]?.empty) ? emptyRepoTemplate : feedbackTemplate

const extensionNotice = `Se te ha ampliado el plazo de entrega 2 días para que puedas corregirlo.`

// Texto editable que se envía; se rellena con la plantilla al abrir el diálogo
const feedbackText = ref('')
const grantExtension = ref(true)

// Calificación a asignar junto con el feedback
type GradingInfo = { type: 'scale' | 'points' | 'none', max: number, scaleItems: string[], duedate?: number }
const gradingInfo = ref<GradingInfo | null>(null)
const gradingError = ref('')
const assignGrade = ref(true)
const selectedGrade = ref<number>(-1)   // escala: índice 1-based; puntos: valor numérico

const loadGradingInfo = async () => {
    if (gradingInfo.value) return
    gradingError.value = ''
    const res = await window.ipcRenderer.invoke('moodle-get-assignment-grading', props.domain, props.token, props.courseId, props.assignmentId)
    if (!res.success) {
        gradingError.value = res.message || 'No se pudo obtener el tipo de calificación'
        assignGrade.value = false
        return
    }
    gradingInfo.value = res.grading
    if (res.grading.type === 'scale') {
        // Por defecto el ítem "No apto" (o equivalente); si no existe, el primero (el más bajo)
        const idx = res.grading.scaleItems.findIndex((n: string) => /no\s*apto|suspenso|insuficiente|fail/i.test(n))
        selectedGrade.value = idx >= 0 ? idx + 1 : 1
    } else if (res.grading.type === 'points') {
        selectedGrade.value = 0
    } else {
        assignGrade.value = false
    }
}

const gradeToSend = computed(() => (assignGrade.value && gradingInfo.value && gradingInfo.value.type !== 'none') ? selectedGrade.value : -1)

const gradeLabel = computed(() => {
    const g = gradingInfo.value
    if (!g || gradeToSend.value < 0) return ''
    if (g.type === 'scale') return g.scaleItems[selectedGrade.value - 1] || ''
    return `${selectedGrade.value} / ${g.max}`
})

const openFeedbackDialog = (sub: any) => {
    feedbackTargets.value = [sub]
    feedbackText.value = templateFor([sub])
    showFeedbackDialog.value = true
    loadGradingInfo()
}

// Notificar a todas las entregas que no se han podido clonar
const openBulkFeedbackDialog = () => {
    if (failedSubmissions.value.length === 0) return
    feedbackTargets.value = [...failedSubmissions.value]
    feedbackText.value = templateFor(feedbackTargets.value)
    showFeedbackDialog.value = true
    loadGradingInfo()
}

const finalFeedbackText = computed(() => {
    const base = feedbackText.value.trimEnd()
    return grantExtension.value ? `${base}\n\n${extensionNotice}` : base
})

// Envía feedback (+ extensión opcional) a una entrega. Devuelve el error si algo falla.
const notifyOne = async (sub: any): Promise<string | null> => {
    const res = await window.ipcRenderer.invoke(
        'moodle-save-feedback',
        props.domain,
        props.token,
        props.assignmentId,
        sub.userid,
        finalFeedbackText.value,
        gradeToSend.value
    )
    if (!res.success) return 'Error al enviar feedback: ' + res.message

    if (grantExtension.value) {
        const extRes = await window.ipcRenderer.invoke(
            'moodle-save-extension',
            props.domain,
            props.token,
            props.assignmentId,
            sub.userid,
            2
        )
        if (!extRes.success) return 'Feedback enviado, pero falló la extensión: ' + extRes.message
    }

    cloneStatuses.value[sub.id] = {
        ...(cloneStatuses.value[sub.id] || { status: 'idle' }),
        notified: true,
        message: [
            gradeLabel.value ? `Calificado como "${gradeLabel.value}"` : 'Feedback enviado a Moodle',
            grantExtension.value ? '+2 días de plazo' : ''
        ].filter(Boolean).join(' · ')
    }
    return null
}

const sendFeedback = async () => {
    const targets = feedbackTargets.value
    if (targets.length === 0) return
    isSendingFeedback.value = true
    sendProgress.value = { done: 0, total: targets.length }
    const failures: string[] = []
    try {
        // Secuencial para no saturar el web service de Moodle
        for (const sub of targets) {
            try {
                const err = await notifyOne(sub)
                if (err) failures.push(`${sub.fullname}: ${err}`)
            } catch (e: any) {
                failures.push(`${sub.fullname}: ${e.message}`)
            }
            sendProgress.value.done++
        }

        if (failures.length === 0) {
            showFeedbackDialog.value = false
        } else if (targets.length === 1) {
            alert(failures[0].replace(/^[^:]+: /, ''))
        } else {
            alert(`Notificados ${targets.length - failures.length} de ${targets.length}. Fallos:\n\n${failures.join('\n')}`)
            showFeedbackDialog.value = false
        }
    } finally {
        isSendingFeedback.value = false
    }
}

// --- Calificación por lotes: "Apto" a las clonadas y "No Apto" a quienes no han entregado ---
type GradeMode = 'cloned' | 'unsubmitted'
type GradeTarget = { userid: number, fullname: string, extension?: boolean }

const clonedSubmissions = computed(() => submissions.value.filter(s => cloneStatuses.value[s.id]?.status === 'success'))

const showGradeDialog = ref(false)
const gradeMode = ref<GradeMode>('cloned')
const isBulkGrading = ref(false)
const isLoadingGrade = ref(false)
const bulkGradeError = ref('')
const bulkGrade = ref<number>(-1)            // escala: índice 1-based; puntos: valor numérico
const bulkComment = ref('')                  // comentario opcional
const currentGrades = ref<{ [userid: number]: number }>({})
const unsubmittedParticipants = ref<GradeTarget[]>([])
const bulkProgress = ref({ done: 0, total: 0 })
const onlyRegrade = ref(false)               // solo recalificar a quien ya tenía una nota inferior (p. ej. "No Apto")

const unsubmittedComment = `No has realizado la entrega de esta tarea.`

const gradeText = (value: number) => {
    const g = gradingInfo.value
    if (!g || value < 0) return 'Sin calificar'
    if (g.type === 'scale') return g.scaleItems[Math.round(value) - 1] || String(value)
    return `${value} / ${g.max}`
}

const gradeCandidates = computed<GradeTarget[]>(() => gradeMode.value === 'cloned'
    ? clonedSubmissions.value.map(s => ({ userid: s.userid, fullname: s.fullname }))
    : unsubmittedParticipants.value)

// Solo se califica a quien tenga una nota inferior a la elegida (o ninguna); así nunca se baja una nota existente.
const currentGradeOf = (t: GradeTarget) => currentGrades.value[t.userid] ?? -1
const gradeTargets = computed(() => gradeCandidates.value.filter(t => {
    const current = currentGradeOf(t)
    if (current >= bulkGrade.value) return false
    // Con "solo recalificar" se deja fuera a quien aún no tiene ninguna nota
    return !(onlyRegrade.value && current < 0)
}))
const gradeSkipped = computed(() => gradeCandidates.value.filter(t => currentGradeOf(t) >= bulkGrade.value))
// Sin calificar que quedan fuera por la opción "solo recalificar"
const gradeUngradedLeftOut = computed(() => onlyRegrade.value
    ? gradeCandidates.value.filter(t => currentGradeOf(t) < 0)
    : [])
// Candidatos que ya tienen una nota inferior a la elegida
const regradeCount = computed(() => gradeCandidates.value.filter(t => {
    const current = currentGradeOf(t)
    return current >= 0 && current < bulkGrade.value
}).length)

// La fecha límite de la tarea aún no ha pasado (relevante al calificar a quien no ha entregado)
const deadlinePending = computed(() => {
    const due = gradingInfo.value?.duedate || 0
    return due > 0 && due * 1000 > Date.now()
})
const dueDateText = computed(() => {
    const due = gradingInfo.value?.duedate || 0
    return due > 0 ? new Date(due * 1000).toLocaleString('es-ES', { dateStyle: 'long', timeStyle: 'short' }) : ''
})

const openGradeDialog = async (mode: GradeMode) => {
    if (mode === 'cloned' && clonedSubmissions.value.length === 0) return
    gradeMode.value = mode
    onlyRegrade.value = false
    bulkGradeError.value = ''
    bulkComment.value = mode === 'unsubmitted' ? unsubmittedComment : ''
    showGradeDialog.value = true
    isLoadingGrade.value = true
    try {
        await loadGradingInfo()
        const g = gradingInfo.value
        if (!g || g.type === 'none') {
            bulkGradeError.value = gradingError.value || 'Esta tarea no tiene calificación configurada en Moodle.'
            return
        }
        if (g.type === 'scale') {
            if (mode === 'cloned') {
                // Ítem "Apto" exacto; si no existe, el segundo de la escala (o el único)
                const idx = g.scaleItems.findIndex((n: string) => /^\s*(apto|aprobado|pass)\s*$/i.test(n))
                bulkGrade.value = idx >= 0 ? idx + 1 : Math.min(2, g.max)
            } else {
                // Ítem "No apto" (o equivalente); si no existe, el primero (el más bajo)
                const idx = g.scaleItems.findIndex((n: string) => /no\s*apto|suspenso|insuficiente|fail/i.test(n))
                bulkGrade.value = idx >= 0 ? idx + 1 : 1
            }
        } else {
            bulkGrade.value = mode === 'cloned' ? g.max : 0
        }

        if (mode === 'unsubmitted') {
            const pres = await window.ipcRenderer.invoke('moodle-get-participants', props.domain, props.token, props.assignmentId)
            if (!pres.success) {
                bulkGradeError.value = pres.message || 'No se pudieron leer los participantes de la tarea.'
                return
            }
            unsubmittedParticipants.value = (pres.participants || [])
                .filter((u: any) => !u.submitted)
                .map((u: any) => ({ userid: u.id, fullname: u.fullname, extension: u.grantedextension }))
                .sort((a: GradeTarget, b: GradeTarget) => a.fullname.localeCompare(b.fullname, 'es'))
        }

        const res = await window.ipcRenderer.invoke('moodle-get-grades', props.domain, props.token, props.assignmentId)
        if (!res.success) {
            bulkGradeError.value = res.message || 'No se pudieron leer las calificaciones actuales.'
            return
        }
        currentGrades.value = res.grades || {}
    } catch (e: any) {
        bulkGradeError.value = e.message || 'Error inesperado al preparar la calificación.'
    } finally {
        isLoadingGrade.value = false
    }
}

const sendBulkGrades = async () => {
    const targets = [...gradeTargets.value]
    if (targets.length === 0) return
    const grade = bulkGrade.value
    const label = gradeText(grade)
    const comment = bulkComment.value.trim()
    isBulkGrading.value = true
    bulkProgress.value = { done: 0, total: targets.length }
    const failures: string[] = []
    try {
        // Secuencial para no saturar el web service de Moodle
        for (const t of targets) {
            try {
                const res = await window.ipcRenderer.invoke(
                    'moodle-save-feedback',
                    props.domain,
                    props.token,
                    props.assignmentId,
                    t.userid,
                    comment,
                    grade
                )
                if (res.success) {
                    currentGrades.value[t.userid] = grade
                    // Si el alumno tiene fila en la tabla, se marca como calificado
                    const sub = submissions.value.find(s => s.userid === t.userid)
                    if (sub) {
                        cloneStatuses.value[sub.id] = { ...(cloneStatuses.value[sub.id] || { status: 'idle' }), graded: label }
                    }
                } else {
                    failures.push(`${t.fullname}: ${res.message}`)
                }
            } catch (e: any) {
                failures.push(`${t.fullname}: ${e.message}`)
            }
            bulkProgress.value.done++
        }
        if (failures.length > 0) {
            alert(`Calificados ${targets.length - failures.length} de ${targets.length}. Fallos:\n\n${failures.join('\n')}`)
        }
        showGradeDialog.value = false
    } finally {
        isBulkGrading.value = false
    }
}
</script>

<template>
    <div class="w-full max-w-7xl mx-auto p-4 fade-in">
        <div class="mb-6 flex items-center justify-between">
            <button @click="emit('back')" class="flex items-center gap-2 px-3 py-1.5 text-sm font-semibold text-slate-600 dark:text-slate-300 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg hover:bg-slate-50 dark:hover:bg-slate-700/50 hover:text-purple-600 dark:hover:text-purple-400 transition-colors shadow-sm">
                <i class="pi pi-arrow-left text-xs"></i> Volver a Tareas
            </button>
            <button @click="fetchSubmissions" class="p-2 text-slate-400 hover:text-purple-600 dark:hover:text-purple-400 transition-colors bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg shadow-sm hover:bg-purple-50 dark:hover:bg-purple-900/30" title="Recargar Entregas">
                <i class="pi pi-refresh" :class="{ 'pi-spin': isLoading }"></i>
            </button>
        </div>

        <!-- Hero de la Tarea -->
        <div class="mb-8 relative rounded-2xl overflow-hidden bg-slate-200 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 shadow-sm h-48 md:h-56 flex items-end">
            <!-- Imagen o Fallback -->
            <img v-if="courseImage && !imageError" :src="courseImage.includes('?') ? courseImage + '&token=' + props.token : courseImage + '?token=' + props.token" class="absolute inset-0 w-full h-full object-cover" @error="imageError = true" />
            <div v-else class="absolute inset-0 w-full h-full bg-gradient-to-br from-purple-600 to-indigo-800"></div>
            
            <!-- Overlay oscuro para el texto -->
            <div class="absolute inset-0 bg-gradient-to-t from-slate-900/90 via-slate-900/60 to-slate-900/10"></div>
            
            <!-- Contenido del Hero -->
            <div class="relative z-10 p-6 md:p-8 w-full flex flex-col md:flex-row md:items-end justify-between gap-4">
                <div>
                    <div class="flex items-center gap-2 mb-3">
                        <span class="inline-flex items-center gap-1.5 px-3 py-1 bg-purple-500/30 backdrop-blur text-white text-xs font-bold uppercase tracking-wider rounded-lg border border-purple-400/30">
                            <i class="pi pi-book text-[10px]"></i> {{ courseName }}
                        </span>
                        <span class="inline-flex items-center gap-1 px-3 py-1 bg-slate-500/30 backdrop-blur text-white text-xs font-bold uppercase tracking-wider rounded-lg border border-slate-400/30">
                            ID: {{ assignmentId }}
                        </span>
                    </div>
                    <h2 class="text-2xl md:text-4xl font-extrabold text-white leading-tight drop-shadow-md">
                        {{ assignmentName }}
                    </h2>
                    <p class="text-slate-300 mt-2 font-medium flex items-center gap-2">
                        <i class="pi pi-users"></i> Entregas de Estudiantes
                    </p>
                </div>
            </div>
        </div>

        <div v-if="isLoading" class="flex flex-col items-center justify-center p-12">
            <ProgressSpinner style="width: 50px; height: 50px" strokeWidth="4" animationDuration=".5s" />
            <p class="mt-4 text-slate-500">Cargando entregas de los estudiantes...</p>
        </div>

        <Message v-else-if="errorMsg" severity="error" :closable="false">{{ errorMsg }}</Message>

        <div v-else-if="submissions.length === 0" class="text-center p-12 bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm">
            <i class="pi pi-users text-5xl text-slate-300 dark:text-slate-600 mb-4 block"></i>
            <h3 class="text-lg font-medium text-slate-700 dark:text-slate-300">Sin entregas</h3>
            <p class="text-slate-500 mt-2">Nadie ha interactuado con esta tarea aún o el curso está vacío.</p>
        </div>

        <div v-else class="space-y-6">
            <!-- Estadísticas rápidas -->
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                <div class="bg-white dark:bg-slate-800 p-4 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm">
                    <p class="text-sm text-slate-500 dark:text-slate-400 font-medium mb-1">Total Entregados</p>
                    <p class="text-2xl font-bold text-slate-800 dark:text-slate-100">{{ submittedSubmissions.length }} <span class="text-sm font-normal text-slate-500">/ {{ submissions.length }}</span></p>
                </div>
                <div class="bg-white dark:bg-slate-800 p-4 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm">
                    <p class="text-sm text-slate-500 dark:text-slate-400 font-medium mb-1">Repositorios Listos</p>
                    <p class="text-2xl font-bold text-emerald-600 dark:text-emerald-400">{{ submittedSubmissions.filter(s => s.repoUrl).length }}</p>
                </div>
                <div class="bg-white dark:bg-slate-800 p-4 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm flex items-center justify-between lg:col-span-2">
                    <div>
                        <p class="text-sm text-slate-500 dark:text-slate-400 font-medium mb-1">Acción por lotes</p>
                        <p class="text-sm font-semibold text-slate-800 dark:text-slate-100">Clonar nuevos / Actualizar existentes</p>
                    </div>
                    <div class="flex items-center gap-2 flex-wrap justify-end">
                        <button 
                            @click="handleCloneAll"
                            :disabled="isCloningAll || submittedSubmissions.filter(s => s.repoUrl).length === 0"
                            class="px-4 py-2 bg-purple-600 hover:bg-purple-700 text-white shadow-sm rounded-lg font-medium text-sm transition-colors disabled:opacity-50 disabled:cursor-not-allowed flex items-center gap-2"
                        >
                            <i class="pi pi-cloud-download" :class="{ 'pi-spin pi-spinner': isCloningAll }"></i> 
                            {{ isCloningAll ? 'Procesando...' : 'Clonar / Sincronizar' }}
                        </button>
                        <button 
                            @click="openGradeDialog('cloned')"
                            :disabled="isCloningAll || isBulkGrading || clonedSubmissions.length === 0"
                            :title="clonedSubmissions.length === 0 ? 'Clona primero las entregas para saber cuáles son válidas' : 'Calificar como Apto en Moodle a las entregas clonadas correctamente'"
                            class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white shadow-sm rounded-lg font-medium text-sm transition-colors disabled:opacity-50 disabled:cursor-not-allowed flex items-center gap-2"
                        >
                            <i class="pi pi-check-circle"></i>
                            Calificar aptos
                            <span v-if="clonedSubmissions.length" class="px-1.5 py-0.5 rounded-full bg-white/20 text-[11px] font-bold">{{ clonedSubmissions.length }}</span>
                        </button>
                        <button 
                            @click="openGradeDialog('unsubmitted')"
                            :disabled="isBulkGrading"
                            title="Calificar en Moodle a los estudiantes que no han entregado la tarea"
                            class="px-4 py-2 bg-amber-600 hover:bg-amber-700 text-white shadow-sm rounded-lg font-medium text-sm transition-colors disabled:opacity-50 disabled:cursor-not-allowed flex items-center gap-2"
                        >
                            <i class="pi pi-user-minus"></i>
                            Calificar no entregados
                        </button>
                        <button 
                            @click="openBulkFeedbackDialog"
                            :disabled="isCloningAll || isSendingFeedback || failedSubmissions.length === 0"
                            :title="failedSubmissions.length === 0 ? 'No hay entregas con fallo de clonado' : 'Notificar en Moodle a todas las entregas que no se han podido clonar'"
                            class="px-4 py-2 bg-red-500 hover:bg-red-600 text-white shadow-sm rounded-lg font-medium text-sm transition-colors disabled:opacity-50 disabled:cursor-not-allowed flex items-center gap-2"
                        >
                            <i class="pi pi-send"></i>
                            Notificar a todos
                            <span v-if="failedSubmissions.length" class="px-1.5 py-0.5 rounded-full bg-white/20 text-[11px] font-bold">{{ failedSubmissions.length }}</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Buscador -->
            <div class="flex items-center gap-3 mb-2 bg-white dark:bg-slate-800 p-3.5 px-4 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm focus-within:border-purple-400 focus-within:ring-2 focus-within:ring-purple-400/20 transition-all">
                <i class="pi pi-search text-slate-400"></i>
                <input 
                    v-model="searchQuery" 
                    type="text" 
                    placeholder="Buscar estudiante por nombre o apellidos..." 
                    class="w-full bg-transparent border-none outline-none text-slate-700 dark:text-slate-200 text-sm placeholder:text-slate-400"
                />
                <button v-if="searchQuery" @click="searchQuery = ''" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-300">
                    <i class="pi pi-times-circle"></i>
                </button>
                <button
                    @click="showOnlyFailed = !showOnlyFailed"
                    :title="showOnlyFailed ? 'Mostrar todas las entregas' : 'Mostrar solo las entregas que no se han podido clonar'"
                    class="shrink-0 flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold border transition-colors"
                    :class="showOnlyFailed
                        ? 'bg-red-600 border-red-600 text-white hover:bg-red-700'
                        : 'bg-white dark:bg-slate-800 border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:bg-red-50 dark:hover:bg-red-900/30 hover:text-red-600 dark:hover:text-red-400'"
                >
                    <i class="pi pi-exclamation-circle text-[11px]"></i>
                    No clonadas
                    <span class="px-1.5 py-0.5 rounded-full text-[10px] font-bold" :class="showOnlyFailed ? 'bg-white/20' : 'bg-red-100 dark:bg-red-900/50 text-red-600 dark:text-red-400'">{{ failedSubmissions.length }}</span>
                </button>
            </div>

            <!-- Tabla de entregas -->
            <div class="bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 overflow-hidden shadow-sm">
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-slate-50 dark:bg-slate-900/50 border-b border-slate-200 dark:border-slate-700">
                                <th class="p-4 text-sm font-semibold text-slate-600 dark:text-slate-300">Estudiante</th>
                                <th class="p-4 text-sm font-semibold text-slate-600 dark:text-slate-300">Estado</th>
                                <th class="p-4 text-sm font-semibold text-slate-600 dark:text-slate-300">Repositorio Moodle</th>
                                <th class="p-4 text-sm font-semibold text-slate-600 dark:text-slate-300 text-right">Acción</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            <tr v-if="filteredSubmissions.length === 0" class="text-center">
                                <td colspan="4" class="p-8 text-slate-500">{{ showOnlyFailed && !searchQuery ? 'No hay entregas con errores de clonado. Si aún no has clonado, pulsa "Clonar / Sincronizar" para detectarlas.' : 'No se encontraron estudiantes que coincidan con la búsqueda.' }}</td>
                            </tr>
                            <tr v-for="sub in filteredSubmissions" :key="sub.id" class="hover:bg-slate-50/50 dark:hover:bg-slate-700/20 transition-colors">
                                <td class="p-4">
                                    <div class="font-medium text-slate-800 dark:text-slate-200">{{ sub.fullname }}</div>
                                    <div class="text-xs text-slate-500">ID: {{ sub.userid }}</div>
                                </td>
                                <td class="p-4">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium" :class="parseStatus(sub.status).class">
                                        {{ parseStatus(sub.status).text }}
                                    </span>
                                </td>
                                <td class="p-4">
                                    <div v-if="sub.repoUrl" class="flex flex-col gap-1 items-start">
                                        <div class="flex items-center gap-2 text-sm text-purple-600 dark:text-purple-400 break-all">
                                            <i class="pi pi-link text-xs"></i>
                                            <a :href="sub.repoUrl" @click.prevent="openExternal(sub.repoUrl)" class="hover:underline" title="Abrir en el navegador">{{ sub.repoUrl }}</a>
                                        </div>
                                        <div v-for="alt in alternativeUrls(sub)" :key="alt.url" class="text-xs text-amber-700 dark:text-amber-400 bg-amber-50 dark:bg-amber-900/30 px-2 py-1 rounded-lg break-all" :title="alt.fromLink ? 'El texto que ha escrito el alumno y el destino del enlace no coinciden' : 'El alumno ha escrito más de una URL de repositorio'">
                                            <i class="pi pi-exclamation-triangle text-[10px]"></i>
                                            {{ alt.fromLink ? 'El enlace de la entrega apunta a otra dirección:' : 'La entrega incluye otra dirección:' }}
                                            <a :href="alt.url" @click.prevent="openExternal(alt.url)" class="underline">{{ alt.url }}</a>
                                            <button @click="useAlternativeUrl(sub, alt.url)" :disabled="cloneStatuses[sub.id]?.status === 'cloning'" class="ml-1 font-semibold underline hover:no-underline disabled:opacity-50">Usar esta</button>
                                        </div>
                                        <div v-if="sub.repoToken" class="text-xs text-amber-600 dark:text-amber-500 flex items-center gap-1 bg-amber-50 dark:bg-amber-900/30 px-2 py-0.5 rounded-full mt-1">
                                            <i class="pi pi-key text-[10px]"></i> Token detectado
                                        </div>
                                    </div>
                                    <div v-else-if="sub.status === 'submitted'" class="text-sm text-amber-600 dark:text-amber-500 flex items-center gap-1">
                                        <i class="pi pi-exclamation-triangle text-xs"></i> Entregado, pero sin URL válida
                                    </div>
                                    <div v-else class="text-sm text-slate-400 dark:text-slate-500">
                                        N/A
                                    </div>
                                </td>
                                <td class="p-4 text-right">
                                    <div class="flex flex-col items-end gap-1">
                                        <div class="flex gap-2">
                                            <template v-if="cloneStatuses[sub.id]?.status === 'success' && cloneStatuses[sub.id]?.targetPath">
                                                <button 
                                                    v-if="hasCode"
                                                    @click="handleOpenVSCode(cloneStatuses[sub.id].targetPath!)"
                                                    class="inline-flex items-center justify-center gap-2 px-3 py-1.5 text-sm font-medium rounded-lg transition-all bg-sky-600 hover:bg-sky-700 text-white shadow-sm"
                                                    title="Abrir en VS Code"
                                                >
                                                    <i class="config-icon" style="mask: url('data:image/svg+xml;utf8,<svg xmlns=\'http://www.w3.org/2000/svg\' viewBox=\'0 0 24 24\'><path d=\'M23.15 2.587L18.21.21a1.494 1.494 0 0 0-1.705.29l-9.46 8.63-4.12-3.128a.999.999 0 0 0-1.276.057L.327 7.261A1 1 0 0 0 .326 8.74L3.899 12 .326 15.26a1 1 0 0 0 .001 1.479L1.65 17.94a.999.999 0 0 0 1.276.057l4.12-3.128 9.46 8.63a1.492 1.492 0 0 0 1.704.29l4.942-2.377A1.5 1.5 0 0 0 24 20.06V3.939a1.5 1.5 0 0 0-.85-1.352zm-5.146 14.861L10.826 12l7.178-5.448v10.896z\'/></svg>') no-repeat center / contain; background-color: currentColor; width: 14px; height: 14px;"></i>
                                                </button>
                                                <button 
                                                    @click="emit('analyze', sub.fullname, cloneStatuses[sub.id].targetPath!)"
                                                    class="inline-flex items-center justify-center gap-2 px-3 py-1.5 text-sm font-medium rounded-lg transition-all bg-purple-600 hover:bg-purple-700 text-white shadow-sm"
                                                >
                                                    <i class="pi pi-chart-bar"></i> Analizar
                                                </button>
                                            </template>
                                            
                                            <button 
                                                v-else
                                                @click="handleClone(sub)"
                                                :disabled="!sub.repoUrl || cloneStatuses[sub.id]?.status === 'cloning'"
                                                :class="(!sub.repoUrl || cloneStatuses[sub.id]?.status === 'cloning') ? 'opacity-50 cursor-not-allowed bg-slate-100 text-slate-400 dark:bg-slate-800' : 'bg-white border border-slate-200 dark:border-slate-700 dark:bg-slate-800 hover:bg-purple-50 dark:hover:bg-purple-900/30 text-purple-600 dark:text-purple-400 shadow-sm'"
                                                class="inline-flex items-center justify-center gap-2 px-3 py-1.5 text-sm font-medium rounded-lg transition-all"
                                            >
                                                <i class="pi" :class="cloneStatuses[sub.id]?.status === 'cloning' ? 'pi-spinner pi-spin' : 'pi-download'"></i>
                                                {{ cloneStatuses[sub.id]?.status === 'cloning' ? 'Clonando...' : 'Clonar' }}
                                            </button>
                                        </div>
                                        <span v-if="cloneStatuses[sub.id]?.rewritten" class="inline-flex items-center gap-1 mt-1 px-2 py-0.5 rounded-full text-xs font-semibold bg-red-100 text-red-700 dark:bg-red-900/50 dark:text-red-400" :title="cloneStatuses[sub.id]?.message">
                                            <i class="pi pi-history text-[10px]"></i> Historial reescrito
                                        </span>
                                        <span v-if="cloneStatuses[sub.id]?.graded" class="inline-flex items-center gap-1 mt-1 text-xs text-emerald-600 dark:text-emerald-400 font-medium">
                                            <i class="pi pi-check-circle text-[10px]"></i> Calificado: {{ cloneStatuses[sub.id]?.graded }}
                                        </span>
                                        <div v-if="isCloneFailed(sub)" class="flex flex-col gap-2 mt-2 items-end">
                                            <span class="text-xs text-red-500 font-medium" :title="cloneStatuses[sub.id]?.message">{{ cloneStatuses[sub.id]?.empty ? 'Repositorio vacío (sin commits)' : cloneStatuses[sub.id]?.status === 'error' ? 'Fallo al clonar' : 'Sin URL de repositorio' }}</span>
                                            <span v-if="cloneStatuses[sub.id]?.notified" class="inline-flex items-center gap-1 text-xs text-emerald-600 dark:text-emerald-400 font-medium" :title="cloneStatuses[sub.id]?.message">
                                                <i class="pi pi-check-circle text-[10px]"></i> Notificado
                                            </span>
                                            <button 
                                                @click="openFeedbackDialog(sub)"
                                                :disabled="isSendingFeedback"
                                                class="inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-semibold rounded-lg shadow-sm transition-colors disabled:opacity-50"
                                                :class="cloneStatuses[sub.id]?.notified ? 'text-red-600 dark:text-red-400 bg-white dark:bg-slate-800 border border-red-200 dark:border-red-800 hover:bg-red-50 dark:hover:bg-red-900/30' : 'text-white bg-red-500 hover:bg-red-600'"
                                            >
                                                <i class="pi pi-send text-[10px]"></i> {{ cloneStatuses[sub.id]?.notified ? 'Volver a notificar' : 'Notificar Moodle' }}
                                            </button>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Feedback Modal -->
        <Dialog v-model:visible="showFeedbackDialog" modal :header="feedbackTargets.length > 1 ? `Notificar error a ${feedbackTargets.length} estudiantes` : 'Notificar Error a Estudiante'" :closable="!isSendingFeedback" :style="{ width: '40vw' }" :breakpoints="{ '960px': '75vw', '641px': '100vw' }">
            <div class="p-2 space-y-4">
                <p v-if="feedbackTargets.length === 1" class="text-sm text-slate-600 dark:text-slate-300">
                    Se guardará este mensaje como comentario de retroalimentación de <strong>{{ feedbackTargets[0]?.fullname }}</strong> en Moodle.
                    Puedes editarlo antes de enviarlo.
                </p>
                <template v-else>
                    <p class="text-sm text-slate-600 dark:text-slate-300">
                        Se guardará este mismo mensaje como comentario de retroalimentación en Moodle para las <strong>{{ feedbackTargets.length }}</strong> entregas que no se han podido clonar.
                        Puedes editarlo antes de enviarlo.
                    </p>
                    <div class="flex flex-wrap gap-1.5 max-h-28 overflow-y-auto p-2 bg-slate-50 dark:bg-slate-900/50 rounded-xl border border-slate-200 dark:border-slate-700">
                        <span v-for="t in feedbackTargets" :key="t.id" class="px-2 py-0.5 rounded-full text-xs bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200">{{ t.fullname }}</span>
                    </div>
                </template>
                <textarea
                    v-model="feedbackText"
                    rows="12"
                    class="w-full bg-slate-50 dark:bg-slate-900/50 p-4 rounded-xl border border-slate-200 dark:border-slate-700 text-sm text-slate-700 dark:text-slate-200 font-mono outline-none focus:border-purple-400 focus:ring-2 focus:ring-purple-400/20 transition-all resize-y"
                ></textarea>
                <p v-if="grantExtension" class="text-xs text-slate-500 dark:text-slate-400 italic">
                    Al final del mensaje se añadirá: "{{ extensionNotice }}"
                </p>
                <div v-if="isSendingFeedback && sendProgress.total > 1" class="space-y-1">
                    <p class="text-xs text-slate-500 dark:text-slate-400">Enviando {{ sendProgress.done }} / {{ sendProgress.total }}...</p>
                    <div class="h-1.5 w-full bg-slate-200 dark:bg-slate-700 rounded-full overflow-hidden">
                        <div class="h-full bg-red-500 transition-all" :style="{ width: (sendProgress.done / sendProgress.total * 100) + '%' }"></div>
                    </div>
                </div>

                <!-- Calificación -->
                <div v-if="gradingError" class="mt-4 text-xs text-amber-600 dark:text-amber-500 flex items-center gap-1.5">
                    <i class="pi pi-exclamation-triangle"></i> No se calificará: {{ gradingError }}
                </div>
                <div v-else-if="gradingInfo && gradingInfo.type !== 'none'" class="mt-4 p-3 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-xl space-y-2">
                    <div class="flex items-center gap-3 cursor-pointer" @click="assignGrade = !assignGrade">
                        <input
                            type="checkbox"
                            id="assignGrade"
                            v-model="assignGrade"
                            @click.stop
                            class="w-4 h-4 text-red-600 bg-white border-slate-300 rounded focus:ring-red-500 cursor-pointer"
                        />
                        <label for="assignGrade" class="text-sm font-semibold text-red-800 dark:text-red-300 cursor-pointer select-none">
                            Calificar la entrega
                        </label>
                    </div>
                    <div v-if="assignGrade" class="flex items-center gap-2 pl-7">
                        <template v-if="gradingInfo.type === 'scale'">
                            <select v-model.number="selectedGrade" class="text-sm rounded-lg border border-red-200 dark:border-red-800 bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 px-2 py-1 outline-none focus:ring-2 focus:ring-red-400/30">
                                <option v-for="(item, i) in gradingInfo.scaleItems" :key="i" :value="i + 1">{{ item }}</option>
                            </select>
                            <span class="text-xs text-slate-500 dark:text-slate-400">Escala de la tarea</span>
                        </template>
                        <template v-else>
                            <input v-model.number="selectedGrade" type="number" min="0" :max="gradingInfo.max" step="0.01" class="w-24 text-sm rounded-lg border border-red-200 dark:border-red-800 bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 px-2 py-1 outline-none focus:ring-2 focus:ring-red-400/30" />
                            <span class="text-xs text-slate-500 dark:text-slate-400">/ {{ gradingInfo.max }} puntos</span>
                        </template>
                    </div>
                </div>
                <div v-else-if="!gradingInfo" class="mt-4 text-xs text-slate-400 flex items-center gap-1.5">
                    <i class="pi pi-spinner pi-spin"></i> Consultando el tipo de calificación de la tarea...
                </div>

                <div class="mt-4 flex items-center gap-3 p-3 bg-purple-50 dark:bg-purple-900/20 border border-purple-200 dark:border-purple-800 rounded-xl cursor-pointer" @click="grantExtension = !grantExtension">
                    <input 
                        type="checkbox" 
                        id="grantExtension" 
                        v-model="grantExtension"
                        @click.stop
                        class="w-4 h-4 text-purple-600 bg-white border-slate-300 rounded focus:ring-purple-500 cursor-pointer"
                    />
                    <label for="grantExtension" class="text-sm font-semibold text-purple-800 dark:text-purple-300 cursor-pointer select-none">
                        Otorgar 2 días adicionales de plazo de entrega
                    </label>
                </div>
            </div>
            <template #footer>
                <div class="flex justify-end gap-3 w-full mt-4">
                    <Button label="Cancelar" icon="pi pi-times" text @click="showFeedbackDialog = false" :disabled="isSendingFeedback" class="text-slate-500" />
                    <Button 
                        :label="feedbackTargets.length > 1 ? `Enviar a ${feedbackTargets.length} estudiantes` : 'Enviar Notificación'" 
                        icon="pi pi-check" 
                        @click="sendFeedback" 
                        :loading="isSendingFeedback"
                        :disabled="!feedbackText.trim() || (!gradingInfo && !gradingError)"
                        class="bg-red-500 border-red-500 hover:bg-red-600 hover:border-red-600 text-white font-bold" 
                    />
                </div>
            </template>
        </Dialog>

        <!-- Calificación por lotes Modal -->
        <Dialog v-model:visible="showGradeDialog" modal :header="gradeMode === 'cloned' ? 'Calificar entregas clonadas' : 'Calificar a quienes no han entregado'" :closable="!isBulkGrading" :style="{ width: '40vw' }" :breakpoints="{ '960px': '75vw', '641px': '100vw' }">
            <div class="p-2 space-y-4">
                <div v-if="isLoadingGrade" class="text-sm text-slate-500 flex items-center gap-2">
                    <i class="pi pi-spinner pi-spin"></i> Consultando la escala, los participantes y las calificaciones actuales en Moodle...
                </div>
                <Message v-else-if="bulkGradeError" severity="error" :closable="false">{{ bulkGradeError }}</Message>
                <template v-else-if="gradingInfo">
                    <p class="text-sm text-slate-600 dark:text-slate-300">
                        <template v-if="gradeMode === 'cloned'">Se calificará en Moodle a las entregas cuyo repositorio se ha clonado correctamente.</template>
                        <template v-else>Se calificará en Moodle a los estudiantes que no han entregado la tarea, incluidos los que nunca la han abierto y no aparecen en la tabla.</template>
                    </p>

                    <Message v-if="gradeMode === 'unsubmitted' && deadlinePending" severity="warn" :closable="false">
                        El plazo de entrega sigue abierto hasta el {{ dueDateText }}.
                    </Message>

                    <div class="p-3 rounded-xl flex items-center gap-3 border" :class="gradeMode === 'cloned' ? 'bg-emerald-50 dark:bg-emerald-900/20 border-emerald-200 dark:border-emerald-800' : 'bg-amber-50 dark:bg-amber-900/20 border-amber-200 dark:border-amber-800'">
                        <span class="text-sm font-semibold" :class="gradeMode === 'cloned' ? 'text-emerald-800 dark:text-emerald-300' : 'text-amber-800 dark:text-amber-300'">Calificación</span>
                        <template v-if="gradingInfo.type === 'scale'">
                            <select v-model.number="bulkGrade" :disabled="isBulkGrading" class="text-sm rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 px-2 py-1 outline-none focus:ring-2 focus:ring-purple-400/30">
                                <option v-for="(item, i) in gradingInfo.scaleItems" :key="i" :value="i + 1">{{ item }}</option>
                            </select>
                        </template>
                        <template v-else>
                            <input v-model.number="bulkGrade" :disabled="isBulkGrading" type="number" min="0" :max="gradingInfo.max" step="0.01" class="w-24 text-sm rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 px-2 py-1 outline-none focus:ring-2 focus:ring-purple-400/30" />
                            <span class="text-xs text-slate-500 dark:text-slate-400">/ {{ gradingInfo.max }} puntos</span>
                        </template>
                    </div>

                    <div v-if="gradeMode === 'cloned'" class="flex items-start gap-3 p-3 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-xl" :class="isBulkGrading ? 'opacity-60' : 'cursor-pointer'" @click="!isBulkGrading && (onlyRegrade = !onlyRegrade)">
                        <input
                            type="checkbox"
                            id="onlyRegrade"
                            v-model="onlyRegrade"
                            :disabled="isBulkGrading"
                            @click.stop
                            class="mt-0.5 w-4 h-4 text-emerald-600 bg-white border-slate-300 rounded focus:ring-emerald-500 cursor-pointer"
                        />
                        <label for="onlyRegrade" class="text-sm text-slate-700 dark:text-slate-200 cursor-pointer select-none" @click.stop>
                            <span class="font-semibold">Solo recalificar a quienes ya tenían una nota inferior</span>
                            <span class="block text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                                <template v-if="gradingInfo.type === 'scale'">Por ejemplo, los que estaban como "{{ gradingInfo.scaleItems[0] }}" y ahora sí se han podido clonar.</template>
                                Ahora mismo son {{ regradeCount }}. No se califica a quien todavía no tiene nota.
                            </span>
                        </label>
                    </div>

                    <div>
                        <p class="text-sm font-semibold text-slate-700 dark:text-slate-200 mb-1.5">Se calificará a {{ gradeTargets.length }} {{ gradeTargets.length === 1 ? 'estudiante' : 'estudiantes' }}</p>
                        <div v-if="gradeTargets.length" class="flex flex-wrap gap-1.5 max-h-32 overflow-y-auto p-2 bg-slate-50 dark:bg-slate-900/50 rounded-xl border border-slate-200 dark:border-slate-700">
                            <span v-for="t in gradeTargets" :key="t.userid" class="px-2 py-0.5 rounded-full text-xs bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200" :title="'Nota actual: ' + gradeText(currentGrades[t.userid] ?? -1)">
                                {{ t.fullname }}
                                <span v-if="(currentGrades[t.userid] ?? -1) >= 0" class="text-amber-600 dark:text-amber-500">· ahora {{ gradeText(currentGrades[t.userid]) }}</span>
                                <span v-if="t.extension" class="text-purple-600 dark:text-purple-400">· con prórroga</span>
                            </span>
                        </div>
                        <p v-if="gradeSkipped.length" class="text-xs text-slate-500 dark:text-slate-400 mt-2">
                            Se omiten {{ gradeSkipped.length }} que ya tienen "{{ gradeText(bulkGrade) }}" o una calificación superior. No reciben ninguna notificación.
                        </p>
                        <p v-if="gradeUngradedLeftOut.length" class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                            Quedan fuera {{ gradeUngradedLeftOut.length }} que todavía no tienen nota.
                        </p>
                    </div>

                    <div>
                        <label for="bulkComment" class="text-sm font-semibold text-slate-700 dark:text-slate-200">Comentario (opcional)</label>
                        <textarea
                            id="bulkComment"
                            v-model="bulkComment"
                            :disabled="isBulkGrading"
                            rows="3"
                            placeholder="Si lo dejas vacío solo se guarda la calificación y no se toca el comentario que ya tenga."
                            class="mt-1.5 w-full bg-slate-50 dark:bg-slate-900/50 p-3 rounded-xl border border-slate-200 dark:border-slate-700 text-sm text-slate-700 dark:text-slate-200 outline-none focus:border-purple-400 focus:ring-2 focus:ring-purple-400/20 transition-all resize-y"
                        ></textarea>
                    </div>

                    <div v-if="isBulkGrading" class="space-y-1">
                        <p class="text-xs text-slate-500 dark:text-slate-400">Calificando {{ bulkProgress.done }} / {{ bulkProgress.total }}...</p>
                        <div class="h-1.5 w-full bg-slate-200 dark:bg-slate-700 rounded-full overflow-hidden">
                            <div class="h-full transition-all" :class="gradeMode === 'cloned' ? 'bg-emerald-500' : 'bg-amber-500'" :style="{ width: (bulkProgress.done / bulkProgress.total * 100) + '%' }"></div>
                        </div>
                    </div>
                </template>
            </div>
            <template #footer>
                <div class="flex justify-end gap-3 w-full mt-4">
                    <Button label="Cancelar" icon="pi pi-times" text @click="showGradeDialog = false" :disabled="isBulkGrading" class="text-slate-500" />
                    <Button
                        :label="`Calificar a ${gradeTargets.length} como &quot;${gradeText(bulkGrade)}&quot;`"
                        icon="pi pi-check"
                        @click="sendBulkGrades"
                        :loading="isBulkGrading"
                        :disabled="isLoadingGrade || !!bulkGradeError || gradeTargets.length === 0"
                        class="text-white font-bold"
                        :class="gradeMode === 'cloned' ? 'bg-emerald-600 border-emerald-600 hover:bg-emerald-700 hover:border-emerald-700' : 'bg-amber-600 border-amber-600 hover:bg-amber-700 hover:border-amber-700'"
                    />
                </div>
            </template>
        </Dialog>
    </div>
</template>

<style scoped>
.fade-in {
  animation: fadeIn 0.4s ease-in-out;
}
@keyframes fadeIn {
  from { opacity: 0; transform: translateY(10px); }
  to { opacity: 1; transform: translateY(0); }
}
</style>
