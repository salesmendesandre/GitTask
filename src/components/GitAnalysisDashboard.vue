<script setup lang="ts">
import { ref, onMounted, computed, shallowRef } from 'vue'
import { Chart, registerables } from 'chart.js'
import ProgressSpinner from 'primevue/progressspinner'
import ContributionGraph from './ContributionGraph.vue'
import CommitDetailView from './CommitDetailView.vue'

Chart.register(...registerables)

const props = defineProps<{
  studentName: string
  repoPath: string
}>()

const emit = defineEmits<{
  (e: 'back'): void
}>()

const isLoading = ref(true)
const errorMsg = ref('')
const metrics = ref<any>(null)
const feedbackText = ref('')

const manualFeedbackText = ref('')
const isSavingFeedback = ref(false)
const saveFeedbackStatus = ref<'idle' | 'success' | 'error'>('idle')

const chartCanvas = ref<HTMLCanvasElement | null>(null)
const chartInstance = shallowRef<Chart | null>(null)

const hoursCanvas = ref<HTMLCanvasElement | null>(null)
const hoursInstance = shallowRef<Chart | null>(null)

const selectedCommitHash = ref('')

onMounted(async () => {
    await analyzeRepo()
})

const openCommit = (hash: string) => {
    selectedCommitHash.value = hash
}

const analyzeRepo = async () => {
    isLoading.value = true
    errorMsg.value = ''
    try {
        const [response, feedbackResponse] = await Promise.all([
            window.ipcRenderer.invoke('git-analyze', props.repoPath),
            window.ipcRenderer.invoke('read-manual-feedback', props.repoPath)
        ])
        
        if (response.success) {
            metrics.value = response.metrics
            feedbackText.value = response.feedback || ''
            
            if (feedbackResponse.success) {
                manualFeedbackText.value = feedbackResponse.text || ''
            }
            
            setTimeout(renderChart, 100)
        } else {
            errorMsg.value = response.message || 'Error analizando el repositorio.'
        }
    } catch (error: any) {
        errorMsg.value = error.message || 'Error inesperado conectando con el backend.'
    } finally {
        isLoading.value = false
    }
}

const saveManualFeedback = async () => {
    if (!manualFeedbackText.value.trim() && manualFeedbackText.value === '') return
    
    isSavingFeedback.value = true
    saveFeedbackStatus.value = 'idle'
    try {
        const res = await window.ipcRenderer.invoke('save-manual-feedback', props.repoPath, manualFeedbackText.value)
        if (res.success) {
            saveFeedbackStatus.value = 'success'
            setTimeout(() => { saveFeedbackStatus.value = 'idle' }, 3000)
        } else {
            saveFeedbackStatus.value = 'error'
        }
    } catch (e) {
        saveFeedbackStatus.value = 'error'
    } finally {
        isSavingFeedback.value = false
    }
}

