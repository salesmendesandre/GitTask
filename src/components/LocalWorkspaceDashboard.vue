<script setup lang="ts">
import { ref, inject, computed } from 'vue'

const props = defineProps<{
  basePath: string
  repos: any[]
}>()

const emit = defineEmits<{
  (e: 'back'): void
  (e: 'analyze', studentName: string, repoPath: string): void
}>()

const isExporting = ref(false)
const isSyncingAll = ref(false)
const syncStatuses = ref<Record<string, 'idle' | 'syncing' | 'success' | 'error'>>({})
const syncMessages = ref<Record<string, string>>({})
const emptyRepos = ref<Record<string, boolean>>({})   // repos sin ningún commit detectados al sincronizar
const rewrittenNow = ref<Record<string, string>>({})  // repos con historial reescrito detectado en esta sesión -> detalle

// Texto del aviso de historial reescrito: el detectado ahora o el último registrado en los metadatos del repo
const rewriteInfo = (repo: any): string => {
    if (rewrittenNow.value[repo.targetPath]) return rewrittenNow.value[repo.targetPath]
    const past = repo.metadata?.historyRewrites
    if (!Array.isArray(past) || past.length === 0) return ''
    const last = past[past.length - 1]
    const when = new Date(last.detectedAt).toLocaleString('es-ES', { dateStyle: 'short', timeStyle: 'short' })
    return `Historial reescrito detectado el ${when}: ${last.lostCommits} commits anteriores desaparecieron del remoto. Snapshot: ${last.snapshot}`
}
const searchQuery = ref('')

const filteredRepos = computed(() => {
    let result = props.repos
    if (searchQuery.value.trim()) {
        const query = searchQuery.value.toLowerCase()
        result = result.filter(r => r.studentName && r.studentName.toLowerCase().includes(query))
    }
    return result
})

const hasCode = inject('hasCode', ref(false))

const handleAnalyzeAll = async () => {
    isExporting.value = true
    try {
        let csvContent = "Estudiante,Total Commits,Dias Activos,Autores,Rush Detectado\n"
        for (const repo of props.repos) {
           const response = await window.ipcRenderer.invoke('git-analyze', repo.targetPath)
           if (response.success && response.metrics) {
               const m = response.metrics
               csvContent += `"${repo.studentName}",${m.totalCommits},${m.activeDays},"${m.authors.join(';')}",${m.rushDetected ? 'SI' : 'NO'}\n`
           } else {
               csvContent += `"${repo.studentName}",ERROR,ERROR,ERROR,ERROR\n`
           }
        }

        const exportRes = await window.ipcRenderer.invoke('export-csv', csvContent)
        if (exportRes.success) {
            alert('CSV exportado correctamente en:\n' + exportRes.path)
        }
    } catch (e: any) {
        alert('Error al exportar: ' + e.message)
    } finally {
        isExporting.value = false
    }
}

const handleOpenVSCode = async (targetPath: string) => {
    const result = await window.ipcRenderer.invoke('open-vscode', targetPath)
    if (!result.success) {
        alert(result.message || 'Error abriendo VS Code')
    }
}

const studentOf = (targetPath: string) => props.repos.find(r => r.targetPath === targetPath)?.studentName || targetPath

// Sincroniza un repo y deja su estado en la fila. Con silent no muestra alerta (la muestra el resumen del lote).
const handleSync = async (targetPath: string, silent = false) => {
    syncStatuses.value[targetPath] = 'syncing'
    const result = await window.ipcRenderer.invoke('git-sync', targetPath)
    syncStatuses.value[targetPath] = result.success ? 'success' : 'error'
    emptyRepos.value[targetPath] = !!result.empty
    syncMessages.value[targetPath] = result.success ? '' : (result.message || 'Error al sincronizar repositorio')
    if (result.rewritten) rewrittenNow.value[targetPath] = result.message
    if (!silent && (!result.success || result.rewritten)) {
        alert(`${studentOf(targetPath)}\n\n${result.rewritten ? result.message : syncMessages.value[targetPath]}`)
    }
    return result
}

