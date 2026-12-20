<script setup lang="ts">
import type { EChartsType } from 'echarts/core'
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { ApiError, getOverview, type Overview } from './api'
import { ops, today, type State } from './operations'

const props = defineProps<{ themeKey: string; role: string }>()
const emit = defineEmits<{ sessionExpired: [] }>()

const overview = ref<Overview | null>(null)
const dayCounts = ref<Record<State, number> | null>(null)
const loading = ref(true)
const error = ref(false)
const category = ref<'all' | 'treatments' | 'consultations'>('all')
const chartElement = ref<HTMLElement | null>(null)
const systemTheme = window.matchMedia('(prefers-color-scheme: dark)')
const formatCount = new Intl.NumberFormat('sv-SE')
let chart: EChartsType | undefined
let observer: ResizeObserver | undefined

const bars = computed(() => {
  if (!overview.value) return []
  return [
    { key: 'treatments', name: 'Behandlingar', value: overview.value.treatments },
    { key: 'consultations', name: 'Konsultationer', value: overview.value.consultations },
  ].filter((item) => category.value === 'all' || item.key === category.value)
})

const stats = computed(() => overview.value ? [
  { label: 'Fordon', value: overview.value.vans },
  { label: 'Medarbetare', value: overview.value.staff },
  { label: 'Kunder', value: overview.value.customers },
] : [])
const todayStats = computed(() => dayCounts.value ? [
  { label: 'Kommande i dag', value: dayCounts.value.scheduled },
  { label: 'På väg eller framme', value: dayCounts.value.on_the_way + dayCounts.value.arrived },
  { label: 'Genomförda i dag', value: dayCounts.value.completed },
  { label: 'Avbokade eller uteblivna', value: dayCounts.value.cancelled + dayCounts.value.no_show },
] : [])

async function loadToday() {
  const dates = { first: today(), last: today() }
  try {
    if (props.role === 'accountant') {
      dayCounts.value = (await ops.report(dates)).statuses
    } else {
      const counts: Record<State, number> = { scheduled: 0, on_the_way: 0, arrived: 0, completed: 0, cancelled: 0, no_show: 0 }
      for (const appointment of (await ops.calendar(dates)).appointments) counts[appointment.status]++
      dayCounts.value = counts
    }
  } catch (failure) {
    if (failure instanceof ApiError && failure.status === 401) emit('sessionExpired')
  }
}

async function load() {
  loading.value = true
  error.value = false
  try {
    overview.value = await getOverview()
  } catch (failure) {
    if (failure instanceof ApiError && failure.status === 401) emit('sessionExpired')
    else error.value = true
  } finally {
    loading.value = false
  }
}

async function renderChart() {
  const element = chartElement.value
  if (!element) return
  if (!chart) {
    const { createCatalogueChart } = await import('./catalogue-chart')
    if (chartElement.value !== element || !element.isConnected) return
    if (!chart) {
      chart = createCatalogueChart(element)
      observer = new ResizeObserver(() => chart?.resize())
      observer.observe(element)
    }
  }
  const styles = getComputedStyle(element)
  const line = styles.borderTopColor
  const text = styles.color
  const accent = styles.outlineColor
  const surface = styles.backgroundColor
  chart.setOption({
    animation: !window.matchMedia('(prefers-reduced-motion: reduce)').matches,
    grid: { top: 12, left: 8, right: 38, bottom: 12, containLabel: true },
    tooltip: {
      trigger: 'axis',
      appendTo: element,
      backgroundColor: surface,
      borderColor: line,
      textStyle: { color: text },
      renderMode: 'richText',
    },
    xAxis: { type: 'value', minInterval: 1, min: 0, axisLabel: { color: text }, splitLine: { lineStyle: { color: line } } },
    yAxis: { type: 'category', inverse: true, data: bars.value.map(({ name }) => name), axisLabel: { color: text } },
    series: [{ type: 'bar', data: bars.value.map(({ value }) => value),
      barMaxWidth: 28, itemStyle: { color: accent, borderRadius: [0, 4, 4, 0] } }],
  })
}

watch([bars, chartElement, () => props.themeKey], renderChart, { flush: 'post' })
onMounted(() => {
  systemTheme.addEventListener('change', renderChart)
  void load()
  void loadToday()
})
onBeforeUnmount(() => {
  systemTheme.removeEventListener('change', renderChart)
  observer?.disconnect()
  chart?.dispose()
})
</script>

<template>
  <section aria-labelledby="overview-title">
    <h1 id="overview-title">
      Översikt
    </h1>
    <p
      v-if="loading"
      role="status"
    >
      Hämtar företagets översikt…
    </p>
    <div v-else-if="error">
      <p role="alert">
        Vi kunde inte hämta översikten.
      </p>
      <button
        class="secondary"
        type="button"
        @click="load"
      >
        Försök igen
      </button>
    </div>
    <template v-else-if="overview">
      <dl
        v-if="todayStats.length"
        class="stats"
        aria-label="Dagens bokningar"
      >
        <div
          v-for="stat in todayStats"
          :key="stat.label"
          class="panel stat"
        >
          <dt>{{ stat.label }}</dt>
          <dd>{{ formatCount.format(stat.value) }}</dd>
        </div>
      </dl>
      <dl class="stats">
        <div
          v-for="stat in stats"
          :key="stat.label"
          class="panel stat"
        >
          <dt>{{ stat.label }}</dt>
          <dd>{{ formatCount.format(stat.value) }}</dd>
        </div>
      </dl>
      <section
        class="panel catalogue"
        aria-labelledby="catalogue-title"
      >
        <div class="panel-header">
          <h2 id="catalogue-title">
            Tjänsteutbud
          </h2>
          <label class="mode">
            <span>Tjänstetyp</span>
            <select v-model="category">
              <option value="all">Alla</option>
              <option value="treatments">Behandlingar</option>
              <option value="consultations">Konsultationer</option>
            </select>
          </label>
        </div>
        <div
          ref="chartElement"
          class="catalogue-chart"
          aria-hidden="true"
        />
        <table>
          <thead>
            <tr>
              <th scope="col">
                Typ
              </th>
              <th scope="col">
                Antal
              </th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="item in bars"
              :key="item.key"
            >
              <th scope="row">
                {{ item.name }}
              </th>
              <td>{{ formatCount.format(item.value) }}</td>
            </tr>
          </tbody>
        </table>
      </section>
    </template>
  </section>
</template>
