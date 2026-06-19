<script setup lang="ts">
import { ref, onMounted } from 'vue'
import ProgressSpinner from 'primevue/progressspinner'
import Message from 'primevue/message'
import Dialog from 'primevue/dialog'
import Button from 'primevue/button'

const props = defineProps<{
    domain: string;
    token: string;
    courseId: number;
    courseName: string;
    courseImage?: string;
}>()

const emit = defineEmits<{
    (e: 'back'): void;
    (e: 'select-assignment', assignmentId: number, assignmentName: string): void;
}>()

const assignments = ref<any[]>([])
const isLoading = ref(true)
const errorMsg = ref('')

const imageError = ref(false)

onMounted(async () => {
    await fetchAssignments()
})

const fetchAssignments = async () => {
    isLoading.value = true
    errorMsg.value = ''
    try {
        const response = await window.ipcRenderer.invoke('moodle-get-assignments', props.domain, props.token, props.courseId)
        if (response.success) {
            assignments.value = response.assignments || []
        } else {
            errorMsg.value = response.error || 'Error desconocido al obtener las tareas.'
        }
    } catch (error: any) {
        errorMsg.value = error.message || 'Error inesperado al conectar con el backend.'
    } finally {
        isLoading.value = false
    }
}

const selectAssignment = (assignment: any) => {
    emit('select-assignment', assignment.id, assignment.name)
}

// Wizard Logic
const showWizard = ref(false)
const isCopied = ref(false)

const instructionTemplate = ref(`La información que debéis proporcionar debe ir en este campo de texto con el siguiente formato:

URL: https://github.com/usuario/EjerciciodeEjemplo.git

TOKEN: github_pat_...

La entrega se calificará como apta o no apta según si la información proporcionada es correcta y permite clonar el repositorio de forma adecuada.`)

const copyToClipboard = async () => {
    try {
        await navigator.clipboard.writeText(instructionTemplate.value)
        isCopied.value = true
        setTimeout(() => { isCopied.value = false }, 2000)
    } catch (err) {
        console.error('Failed to copy text: ', err)
    }
}

const openMoodleCreation = async () => {
    // Redirige al formulario de creación de una actividad de tipo "assign"
    const url = `${props.domain}/course/modedit.php?add=assign&course=${props.courseId}`
    await window.ipcRenderer.invoke('open-external', url)
    showWizard.value = false
}
</script>

