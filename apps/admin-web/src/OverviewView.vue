<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import {
  ArrowRight, ArrowUpRight, CalendarDays, CalendarCheck2, CalendarX2, CheckCheck, ChevronDown,
  CircleDollarSign, Plus, RefreshCw, Table2, Truck, UsersRound, UserRoundCog,
} from '@lucide/vue'
import { ApiError, getOverview, type Overview } from './api'
import { dateLabel, t } from './i18n'
import { canReport, daysAfter, fromUtc, ops, statusNames, stockholmLabel, today, type Appointment, type Report, type State } from './operations'
import TrendChart from './TrendChart.vue'

const props = defineProps<{ themeKey: string; role: string }>()
const emit = defineEmits<{ sessionExpired: [] }>()
const route = useRoute()
const router = useRouter()
const periods = [
  { days: 7, label: 'Senaste 7 dagarna' }, { days: 14, label: 'Senaste 14 dagarna' },
  { days: 30, label: 'Senaste 30 dagarna' }, { days: -7, label: 'Nästa 7 dagarna' },
]
const period = ref(periods.find(item => String(item.days) === route.query.days)?.days ?? 7)
const dates = ref<string[]>([])
const overview = ref<Overview>()
const upcoming = ref<Appointment[] | null>(null)
const loading = ref(true)
const failed = ref(false)
const category = ref('all')
const tableOpen = ref(false)
const canBook = props.role !== 'accountant'
const financial = canReport(props.role)
const states = Object.keys(statusNames) as State[]
const metrics = [
  { key: 'total', label: 'Bokningar', icon: CalendarCheck2, color: 'green' },
  ...(financial ? [{ key: 'value', label: 'Bokat värde', icon: CircleDollarSign, color: 'amber' }] as const : []),
  { key: 'completed', label: 'Genomförda', icon: CheckCheck, color: 'violet' },
  { key: 'cancelled', label: 'Avbokningar', icon: CalendarX2, color: 'rose' },
] as const
type Metric = typeof metrics[number]['key']
const selected = ref<Metric>('total')
type Day = Record<State, number> & { total: number; value: number }
const rows = ref<Day[]>([])
const split = computed(() => dates.value.length / 2)
const currentDays = computed(() => dates.value.slice(split.value))
const range = computed(() => ({ first: currentDays.value[0], last: currentDays.value.at(-1) }))
const current = computed(() => rows.value.slice(split.value))
const numbers = (key: Metric, previous = false) =>
  (previous ? rows.value.slice(0, split.value) : current.value).map(day => day[key])
const sum = (series: number[]) => series.reduce((a,b) => a+b, 0)
const format = (key: Metric, value: number) => value.toLocaleString('sv-SE', { maximumFractionDigits: 2 }) + (key === 'value' ? ' kr' : '')
const cards = computed(() => metrics.map(item => {
  const values = numbers(item.key)
  const total = sum(values)
  const previous = sum(numbers(item.key, true))
  const change = previous ? Math.round((total - previous) / previous * 100) : null
  return { ...item, total, values, previous, change }
}))
const count = computed(() => sum(numbers('total')))
const segments = computed(() => {
  let offset = 0
  return states.map(state => {
    const value = sum(current.value.map(day => day[state]))
    const start = offset
    offset += count.value ? value / count.value * 100 : 0
    return { state, value, start, end: offset }
  }).filter(item => item.value || ['scheduled','completed','cancelled','no_show'].includes(item.state))
})
const donut = computed(() => count.value
  ? 'conic-gradient(' + segments.value.filter(item => item.value).map(item =>
    'var(--' + item.state + ') ' + item.start + '% ' + item.end + '%').join(',') + ')'
  : 'var(--border)')
