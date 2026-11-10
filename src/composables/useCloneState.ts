import { ref } from 'vue'

const isCloningAll = ref(false)
const cloneStatuses = ref<{ [id: number]: { status: 'idle' | 'cloning' | 'success' | 'error', message?: string, targetPath?: string, notified?: boolean, graded?: string, empty?: boolean, rewritten?: boolean } }>({})

export function useCloneState() {
    return {
        isCloningAll,
        cloneStatuses
    }
}
