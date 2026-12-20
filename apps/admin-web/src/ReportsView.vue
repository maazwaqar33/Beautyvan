<script setup lang="ts">
import { t } from './i18n'
import { computed, onMounted, reactive, ref } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import { daysAfter, deliveryNames, money, ops, problem, query, statusNames, today, type Report, type State } from './operations'

defineProps<{ role: string; csrfToken: string }>()
const emit = defineEmits<{ sessionExpired: [] }>()
const route = useRoute()
const filters = reactive({
  first: typeof route.query.first === 'string' ? route.query.first : today(),
  last: typeof route.query.last === 'string' ? route.query.last : daysAfter(today(), 30),
  van: typeof route.query.van === 'string' ? route.query.van : '',
  practitioner: typeof route.query.practitioner === 'string' ? route.query.practitioner : '',
})
const applied = ref({ ...filters })
const report = ref<Report | null>(null)
const busy = ref(false)
const error = ref('')
const granularity = ref<'day' | 'week' | 'month'>('day')
const states = Object.keys(statusNames) as State[]
const financialMetrics = [
  { key: 'daily_value_ore', total: 'booked_ore', label: 'Bokat värde' },
  { key: 'daily_paid_ore', total: 'mock_paid_ore', label: 'Testdepositioner' },
  { key: 'daily_refunded_ore', total: 'mock_refunded_ore', label: 'Teståterbetalningar' },
] as const
type Measure = 'total' | State | typeof financialMetrics[number]['key']
const focus = ref<Measure>('total')
if (typeof route.query.status === 'string' && Object.hasOwn(statusNames, route.query.status)) {
  focus.value = route.query.status as State
}
if (route.query.metric === 'value') focus.value = 'daily_value_ore'
const financial = computed(() => financialMetrics.find(item => item.key === focus.value))
const heading = computed(() => financial.value?.label ?? (focus.value === 'total'
  ? 'Bokningsaktivitet' : statusNames[focus.value as State]))
const highlights = computed(() => {
  const data = report.value
  if (!data) return []
  return [
    { key: 'total', label: 'Bokningar', value: data.total },
    { key: 'completed', label: 'Genomförda', value: data.statuses.completed },
    { key: 'cancelled', label: 'Avbokningar', value: rate(data.statuses.cancelled) },
    { key: 'no_show', label: 'Uteblivna', value: rate(data.statuses.no_show) },
  ] as const
})
const visibleStates = computed(() => states.filter(state => focus.value === 'total' || focus.value === state))
const trend = computed(() => {
  const groups = new Map<string, { first: string; last: string; total: number; counts: Partial<Record<State, number>> }>()
  for (const [day, counts] of Object.entries(report.value?.daily ?? {})) {
    const weekday = new Date(`${day}T12:00:00Z`).getUTCDay() || 7
    const key = granularity.value === 'month' ? day.slice(0, 7) : granularity.value === 'week'
      ? daysAfter(day, 1 - weekday) : day
    const item = groups.get(key) ?? { first: day, last: day, total: 0, counts: {} }
    item.last = day
    if (financial.value) {
      item.total += report.value?.[financial.value.key]?.[day] ?? 0
    }
    for (const state of visibleStates.value) {
      item.counts[state] = (item.counts[state] ?? 0) + (counts[state] ?? 0)
      item.total += counts[state] ?? 0
    }
    groups.set(key, item)
  }
  return [...groups]
})
const peak = computed(() => Math.max(1, ...trend.value.map(([, value]) => value.total)))
const rate = (count: number) => report.value?.total
  ? new Intl.NumberFormat('sv-SE', { style: 'percent', maximumFractionDigits: 1 }).format(count / report.value.total)
  : '—'

async function load() {
  busy.value = true
  error.value = ''
  const selected = { ...filters }
  try {
    report.value = await ops.report(selected)
    applied.value = selected
  } catch (failure) {
    error.value = problem(failure, 'Rapporten kunde inte hämtas.', () => emit('sessionExpired'))
  } finally {
    busy.value = false
  }
}

onMounted(load)
</script>