const resources = computed(() => overview.value ? [
  { name: 'customers', label: 'Kunder', value: overview.value.customers, icon: UsersRound },
  { name: 'vans', label: 'Fordon', value: overview.value.vans, icon: Truck },
  { name: 'staff', label: 'Personal', value: overview.value.staff, icon: UserRoundCog },
] : [])
const catalogue = computed(() => overview.value ? [
  { key: 'treatments', label: 'Behandlingar', value: overview.value.treatments },
  { key: 'consultations', label: 'Konsultationer', value: overview.value.consultations },
].filter(item => category.value === 'all' || item.key === category.value) : [])

function destination(state?: State, date?: string) {
  return { name: canBook ? 'bookings' : 'reports',
    query: { first: date ?? range.value.first, last: date ?? range.value.last, status: state } }
}

function selectPoint(index: number, previous: boolean) {
  const date = dates.value[index + (previous ? 0 : split.value)]
  const state = selected.value === 'completed' || selected.value === 'cancelled' ? selected.value : undefined
  if (selected.value === 'value') {
    void router.push({ name: 'reports', query: { first: date, last: date, metric: 'value' } })
  } else {
    void router.push(destination(state, date))
  }
}

function aggregate(days: string[], records: Appointment[], report?: Report) {
  const visits = new Map<string, Appointment[]>()
  for (const visit of records) {
    const date = stockholmLabel(visit.starts_at).slice(0,10)
    const bucket = visits.get(date) ?? []
    bucket.push(visit)
    visits.set(date, bucket)
  }
  return days.map(date => {
    const day: Day = { scheduled: 0, completed: 0, on_the_way: 0, arrived: 0, cancelled: 0, no_show: 0, total: 0, value: 0 }
    if (report) {
      if (!Array.isArray(report.daily)) Object.assign(day, report.daily[date])
      day.value = (report.daily_value_ore?.[date] ?? 0) / 100
    } else {
      for (const visit of visits.get(date) ?? []) day[visit.status]++
    }
    day.total = sum(states.map(state => day[state]))
    return day
  })
}

let generation = 0
async function load() {
  const request = ++generation
  loading.value = true
  failed.value = false
  const now = today()
  const length = Math.abs(period.value)
  const first = daysAfter(now, period.value > 0 ? 1 - length * 2 : -length)
  const days = Array.from({length: length * 2}, (_, index) => daysAfter(first, index))
  const filters = { first, last: days[days.length - 1] }
  const [summary, activity, schedule] = await Promise.allSettled([
    getOverview(),
    financial ? ops.report(filters) : ops.calendar(filters),
    canBook ? ops.calendar({ first: now, last: daysAfter(now, 6) }) : Promise.resolve({ appointments: [] }),
  ])
  if (request !== generation) return
  loading.value = false
  for (const result of [summary, activity, schedule]) {
    if (result.status === 'rejected' && result.reason instanceof ApiError && result.reason.status === 401) {
      emit('sessionExpired')
      return
    }
  }
  overview.value = summary.status === 'fulfilled' ? summary.value : undefined
  upcoming.value = schedule.status === 'fulfilled'
    ? schedule.value.appointments.filter(item => item.status === 'scheduled' && fromUtc(item.starts_at) >= new Date()).slice(0,5)
    : null
  if (activity.status === 'fulfilled') {
    const result = activity.value
    dates.value = days
    rows.value = 'appointments' in result ? aggregate(days, result.appointments) : aggregate(days, [], result)
  } else {
    failed.value = true
    rows.value = []
  }
}
watch(period, () => {
  void router.replace({ query: { days: period.value } })
  void load()
})
onMounted(load)
</script>