const renderChart = () => {
    if (!chartCanvas.value || !metrics.value) return

    if (chartInstance.value) {
        chartInstance.value.destroy()
    }
    if (hoursInstance.value) {
        hoursInstance.value.destroy()
    }

    const commitsPerDay = metrics.value.commitsPerDay
    const labels = Object.keys(commitsPerDay).sort()
    const data = labels.map(label => commitsPerDay[label])

    chartInstance.value = new Chart(chartCanvas.value, {
        type: 'bar',
        data: {
            labels,
            datasets: [{
                label: 'Commits',
                data,
                backgroundColor: 'rgba(99, 102, 241, 0.7)', // Indigo-500
                borderColor: 'rgb(79, 70, 229)', // Indigo-600
                borderWidth: 1,
                borderRadius: 4
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: { precision: 0 }
                }
            },
            plugins: {
                legend: { display: false }
            }
        }
    })

    if (!hoursCanvas.value) return

    const { morning, afternoon, evening, nightOwl } = metrics.value.workHoursProfile
    hoursInstance.value = new Chart(hoursCanvas.value, {
        type: 'doughnut',
        data: {
            labels: ['Mañana (6-12)', 'Tarde (12-18)', 'Noche (18-24)', 'Madrugada (0-6)'],
            datasets: [{
                data: [morning, afternoon, evening, nightOwl],
                backgroundColor: [
                    'rgba(251, 191, 36, 0.8)', // Amber (Mañana)
                    'rgba(249, 115, 22, 0.8)', // Orange (Tarde)
                    'rgba(99, 102, 241, 0.8)', // Indigo (Noche)
                    'rgba(15, 23, 42, 0.8)',   // Slate (Madrugada)
                ],
                borderWidth: 0
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { position: 'right' }
            }
        }
    })
}

// Computeds for rendering badges
const hasRush = computed(() => metrics.value?.rushDetected)

const copyFeedback = async () => {
  if (navigator.clipboard) {
    try {
      await navigator.clipboard.writeText(feedbackText.value)
      // Opcional: mostrar tostada o cambiar texto temporalmente a "Copiado!" (aqui simplificado)
    } catch (err) {
      console.error('Failed to copy text: ', err)
    }
  }
}
</script>

<template>
  <CommitDetailView 
        v-if="selectedCommitHash"
        class="absolute inset-0 z-50"
        :repoPath="repoPath"
        :hash="selectedCommitHash"
        :studentName="studentName"
        @back="selectedCommitHash = ''"
  />
  
  <div v-show="!selectedCommitHash" class="w-full max-w-5xl mx-auto p-4 fade-in">
    <div class="mb-6">
      <button @click="emit('back')" class="flex items-center gap-2 px-3 py-1.5 text-sm font-semibold text-slate-600 dark:text-slate-300 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg hover:bg-slate-50 dark:hover:bg-slate-700/50 hover:text-purple-600 dark:hover:text-purple-400 transition-colors shadow-sm">
        <i class="pi pi-arrow-left text-xs"></i> Volver a Entregas
      </button>
    </div>

    <!-- Hero del Análisis -->
    <div class="mb-8 relative rounded-2xl overflow-hidden bg-slate-200 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 shadow-sm flex items-end">
        <div class="absolute inset-0 w-full h-full bg-gradient-to-br from-indigo-700 to-purple-800"></div>
        <div class="absolute inset-0 bg-[url('https://www.transparenttextures.com/patterns/carbon-fibre.png')] opacity-10"></div>
        <div class="absolute inset-0 bg-gradient-to-t from-slate-900/90 via-slate-900/40 to-transparent"></div>
        
        <div class="relative z-10 p-6 md:p-8 w-full flex flex-col md:flex-row md:items-end justify-between gap-4">
            <div>
                <div class="flex items-center gap-2 mb-3">
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 bg-indigo-500/30 backdrop-blur text-white text-xs font-bold uppercase tracking-wider rounded-lg border border-indigo-400/30">
                        <i class="pi pi-chart-bar text-[10px]"></i> Panel Analítico
                    </span>
                    <span class="inline-flex items-center gap-1 px-3 py-1 bg-slate-500/30 backdrop-blur text-slate-200 text-xs font-bold uppercase tracking-wider rounded-lg border border-slate-400/30">
                        <i class="pi pi-user text-[10px]"></i> {{ studentName }}
                    </span>
                </div>
                <h2 class="text-2xl md:text-4xl font-extrabold text-white leading-tight drop-shadow-md">
                    Auditoría de Repositorio
                </h2>
                <p class="text-slate-300 mt-2 font-medium flex items-center gap-2 font-mono text-sm opacity-80">
                    <i class="pi pi-folder"></i> {{ repoPath.split('/').pop() }}
                </p>
            </div>
        </div>
    </div>

    <div v-if="isLoading" class="flex flex-col items-center justify-center p-12">
      <ProgressSpinner style="width: 50px; height: 50px" strokeWidth="4" animationDuration=".5s" />
      <p class="mt-4 text-slate-500">Analizando el historial de Git...</p>
    </div>

    <div v-else-if="errorMsg" class="p-6 bg-red-50 dark:bg-red-900/20 text-red-600 dark:text-red-400 rounded-xl border border-red-200 dark:border-red-800 shadow-sm text-center">
      <i class="pi pi-exclamation-triangle text-3xl mb-3"></i>
      <p class="font-medium">No se pudo analizar este repositorio</p>
      <p class="text-sm mt-1 opacity-80">{{ errorMsg }}</p>
      <p class="text-xs mt-4 opacity-70">Asegúrate de que la ruta sea correcta y el repositorio se ha clonado satisfactoriamente.</p>
    </div>

    <div v-else-if="metrics" class="space-y-6">
      
      <!-- Alertas Rápidas (Rush Detection) -->
      <div v-if="hasRush" class="p-4 bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700/50 rounded-xl flex items-start gap-4 shadow-sm">
        <div class="mt-0.5"><i class="pi pi-bolt text-amber-500 text-xl"></i></div>
        <div>
          <h4 class="font-bold text-amber-800 dark:text-amber-500">¡Alerta de desarrollo in extremis! (RushDetected)</h4>
          <p class="text-sm text-amber-700 dark:text-amber-600 mt-1">
            El <strong>{{ metrics.rushPercentage }}%</strong> de los commits se realizaron en las últimas 48 horas antes de la entrega final. 
            Esto puede indicar una falta de constancia prolongada en la tarea.
          </p>
        </div>
      </div>
      <div v-else-if="metrics.totalCommits > 0" class="p-4 bg-emerald-50 dark:bg-emerald-900/20 border border-emerald-200 dark:border-emerald-700/50 rounded-xl flex items-start gap-4 shadow-sm">
        <div class="mt-0.5"><i class="pi pi-check-circle text-emerald-500 text-xl"></i></div>
        <div>
          <h4 class="font-bold text-emerald-800 dark:text-emerald-500">Desarrollo Constante</h4>
          <p class="text-sm text-emerald-700 dark:text-emerald-600 mt-1">
            El estudiante ha mantenido un ritmo de envíos estable, sin concentrar todo el esfuerzo a última hora.
          </p>
        </div>
      </div>

      <!-- KPI Cards -->
      <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white dark:bg-slate-800 p-5 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm flex flex-col justify-center items-center">
          <p class="text-xs text-slate-500 dark:text-slate-400 font-bold mb-1 uppercase tracking-wider text-center">Total Commits</p>
          <p class="text-3xl font-bold text-slate-800 dark:text-slate-100">{{ metrics.totalCommits }}</p>
        </div>
        
        <div class="bg-white dark:bg-slate-800 p-5 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm flex flex-col justify-center items-center">
          <p class="text-xs text-slate-500 dark:text-slate-400 font-bold mb-1 uppercase tracking-wider text-center">Días Activos</p>
          <p class="text-3xl font-bold text-purple-600 dark:text-purple-400">{{ metrics.activeDays }}</p>
        </div>

        <div class="bg-white dark:bg-slate-800 p-5 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm flex flex-col justify-center items-center">
          <p class="text-xs text-slate-500 dark:text-slate-400 font-bold mb-1 uppercase tracking-wider text-center">Volumen de Código</p>
          <div class="flex items-center gap-2 mt-1">
            <span class="text-lg font-bold text-emerald-600 dark:text-emerald-400" title="Líneas insertadas"><i class="pi pi-arrow-up text-xs"></i> {{ metrics.totalInsertions }}</span>
            <span class="text-lg font-bold text-red-500 dark:text-red-400" title="Líneas eliminadas"><i class="pi pi-arrow-down text-xs"></i> {{ metrics.totalDeletions }}</span>
          </div>
        </div>

        <div class="bg-white dark:bg-slate-800 p-5 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm flex flex-col justify-center items-center">
          <p class="text-xs text-slate-500 dark:text-slate-400 font-bold mb-1 uppercase tracking-wider text-center">Calidad Mensajes</p>
          <p class="text-3xl font-bold" :class="metrics.lowQualityCommits / Math.max(1, metrics.totalCommits) > 0.3 ? 'text-amber-500' : 'text-emerald-500'">
            {{ Math.round((1 - (metrics.lowQualityCommits / Math.max(1, metrics.totalCommits))) * 100) }}%
          </p>
        </div>
      </div>

      <div v-if="metrics.authors && metrics.authors.length > 1" class="p-3 bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700 rounded-lg flex items-center gap-3">
        <i class="pi pi-users text-slate-400"></i>
        <span class="text-sm font-medium text-slate-600 dark:text-slate-300">Autores detectados: </span>
        <div class="flex flex-wrap gap-1">
          <span v-for="author in metrics.authors" :key="author" class="px-2 py-0.5 bg-white dark:bg-slate-700 border border-slate-200 dark:border-slate-600 text-slate-600 dark:text-slate-300 text-xs rounded shadow-sm">
            {{ author }}
          </span>
        </div>
      </div>

      <!-- Feedback Manual -->
      <div class="bg-white dark:bg-slate-800 p-5 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm flex flex-col">
          <h3 class="text-lg font-bold text-slate-800 dark:text-slate-200 mb-2 flex items-center justify-between">
              <span class="flex items-center gap-2"><i class="pi pi-file-edit text-purple-500"></i> Notas de Evaluación del Profesor</span>
              <span v-if="saveFeedbackStatus === 'success'" class="text-xs font-medium text-emerald-500 bg-emerald-50 dark:bg-emerald-900/20 px-2 py-1 rounded-md animate-pulse">Guardado en evaluacion.md</span>
              <span v-if="saveFeedbackStatus === 'error'" class="text-xs font-medium text-red-500 bg-red-50 dark:bg-red-900/20 px-2 py-1 rounded-md">Error al guardar</span>
          </h3>
          <p class="text-sm text-slate-500 mb-4">Escribe aquí tu evaluación. Se guardará automáticamente en un archivo <code>evaluacion.md</code> dentro de la carpeta del estudiante.</p>
          <textarea 
              v-model="manualFeedbackText" 
              placeholder="Escribe el feedback o nota para este estudiante..."
              class="w-full h-32 p-3 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-300 outline-none focus:border-purple-500 transition-colors resize-y mb-3 font-mono"
          ></textarea>
          <div class="flex justify-end">
              <button 
                  @click="saveManualFeedback" 
                  :disabled="isSavingFeedback"
                  class="px-4 py-2 bg-purple-600 hover:bg-purple-700 text-white rounded-lg text-sm font-medium transition-colors shadow-sm disabled:opacity-50 disabled:cursor-not-allowed flex items-center gap-2"
              >
                  <i class="pi" :class="isSavingFeedback ? 'pi-spinner pi-spin' : 'pi-save'"></i> Guardar Feedback
              </button>
          </div>
      </div>

      <!-- Charts Row -->
      <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
          <div class="bg-white dark:bg-slate-800 p-5 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm lg:col-span-2">
             <h3 class="text-lg font-bold text-slate-800 dark:text-slate-200 mb-4">Actividad a lo largo del tiempo</h3>
             
             <!-- Contribution Graph -->
             <div v-if="metrics.totalCommits > 0" class="mb-6">
                 <ContributionGraph :commitsPerDay="metrics.commitsPerDay" />
             </div>

             <div class="w-full h-64 relative">
                 <canvas v-if="metrics.totalCommits > 0" ref="chartCanvas"></canvas>
                 <div v-else class="absolute inset-0 flex items-center justify-center text-slate-400">
                   No hay historial de commits para mostrar en gráfica.
                 </div>
             </div>
          </div>

          <div class="bg-white dark:bg-slate-800 p-5 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm">
             <h3 class="text-lg font-bold text-slate-800 dark:text-slate-200 mb-4">Horario de Trabajo</h3>
             <div class="w-full h-64 relative">
                 <canvas v-if="metrics.totalCommits > 0" ref="hoursCanvas"></canvas>
                 <div v-else class="absolute inset-0 flex items-center justify-center text-slate-400">
                   Sin datos
                 </div>
             </div>
          </div>
      </div>

      <!-- Anomalous Commits Table -->
      <div v-if="metrics.anomalousCommits && metrics.anomalousCommits.length > 0" class="bg-white dark:bg-slate-800 p-5 rounded-xl border border-red-200 dark:border-red-900/50 shadow-sm">
         <h3 class="text-lg font-bold text-red-600 dark:text-red-400 mb-4 flex items-center gap-2">
           <i class="pi pi-exclamation-triangle"></i> Commits Sospechosos / Masivos
         </h3>
         <div class="overflow-x-auto">
             <table class="w-full text-left border-collapse text-sm">
                 <thead>
                     <tr class="border-b border-slate-200 dark:border-slate-700">
                         <th class="py-2 px-3 font-semibold text-slate-600 dark:text-slate-400">Hash</th>
                         <th class="py-2 px-3 font-semibold text-slate-600 dark:text-slate-400">Fecha</th>
                         <th class="py-2 px-3 font-semibold text-slate-600 dark:text-slate-400">Mensaje</th>
                         <th class="py-2 px-3 font-semibold text-slate-600 dark:text-slate-400">Líneas</th>
                         <th class="py-2 px-3 font-semibold text-slate-600 dark:text-slate-400">Aviso</th>
                     </tr>
                 </thead>
                 <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                     <tr v-for="commit in metrics.anomalousCommits" :key="commit.hash" class="hover:bg-red-50/50 dark:hover:bg-red-900/10 cursor-pointer" @click="openCommit(commit.hash)">
                         <td class="py-3 px-3 font-mono text-slate-500 hover:text-purple-600 transition-colors">{{ commit.hash }}</td>
                         <td class="py-3 px-3 text-slate-600 dark:text-slate-300">{{ commit.date }}</td>
                         <td class="py-3 px-3 font-medium text-slate-800 dark:text-slate-200">{{ commit.message }}</td>
                         <td class="py-3 px-3">
                             <span class="text-emerald-600 font-bold">+{{ commit.insertions }}</span>
                         </td>
                         <td class="py-3 px-3 text-red-500">{{ commit.reason }}</td>
                     </tr>
                 </tbody>
             </table>
         </div>
      </div>

      <!-- History List -->
      <div v-if="metrics.commits && metrics.commits.length > 0" class="bg-white dark:bg-slate-800 p-5 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm">
         <h3 class="text-lg font-bold text-slate-800 dark:text-slate-200 mb-4 flex items-center gap-2">
           <i class="pi pi-history text-slate-500"></i> Historial Completo
         </h3>
         <div class="overflow-y-auto max-h-96 border border-slate-100 dark:border-slate-700/50 rounded-lg">
             <table class="w-full text-left border-collapse text-sm">
                 <thead class="sticky top-0 bg-slate-50 dark:bg-slate-800/90 backdrop-blur z-10">
                     <tr class="border-b border-slate-200 dark:border-slate-700">
                         <th class="py-2 px-4 font-semibold text-slate-600 dark:text-slate-400 w-24">Hash</th>
                         <th class="py-2 px-4 font-semibold text-slate-600 dark:text-slate-400 w-40">Fecha</th>
                         <th class="py-2 px-4 font-semibold text-slate-600 dark:text-slate-400">Mensaje</th>
                         <th class="py-2 px-4 font-semibold text-slate-600 dark:text-slate-400 w-32 text-right">Líneas</th>
                     </tr>
                 </thead>
                 <tbody class="divide-y divide-slate-100 dark:divide-slate-800/50">
                     <tr v-for="commit in metrics.commits" :key="commit.hash" class="hover:bg-slate-50 dark:hover:bg-slate-700/30 cursor-pointer group transition-colors" @click="openCommit(commit.hash)">
                         <td class="py-2.5 px-4 font-mono text-slate-500 group-hover:text-purple-600 transition-colors">{{ commit.shortHash }}</td>
                         <td class="py-2.5 px-4 text-slate-600 dark:text-slate-400 text-xs">{{ commit.date }}</td>
                         <td class="py-2.5 px-4 font-medium text-slate-800 dark:text-slate-200 truncate max-w-xs" :title="commit.message">{{ commit.message }}</td>
                         <td class="py-2.5 px-4 text-right">
                             <span v-if="commit.insertions > 0" class="text-emerald-600 font-medium mr-2">+{{ commit.insertions }}</span>
                             <span v-if="commit.deletions > 0" class="text-red-500 font-medium">-{{ commit.deletions }}</span>
                         </td>
                     </tr>
                 </tbody>
             </table>
         </div>
      </div>

      <!-- Feedback Automático -->
      <div v-if="feedbackText" class="bg-white dark:bg-slate-800 p-5 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm mt-6">
         <div class="flex items-center justify-between mb-4">
           <h3 class="text-lg font-bold text-slate-800 dark:text-slate-200 flex items-center gap-2">
             <i class="pi pi-comment text-purple-500"></i> Feedback Generado
           </h3>
           <button 
             @click="copyFeedback"
             class="px-3 py-1.5 text-sm flex items-center gap-2 text-slate-600 dark:text-slate-300 hover:text-purple-600 dark:hover:text-purple-400 bg-slate-50 dark:bg-slate-900/50 hover:bg-purple-50 dark:hover:bg-purple-900/30 rounded border border-slate-200 dark:border-slate-700 transition-colors"
             title="Copiar informe"
           >
             <i class="pi pi-copy"></i> Copiar
           </button>
         </div>
         <div class="prose prose-slate dark:prose-invert max-w-none text-slate-700 dark:text-slate-300 whitespace-pre-line text-sm border-t border-slate-100 dark:border-slate-700/50 pt-4">
           {{ feedbackText }}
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
