<script setup lang="ts">
import { t } from './i18n'
import { onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import { ops, problem, type Policy } from './operations'

const props = defineProps<{ csrfToken: string; role: string }>()
const emit = defineEmits<{ sessionExpired: [] }>()
const policy = ref<Policy | null>(null)
const reminders = ref('')
const importing = ref('')
const result = ref<{ row: number; status: string }[] | null>(null)
const saving = ref(false)
const error = ref('')
const status = ref('')
const fields = [
  { key: 'advance_days', label: 'Bokningshorisont i dagar', min: 1, max: 365 },
  { key: 'travel_minutes', label: 'Grundbuffert för resa i minuter', min: 0, max: 120 },
  { key: 'preparation_minutes', label: 'Förberedelse i minuter', min: 0, max: 60 },
  { key: 'parking_minutes', label: 'Parkering i minuter', min: 0, max: 60 },
  { key: 'cleanup_minutes', label: 'Städning i minuter', min: 0, max: 60 },
  { key: 'cancel_hours', label: 'Avbokningsfrist i timmar', min: 0, max: 168 },
  { key: 'reschedule_hours', label: 'Ombokningsfrist i timmar', min: 0, max: 168 },
] as const

async function load() {
  try {
    policy.value = (await ops.data()).policy
    reminders.value = policy.value.reminder_hours.join(', ')
  } catch (failure) {
    error.value = problem(failure, 'Inställningarna kunde inte hämtas.', () => emit('sessionExpired'))
  }
}

async function save() {
  if (!policy.value) return
  saving.value = true
  error.value = ''
  status.value = ''
  try {
    const hours = reminders.value.split(',').map((item) => item.trim()).filter(Boolean).map(Number)
    policy.value = await ops.write<Policy>('policy', props.csrfToken, { ...policy.value, reminder_hours: hours }, 'PUT')
    status.value = 'Bokningsreglerna har sparats.'
  } catch (failure) {
    error.value = problem(failure, 'Reglerna kunde inte sparas.', () => emit('sessionExpired'))
  } finally {
    saving.value = false
  }
}

async function checkImport() {
  error.value = ''
  result.value = null
  saving.value = true
  try {
    const records = importing.value.split(/\r?\n/).filter((row) => row.trim()).map((row) => {
      const [name, email] = row.split(';')
      return { name, email }
    })
    result.value = (await ops.write<{ records: { row: number; status: string }[] }>(
      'import-check', props.csrfToken, { records },
    )).records
  } catch (failure) {
    error.value = problem(failure, 'Testfilen kunde inte kontrolleras.', () => emit('sessionExpired'))
  } finally {
    saving.value = false
  }
}

onMounted(load)
</script>

<template>
  <section>
    <h1>{{ t('Inställningar') }}</h1>
    <nav
      class="ops-inline-nav"
      :aria-label="t('Inställningar')"
    >
      <RouterLink :to="{ name: 'areas' }">{{ t('Serviceområden') }}</RouterLink>
      <RouterLink
        v-if="role === 'owner'"
        :to="{ name: 'appearance' }"
      >{{ t('Utseende') }}</RouterLink>
    </nav>
    <p
      v-if="error"
      role="alert"
    >
      {{ t(error) }}
    </p>
    <p
      v-if="status"
      role="status"
    >
      {{ t(status) }}
    </p>
    <form
      v-if="policy"
      class="panel ops-editor"
      @submit.prevent="save"
    >
      <h2>{{ t('Bokningsregler') }}</h2>
      <div class="ops-form-grid">
        <label
          v-for="field in fields"
          :key="field.key"
        >
          {{ t(field.label) }}
          <input
            v-model.number="policy[field.key]"
            type="number"
            :min="field.min"
            :max="field.max"
            required
          >
        </label>
      </div>
      <p>{{ t('Avboknings- och ombokningsfrister är kundregler. Personalen kan ändra bokningar i administrationen.') }}</p>
      <h2>{{ t('Testbetalningar och meddelanden') }}</h2>
      <div class="ops-form-grid">
        <label>{{ t('Testdeposition i kr') }}<input
          :value="policy.deposit_ore / 100"
          type="number"
          min="0"
          step="0.01"
          @input="policy.deposit_ore = Math.round(Number(($event.target as HTMLInputElement).value) * 100)"
        ></label>
        <label>{{ t('Uteblivandebelopp i kr (simulerad policy)') }}<input
          :value="policy.no_show_fee_ore / 100"
          type="number"
          min="0"
          step="0.01"
          @input="policy.no_show_fee_ore = Math.round(Number(($event.target as HTMLInputElement).value) * 100)"
        ></label>
        <label>{{ t('Påminnelser i timmar före besök') }}<input
          v-model="reminders"
          placeholder="24, 2"
        ></label>
        <label>{{ t('Testkanal') }}<select v-model="policy.notification_channel">
          <option value="email">{{ t('Mejl') }}</option>
          <option value="sms">SMS</option>
        </select></label>
        <label class="ops-check"><input
          v-model="policy.send_review"
          type="checkbox"
        >{{ t('Köa testförfrågan om omdöme') }}</label>
      </div>
      <button
        class="primary"
        :disabled="saving"
      >
        {{ t('Spara regler') }}
      </button>
    </form>
    <section class="panel ops-editor">
      <h2>{{ t('Testintegrationer') }}</h2>
      <p>{{ t('Testmiljön simulerar utskick, depositioner och rutter.') }}</p>
      <RouterLink :to="{ name: 'messages' }">{{ t('Visa meddelandekön') }}</RouterLink>
    </section>
    <form
      class="panel ops-editor"
      @submit.prevent="checkImport"
    >
      <h2>{{ t('Kontrollera kundimport') }}</h2>
      <label>{{ t('Testposter, en rad per kund i formatet namn;mejl') }}<textarea
        v-model="importing"
        rows="4"
        :placeholder="t('Testkund;test@example.test')"
        required
      /></label>
      <button
        class="secondary"
        :disabled="saving"
      >
        {{ t('Kontrollera dubbletter') }}
      </button>
      <ul v-if="result">
        <li
          v-for="row in result"
          :key="row.row"
        >
          {{ t('Rad') }} {{ row.row }} · {{ { valid: t('Giltig'), invalid: t('Ogiltig'), duplicate: t('Dubblett') }[row.status] }}
        </li>
      </ul>
    </form>
  </section>
</template>
