<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { RouterLink } from 'vue-router'
import { daysAfter, deliveryNames, money, ops, problem, query, statusNames, today, type Report, type State } from './operations'

defineProps<{ role: string; csrfToken: string }>()
const emit = defineEmits<{ sessionExpired: [] }>()
const filters = reactive({ first: today(), last: daysAfter(today(), 30), van: '', practitioner: '' })
const applied = ref({ ...filters })
const report = ref<Report | null>(null)
const busy = ref(false)
const error = ref('')
const granularity = ref<'day' | 'week' | 'month'>('day')
const states = Object.keys(statusNames) as State[]
const trend = computed(() => {
  const groups = new Map<string, { first: string; last: string; total: number; counts: Partial<Record<State, number>> }>()
  for (const [day, counts] of Object.entries(report.value?.daily ?? {})) {
    const weekday = new Date(`${day}T12:00:00Z`).getUTCDay() || 7
    const key = granularity.value === 'month' ? day.slice(0, 7) : granularity.value === 'week'
      ? daysAfter(day, 1 - weekday) : day
    const item = groups.get(key) ?? { first: day, last: day, total: 0, counts: {} }
    item.last = day
    for (const state of states) {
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
      <h1>Rapporter</h1>
      <a
        v-if="report"
        class="secondary ops-link"
        :href="`/api/v1/admin/operations/reports.csv?${query(applied)}`"
      >Exportera CSV</a>
    </div>
    <form
      class="panel ops-filters"
      @submit.prevent="load"
    >
      <label>Från<input
        v-model="filters.first"
        type="date"
        required
      ></label>
      <label>Till<input
        v-model="filters.last"
        type="date"
        required
      ></label>
      <label>Fordon<select v-model="filters.van">
        <option value="">Alla</option>
        <option
          v-for="item in report?.van_options"
          :key="item.id"
          :value="String(item.id)"
        >{{ item.name }}</option>
      </select></label>
      <label>Behandlare<select v-model="filters.practitioner">
        <option value="">Alla</option>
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
        Visa rapport
      </button>
    </form>
    <p
      v-if="error"
      role="alert"
    >
      {{ error }}
    </p>
    <template v-if="report">
      <dl class="stats">
        <div class="panel stat">
          <dt>Bokningar</dt><dd>{{ report.total }}</dd>
        </div>
        <div class="panel stat">
          <dt>Genomförda</dt><dd>{{ report.statuses.completed }}</dd>
        </div>
        <div class="panel stat">
          <dt>Avbokningar</dt><dd>{{ rate(report.statuses.cancelled) }}</dd>
        </div>
        <div class="panel stat">
          <dt>Uteblivna</dt><dd>{{ rate(report.statuses.no_show) }}</dd>
        </div>
      </dl>
      <dl class="stats">
        <div class="panel stat">
          <dt>Bokat värde</dt><dd>{{ money(report.booked_ore) }}</dd>
        </div>
        <div class="panel stat">
          <dt>Testdepositioner</dt><dd>{{ money(report.mock_paid_ore) }}</dd>
        </div>
        <div class="panel stat">
          <dt>Teståterbetalningar</dt><dd>{{ money(report.mock_refunded_ore) }}</dd>
        </div>
        <div class="panel stat">
          <dt>Registrerad intäkt</dt><dd class="stat-unavailable">
            Ej tillgänglig
          </dd>
        </div>
      </dl>
      <section class="panel ops-table-panel">
        <div class="ops-heading">
          <h2>Bokningsaktivitet</h2>
          <label class="mode">Gruppera<select v-model="granularity">
            <option value="day">Dag</option><option value="week">Vecka från måndag</option><option value="month">Månad</option>
          </select></label>
        </div>
        <p v-if="!trend.length">
          Inga bokningar i perioden.
        </p>
        <table
          v-else
          class="ops-table"
        >
          <thead><tr><th>Period</th><th>Aktivitet</th><th>Totalt</th></tr></thead>
          <tbody>
            <tr
              v-for="[key, item] in trend"
              :key="key"
            >
              <th scope="row">
                <RouterLink
                  v-if="role !== 'accountant'"
                  :to="{ name: 'bookings', query: { first: item.first, last: item.last, van: applied.van, practitioner: applied.practitioner } }"
                >{{ key }}</RouterLink>
                <span v-else>{{ key }}</span>
              </th>
              <td>
                <div
                  aria-hidden="true"
                  class="report-track"
                >
                  <span
                    v-for="state in states"
                    :key="state"
                    :data-state="state"
                    :style="{ width: `${(item.counts[state] ?? 0) / peak * 100}%` }"
                  />
                </div>
                <span class="report-breakdown">{{ states.filter(state => item.counts[state]).map(state =>
                  `${statusNames[state]} ${item.counts[state]}`).join(' · ') }}</span>
              </td>
              <td>{{ item.total }}</td>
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
          <h2>{{ title }}</h2>
          <p v-if="!Object.keys(groups).length">
            Inga bokningar i perioden.
          </p>
          <table
            v-else
            class="ops-table"
          >
            <thead><tr><th>Namn</th><th>Bokningar</th><th>Bokad tid</th></tr></thead>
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
          <h2>Meddelandekö</h2>
          <p v-if="!report.communications.length">
            Inga köhändelser i perioden.
          </p>
          <dl>
            <div
              v-for="entry in report.communications"
              :key="entry.state"
              class="report-total"
            >
              <dt>{{ deliveryNames[entry.state] }}</dt><dd>{{ entry.count }}</dd>
            </div>
          </dl>
        </section>
      </div>
    </template>
  </section>
</template>