<template>
  <section class="overview">
    <div class="dashboard-heading">
      <div>
        <h1>{{ t('Översikt') }}</h1>
        <p>{{ dateLabel(today(), { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }) }}</p>
      </div>
      <div class="dashboard-actions">
        <button
          class="icon-btn"
          :aria-label="t('Uppdatera')"
          :title="t('Uppdatera')"
          :disabled="loading"
          @click="load"
        >
          <RefreshCw :size="17" />
        </button>
        <label class="period">
          <CalendarDays :size="17" />
          <select
            v-model="period"
            :aria-label="t('Välj period')"
            :disabled="loading"
          >
            <option
              v-for="item in periods"
              :key="item.days"
              :value="item.days"
            >{{ t(item.label) }}</option>
          </select>
          <ChevronDown :size="15" />
        </label>
        <RouterLink
          v-if="canBook"
          class="primary new-booking"
          :to="{name:'bookings',query:{action:'new'}}"
        >
          <Plus :size="18" />{{ t('Ny bokning') }}
        </RouterLink>
      </div>
    </div>
    <p
      v-if="loading && !rows.length"
      role="status"
    >
      {{ t('Hämtar företagets översikt…') }}
    </p>
    <p
      v-if="failed || (!loading && !overview)"
      role="alert"
    >
      {{ t('Bokningsdata kunde inte hämtas.') }} <button
        class="secondary"
        @click="load"
      >
        {{ t('Försök igen') }}
      </button>
    </p>
    <template v-if="rows.length">
      <div
        class="metrics"
        :aria-busy="loading"
      >
        <RouterLink
          v-for="card in cards"
          :key="card.key"
          class="metric"
          :data-color="card.color"
          :to="card.key === 'value' ? {name:'reports',query:{...range,metric:'value'}} : destination(card.key === 'total' ? undefined : card.key)"
          :title="t('Föregående period') + ' · ' + format(card.key, card.previous)"
        >
          <div class="metric-label">
            <span class="metric-icon"><component
              :is="card.icon"
              :size="19"
            /></span>{{ t(card.label) }}<ArrowUpRight :size="17" />
          </div>
          <strong>{{ format(card.key,card.total) }}</strong>
          <div class="metric-bottom">
            <span v-if="card.change !== null">{{ card.change > 0 ? '+' : '' }}{{ card.change }}%</span>
            <small v-else>{{ t('Tidigare') }} {{ card.previous }}</small>
            <TrendChart
              :values="card.values"
              :theme-key="themeKey"
            />
          </div>
          <span class="sr-only">{{ t('jämfört med föregående period') }}</span>
        </RouterLink>
      </div>
      <div class="board-grid">
        <section class="panel trend-panel">
          <div class="panel-header">
            <h2>{{ t('Bokningstrend') }}</h2>
            <div class="chart-actions">
              <select
                v-model="selected"
                :aria-label="t('Välj mätvärde')"
              >
                <option
                  v-for="card in cards"
                  :key="card.key"
                  :value="card.key"
                >
                  {{ t(card.label) }}
                </option>
              </select>
              <button
                class="icon-btn"
                :aria-expanded="tableOpen"
                :aria-label="t('Visa data')"
                @click="tableOpen=!tableOpen"
              >
                <Table2 :size="17" />
              </button>
            </div>
          </div>
          <div class="legend">
            <span>{{ dateLabel(currentDays[0]) }} – {{ dateLabel(currentDays[currentDays.length-1]) }}</span>
            <span>{{ dateLabel(dates[0]) }} – {{ dateLabel(dates[split-1]) }}</span>
          </div>
          <TrendChart
            v-if="!tableOpen"
            :theme-key="themeKey"
            :labels="currentDays.map(day => dateLabel(day))"
            :values="numbers(selected)"
            :previous="numbers(selected,true)"
            :unit="selected === 'value' ? ' kr' : ''"
            @select="selectPoint"
          />
          <div
            v-else
            class="trend-table"
          >
            <table class="ops-table">
              <thead><tr><th>{{ t('Datum') }}</th><th>{{ t('Aktuell period') }}</th><th>{{ t('Föregående period') }}</th></tr></thead>
              <tbody>
                <tr
                  v-for="(date,index) in currentDays"
                  :key="date"
                >
                  <th>{{ dateLabel(date) }}</th>
                  <td>
                    <button @click="selectPoint(index,false)">
                      {{ format(selected,current[index][selected]) }}
                    </button>
                  </td>
                  <td>
                    <button @click="selectPoint(index,true)">
                      {{ format(selected,rows[index][selected]) }}
                    </button>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>
        <section class="panel status-panel">
          <div class="panel-header">
            <h2>{{ t('Bokningsstatus') }}</h2>
            <RouterLink
              :to="destination()"
              :aria-label="t('Alla bokningar')"
            ><ArrowUpRight :size="18" /></RouterLink>
          </div>
          <RouterLink
            class="status-ring"
            :style="{background:donut}"
            :to="destination()"
          >
            <span><strong>{{ count }}</strong>{{ t('Totalt') }}</span>
          </RouterLink>
          <div class="status-list">
            <RouterLink
              v-for="segment in segments"
              :key="segment.state"
              :to="destination(segment.state)"
            >
              <i :style="{background:'var(--'+segment.state+')'}" />{{ t(statusNames[segment.state]) }}<strong>{{ segment.value }}</strong>
            </RouterLink>
          </div>
        </section>
      </div>
    </template>
    <div class="board-grid">
      <section
        v-if="canBook"
        class="panel schedule"
      >
        <div class="panel-header">
          <h2>{{ t('Kommande besök') }}</h2>
          <RouterLink :to="{name:'calendar',query:{first:today(),last:daysAfter(today(),6),status:'scheduled'}}">{{ t('Visa kalender') }}<ArrowRight :size="16" /></RouterLink>
        </div>
        <p
          v-if="!loading && !upcoming"
          role="alert"
        >
          {{ t('Bokningsdata kunde inte hämtas.') }}
        </p>
        <p v-else-if="!upcoming?.length && !loading">
          {{ t('Inga kommande besök de närmaste 7 dagarna.') }}
        </p>
        <RouterLink
          v-for="item in upcoming"
          :key="item.id"
          class="next-visit"
          :to="destination('scheduled',stockholmLabel(item.starts_at).slice(0,10))"
        >
          <span><strong>{{ stockholmLabel(item.starts_at).slice(11) }}</strong><small>{{ dateLabel(stockholmLabel(item.starts_at).slice(0,10)) }}</small></span>
          <span><strong>{{ item.customer_name }}</strong><small>{{ item.service_name }}</small></span>
          <span>{{ item.van_name ?? t('Digital konsultation') }}</span>
          <ArrowUpRight :size="16" />
        </RouterLink>
      </section>
      <section
        v-if="overview"
        class="panel catalogue"
      >
        <div class="panel-header">
          <h2>{{ t('Tjänsteutbud') }}</h2>
          <select
            v-model="category"
            :aria-label="t('Tjänstetyp')"
          >
            <option value="all">
              {{ t('Alla') }}
            </option>
            <option value="treatments">
              {{ t('Behandlingar') }}
            </option>
            <option value="consultations">
              {{ t('Konsultationer') }}
            </option>
          </select>
        </div>
        <table>
          <thead class="sr-only">
            <tr><th>{{ t('Typ') }}</th><th>{{ t('Antal') }}</th></tr>
          </thead>
          <tbody>
            <tr
              v-for="item in catalogue"
              :key="item.key"
            >
              <th scope="row">
                {{ t(item.label) }}
              </th><td>{{ item.value }}</td>
            </tr>
          </tbody>
        </table>
        <RouterLink
          v-if="canBook"
          class="text-link"
          :to="{name:'services'}"
        >{{ t('Tjänster') }}<ArrowRight :size="16" /></RouterLink>
      </section>
    </div>
    <div
      v-if="canBook && overview"
      class="resource-links"
    >
      <RouterLink
        v-for="item in resources"
        :key="item.name"
        class="panel"
        :to="{name:item.name}"
      >
        <component
          :is="item.icon"
          :size="20"
        />{{ t(item.label) }}<strong>{{ item.value }}</strong><ArrowUpRight :size="16" />
      </RouterLink>
    </div>
  </section>
</template>