const handleSyncAll = async () => {
    isSyncingAll.value = true
    const promises = props.repos.map(repo => handleSync(repo.targetPath, true))
    const results = await Promise.all(promises)
    isSyncingAll.value = false
    const rewritten = props.repos.filter((_, i) => results[i]?.rewritten)

    const failed = props.repos.filter(r => syncStatuses.value[r.targetPath] === 'error')
    const empty = failed.filter(r => emptyRepos.value[r.targetPath])
    const others = failed.filter(r => !emptyRepos.value[r.targetPath])
    let summary = `Sincronización masiva finalizada: ${props.repos.length - failed.length} de ${props.repos.length} actualizados.`
    if (rewritten.length) {
        summary += `\n\nHISTORIAL DE GIT REESCRITO (${rewritten.length}):\n` + rewritten.map(r => `- ${r.studentName}: ${rewrittenNow.value[r.targetPath]}`).join('\n')
    }
    if (empty.length) {
        summary += `\n\nRepositorios vacíos, sin ningún commit (${empty.length}):\n` + empty.map(r => `- ${r.studentName}`).join('\n')
    }
    if (others.length) {
        summary += `\n\nCon error (${others.length}):\n` + others.map(r => `- ${r.studentName}: ${syncMessages.value[r.targetPath]}`).join('\n')
    }
    alert(summary)
}
</script>

