<script setup lang="ts">
import type { EChartsType } from 'echarts/core'
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { t } from './i18n'

const props = defineProps<{
  values: number[]
  previous?: number[]
  labels?: string[]
  themeKey: string
  unit?: string
}>()
const emit = defineEmits<{ select: [index: number, previous: boolean] }>()
const host = ref<HTMLElement>()
const system = window.matchMedia('(prefers-color-scheme: dark)')
let chart: EChartsType | undefined
let observer: ResizeObserver | undefined

function render() {
  if (!chart || !host.value) return
  const styles = getComputedStyle(host.value)
  const miniature = !props.labels
  const colour = styles.color
  const line = styles.borderTopColor
  const text = styles.outlineColor
  const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches
  const series = [{
    name: t('Aktuell period'), type: 'line', smooth: .32, showSymbol: !miniature && props.values.length < 16,
    data: props.values, symbol: 'circle', symbolSize: 7, itemStyle: { color: colour },
    lineStyle: { width: miniature ? 2 : 3, color: colour },
    areaStyle: { color: { type: 'linear', x: 0, y: 0, x2: 0, y2: 1,
      colorStops: [{ offset: 0, color: colour }, { offset: 1, color: 'transparent' }] }, opacity: .24 },
  }]
  chart.setOption({
    animation: !reduced && !miniature,
    animationDuration: 450,
    grid: miniature ? { top: 3, bottom: 3, left: 2, right: 2 } : { top: 15, left: 4, bottom: 5, right: 22, containLabel: true },
    tooltip: {
      show: !miniature, trigger: 'axis', confine: true, renderMode: 'richText', backgroundColor: styles.backgroundColor,
      borderColor: line, textStyle: { color: text },
      valueFormatter: (value: number) => value.toLocaleString('sv-SE') + (props.unit ?? ''),
    },
    xAxis: { type: 'category', data: props.labels ?? props.values.map((_, i) => i), show: !miniature,
      boundaryGap: false, axisTick: { show: false }, axisLine: { show: false }, triggerEvent: true,
      axisLabel: { color: text, margin: 14, hideOverlap: true, interval: 'auto', fontSize: 11 } },
    yAxis: { type: 'value', show: !miniature, min: 0, minInterval: 1, splitNumber: 4,
      axisLabel: { color: text }, splitLine: { lineStyle: { type: 'dashed', color: line } } },
    series: props.previous ? [...series, {
      name: t('Föregående period'), type: 'line', data: props.previous, smooth: .32, showSymbol: false,
      lineStyle: { width: 2.2, color: '#c78b46', type: 'dashed' }, itemStyle: { color: '#c78b46' },
    }] : series,
  }, true)
}
watch(() => [props.values, props.labels, props.previous, props.themeKey], render, { flush: 'post' })
onMounted(async () => {
  const { createTrendChart } = await import('./catalogue-chart')
  if (!host.value) return
  chart = createTrendChart(host.value)
  chart.on('click', event => {
    const index = event.componentType === 'xAxis' ? props.labels?.indexOf(String(event.value)) : event.dataIndex
    if (typeof index === 'number' && index >= 0) emit('select', index, event.seriesIndex === 1)
  })
  observer = new ResizeObserver(() => chart?.resize())
  observer.observe(host.value)
  system.addEventListener('change', render)
  render()
})
onBeforeUnmount(() => {
  system.removeEventListener('change', render)
  observer?.disconnect()
  chart?.dispose()
})
</script>
<template>
  <div
    ref="host"
    :class="labels ? 'trend-chart' : 'sparkline'"
    aria-hidden="true"
  />
</template>
