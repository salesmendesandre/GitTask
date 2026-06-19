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

const hasCode = inject('hasCode', ref(false))

// Estado de clonado persistente
const { isCloningAll, cloneStatuses } = useCloneState()

// Computed properties for filtering
const submittedSubmissions = computed(() => {
    return submissions.value.filter(s => s.status === 'submitted')
})

const filteredSubmissions = computed(() => {
    let result = submissions.value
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
        hasToken: !!sub.repoToken
    }
    
    const result = await window.ipcRenderer.invoke('git-clone', sub.repoUrl, sub.repoToken, basePath, metadata)
    cloneStatuses.value[sub.id] = { 
        status: result.success ? 'success' : 'error',
        message: result.message,
        targetPath: result.path
    }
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
}

const handleClone = async (sub: any) => {
    if (!sub.repoUrl) return
    const dirResult = await window.ipcRenderer.invoke('select-directory')
    if (!dirResult.success) return
    await cloneOne(sub, dirResult.path)
}

const handleOpenVSCode = async (targetPath: string) => {
    const result = await window.ipcRenderer.invoke('open-vscode', targetPath)
    if (!result.success) {
        alert(result.message || 'Error abriendo VS Code')
    }
}

// Lógica de Feedback Moodle
const showFeedbackDialog = ref(false)
const currentFeedbackSub = ref<any>(null)
const isSendingFeedback = ref(false)

const feedbackTemplate = `Error: No se ha podido clonar tu repositorio.

Por favor, comprueba que la URL que has proporcionado es correcta y accesible, y que el TOKEN no haya expirado y tenga los permisos necesarios.`

const grantExtension = ref(true)

const openFeedbackDialog = (sub: any) => {
    currentFeedbackSub.value = sub
    showFeedbackDialog.value = true
}

const sendFeedback = async () => {
    if (!currentFeedbackSub.value) return
    isSendingFeedback.value = true
    try {
        const res = await window.ipcRenderer.invoke(
            'moodle-save-feedback', 
            props.domain, 
            props.token, 
            props.assignmentId, 
            currentFeedbackSub.value.userid, 
            feedbackTemplate
        )
        if (!res.success) {
            alert('Error al enviar feedback: ' + res.message)
            return
        }

        if (grantExtension.value) {
            const extRes = await window.ipcRenderer.invoke(
                'moodle-save-extension',
                props.domain,
                props.token,
                props.assignmentId,
                currentFeedbackSub.value.userid,
                2
            )
            if (!extRes.success) {
                alert('Feedback enviado, pero falló la extensión: ' + extRes.message)
                return
            }
        }

        cloneStatuses.value[currentFeedbackSub.value.id].message = grantExtension.value ? "Feedback y +2 días enviados" : "Feedback enviado a Moodle"
        showFeedbackDialog.value = false
    } catch (e: any) {
        alert('Error inesperado: ' + e.message)
    } finally {
        isSendingFeedback.value = false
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
                    <button 
                        @click="handleCloneAll"
                        :disabled="isCloningAll || submittedSubmissions.filter(s => s.repoUrl).length === 0"
                        class="px-4 py-2 bg-purple-600 hover:bg-purple-700 text-white shadow-sm rounded-lg font-medium text-sm transition-colors disabled:opacity-50 disabled:cursor-not-allowed flex items-center gap-2"
                    >
                        <i class="pi pi-cloud-download" :class="{ 'pi-spin pi-spinner': isCloningAll }"></i> 
                        {{ isCloningAll ? 'Procesando...' : 'Clonar / Sincronizar' }}
                    </button>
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
                                <td colspan="4" class="p-8 text-slate-500">No se encontraron estudiantes que coincidan con la búsqueda.</td>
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
                                            <a :href="sub.repoUrl" target="_blank" class="hover:underline" title="Abrir en el navegador">{{ sub.repoUrl }}</a>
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
                                        <div v-if="cloneStatuses[sub.id]?.status === 'error'" class="flex flex-col gap-2 mt-2 items-end">
                                            <span class="text-xs text-red-500 font-medium">Fallo al clonar</span>
                                            <button 
                                                @click="openFeedbackDialog(sub)"
                                                class="inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-semibold text-white bg-red-500 hover:bg-red-600 rounded-lg shadow-sm transition-colors"
                                            >
                                                <i class="pi pi-send text-[10px]"></i> Notificar Moodle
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
        <Dialog v-model:visible="showFeedbackDialog" modal header="Notificar Error a Estudiante" :style="{ width: '40vw' }" :breakpoints="{ '960px': '75vw', '641px': '100vw' }">
            <div class="p-2 space-y-4">
                <p class="text-sm text-slate-600 dark:text-slate-300">
                    Se enviará el siguiente mensaje oficial a <strong>{{ currentFeedbackSub?.fullname }}</strong> a través de Moodle informándole del error de clonado. 
                    No se le asignará una nota numérica, pero el sistema le marcará la tarea con este comentario de retroalimentación.
                </p>
                <div class="bg-slate-50 dark:bg-slate-900/50 p-4 rounded-xl border border-slate-200 dark:border-slate-700">
                    <pre class="text-sm text-slate-700 dark:text-slate-200 whitespace-pre-wrap font-mono">{{ feedbackTemplate }}</pre>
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
                    <Button label="Cancelar" icon="pi pi-times" text @click="showFeedbackDialog = false" class="text-slate-500" />
                    <Button 
                        label="Enviar Notificación" 
                        icon="pi pi-check" 
                        @click="sendFeedback" 
                        :loading="isSendingFeedback"
                        class="bg-red-500 border-red-500 hover:bg-red-600 hover:border-red-600 text-white font-bold" 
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