<template>
  <section>
    <div class="ops-heading">
      <h1>{{ t('Rapporter') }}</h1>
      <a
        v-if="report"
        class="secondary ops-link"
        :href="`/api/v1/admin/operations/reports.csv?${query(applied)}`"
      >{{ t('Exportera CSV') }}</a>
    </div>
    <form
      class="panel ops-filters"
      @submit.prevent="load"
    >
      <label>{{ t('Från') }}<input
        v-model="filters.first"
        type="date"
        required
      ></label>
      <label>{{ t('Till') }}<input
        v-model="filters.last"
        type="date"
        required
      ></label>
      <label>{{ t('Fordon') }}<select v-model="filters.van">
        <option value="">{{ t('Alla') }}</option>
        <option
          v-for="item in report?.van_options"
          :key="item.id"
          :value="String(item.id)"
        >{{ item.name }}</option>
      </select></label>
      <label>{{ t('Behandlare') }}<select v-model="filters.practitioner">
        <option value="">{{ t('Alla') }}</option>
        <option
          v-for="item in report?.staff_options"
          :key="item.id"
          :value="String(item.id)"
        >{{ item.name }}</option>
      </select></label>
      <button
        class="secondary"
        :disabled="busy"
      >
        {{ t('Visa rapport') }}
      </button>
    </form>
    <p
      v-if="error"
      role="alert"
    >
      {{ t(error) }}
    </p>
    <template v-if="report">
      <div class="metrics">
        <button
          v-for="(item,index) in highlights"
          :key="item.key"
          class="metric"
          :data-color="['green','violet','rose','amber'][index]"
          :aria-pressed="focus === item.key"
          @click="focus=item.key"
        >
          <span class="metric-label">{{ t(item.label) }}</span>
          <strong>{{ item.value }}</strong>
        </button>
      </div>
      <div class="metrics report-funds">
        <button
          v-for="item in financialMetrics"
          :key="item.key"
          class="panel"
          :aria-pressed="focus === item.key"
          @click="focus=item.key"
        >
          {{ t(item.label) }}<strong>{{ money(report[item.total]) }}</strong>
        </button>
        <div class="panel">
          {{ t('Registrerad intäkt') }}<strong>{{ t('Ej tillgänglig') }}</strong>
        </div>
      </div>
      <section class="panel ops-table-panel">
        <div class="ops-heading">
          <h2>{{ t(heading) }}</h2>
          <label class="mode">{{ t('Gruppera') }}<select v-model="granularity">
            <option value="day">{{ t('Dag') }}</option><option value="week">{{ t('Vecka från måndag') }}</option><option value="month">{{ t('Månad') }}</option>
          </select></label>
        </div>
        <p v-if="!trend.length">
          {{ t('Inga bokningar i perioden.') }}
        </p>
        <table
          v-else
          class="ops-table"
        >
          <thead><tr><th>{{ t('Period') }}</th><th>{{ t('Aktivitet') }}</th><th>{{ t('Totalt') }}</th></tr></thead>
          <tbody>
            <tr
              v-for="[key, item] in trend"
              :key="key"
            >
              <th scope="row">
                <RouterLink
                  v-if="role !== 'accountant'"
                  :to="{ name: 'bookings', query: { first: item.first, last: item.last, van: applied.van, practitioner: applied.practitioner, status: focus === 'total' || financial ? undefined : focus } }"
                >{{ key }}</RouterLink>
                <span v-else>{{ key }}</span>
              </th>
              <td>
                <div
                  aria-hidden="true"
                  class="report-track"
                >
                  <span
                    v-if="financial"
                    :style="{width: item.total / peak * 100 + '%'}"
                  />
                  <span
                    v-for="state in visibleStates"
                    :key="state"
                    :data-state="state"
                    :style="{ width: `${(item.counts[state] ?? 0) / peak * 100}%` }"
                  />
                </div>
                <span class="report-breakdown">{{ visibleStates.filter(state => item.counts[state]).map(state =>
                  `${t(statusNames[state])} ${item.counts[state]}`).join(' · ') }}</span>
              </td>
              <td>{{ financial ? money(item.total) : item.total }}</td>
            </tr>
          </tbody>
        </table>
      </section>
      <div class="ops-cards">
        <section
          v-for="[title, groups] of [['Tjänster', report.services], ['Fordon', report.vans], ['Behandlare', report.practitioners]] as const"
          :key="title"
          class="panel ops-table-panel"
        >
          <h2>{{ t(title) }}</h2>
          <p v-if="!Object.keys(groups).length">
            {{ t('Inga bokningar i perioden.') }}
          </p>
          <table
            v-else
            class="ops-table"
          >
            <thead><tr><th>{{ t('Namn') }}</th><th>{{ t('Bokningar') }}</th><th>{{ t('Bokad tid') }}</th></tr></thead>
            <tbody>
              <tr
                v-for="[name, item] in Object.entries(groups)"
                :key="name"
              >
                <th scope="row">
                  {{ name }}
                </th>
                <td>{{ item.visits }}</td>
                <td>{{ item.minutes }} min</td>
              </tr>
            </tbody>
          </table>
        </section>
        <section class="panel ops-table-panel">
          <h2>{{ t('Meddelandekö') }}</h2>
          <p v-if="!report.communications.length">
            {{ t('Inga köhändelser i perioden.') }}
          </p>
          <dl>
            <div
              v-for="entry in report.communications"
              :key="entry.state"
              class="report-total"
            >
              <dt>{{ t(deliveryNames[entry.state]) }}</dt><dd>{{ entry.count }}</dd>
            </div>
          </dl>
        </section>
      </div>
    </template>
  </section>
</template>
