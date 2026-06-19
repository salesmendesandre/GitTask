<script setup lang="ts">
import { ref, onMounted, computed, shallowRef } from 'vue'
import ProgressSpinner from 'primevue/progressspinner'
import { VueMonacoDiffEditor } from '@guolao/vue-monaco-editor'

const props = defineProps<{
  repoPath: string
  hash: string
  studentName: string
}>()

const emit = defineEmits<{
  (e: 'back'): void
}>()

const isLoading = ref(true)
const files = ref<{ status: string, path: string }[]>([])
const selectedFile = ref<string | null>(null)
const selectedExtension = ref<string>('All')

const isFileLoading = ref(false)
const originalContent = shallowRef('')
const modifiedContent = shallowRef('')

const getLanguageFromExtension = (filePath: string) => {
    const ext = filePath.split('.').pop()?.toLowerCase()
    const map: Record<string, string> = {
        'ts': 'typescript',
        'js': 'javascript',
        'java': 'java',
        'py': 'python',
        'c': 'c',
        'cpp': 'cpp',
        'cs': 'csharp',
        'html': 'html',
        'css': 'css',
        'json': 'json',
        'md': 'markdown',
        'vue': 'vue'
    }
    return map[ext || ''] || 'plaintext'
}

const currentLanguage = computed(() => {
    if (!selectedFile.value) return 'plaintext'
    return getLanguageFromExtension(selectedFile.value)
})

const uniqueExtensions = computed(() => {
    const exts = new Set<string>()
    files.value.forEach(f => {
        const parts = f.path.split('.')
        if (parts.length > 1) exts.add('.' + parts.pop()?.toLowerCase())
        else exts.add('Sin extensión')
    })
    return ['All', ...Array.from(exts).sort()]
})

const filteredFiles = computed(() => {
    if (selectedExtension.value === 'All') return files.value
    return files.value.filter(f => {
        if (selectedExtension.value === 'Sin extensión') return !f.path.includes('.')
        return f.path.toLowerCase().endsWith(selectedExtension.value)
    })
})

onMounted(async () => {
    await fetchFiles()
})

const fetchFiles = async () => {
    isLoading.value = true
    try {
        const response = await window.ipcRenderer.invoke('git-get-commit-files', props.repoPath, props.hash)
        if (response.success) {
            files.value = response.files
            if (filteredFiles.value.length > 0) {
                await selectFile(filteredFiles.value[0].path)
            }
        } else {
            console.error('Error fetching files:', response.message)
        }
    } finally {
        isLoading.value = false
    }
}

const selectFile = async (filePath: string) => {
    selectedFile.value = filePath
    isFileLoading.value = true
    originalContent.value = ''
    modifiedContent.value = ''

    try {
        const response = await window.ipcRenderer.invoke('git-get-file-content', props.repoPath, props.hash, filePath)
        if (response.success) {
            originalContent.value = response.originalContent
            modifiedContent.value = response.modifiedContent
        }
    } finally {
        isFileLoading.value = false
    }
}

const getStatusColor = (status: string) => {
    if (status.startsWith('A')) return 'text-emerald-500' // Añadido
    if (status.startsWith('D')) return 'text-red-500' // Borrado
    if (status.startsWith('R')) return 'text-blue-500' // Renombrado
    return 'text-amber-500' // Modificado (M)
}

const getStatusIcon = (status: string) => {
    if (status.startsWith('A')) return 'pi-plus-circle'
    if (status.startsWith('D')) return 'pi-minus-circle'
    return 'pi-file-edit'
}
</script>

