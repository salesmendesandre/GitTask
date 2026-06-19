<script setup lang="ts">
import { ref, onMounted, provide } from 'vue'
import Button from 'primevue/button'
import MoodleLogin from './components/MoodleLogin.vue'
import CourseList from './components/CourseList.vue'
import AssignmentList from './components/AssignmentList.vue'
import SubmissionList from './components/SubmissionList.vue'
import GitAnalysisDashboard from './components/GitAnalysisDashboard.vue'
import LocalWorkspaceDashboard from './components/LocalWorkspaceDashboard.vue'


const isAuthenticated = ref(false)
const isLoggingIn = ref(false)
const loginErrorMsg = ref('')

// Dependency checks
const isCheckingDependencies = ref(true)
const gitMissing = ref(false)
const hasCode = ref(false)

onMounted(async () => {
  try {
    const deps = await window.ipcRenderer.invoke('check-dependencies')
    hasCode.value = deps.hasCode
    gitMissing.value = !deps.hasGit
    provide('hasCode', hasCode)
  } catch (error) {
    console.error('Error checking dependencies:', error)
  } finally {
    isCheckingDependencies.value = false
  }
})

const credentials = ref({ domain: '', token: '' })
const selectedCourse = ref<{ id: number; name: string; image?: string } | null>(null)
const selectedAssignment = ref<{ id: number; name: string } | null>(null)
const selectedAnalysis = ref<{ studentName: string; repoPath: string } | null>(null)

const isOfflineMode = ref(false)
const localWorkspaceData = ref<{basePath: string, repos: any[]} | null>(null)


const handleLogin = async (url: string) => {
  isLoggingIn.value = true
  loginErrorMsg.value = ''
  
  try {
    const response = await window.ipcRenderer.invoke('moodle-login', url)
    
    if (response.success) {
      console.log('Token obtenido:', response.token)
      credentials.value.domain = url
      credentials.value.token = response.token
      isAuthenticated.value = true
    } else {
      loginErrorMsg.value = response.error || 'Error desconocido al conectar con Moodle.'
    }
  } catch (error: any) {
    loginErrorMsg.value = error.message || 'Error inesperado.'
  } finally {
    isLoggingIn.value = false
  }
}

const handleLoadLocal = async () => {
  isLoggingIn.value = true
  loginErrorMsg.value = ''
  try {
    const response = await window.ipcRenderer.invoke('scan-local-workspace')
    if (response.success) {
      localWorkspaceData.value = { basePath: response.basePath, repos: response.repos || [] }
      isOfflineMode.value = true
      isAuthenticated.value = true // Avanzamos a la siguiente capa
    } else if (!response.cancel) {
      loginErrorMsg.value = response.message || 'Error abriendo carpeta local'
    }
  } catch(e: any) {
    loginErrorMsg.value = e.message || 'Error inesperado.'
  } finally {
    isLoggingIn.value = false
  }
}

const handleExitOfflineMode = () => {
    isOfflineMode.value = false
    isAuthenticated.value = false
    localWorkspaceData.value = null
    selectedAnalysis.value = null
}

const handleLogout = () => {
  isAuthenticated.value = false
  credentials.value = { domain: '', token: '' }
  selectedCourse.value = null
  selectedAssignment.value = null
  selectedAnalysis.value = null
}

const handleCourseSelection = (courseId: number, courseName: string, courseImage?: string) => {
  console.log('Curso seleccionado --->', courseId, courseName)
  selectedCourse.value = { id: courseId, name: courseName, image: courseImage }
}

const handleAssignmentSelection = (assignmentId: number, assignmentName: string) => {
  console.log('Tarea seleccionada --->', assignmentId, assignmentName)
  selectedAssignment.value = { id: assignmentId, name: assignmentName }
}

const handleAnalyzeRepo = (studentName: string, repoPath: string) => {
  selectedAnalysis.value = { studentName, repoPath }
}
</script>

