<script setup lang="ts">
import { t } from './i18n'
import { defineAsyncComponent, computed, onMounted, reactive, ref, watch } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import { canConfigure, daysAfter, money, ops, paymentNames, problem, recordName, statusNames,
  stockholmInput, stockholmLabel, today, type Appointment, type MasterData, type State } from './operations'

const ServiceMap = defineAsyncComponent(() => import('./ServiceMap.vue'))
const showMap = ref(false)
const props = defineProps<{ mode: 'calendar' | 'bookings'; csrfToken: string; role: string }>()
const emit = defineEmits<{ sessionExpired: [] }>()
const route = useRoute()
const filters = reactive({
  first: typeof route.query.first === 'string' ? route.query.first : today(),
  last: typeof route.query.last === 'string' ? route.query.last : daysAfter(today(), 7),
  van: typeof route.query.van === 'string' ? route.query.van : '',
  practitioner: typeof route.query.practitioner === 'string' ? route.query.practitioner : '',
})
const initialStatus = route.query.status
const status = ref<State | ''>(typeof initialStatus === 'string' && Object.hasOwn(statusNames, initialStatus)
  ? initialStatus as State : '')
const data = ref<MasterData | null>(null)
const rows = ref<Appointment[]>([])
const editing = ref<Appointment | null>(null)
const showForm = ref(false)
const bookingEditor = ref<HTMLFormElement | null>(null)
const slots = ref<string[] | null>(null)
const busy = ref(false)
const error = ref('')
const notice = ref('')
const paymentTarget = ref<Appointment | null>(null)
const payment = reactive({ operation: 'paid', channel: 'card' })

function defaults() {
  return {
    customer_id: null as number | null, service_id: null as number | null, practitioner_id: null as number | null,
    van_id: null as number | null, driver_id: null as number | null, address: '',
    latitude: 59.34, longitude: 18.06, starts_at: stockholmInput(new Date(Date.now() + 2 * 3600_000)),
    addons: [] as number[], request_key: window.crypto.randomUUID(),
  }
}
const form = reactive(defaults())
const service = computed(() => data.value?.services.find((item) => item.id === form.service_id))
const eligibleZones = computed(() => data.value?.areas.filter(zone => zone.active
  && (!zone.service_ids?.length || zone.service_ids.includes(form.service_id ?? 0))) ?? [])
const physical = computed(() => service.value?.kind === 'treatment')
const serviceAddons = computed(() => data.value?.addons.filter((item) =>
  item.service_id === form.service_id && (item.active || form.addons.includes(item.id))) ?? [])
const practitioners = computed(() => data.value?.staff.filter((item) =>
  item.active && item.can_practice && (!service.value?.eligible_staff?.length || service.value.eligible_staff.includes(item.id))) ?? [])
const activeDrivers = computed(() => data.value?.staff.filter((item) => item.active && item.can_drive) ?? [])
const customer = computed(() => data.value?.customers.find((item) => String(item.id) === route.query.customer))
const displayed = computed(() => rows.value.filter((row) =>
  (!status.value || row.status === status.value)
  && (typeof route.query.customer !== 'string' || String(row.customer_id) === route.query.customer)))
const grouped = computed(() => {
  const days = new Map<string, Appointment[]>()
  for (const row of displayed.value) {
    const day = stockholmLabel(row.starts_at).slice(0, 10)
    const visits = days.get(day) ?? []
    visits.push(row)
    days.set(day, visits)
  }
  return [...days]
})
const heading = computed(() => props.mode === 'calendar' ? 'Kalender' : 'Bokningar')

async function load() {
  busy.value = true
  error.value = ''
  try {
    const [setup, appointments] = await Promise.all([
      ops.data(),
      ops.calendar({ ...filters, customer: typeof route.query.customer === 'string' ? route.query.customer : '' }),
    ])
    data.value = setup
    rows.value = appointments.appointments
  } catch (failure) {
    error.value = problem(failure, 'Bokningarna kunde inte hämtas.', () => emit('sessionExpired'))
  } finally {
    busy.value = false
  }
}