<template>
    <div class="w-full max-w-6xl mx-auto p-4 fade-in">
        <div class="mb-6 flex items-center justify-between">
            <button @click="emit('back')" class="flex items-center gap-2 px-3 py-1.5 text-sm font-semibold text-slate-600 dark:text-slate-300 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg hover:bg-slate-50 dark:hover:bg-slate-700/50 hover:text-purple-600 dark:hover:text-purple-400 transition-colors shadow-sm">
                <i class="pi pi-arrow-left text-xs"></i> Volver a Cursos
            </button>
            <div class="flex items-center gap-2">
                <button @click="showWizard = true" class="flex items-center gap-2 px-4 py-2 text-sm font-bold text-white bg-purple-600 hover:bg-purple-700 rounded-lg transition-colors shadow-sm hover:shadow-md active:scale-95">
                    <i class="pi pi-plus text-xs"></i> Nueva Tarea GitTask
                </button>
                <button @click="fetchAssignments" class="p-2 text-slate-400 hover:text-purple-600 dark:hover:text-purple-400 transition-colors bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg shadow-sm hover:bg-purple-50 dark:hover:bg-purple-900/30" title="Recargar Tareas">
                    <i class="pi pi-refresh" :class="{ 'pi-spin': isLoading }"></i>
                </button>
            </div>
        </div>

        <!-- Hero del Curso -->
        <div class="mb-8 relative rounded-2xl overflow-hidden bg-slate-200 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 shadow-sm h-48 md:h-56 flex items-end">
            <!-- Imagen o Fallback -->
            <img v-if="courseImage && !imageError" :src="courseImage.includes('?') ? courseImage + '&token=' + props.token : courseImage + '?token=' + props.token" class="absolute inset-0 w-full h-full object-cover" @error="imageError = true" />
            <div v-else class="absolute inset-0 w-full h-full bg-gradient-to-br from-purple-600 to-indigo-800"></div>
            
            <!-- Overlay oscuro para el texto -->
            <div class="absolute inset-0 bg-gradient-to-t from-slate-900/90 via-slate-900/40 to-transparent"></div>
            
            <!-- Contenido del Hero -->
            <div class="relative z-10 p-6 md:p-8 w-full flex flex-col md:flex-row md:items-end justify-between gap-4">
                <div>
                    <span class="inline-block px-3 py-1 bg-purple-500/30 backdrop-blur text-white text-xs font-bold uppercase tracking-wider rounded-lg mb-3 border border-purple-400/30">
                        ID: {{ courseId }}
                    </span>
                    <h2 class="text-2xl md:text-3xl font-extrabold text-white leading-tight drop-shadow-md">
                        {{ courseName }}
                    </h2>
                    <p class="text-slate-300 mt-2 font-medium">
                        Tareas de Entrega
                    </p>
                </div>
            </div>
        </div>

        <div v-if="isLoading" class="flex flex-col items-center justify-center p-12">
            <ProgressSpinner style="width: 50px; height: 50px" strokeWidth="4" animationDuration=".5s" />
            <p class="mt-4 text-slate-500 font-medium">Cargando tareas del curso...</p>
        </div>

        <Message v-else-if="errorMsg" severity="error" :closable="false">{{ errorMsg }}</Message>

        <div v-else-if="assignments.length === 0" class="text-center p-16 bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700 shadow-sm">
            <div class="w-20 h-20 mx-auto bg-slate-50 dark:bg-slate-900/50 rounded-full flex items-center justify-center mb-4 border border-slate-100 dark:border-slate-800">
                <i class="pi pi-clipboard text-4xl text-slate-300 dark:text-slate-600"></i>
            </div>
            <h3 class="text-xl font-bold text-slate-800 dark:text-slate-200 mb-2">Sin tareas configuradas</h3>
            <p class="text-slate-500">No se encontraron actividades de entrega en este curso de Moodle.</p>
        </div>

        <div v-else class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
            <div 
                v-for="assignment in assignments" 
                :key="assignment.id"
                @click="selectAssignment(assignment)"
                class="bg-white dark:bg-slate-800 rounded-2xl p-6 border border-slate-200 dark:border-slate-700 shadow-sm hover:shadow-xl hover:border-purple-400 dark:hover:border-purple-500 cursor-pointer transition-all duration-300 flex flex-col h-full group hover:-translate-y-1 relative overflow-hidden"
            >
                
                <div class="flex-grow">
                    <div class="flex items-center justify-between mb-4">
                        <div class="w-12 h-12 rounded-xl bg-purple-50 dark:bg-purple-900/30 flex items-center justify-center text-purple-600 dark:text-purple-400 border border-purple-100 dark:border-purple-800/50">
                            <i class="pi pi-file-edit text-xl"></i>
                        </div>
                        <span class="inline-block px-2.5 py-1 bg-slate-100 dark:bg-slate-700 text-slate-600 dark:text-slate-300 text-[10px] font-extrabold uppercase tracking-wider rounded">
                            ID: {{ assignment.id }}
                        </span>
                    </div>
                    
                    <h3 class="text-xl font-bold text-slate-800 dark:text-slate-100 mb-3 leading-snug group-hover:text-purple-600 dark:group-hover:text-purple-400 transition-colors line-clamp-2">
                        {{ assignment.name }}
                    </h3>
                    
                    <div class="flex flex-col gap-2 mt-4">
                        <div class="flex items-center gap-2 text-xs font-semibold text-slate-600 dark:text-slate-300 bg-slate-50 dark:bg-slate-900/50 px-3 py-2.5 rounded-lg border border-slate-100 dark:border-slate-800" v-if="assignment.duedate">
                            <i class="pi pi-calendar text-purple-500"></i>
                            <span>Vence: {{ new Date(assignment.duedate * 1000).toLocaleDateString() }}</span>
                        </div>
                        <div class="flex items-center gap-2 text-xs font-semibold text-slate-500 dark:text-slate-400 bg-slate-50 dark:bg-slate-900/50 px-3 py-2.5 rounded-lg border border-slate-100 dark:border-slate-800" v-else>
                            <i class="pi pi-calendar-minus text-slate-400"></i>
                            <span>Sin fecha límite</span>
                        </div>
                    </div>
                </div>
                
                <div class="mt-6 pt-4 border-t border-slate-100 dark:border-slate-700/50 flex justify-between items-center text-sm font-bold text-purple-600 dark:text-purple-400 group-hover:text-purple-700 dark:group-hover:text-purple-300 transition-colors">
                    <span>Ver entregas</span>
                    <i class="pi pi-arrow-right text-xs transform group-hover:translate-x-1.5 transition-transform duration-300"></i>
                </div>
            </div>
        </div>

        <!-- Wizard Modal -->
        <Dialog v-model:visible="showWizard" modal header="Crear Tarea GitTask" :style="{ width: '50vw' }" :breakpoints="{ '960px': '75vw', '641px': '100vw' }">
            <div class="p-2 space-y-6">
                <p class="text-slate-600 dark:text-slate-300">
                    Para crear una tarea compatible con GitTask en tu curso <strong>{{ courseName }}</strong>, necesitas ir a Moodle y configurarla correctamente. Sigue estos dos pasos:
                </p>

                <div class="bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 p-4 rounded-xl">
                    <h4 class="font-bold text-slate-800 dark:text-slate-100 mb-2">1. Configurar Entregas</h4>
                    <p class="text-sm text-slate-500 mb-3">
                        En Moodle, dentro del apartado <strong>Tipos de entrega</strong>, asegúrate de marcar únicamente:
                    </p>
                    <ul class="text-sm font-medium text-slate-700 dark:text-slate-300 space-y-2 ml-2">
                        <li class="flex items-center gap-2"><i class="pi pi-check-square text-green-500"></i>Texto en línea</li>
                        <li class="flex items-center gap-2"><i class="pi pi-stop text-red-500"></i>Archivos enviados <span class="text-slate-400 font-normal">(desmarcado)</span></li>
                    </ul>
                </div>

                <div class="bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 p-4 rounded-xl relative">
                    <h4 class="font-bold text-slate-800 dark:text-slate-100 mb-2">2. Instrucciones para Alumnos</h4>
                    <p class="text-sm text-slate-500 mb-3">
                        Pega este texto en la <strong>Descripción</strong> de tu tarea en Moodle para que los alumnos sepan cómo entregar su código.
                    </p>
                    <div class="relative bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-600 rounded-lg p-4 pt-8">
                        <button @click="copyToClipboard" class="absolute top-2 right-2 px-2 py-1 text-xs bg-slate-100 dark:bg-slate-700 hover:bg-purple-100 dark:hover:bg-purple-900/50 text-slate-600 dark:text-slate-300 hover:text-purple-600 rounded flex items-center gap-1 transition-colors" title="Copiar al portapapeles">
                            <i class="pi" :class="isCopied ? 'pi-check text-green-500' : 'pi-copy'"></i>
                            {{ isCopied ? 'Copiado!' : 'Copiar' }}
                        </button>
                        <pre class="text-xs text-slate-600 dark:text-slate-400 whitespace-pre-wrap font-mono leading-relaxed">{{ instructionTemplate }}</pre>
                    </div>
                </div>
            </div>
            
            <template #footer>
                <div class="flex justify-end gap-3 w-full mt-4">
                    <Button label="Cancelar" icon="pi pi-times" text @click="showWizard = false" class="text-slate-500" />
                    <Button label="Ir a crear en Moodle" icon="pi pi-external-link" @click="openMoodleCreation" class="bg-purple-600 border-purple-600 hover:bg-purple-700 hover:border-purple-700 text-white font-bold" />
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

