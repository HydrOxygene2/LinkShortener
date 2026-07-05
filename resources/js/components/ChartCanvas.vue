<script setup lang="ts">
import { Chart, type ChartData, type ChartOptions, type ChartType, registerables } from 'chart.js';
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';

Chart.register(...registerables);

const props = defineProps<{
    type: ChartType;
    data: ChartData;
    options?: ChartOptions;
}>();

const canvas = ref<HTMLCanvasElement | null>(null);
let chart: Chart | null = null;

const render = () => {
    if (!canvas.value) {
        return;
    }
    chart?.destroy();
    chart = new Chart(canvas.value, {
        type: props.type,
        data: props.data,
        options: { responsive: true, maintainAspectRatio: false, ...props.options },
    });
};

onMounted(render);
watch(() => props.data, render, { deep: true });
onBeforeUnmount(() => chart?.destroy());
</script>

<template>
    <div class="relative h-64">
        <canvas ref="canvas" />
    </div>
</template>
