<script setup lang="ts">
import { onMounted, ref, watch } from 'vue';

import {
    EchartsUI,
    type EchartsUIType,
    useEcharts,
} from '@vben/plugins/echarts';
const props = defineProps<{
    points: { name: string; value: number }[];
    type: string;
}>();
const chart = ref<EchartsUIType>();
const { renderEcharts } = useEcharts(chart);
function render() {
    const data = props.points;
    const names = data.map((p) => p.name);
    const common = {
        tooltip: { renderMode: 'richText' as const },
        animationDuration: 300,
    };
    if (props.type === 'pie')
        void renderEcharts({
            ...common,
            legend: { bottom: 0 },
            series: [
                {
                    type: 'pie',
                    radius: ['42%', '67%'],
                    center: ['50%', '43%'],
                    label: { show: false },
                    data,
                },
            ],
        });
    else if (props.type === 'line')
        void renderEcharts({
            ...common,
            grid: {
                left: 10,
                right: 16,
                bottom: 10,
                top: 25,
                containLabel: true,
            },
            xAxis: { type: 'category', data: names.map((n) => n.slice(5)) },
            yAxis: { type: 'value', minInterval: 1 },
            series: [{ type: 'line', data, areaStyle: { opacity: 0.1 } }],
        });
    else
        void renderEcharts({
            ...common,
            grid: {
                left: 8,
                right: 42,
                bottom: 8,
                top: 14,
                containLabel: true,
            },
            xAxis: { type: 'value', minInterval: 1 },
            yAxis: {
                type: 'category',
                inverse: true,
                data: names,
                axisLabel: { width: 100, overflow: 'truncate' },
            },
            series: [
                {
                    type: 'bar',
                    data,
                    barMaxWidth: 15,
                    label: { show: true, position: 'right' },
                },
            ],
        });
}
onMounted(render);
watch(() => props.points, render);
</script>
<template><EchartsUI ref="chart" height="230px" /></template>