function open(row: Appointment | null = null) {
  showMap.value = false
  editing.value = row
  showForm.value = true
  paymentTarget.value = null
  slots.value = null
  notice.value = ''
  error.value = ''
  Object.assign(form, defaults(), row ? {
    customer_id: row.customer_id, service_id: row.service_id, practitioner_id: row.practitioner_id,
    van_id: row.van_id, driver_id: row.driver_id, address: row.address ?? '',
    latitude: row.latitude === null ? 59.34 : Number(row.latitude),
    longitude: row.longitude === null ? 18.06 : Number(row.longitude),
    starts_at: stockholmLabel(row.starts_at).replace(' ', 'T'), addons: row.addons.map(({ id }) => id),
  } : customer.value ? { customer_id: customer.value.id } : {})
}

function actions(row: Appointment): State[] {
  const fleet = canConfigure(props.role)
  switch (row.status) {
    case 'scheduled':
      return row.kind === 'treatment'
        ? [...(fleet ? ['on_the_way'] as const : []), 'no_show', 'cancelled']
        : ['completed', 'no_show', 'cancelled']
    case 'on_the_way': return fleet ? ['arrived', 'cancelled'] : ['cancelled']
    case 'arrived': return ['completed', 'no_show', 'cancelled']
    default: return []
  }
}

async function run(work: () => Promise<unknown>, success: string) {
  busy.value = true
  error.value = ''
  notice.value = ''
  try {
    await work()
    notice.value = success
    await load()
    return true
  } catch (failure) {
    error.value = problem(failure, 'Ändringen kunde inte sparas.', () => emit('sessionExpired'))
    return false
  } finally {
    busy.value = false
  }
}

function bookingPayload() {
  return {
    ...form,
    driver_id: physical.value ? form.driver_id : null,
    van_id: physical.value ? form.van_id : null,
    address: physical.value ? form.address : null,
    latitude: physical.value ? form.latitude : null,
    longitude: physical.value ? form.longitude : null,
  }
}

async function findTimes() {
  if (!bookingEditor.value?.reportValidity()) return
  const payload = bookingPayload()
  const appointment = editing.value?.id ?? null
  busy.value = true
  error.value = ''
  slots.value = null
  try {
    const result = await ops.write<{ slots: string[] }>('availability', props.csrfToken,
      { ...payload, appointment_id: appointment })
    if (showForm.value && JSON.stringify(payload) === JSON.stringify(bookingPayload())) slots.value = result.slots
  } catch (failure) {
    error.value = problem(failure, 'Lediga tider kunde inte hämtas.', () => emit('sessionExpired'))
  } finally {
    busy.value = false
  }
}

async function save() {
  const previous = editing.value
  const payload = { ...bookingPayload(), ...(previous ? { version: previous.version } : {}) }
  if (await run(() => ops.write(`appointments${previous ? '/' + previous.id : ''}`, props.csrfToken,
    payload, previous ? 'PUT' : 'POST'), 'Bokningen har sparats.')) showForm.value = false
}

function changeStatus(row: Appointment, target: State) {
  if (target === 'cancelled' && !window.confirm(t('Vill du avboka besöket?'))) return
  void run(() => ops.write(`appointments/${row.id}/status`, props.csrfToken,
    { status: target, version: row.version }), 'Bokningsstatusen har uppdaterats.')
}

async function savePayment() {
  if (!paymentTarget.value) return
  const id = paymentTarget.value.id
  if (await run(() => ops.write(`appointments/${id}/payments`, props.csrfToken, payment),
    'Testbetalningen har sparats.')) paymentTarget.value = null
}

watch(() => route.query.customer, load)
watch(() => JSON.stringify(bookingPayload()), () => { slots.value = null })
onMounted(async () => {
  await load()
  if (route.query.action === 'new' && data.value) open()
})
</script>

