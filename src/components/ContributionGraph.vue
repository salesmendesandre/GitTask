<script setup lang="ts">
import { computed } from 'vue'

const props = defineProps<{
    commitsPerDay: Record<string, number>
}>()

const getIntensityClass = (count: number) => {
    if (count === 0) return 'bg-slate-100 dark:bg-slate-800 border-slate-200 dark:border-slate-700/50'
    if (count === 1) return 'bg-emerald-200 dark:bg-emerald-900 border-emerald-300 dark:border-emerald-800'
    if (count <= 3) return 'bg-emerald-400 dark:bg-emerald-700 border-emerald-500 dark:border-emerald-600'
    return 'bg-emerald-600 dark:bg-emerald-500 border-emerald-700 dark:border-emerald-400'
}

const weeks = computed(() => {
    const dates = Object.keys(props.commitsPerDay).sort()
    if (dates.length === 0) return []

    const minDate = new Date(dates[0])
    const maxDate = new Date(dates[dates.length - 1])

    // Ajustar minDate al Lunes anterior (o mantener si es Lunes)
    // getDay() devuelve 0 para Domingo, 1 para Lunes
    let dayOfWeek = minDate.getDay()
    const diffToMonday = dayOfWeek === 0 ? 6 : dayOfWeek - 1
    minDate.setDate(minDate.getDate() - diffToMonday)

    // Ajustar maxDate al Domingo posterior
    let maxDayOfWeek = maxDate.getDay()
    const diffToSunday = maxDayOfWeek === 0 ? 0 : 7 - maxDayOfWeek
    maxDate.setDate(maxDate.getDate() + diffToSunday)

    const gridWeeks: { days: { date: string, count: number, class: string, isCurrentMonth: boolean }[] }[] = []
    
    let currentDate = new Date(minDate)
    
    while (currentDate <= maxDate) {
        const days = []
        for (let i = 0; i < 7; i++) {
            const dateString = currentDate.toISOString().split('T')[0]
            const count = props.commitsPerDay[dateString] || 0
            
            days.push({
                date: dateString,
                count,
                class: getIntensityClass(count),
                isCurrentMonth: true // simplificado
            })
            currentDate.setDate(currentDate.getDate() + 1)
        }
        gridWeeks.push({ days })
    }

    return gridWeeks
})

const formatTooltip = (day: any) => {
    if (day.count === 0) return `Sin actividad el ${day.date}`
    return `${day.count} commit${day.count > 1 ? 's' : ''} el ${day.date}`
}
</script>

<template>
    <div class="flex overflow-x-auto pb-4 gap-1 hide-scrollbar">
        <!-- Nombres de los días -->
        <div class="flex flex-col gap-1 mt-6 mr-2 text-[10px] text-slate-400 font-medium justify-between h-[105px]">
            <span>Lun</span>
            <span>Mie</span>
            <span>Vie</span>
            <span>Dom</span>
        </div>

        <div class="flex gap-1">
            <div v-for="(week, wIndex) in weeks" :key="wIndex" class="flex flex-col gap-1">
                <div 
                    v-for="(day, dIndex) in week.days" 
                    :key="dIndex"
                    class="w-3.5 h-3.5 rounded-[2px] border transition-transform hover:scale-125 cursor-help"
                    :class="day.class"
                    :title="formatTooltip(day)"
                ></div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.hide-scrollbar::-webkit-scrollbar {
    height: 6px;
}
.hide-scrollbar::-webkit-scrollbar-track {
    background: transparent;
}
.hide-scrollbar::-webkit-scrollbar-thumb {
    background-color: rgba(156, 163, 175, 0.3);
    border-radius: 20px;
}
</style>
