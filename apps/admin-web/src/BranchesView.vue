<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import { ArrowUpRight, Building2, ChevronDown } from '@lucide/vue'
import { requestAdmin } from './api'
import { t } from './i18n'
import { daysAfter, money, problem, query, today } from './operations'

interface Branch {
  name: string
  local_branch: number
  bookings: number
  completed: number
  cancelled: number
  no_show: number
  booked_ore: number
  vans: number
  staff: number
}

const emit = defineEmits<{ sessionExpired: [] }>()
const branches = ref<Branch[]>([])
const controls = ref({ first: daysAfter(today(), -6), last: today() })
const applied = ref({ ...controls.value })
const selected = ref('')
const busy = ref(false)
const error = ref('')
const dimensions = [
  { key: 'bookings', label: 'Bokningar' },
  { key: 'booked_ore', label: 'Bokat värde' },
  { key: 'completed', label: 'Genomförda' },
  { key: 'cancelled', label: 'Avbokningar' },
] as const
type Dimension = typeof dimensions[number]['key']
const sortBy = ref<Dimension>('bookings')
const visible = computed(() => branches.value.filter((_, index) => !selected.value || String(index) === selected.value)
  .sort((a,b) => b[sortBy.value] - a[sortBy.value]))
const peak = computed(() => Math.max(1, ...visible.value.map(branch => branch[sortBy.value])))
const format = (key: Dimension, value: number) => key === 'booked_ore' ? money(value) : value.toLocaleString('sv-SE')

async function load() {
  busy.value = true
  error.value = ''
  const dates = { ...controls.value }
  try {
    const result = await requestAdmin<{ branches: Branch[] }>('operations/branches?' + query(dates))
    branches.value = result.branches
    applied.value = dates
    selected.value = ''
  } catch (failure) {
    branches.value = []
    error.value = problem(failure, 'Rapporten kunde inte hämtas.', () => emit('sessionExpired'))
  } finally {
    busy.value = false
  }
}
onMounted(load)
</script>

<template>
  <section>
    <h1>{{ t('Företagsjämförelse') }}</h1>
    <form
      class="panel ops-filters"
      @submit.prevent="load"
    >
      <label>{{ t('Från') }}<input
        v-model="controls.first"
        type="date"
        required
      ></label>
      <label>{{ t('Till') }}<input
        v-model="controls.last"
        type="date"
        required
      ></label>
      <label>{{ t('Företag') }}<select v-model="selected">
        <option value="">{{ t('Alla behöriga företag') }}</option>
        <option
          v-for="(branch,index) in branches"
          :key="index"
          :value="String(index)"
        >{{ branch.name }}</option>
      </select></label>
      <button
        class="primary"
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
    <template v-if="visible.length">
      <div class="metrics">
        <button
          v-for="(item,index) in dimensions"
          :key="item.key"
          class="metric"
          :data-color="['green','amber','violet','rose'][index]"
          :aria-pressed="sortBy === item.key"
          @click="sortBy=item.key"
        >
          <span class="metric-label">{{ t(item.label) }} <ChevronDown :size="16" /></span>
          <strong>{{ format(item.key,visible.reduce((sum,branch) => sum + branch[item.key],0)) }}</strong>
        </button>
      </div>
      <div class="panel ops-table-panel">
        <h2>{{ t(dimensions.find(item => item.key === sortBy)!.label) }}</h2>
        <div
          v-for="(branch,index) in visible"
          :key="index"
          class="branch-row"
        >
          <div class="panel-header">
            <h3><Building2 :size="18" />{{ branch.name }}</h3>
            <RouterLink
              v-if="branch.local_branch"
              :to="{name:'reports',query:applied}"
            >
              {{ t('Öppna rapport') }}<ArrowUpRight :size="16" />
            </RouterLink>
            <small v-else>{{ t('Endast sammanställning') }}</small>
          </div>
          <div class="branch-value">
            <div><span :style="{width:100*branch[sortBy]/peak+'%'}" /></div>
            <strong>{{ format(sortBy,branch[sortBy]) }}</strong>
          </div>
          <div class="branch-details">
            <span>{{ t('Personal') }} · {{ branch.staff }}</span>
            <span>{{ t('Fordon') }} · {{ branch.vans }}</span>
            <span>{{ t('Uteblivna') }} · {{ branch.no_show }}</span>
            <span>{{ t('Genomförandegrad') }} · {{ branch.bookings ? Math.round(branch.completed/branch.bookings*100)+'%' : '—' }}</span>
          </div>
        </div>
      </div>
    </template>
  </section>
</template>

<style scoped>
.metric[aria-pressed=true] { outline: 2px solid var(--tone); outline-offset: -2px; }
.branch-row { padding: 22px 0; border-bottom: 1px solid var(--border); }
.branch-row:last-child { border: none; }
.branch-value, .branch-details, h3 { display: flex; align-items: center; gap: 12px; }
h3 { font-weight: 600; font-size: 16px; }
.branch-details, small { color: var(--muted); font-size: 13px; flex-wrap: wrap; }
.branch-value { margin: 16px 0; }
.branch-value div { height: 10px; background: var(--wash); border-radius: 8px; flex: 1; }
.branch-value span { display: block; background: var(--accent); height: 100%; border-radius: inherit; }
</style>
