<script setup lang="ts">
import { ref, onMounted } from 'vue'
import ProgressSpinner from 'primevue/progressspinner'
import Message from 'primevue/message'

const props = defineProps<{
    domain: string;
    token: string;
}>()

const emit = defineEmits<{
    (e: 'select-course', courseId: number, courseName: string, courseImage?: string): void;
    (e: 'logout'): void;
}>()

const courses = ref<any[]>([])
const isLoading = ref(true)
const errorMsg = ref('')

onMounted(async () => {
    await fetchCourses()
})

const fetchCourses = async () => {
    isLoading.value = true
    errorMsg.value = ''
    try {
        const response = await window.ipcRenderer.invoke('moodle-get-courses', props.domain, props.token)
        if (response.success) {
            courses.value = response.courses || []
        } else {
            errorMsg.value = response.error || 'Error desconocido al obtener los cursos.'
        }
    } catch (error: any) {
        errorMsg.value = error.message || 'Error inesperado al conectar con el backend.'
    } finally {
        isLoading.value = false
    }
}

const selectCourse = (course: any) => {
    emit('select-course', course.id, course.fullname, course.courseimage)
}

const handleImageError = (e: Event) => {
    const target = e.target as HTMLImageElement;
    if (target) {
        target.style.display = 'none';
    }
}
</script>

<template>
    <div class="w-full max-w-6xl mx-auto p-4 fade-in">
        <div class="flex items-center justify-between mb-8">
            <div>
                <h2 class="text-3xl font-bold text-slate-900 dark:text-white mb-2">Tus Cursos</h2>
                <p class="text-slate-600 dark:text-slate-400">
                    Selecciona el curso para evaluar la trazabilidad Git de sus entregas.
                </p>
            </div>
            
            <div class="flex items-center gap-3">
                <button @click="emit('logout')" class="flex items-center gap-2 px-3 py-1.5 text-sm font-semibold text-slate-600 dark:text-slate-300 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg hover:bg-slate-50 dark:hover:bg-slate-700/50 hover:text-red-500 dark:hover:text-red-400 transition-colors shadow-sm">
                    <i class="pi pi-sign-out"></i>
                    Desconectar
                </button>
                <button @click="fetchCourses" class="p-2 text-slate-400 hover:text-purple-600 dark:hover:text-purple-400 transition-colors bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl shadow-sm hover:bg-purple-50 dark:hover:bg-purple-900/30" title="Recargar Cursos">
                    <i class="pi pi-refresh" :class="{ 'pi-spin': isLoading }"></i>
                </button>
            </div>
        </div>

        <div v-if="isLoading" class="flex flex-col items-center justify-center p-12">
            <ProgressSpinner style="width: 50px; height: 50px" strokeWidth="4" animationDuration=".5s" />
            <p class="mt-4 text-slate-500">Cargando cursos desde Moodle...</p>
        </div>

        <Message v-else-if="errorMsg" severity="error" :closable="false">{{ errorMsg }}</Message>

        <div v-else-if="courses.length === 0" class="text-center p-12 bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700">
            <i class="pi pi-folder-open text-5xl text-slate-300 dark:text-slate-600 mb-4 block"></i>
            <h3 class="text-lg font-medium text-slate-700 dark:text-slate-300">No hay cursos disponibles</h3>
            <p class="text-slate-500 mt-2">No tienes cursos o el campus no ha retornado información.</p>
        </div>

        <div v-else class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6">
            <div 
                v-for="course in courses" 
                :key="course.id"
                @click="selectCourse(course)"
                class="bg-white dark:bg-slate-800 rounded-2xl overflow-hidden border border-slate-200 dark:border-slate-700 shadow-sm hover:shadow-xl hover:border-purple-400 dark:hover:border-purple-500 cursor-pointer transition-all duration-300 flex flex-col h-full group hover:-translate-y-1"
            >
                <!-- Hero Image del Curso -->
                <div class="h-36 w-full relative bg-slate-200 dark:bg-slate-700 overflow-hidden">
                    <!-- Try courseimage. If fails, gradient fallback takes over via CSS or v-else logic if no URL -->
                    <img v-if="course.courseimage" :src="course.courseimage.includes('?') ? course.courseimage + '&token=' + props.token : course.courseimage + '?token=' + props.token" class="absolute inset-0 w-full h-full object-cover group-hover:scale-105 transition-transform duration-700" @error="handleImageError" />
                    <div class="absolute inset-0 w-full h-full bg-gradient-to-br from-purple-500 to-indigo-600 group-hover:scale-105 transition-transform duration-700 -z-10"></div>
                </div>

                <!-- Info del Curso -->
                <div class="p-5 flex-grow flex flex-col justify-between relative">
                    <div>
                        <span class="inline-block px-2.5 py-1 bg-purple-50 dark:bg-purple-900/30 text-purple-700 dark:text-purple-300 text-[10px] font-extrabold uppercase tracking-wider rounded mb-3">
                            {{ course.shortname || `ID: ${course.id}` }}
                        </span>
                        <h3 class="text-lg font-bold text-slate-800 dark:text-slate-100 mb-1 leading-snug group-hover:text-purple-600 dark:group-hover:text-purple-400 transition-colors line-clamp-2">
                            {{ course.fullname }}
                        </h3>
                    </div>
                    
                    <div class="mt-5 flex items-center gap-2 text-sm font-bold text-purple-600 dark:text-purple-400 group-hover:text-purple-700 dark:group-hover:text-purple-300 transition-colors">
                        <span>Ver repositorios</span>
                        <i class="pi pi-arrow-right text-xs transform group-hover:translate-x-1.5 transition-transform duration-300"></i>
                    </div>
                </div>
            </div>
        </div>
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