<template>
  <div class="w-full max-w-5xl mx-auto p-4 fade-in">
    <div class="mb-4">
      <button @click="emit('back')" class="flex items-center gap-2 px-3 py-1.5 text-sm font-semibold text-slate-600 dark:text-slate-300 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg hover:bg-slate-50 dark:hover:bg-slate-700/50 hover:text-purple-600 dark:hover:text-purple-400 transition-colors shadow-sm">
        <i class="pi pi-arrow-left text-xs"></i> Salir del Modo Offline
      </button>
    </div>

    <div class="mb-8 flex flex-col md:flex-row justify-between md:items-end gap-4">
      <div>
        <h2 class="text-3xl font-bold text-slate-900 dark:text-white mb-2"><i class="pi pi-folder-open text-purple-500 mr-2"></i>Modo Offline</h2>
        <p class="text-slate-600 dark:text-slate-400 text-sm">
          Ruta: <code class="bg-slate-100 dark:bg-slate-800 px-2 py-1 rounded break-all font-mono select-all">{{ basePath }}</code>
        </p>
      </div>
      <div class="flex flex-wrap gap-2">
        <button 
          @click="handleSyncAll"
          :disabled="isSyncingAll || repos.length === 0"
          class="bg-slate-600 hover:bg-slate-700 text-white shadow-sm flex items-center justify-center gap-2 px-4 py-2 font-medium rounded-lg transition-all disabled:opacity-50 disabled:cursor-not-allowed whitespace-nowrap text-sm"
        >
          <i class="pi" :class="isSyncingAll ? 'pi-spinner pi-spin' : 'pi-sync'"></i>
          {{ isSyncingAll ? 'Sincronizando...' : 'Sincronizar Todos' }}
        </button>
        <button 
          @click="handleAnalyzeAll"
          :disabled="isExporting || repos.length === 0"
          class="bg-purple-600 hover:bg-purple-700 text-white shadow-sm flex items-center justify-center gap-2 px-4 py-2 font-medium rounded-lg transition-all disabled:opacity-50 disabled:cursor-not-allowed whitespace-nowrap text-sm"
        >
          <i class="pi" :class="isExporting ? 'pi-spinner pi-spin' : 'pi-file-excel'"></i>
          {{ isExporting ? 'Analizando...' : 'Analizar Todos y Exportar' }}
        </button>
      </div>
    </div>

    <!-- Buscador -->
    <div class="flex items-center gap-3 mb-2 bg-white dark:bg-slate-800 p-3.5 px-4 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm focus-within:border-purple-400 focus-within:ring-2 focus-within:ring-purple-400/20 transition-all">
        <i class="pi pi-search text-slate-400"></i>
        <input 
            v-model="searchQuery" 
            type="text" 
            placeholder="Buscar repositorio por estudiante..." 
            class="w-full bg-transparent border-none outline-none text-slate-700 dark:text-slate-200 text-sm placeholder:text-slate-400"
        />
        <button v-if="searchQuery" @click="searchQuery = ''" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-300">
            <i class="pi pi-times-circle"></i>
        </button>
    </div>

    <!-- Lista de Repositorios detectados -->
    <div class="bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 overflow-hidden shadow-sm">
      <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse">
          <thead>
            <tr class="bg-slate-50 dark:bg-slate-900/50 border-b border-slate-200 dark:border-slate-700">
              <th class="p-4 text-sm font-semibold text-slate-600 dark:text-slate-300">Estudiante</th>
              <th class="p-4 text-sm font-semibold text-slate-600 dark:text-slate-300">Ruta Local</th>
              <th class="p-4 text-sm font-semibold text-slate-600 dark:text-slate-300 text-right">Acción</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
            <tr v-if="filteredRepos.length === 0">
              <td colspan="3" class="p-8 text-center text-slate-500">
                <i class="pi pi-exclamation-triangle text-3xl mb-3 opacity-50 block"></i>
                <template v-if="repos.length === 0">
                  No se encontraron repositorios con metadatos de GitTask en esta carpeta.
                </template>
                <template v-else>
                  No se encontraron estudiantes que coincidan con la búsqueda.
                </template>
              </td>
            </tr>
            <tr v-for="repo in filteredRepos" :key="repo.targetPath" class="hover:bg-slate-50/50 dark:hover:bg-slate-700/20 transition-colors">
              <td class="p-4">
                <div class="font-medium text-slate-800 dark:text-slate-200 flex items-center gap-2">
                  <i class="pi pi-user text-slate-400"></i>{{ repo.studentName }}
                  <span v-if="rewriteInfo(repo)" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-semibold bg-red-100 text-red-700 dark:bg-red-900/50 dark:text-red-400" :title="rewriteInfo(repo)">
                    <i class="pi pi-history text-[10px]"></i> Historial reescrito
                  </span>
                  <span v-if="emptyRepos[repo.targetPath]" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium bg-amber-100 text-amber-700 dark:bg-amber-900/50 dark:text-amber-400" :title="syncMessages[repo.targetPath]">
                    <i class="pi pi-inbox text-[10px]"></i> Repositorio vacío
                  </span>
                  <span v-else-if="syncStatuses[repo.targetPath] === 'error'" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-700 dark:bg-red-900/50 dark:text-red-400" :title="syncMessages[repo.targetPath]">
                    <i class="pi pi-exclamation-circle text-[10px]"></i> Error al sincronizar
                  </span>
                </div>
              </td>
              <td class="p-4 text-xs text-slate-500 font-mono break-all max-w-xs truncate" :title="repo.targetPath">
                {{ repo.targetPath }}
              </td>
              <td class="p-4 text-right">
                <div class="flex items-center justify-end gap-2">
                  <button 
                    v-if="hasCode"
                    @click="handleOpenVSCode(repo.targetPath)"
                    class="bg-sky-50 dark:bg-sky-900/30 hover:bg-sky-100 dark:hover:bg-sky-900/50 text-sky-600 dark:text-sky-400 font-medium px-3 py-1.5 rounded-lg transition-colors inline-flex items-center gap-2 text-sm border border-sky-100 dark:border-sky-800/50"
                    title="Abrir en VS Code"
                  >
                    <i class="config-icon" style="mask: url('data:image/svg+xml;utf8,<svg xmlns=\'http://www.w3.org/2000/svg\' viewBox=\'0 0 24 24\'><path d=\'M23.15 2.587L18.21.21a1.494 1.494 0 0 0-1.705.29l-9.46 8.63-4.12-3.128a.999.999 0 0 0-1.276.057L.327 7.261A1 1 0 0 0 .326 8.74L3.899 12 .326 15.26a1 1 0 0 0 .001 1.479L1.65 17.94a.999.999 0 0 0 1.276.057l4.12-3.128 9.46 8.63a1.492 1.492 0 0 0 1.704.29l4.942-2.377A1.5 1.5 0 0 0 24 20.06V3.939a1.5 1.5 0 0 0-.85-1.352zm-5.146 14.861L10.826 12l7.178-5.448v10.896z\'/></svg>') no-repeat center / contain; background-color: currentColor; width: 14px; height: 14px;"></i>
                  </button>
                  <button 
                    @click="handleSync(repo.targetPath)"
                    :disabled="syncStatuses[repo.targetPath] === 'syncing'"
                    class="bg-slate-50 dark:bg-slate-900/30 hover:bg-slate-100 dark:hover:bg-slate-900/50 text-slate-600 dark:text-slate-400 font-medium px-3 py-1.5 rounded-lg transition-colors inline-flex items-center gap-2 text-sm border border-slate-100 dark:border-slate-800/50"
                    title="Sincronizar (git pull)"
                  >
                    <i class="pi" :class="syncStatuses[repo.targetPath] === 'syncing' ? 'pi-spinner pi-spin' : 'pi-sync'"></i>
                  </button>
                  <button 
                    @click="emit('analyze', repo.studentName, repo.targetPath)"
                    class="bg-purple-50 dark:bg-purple-900/30 hover:bg-purple-100 dark:hover:bg-purple-900/50 text-purple-600 dark:text-purple-400 font-medium px-4 py-1.5 rounded-lg transition-colors inline-flex items-center gap-2 text-sm border border-purple-100 dark:border-purple-800/50"
                  >
                    <i class="pi pi-chart-bar"></i> Analizar
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>

<style scoped>
.fade-in { animation: fadeIn 0.4s ease-in-out; }
@keyframes fadeIn {
  from { opacity: 0; transform: translateY(10px); }
  to { opacity: 1; transform: translateY(0); }
}
</style>