<template>
  <div class="flex flex-col h-screen bg-slate-50 dark:bg-slate-900 overflow-hidden w-full">
    <!-- Header tipo barra de escritorio -->
    <header style="-webkit-app-region: drag;" class="w-full shrink-0 py-4 pr-4 pl-20 flex justify-between items-center bg-white/80 dark:bg-slate-900/80 backdrop-blur-md border-b border-slate-200 dark:border-slate-800 z-20">
      <div class="flex items-center gap-2 text-purple-600 dark:text-purple-400 font-bold text-lg">
        <img src="/gittask-logo-transparent.png" alt="GitTask Logo" class="h-6 w-auto object-contain" /> GitTask
      </div>
    </header>

    <!-- Contenido Principal -->
    <main v-if="!isCheckingDependencies && !gitMissing" class="flex-grow flex flex-col overflow-y-auto relative" :class="isAuthenticated ? 'p-4' : ''">
      <MoodleLogin 
        v-if="!isAuthenticated" 
        :isLoading="isLoggingIn"
        @login="handleLogin" 
        @load-local="handleLoadLocal"
        ref="loginComponent"
      />
      
      <div v-if="!isAuthenticated && loginErrorMsg" class="mt-4 p-4 max-w-md w-full text-center text-red-500 bg-red-100 dark:bg-red-900/30 dark:text-red-400 rounded-lg">
        {{ loginErrorMsg }}
      </div>

      <!-- Vistas Principales tras Loguearse u Offline Mode -->
      <template v-if="isAuthenticated">
        
        <!-- ======================= -->
        <!-- MODO OFFLINE (CARPETA)  -->
        <!-- ======================= -->
        <template v-if="isOfflineMode">
          <GitAnalysisDashboard
            v-if="selectedAnalysis"
            :studentName="selectedAnalysis.studentName"
            :repoPath="selectedAnalysis.repoPath"
            @back="selectedAnalysis = null"
          />
          <LocalWorkspaceDashboard
            v-else
            :basePath="localWorkspaceData!.basePath"
            :repos="localWorkspaceData!.repos"
            @back="handleExitOfflineMode"
            @analyze="handleAnalyzeRepo"
          />
        </template>

        <!-- ======================= -->
        <!-- MODO Moodle ONLINE      -->
        <!-- ======================= -->
        <template v-else>
          <!-- Listado Cursos -->
          <CourseList 
            v-if="!selectedCourse" 
            :domain="credentials.domain" 
            :token="credentials.token"
            @select-course="handleCourseSelection"
            @logout="handleLogout"
          />

          <!-- Listado Tareas del Curso -->
          <AssignmentList
            v-else-if="!selectedAssignment"
            :domain="credentials.domain"
            :token="credentials.token"
            :courseId="selectedCourse.id"
            :courseName="selectedCourse.name"
            :courseImage="selectedCourse.image"
            @back="selectedCourse = null"
            @select-assignment="handleAssignmentSelection"
          />

          <!-- Listado Entregas -->
          <SubmissionList
            v-else-if="!selectedAnalysis"
            :domain="credentials.domain"
            :token="credentials.token"
            :courseId="selectedCourse.id"
            :courseName="selectedCourse.name"
            :courseImage="selectedCourse.image"
            :assignmentId="selectedAssignment.id"
            :assignmentName="selectedAssignment.name"
            @back="selectedAssignment = null"
            @analyze="handleAnalyzeRepo"
          />

          <!-- Dashboard de Análisis -->
          <GitAnalysisDashboard
            v-else
            :studentName="selectedAnalysis.studentName"
            :repoPath="selectedAnalysis.repoPath"
            @back="selectedAnalysis = null"
          />
        </template>
        
      </template>
    </main>

    <!-- Pantallas de Carga o Error Crítico -->
    <div v-else-if="isCheckingDependencies" class="flex-grow flex items-center justify-center">
      <div class="text-slate-500 text-lg flex items-center gap-2">
        <i class="pi pi-spin pi-spinner"></i> Comprobando requisitos del sistema...
      </div>
    </div>

    <div v-else-if="gitMissing" class="flex-grow flex items-center justify-center bg-red-50 dark:bg-red-900/10 p-6">
      <div class="max-w-lg text-center bg-white dark:bg-slate-800 p-8 rounded-2xl shadow-xl border border-red-100 dark:border-red-900/30">
        <div class="text-red-500 mb-4">
          <i class="pi pi-exclamation-triangle" style="font-size: 3rem;"></i>
        </div>
        <h2 class="text-2xl font-bold text-slate-800 dark:text-slate-100 mb-4">Git No Detectado</h2>
        <p class="text-slate-600 dark:text-slate-300 mb-6 leading-relaxed">
          GitTask necesita que <strong>Git</strong> esté instalado en tu sistema para poder realizar operaciones sobre los repositorios. 
          Por favor, instala Git y asegúrate de agregarlo a la variable de entorno PATH, luego reinicia esta aplicación.
        </p>
        <Button label="Descargar Git" icon="pi pi-download" class="p-button-danger" @click="() => {} /* maybe open external link later */" />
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