<template>
  <div class="absolute inset-0 flex flex-col bg-slate-50 dark:bg-slate-900 z-50 fade-in">
    <!-- Header -->
    <header class="h-14 border-b border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 flex items-center px-4 shrink-0 justify-between">
        <div class="flex items-center gap-4">
            <button @click="emit('back')" class="flex items-center gap-2 px-3 py-1.5 text-sm font-semibold text-slate-600 dark:text-slate-300 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg hover:bg-slate-50 dark:hover:bg-slate-700/50 hover:text-purple-600 dark:hover:text-purple-400 transition-colors shadow-sm">
                <i class="pi pi-arrow-left text-xs"></i> Volver
            </button>
            <div class="flex items-center gap-3">
                <h1 class="font-semibold text-slate-800 dark:text-slate-200 flex items-center gap-2">
                    <i class="pi pi-code"></i> Inspección de Commit
                </h1>
                <span class="px-2 py-0.5 bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 font-mono text-xs rounded border border-slate-200 dark:border-slate-700">
                    {{ hash.substring(0, 7) }}
                </span>
            </div>
        </div>
        <div class="text-sm font-medium text-slate-500 dark:text-slate-400">
            {{ studentName }}
        </div>
    </header>

    <!-- Main Content -->
    <div class="flex-1 flex overflow-hidden">
        
        <!-- Sidebar (Files) -->
        <div class="w-64 border-r border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-900 flex flex-col shrink-0">
            <div class="p-3 border-b border-slate-200 dark:border-slate-800 flex flex-col gap-2">
                <span class="text-xs font-bold text-slate-500 uppercase tracking-wider">Archivos ({{ filteredFiles.length }})</span>
                <select 
                    v-model="selectedExtension" 
                    class="w-full text-xs p-1.5 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded text-slate-700 dark:text-slate-300 outline-none focus:border-purple-500 transition-colors"
                >
                    <option v-for="ext in uniqueExtensions" :key="ext" :value="ext">{{ ext }}</option>
                </select>
            </div>
            <div class="flex-1 overflow-y-auto p-2">
                <div v-if="isLoading" class="flex justify-center p-4">
                    <ProgressSpinner style="width: 20px; height: 20px" strokeWidth="4" />
                </div>
                <button 
                    v-else
                    v-for="file in filteredFiles" 
                    :key="file.path"
                    @click="selectFile(file.path)"
                    class="w-full flex items-center gap-2 px-2 py-1.5 text-sm rounded-md transition-colors text-left truncate mb-0.5"
                    :class="selectedFile === file.path ? 'bg-purple-100 dark:bg-purple-900/30 text-purple-700 dark:text-purple-300' : 'text-slate-600 dark:text-slate-400 hover:bg-slate-200 dark:hover:bg-slate-800'"
                    :title="file.path"
                >
                    <i class="pi text-xs shrink-0" :class="[getStatusIcon(file.status), getStatusColor(file.status)]"></i>
                    <span class="truncate font-mono text-[11px]">{{ file.path.split('/').pop() }}</span>
                </button>
            </div>
        </div>

        <!-- Editor Area -->
        <div class="flex-1 flex flex-col bg-[#1e1e1e]">
            <div class="h-10 bg-[#252526] border-b border-[#333] flex items-center px-4 shrink-0 shadow-sm z-10">
                <div v-if="selectedFile" class="text-xs font-mono text-slate-300 flex items-center gap-2">
                    <i class="pi pi-file"></i> {{ selectedFile }}
                </div>
            </div>
            <div class="flex-1 relative">
                <div v-if="isFileLoading" class="absolute inset-0 flex flex-col items-center justify-center bg-[#1e1e1e]/80 z-20 backdrop-blur-sm">
                    <ProgressSpinner style="width: 40px; height: 40px" strokeWidth="4" />
                    <span class="text-slate-400 mt-3 text-sm">Cargando archivo...</span>
                </div>
                
                <VueMonacoDiffEditor
                    v-if="selectedFile"
                    theme="vs-dark"
                    :original="originalContent"
                    :modified="modifiedContent"
                    :language="currentLanguage"
                    :options="{ 
                        readOnly: true, 
                        renderSideBySide: true,
                        minimap: { enabled: false },
                        scrollBeyondLastLine: false,
                        automaticLayout: true
                    }"
                    class="w-full h-full"
                />
                
                <div v-else class="absolute inset-0 flex items-center justify-center text-slate-500">
                    Selecciona un archivo de la izquierda para ver los cambios
                </div>
            </div>
        </div>
    </div>
  </div>
</template>

<style scoped>
.fade-in {
  animation: fadeIn 0.2s ease-in-out;
}
@keyframes fadeIn {
  from { opacity: 0; }
  to { opacity: 1; }
}
</style>