<template>
  <section>
    <div class="ops-heading">
      <h1>{{ t(heading) }}</h1>
      <button
        class="primary"
        type="button"
        :disabled="!data || busy"
        @click="open()"
      >
        {{ t('Ny bokning') }}
      </button>
    </div>
    <p v-if="customer">
      {{ customer.display_name }} · <RouterLink :to="{ name: 'bookings' }">{{ t('Visa alla kunder') }}</RouterLink>
    </p>
    <p
      v-if="error"
      role="alert"
    >
      {{ t(error) }}
    </p>
    <p
      v-if="notice"
      role="status"
    >
      {{ t(notice) }}
    </p>
    <form
      v-if="showForm"
      ref="bookingEditor"
      class="panel ops-editor"
      @submit.prevent="save"
    >
      <h2>{{ editing ? t('Ändra bokning') : t('Boka ett besök') }}</h2>
      <div class="ops-form-grid">
        <label>{{ t('Kund') }}<select
          v-model="form.customer_id"
          required
        >
          <option :value="null">{{ t('Välj kund') }}</option>
          <option
            v-for="person in data?.customers.filter(item => item.active)"
            :key="person.id"
            :value="person.id"
          >{{ recordName(person) }}</option>
        </select></label>
        <label>{{ t('Tjänst') }}<select
          v-model="form.service_id"
          required
          @change="form.addons = []; form.practitioner_id = null"
        >
          <option :value="null">{{ t('Välj tjänst') }}</option>
          <option
            v-for="item in data?.services.filter(item => item.active)"
            :key="item.id"
            :value="item.id"
          >{{ recordName(item) }} · {{ item.duration_minutes }} min</option>
        </select></label>
        <label>{{ t('Behandlare') }}<select
          v-model="form.practitioner_id"
          required
        >
          <option :value="null">{{ t('Välj behandlare') }}</option>
          <option
            v-for="item in practitioners"
            :key="item.id"
            :value="item.id"
          >{{ recordName(item) }}</option>
        </select></label>
        <label>{{ t('Starttid (Stockholm)') }}<input
          v-model="form.starts_at"
          type="datetime-local"
          required
        ></label>
        <template v-if="physical">
          <label>{{ t('Fordon') }}<select
            v-model="form.van_id"
            required
          >
            <option :value="null">{{ t('Välj fordon') }}</option>
            <option
              v-for="van in data?.vans.filter(item => item.active)"
              :key="van.id"
              :value="van.id"
            >{{ recordName(van) }}</option>
          </select></label>
          <label>{{ t('Förare') }}<select
            v-model="form.driver_id"
            required
          >
            <option :value="null">{{ t('Välj förare') }}</option>
            <option
              v-for="driver in activeDrivers"
              :key="driver.id"
              :value="driver.id"
            >{{ recordName(driver) }}</option>
          </select></label>
          <label>{{ t('Testadress') }}<input
            v-model="form.address"
            :placeholder="t('Testhållplats 1')"
            maxlength="200"
            required
          ></label>
          <label>{{ t('Latitud') }}<input
            v-model.number="form.latitude"
            type="number"
            step="0.000001"
            required
          ></label>
          <label>{{ t('Longitud') }}<input
            v-model.number="form.longitude"
            type="number"
            step="0.000001"
            required
          ></label>
        </template>
      </div>
      <template v-if="physical">
        <button
          type="button"
          class="secondary"
          :aria-expanded="showMap"
          @click="showMap=!showMap"
        >
          {{ t('Välj besöksplats på kartan') }}
        </button>
        <template v-if="showMap">
          <p>{{ t('Visar aktiva zoner för vald tjänst.') }}</p>
          <ServiceMap
            :zones="eligibleZones"
            :picking="true"
            :pin="Number.isFinite(form.longitude) && Number.isFinite(form.latitude) ? [form.longitude,form.latitude] : undefined"
            @pick="point => { form.longitude = point[0]; form.latitude = point[1] }"
          />
        </template>
      </template>
      <fieldset
        v-if="serviceAddons.length"
        class="ops-fieldset"
      >
        <legend>{{ t('Tillval') }}</legend>
        <label
          v-for="addon in serviceAddons"
          :key="addon.id"
          class="ops-check"
        >
          <input
            v-model="form.addons"
            type="checkbox"
            :value="addon.id"
          >
          {{ addon.name }} · {{ money(addon.price_ore ?? 0) }}
        </label>
      </fieldset>
      <div
        v-if="slots !== null"
        aria-live="polite"
      >
        <p v-if="slots.length === 0">
          {{ t('Inga lediga tider för valt datum och valda resurser.') }}
        </p>
        <template v-else>
          <h3>{{ t('Lediga tider') }} {{ form.starts_at.slice(0, 10) }}</h3>
          <div class="ops-actions">
            <button
              v-for="slot in slots"
              :key="slot"
              type="button"
              class="secondary"
              @click="form.starts_at = slot"
            >
              {{ slot.slice(11) }}
            </button>
          </div>
        </template>
      </div>
      <div class="ops-actions">
        <button
          type="submit"
          class="primary"
          :disabled="busy"
        >
          {{ t('Spara bokning') }}
        </button>
        <button
          type="button"
          class="secondary"
          :disabled="busy"
          @click="findTimes"
        >
          {{ t('Visa lediga tider') }}
        </button>
        <button
          type="button"
          class="secondary"
          @click="showForm = false"
        >
          {{ t('Stäng') }}
        </button>
      </div>
    </form>
    <form
      v-if="paymentTarget"
      class="panel ops-editor"
      @submit.prevent="savePayment"
    >
      <h2>{{ t('Testdeposition') }} {{ money(paymentTarget.deposit_ore) }}</h2>
      <div class="ops-form-grid">
        <label>{{ t('Resultat') }}<select v-model="payment.operation">
          <option value="paid">{{ t('Godkänd') }}</option><option value="declined">{{ t('Nekad') }}</option><option value="refunded">{{ t('Återbetald') }}</option>
        </select></label>
        <label>{{ t('Testmetod') }}<select v-model="payment.channel">
          <option value="card">{{ t('Kort') }}</option><option value="swish">{{ t('Swish') }}</option>
        </select></label>
      </div>
      <div class="ops-actions">
        <button
          class="primary"
          :disabled="busy"
        >
          {{ t('Registrera testbetalning') }}
        </button>
        <button
          class="secondary"
          type="button"
          @click="paymentTarget = null"
        >
          {{ t('Stäng') }}
        </button>
      </div>
    </form>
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
          v-for="item in data?.vans"
          :key="item.id"
          :value="String(item.id)"
        >{{ item.name }}</option>
      </select></label>
      <label>{{ t('Behandlare') }}<select v-model="filters.practitioner">
        <option value="">{{ t('Alla') }}</option>
        <option
          v-for="item in data?.staff.filter(person => person.can_practice)"
          :key="item.id"
          :value="String(item.id)"
        >{{ item.display_name }}</option>
      </select></label>
      <label>{{ t('Status') }}<select v-model="status">
        <option value="">{{ t('Alla') }}</option>
        <option
          v-for="(label, value) in statusNames"
          :key="value"
          :value="value"
        >{{ t(label) }}</option>
      </select></label>
      <button
        class="secondary"
        :disabled="busy"
      >
        {{ t('Visa') }}
      </button>
    </form>
    <p v-if="!busy && displayed.length === 0">
      {{ t('Inga bokningar i urvalet.') }}
    </p>
    <section
      v-for="[day, appointments] in grouped"
      :key="day"
      class="panel ops-table-panel"
    >
      <h2>{{ day }}</h2>
      <article
        v-for="row in appointments"
        :key="row.id"
        class="visit-row"
      >
        <div class="visit-time">
          <strong>{{ stockholmLabel(row.starts_at).slice(11) }}</strong>
          <span>{{ stockholmLabel(row.ends_at).slice(11) }}</span>
        </div>
        <div class="visit-detail">
          <strong>{{ row.customer_name }} · {{ row.service_name }}</strong>
          <span>{{ row.practitioner_name }} · {{ row.van_name ?? t('Digital konsultation') }}</span>
          <span v-if="row.address">{{ row.address }}</span>
          <span v-if="row.payment_status">{{ t(paymentNames[row.payment_status]) }}</span>
        </div>
        <div class="visit-actions">
          <span
            class="visit-status"
            :data-state="row.status"
          >{{ t(statusNames[row.status]) }}</span>
          <div class="ops-actions">
            <button
              v-if="row.status === 'scheduled'"
              class="secondary"
              type="button"
              @click="open(row)"
            >
              {{ t('Ändra') }}
            </button>
            <button
              v-for="target in actions(row)"
              :key="target"
              class="secondary"
              type="button"
              :disabled="busy"
              @click="changeStatus(row, target)"
            >
              {{ target === 'cancelled' ? t('Avboka') : t(statusNames[target]) }}
            </button>
            <button
              v-if="row.deposit_ore && canConfigure(role)"
              class="secondary"
              type="button"
              @click="paymentTarget = row; showForm = false"
            >
              {{ t('Deposition') }}
            </button>
          </div>
        </div>
      </article>
    </section>
  </section>
</template>
