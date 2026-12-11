<script setup lang="ts">
import { ref } from 'vue'
import InputText from 'primevue/inputtext'
import Button from 'primevue/button'
import Message from 'primevue/message'

defineProps<{
    isLoading?: boolean;
}>()

const emit = defineEmits<{
    (e: 'login', url: string): void;
    (e: 'load-local'): void;
}>()

// Studium estrena instancia cada curso académico: studium25 para 2025-26, studium26 para 2026-27...
// El curso empieza en septiembre, así que de enero a agosto sigue en vigor el del año anterior.
const defaultMoodleUrl = (today = new Date()) => {
    const startYear = today.getMonth() >= 8 ? today.getFullYear() : today.getFullYear() - 1
    return `https://studium${String(startYear % 100).padStart(2, '0')}.usal.es`
}

const moodleUrl = ref(defaultMoodleUrl())
const errorMsg = ref('')

const onConnect = () => {
    errorMsg.value = ''
    if (!moodleUrl.value) {
        errorMsg.value = 'Por favor, introduce la URL del Moodle de tu universidad.'
        return
    }
    
    // Simple basic validation
    const urlPattern = /^(https?:\/\/)?([\da-z\.-]+)\.([a-z\.]{2,6})([\/\w \.-]*)*\/?$/
    if (!urlPattern.test(moodleUrl.value)) {
        errorMsg.value = 'El formato de la URL no parece ser válido.'
        return
    }

    emit('login', moodleUrl.value)
}

// Método expuesto para que el padre mande mensajes de error
const setError = (msg: string) => {
    errorMsg.value = msg
}

defineExpose({
    setError,
})

</script>

<template>
    <div class="w-full flex-grow flex flex-col md:flex-row bg-white dark:bg-slate-900">
        <!-- Panel Izquierdo: Imagen Hero -->
        <div class="hidden md:flex flex-1 relative bg-slate-900 overflow-hidden items-center justify-center">
            <!-- Capa decorativa / gradiente -->
            <div class="absolute inset-0 bg-gradient-to-br from-purple-900/40 to-purple-900/40 z-10 mix-blend-overlay"></div>
            <!-- La imagen de hero -->
            <img src="/login-hero.png" class="absolute inset-0 w-full h-full object-cover z-0" alt="GitTask Hero">
        </div>

        <!-- Panel Derecho: Formulario -->
        <div class="flex-1 flex flex-col justify-center px-8 sm:px-16 lg:px-24 xl:px-32 relative">
            <div class="max-w-md w-full mx-auto">
                <div class="mb-10 text-center md:text-left">
                    <h2 class="text-3xl font-bold text-slate-900 dark:text-white mb-2">Bienvenido a GitTask</h2>
                    <p class="text-slate-500 dark:text-slate-400">
                        Conecta con el campus virtual para cargar tus cursos y comenzar a analizar repositorios.
                    </p>
                </div>
                
                <div class="flex flex-col gap-5">
                    <div class="flex flex-col gap-2">
                        <label for="url" class="text-sm font-semibold text-slate-700 dark:text-slate-300">URL del Campus (Moodle)</label>
                        <InputText 
                            id="url" 
                            v-model="moodleUrl" 
                            placeholder="Ej. https://campusvirtual.universidad.es" 
                            @keyup.enter="onConnect"
                            class="w-full p-3 rounded-xl"
                            :disabled="isLoading"
                        />
                    </div>
                    
                    <Message v-if="errorMsg" severity="error" :closable="false" class="text-sm m-0">{{ errorMsg }}</Message>
                    
                    <Button 
                        label="Conectar y Autorizar" 
                        icon="pi pi-link" 
                        class="w-full p-3 font-semibold rounded-xl mt-2 shadow-md shadow-purple-200 dark:shadow-none" 
                        :loading="isLoading"
                        @click="onConnect" 
                    />

                    <p class="text-xs text-center text-slate-400 dark:text-slate-500 mt-1">
                        Serás redirigido a una ventana segura de la plataforma para iniciar sesión.
                    </p>

                    <div class="relative flex py-6 items-center">
                        <div class="flex-grow border-t border-slate-200 dark:border-slate-800"></div>
                        <span class="flex-shrink-0 mx-4 text-slate-400 dark:text-slate-500 text-xs uppercase tracking-wider font-semibold">Opciones locales</span>
                        <div class="flex-grow border-t border-slate-200 dark:border-slate-800"></div>
                    </div>

                    <Button 
                        label="Abrir Modo Offline (Carpeta Local)" 
                        icon="pi pi-folder-open" 
                        severity="secondary"
                        outlined
                        class="w-full p-3 font-semibold rounded-xl" 
                        @click="emit('load-local')" 
                    />

                    <div class="mt-8 text-center text-xs text-slate-400 dark:text-slate-500 leading-relaxed max-w-sm mx-auto">
                        Proyecto de innovación docente de la Universidad de Salamanca (convocatoria 2025-2026).<br>
                        El código se encuentra disponible en <a href="https://github.com/salesmendesandre/GitTask" target="_blank" class="text-purple-500 hover:text-purple-600 hover:underline transition-colors">GitHub</a>.
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
