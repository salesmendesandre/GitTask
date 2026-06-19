import { ref } from 'vue'

const isCloningAll = ref(false)
const cloneStatuses = ref<{ [id: number]: { status: 'idle' | 'cloning' | 'success' | 'error', message?: string, targetPath?: string } }>({})

export function useCloneState() {
    return {
        isCloningAll,
        cloneStatuses
    }
}
