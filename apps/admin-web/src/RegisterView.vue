<script setup lang="ts">
import { t } from './i18n'
import { computed, onMounted, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'
import HoursEditor from './HoursEditor.vue'
import { canConfigure, money, ops, problem, recordName, type Entity, type Hours, type MasterData, type RecordRow } from './operations'

const props = defineProps<{ entity: Entity; csrfToken: string; role: string }>()
const emit = defineEmits<{ sessionExpired: [] }>()
const data = ref<MasterData | null>(null)
const entity = ref<Entity>(props.entity)
const filter = ref('')
const includeArchived = ref(false)
const form = ref<Record<string, string | number | boolean | number[] | null>>({})
const hours = ref<Hours>(defaultHours())
const editing = ref<RecordRow | null>(null)
const showForm = ref(false)
const busy = ref(false)
const error = ref('')
const saved = ref('')
const labels = {
  categories: 'Kategorier', services: 'Tjänster', addons: 'Tillval',
  staff: 'Personal', vans: 'Fordon', customers: 'Kunder', areas: 'Serviceområden',
}
const serviceTabs = ['services', 'categories', 'addons'] as const
const canEdit = computed(() => entity.value === 'customers' || canConfigure(props.role))
const useHours = computed(() => entity.value === 'staff' || entity.value === 'vans')
const rows = computed(() => (data.value?.[entity.value] ?? []).filter((row) =>
  (includeArchived.value || row.active) && recordName(row).toLocaleLowerCase().includes(filter.value.toLocaleLowerCase())))

interface Field {
  key: string
  label: string
  type?: string
  lookup?: Entity
  optional?: boolean
  min?: number
  max?: number
  unit?: number
}
const fields = computed<Field[]>(() => {
  const name = ['customers', 'staff'].includes(entity.value) ? 'display_name' : 'name'
  const extras: Record<Entity, Field[]> = {
    categories: [],
    services: [
      { key: 'kind', label: 'Besökstyp', type: 'kind' },
      { key: 'category_id', label: 'Kategori', lookup: 'categories', optional: true },
      { key: 'duration_minutes', label: 'Längd i minuter', type: 'number', min: 5, max: 480 },
      { key: 'price_ore', label: 'Pris i kr', type: 'number', min: 0, unit: 100 },
      { key: 'vat_basis_points', label: 'Moms i procent', type: 'number', min: 0, max: 25, unit: 100, optional: true },
    ],
    addons: [
      { key: 'service_id', label: 'Tjänst', lookup: 'services' },
      { key: 'duration_minutes', label: 'Extra minuter', type: 'number', min: 0, max: 180 },
      { key: 'price_ore', label: 'Pris i kr', type: 'number', min: 0, unit: 100 },
    ],
    staff: [{ key: 'can_practice', label: 'Kan behandla', type: 'checkbox' }, { key: 'can_drive', label: 'Kan köra', type: 'checkbox' }],
    vans: [],
    customers: [
      { key: 'email', label: 'Testmejl', type: 'email', optional: true },
      { key: 'phone', label: 'Testtelefon', type: 'tel', optional: true },
      { key: 'marketing', label: 'Marknadsföringssamtycke', type: 'checkbox' },
    ],
    areas: [
      { key: 'south', label: 'Sydlig latitud', type: 'number', min: -90, max: 90 },
      { key: 'north', label: 'Nordlig latitud', type: 'number', min: -90, max: 90 },
      { key: 'west', label: 'Västlig longitud', type: 'number', min: -180, max: 180 },
      { key: 'east', label: 'Östlig longitud', type: 'number', min: -180, max: 180 },
    ],
  }
  return [{ key: name, label: 'Namn' }, ...extras[entity.value], { key: 'active', label: 'Aktiv', type: 'checkbox' }]
})

function defaultHours(): Hours {
  return { days: [1, 2, 3, 4, 5], open: '08:00', close: '17:00', breakStart: null, breakEnd: null, closedDates: [] }
}

async function load() {
  error.value = ''
  busy.value = true
  try {
    data.value = await ops.data()
  } catch (failure) {
    error.value = problem(failure, 'Registret kunde inte hämtas.', () => emit('sessionExpired'))
  } finally {
    busy.value = false
  }
}

function changeEntity(next: Entity) {
  entity.value = next
  showForm.value = false
  filter.value = ''
  saved.value = ''
  error.value = ''
}

function open(row: RecordRow | null = null) {
  const entry: Record<string, unknown> = row ? { ...row } : {}
  const defaults: Record<string, number | string | boolean | null> = {
    active: true, kind: 'treatment', duration_minutes: 30, price_ore: 0,
    can_practice: true, can_drive: false, marketing: false,
    south: 59.2, north: 59.44, west: 17.78, east: 18.26,
  }
  form.value = Object.fromEntries(fields.value.map((field) => {
    const value = entry[field.key] ?? defaults[field.key] ?? null
    if (field.type === 'checkbox') return [field.key, Boolean(value)]
    return [field.key, typeof value === 'number' || typeof value === 'string' ? value : null]
  }))
  if (entity.value === 'services') form.value.eligible_staff = [...(row?.eligible_staff ?? [])]
  hours.value = row?.schedule ? JSON.parse(JSON.stringify(row.schedule)) : defaultHours()
  editing.value = row
  showForm.value = true
  saved.value = ''
  error.value = ''
}

function valueFor(field: Field) {
  const value = form.value[field.key]
  if (value === null || value === undefined) return ''
  return field.unit ? Number(value) / field.unit : String(value)
}

function update(field: Field, event: Event) {
  const target = event.target as HTMLInputElement | HTMLSelectElement
  if (field.type === 'checkbox') form.value[field.key] = (target as HTMLInputElement).checked
  else if (field.lookup || field.type === 'number') {
    form.value[field.key] = target.value === '' ? null
      : field.unit ? Math.round(Number(target.value) * field.unit) : Number(target.value)
  } else form.value[field.key] = target.value
}

function details(row: RecordRow): string {
  if (row.price_ore !== undefined && row.duration_minutes !== undefined) {
    return `${row.duration_minutes} min · ${money(row.price_ore)}`
  }
  if (row.schedule) return `${row.schedule.open}–${row.schedule.close} · ${row.schedule.days.length} ${t('dagar/vecka')}`
  if (entity.value === 'customers') return [row.email, row.phone].filter(Boolean).join(' · ')
  if (entity.value === 'areas') return `${Number(row.south)}–${Number(row.north)}° N · ${Number(row.west)}–${Number(row.east)}° ${t('Ö')}`
  return ''
}

async function save() {
  const row = editing.value
  const payload = {
    ...form.value,
    ...(useHours.value ? { schedule: hours.value } : {}),
    ...(row ? { version: row.version } : {}),
  }
  error.value = ''
  busy.value = true
  try {
    await ops.write(`records/${entity.value}${row ? '/' + row.id : ''}`, props.csrfToken, payload, row ? 'PUT' : 'POST')
    showForm.value = false
    saved.value = 'Posten har sparats.'
    await load()
  } catch (failure) {
    error.value = problem(failure, 'Posten kunde inte sparas.', () => emit('sessionExpired'))
  } finally {
    busy.value = false
  }
}

watch(() => props.entity, changeEntity)
onMounted(load)
</script>

<template>
  <section>
    <div class="ops-heading">
      <h1>{{ t(labels[entity]) }}</h1>
      <button
        v-if="canEdit && data && !showForm"
        class="primary"
        type="button"
        @click="open()"
      >
        {{ t('Ny post') }}
      </button>
    </div>
    <div
      v-if="serviceTabs.includes(props.entity as typeof serviceTabs[number])"
      class="ops-tabs"
      :aria-label="t('Tjänsteregister')"
    >
      <button
        v-for="tab in serviceTabs"
        :key="tab"
        :aria-pressed="entity === tab"
        type="button"
        @click="changeEntity(tab)"
      >
        {{ t(labels[tab]) }}
      </button>
    </div>
    <p
      v-if="error"
      role="alert"
    >
      {{ t(error) }}
    </p>
    <p
      v-if="saved"
      role="status"
    >
      {{ t(saved) }}
    </p>
    <button
      v-if="!data && error"
      class="secondary"
      type="button"
      @click="load"
    >
      {{ t('Försök igen') }}
    </button>
    <form
      v-if="showForm"
      class="panel ops-editor"
      @submit.prevent="save"
    >
      <h2>{{ editing ? t('Redigera post') : t('Ny post') }}</h2>
      <div class="ops-form-grid">
        <label
          v-for="field in fields"
          :key="field.key"
          :class="{ 'ops-check': field.type === 'checkbox' }"
        >
          <span>{{ t(field.label) }}</span>
          <select
            v-if="field.lookup || field.type === 'kind'"
            :value="valueFor(field)"
            :required="!field.optional"
            @change="update(field, $event)"
          >
            <option
              v-if="field.lookup"
              value=""
            >{{ t('Välj eller lämna tomt') }}</option>
            <option
              v-if="field.type === 'kind'"
              value="treatment"
            >{{ t('Fysiskt besök') }}</option>
            <option
              v-if="field.type === 'kind'"
              value="consultation"
            >{{ t('Digital konsultation') }}</option>
            <option
              v-for="item in field.lookup ? data?.[field.lookup] : []"
              :key="item.id"
              :value="item.id"
            >{{ recordName(item) }}</option>
          </select>
          <input
            v-else-if="field.type === 'checkbox'"
            type="checkbox"
            :checked="Boolean(form[field.key])"
            @change="update(field, $event)"
          >
          <input
            v-else
            :type="field.type ?? 'text'"
            :value="valueFor(field)"
            :step="field.type === 'number' ? field.unit ? 0.01 : entity === 'areas' ? 0.000001 : 1 : undefined"
            :required="!field.optional"
            :min="field.min"
            :max="field.max"
            @input="update(field, $event)"
          >
        </label>
      </div>
      <fieldset
        v-if="entity === 'services'"
        class="ops-fieldset"
      >
        <legend>{{ t('Behöriga behandlare') }}</legend>
        <p>{{ t('Utan val kan alla aktiva behandlare bokas.') }}</p>
        <label
          v-for="staff in data?.staff.filter(person => person.can_practice)"
          :key="staff.id"
          class="ops-check"
        >
          <input
            v-model="form.eligible_staff"
            type="checkbox"
            :value="staff.id"
          >
          {{ recordName(staff) }}
        </label>
      </fieldset>
      <HoursEditor
        v-if="useHours"
        v-model="hours"
      />
      <div class="ops-actions">
        <button
          class="primary"
          type="submit"
          :disabled="busy"
        >
          {{ t('Spara') }}
        </button>
        <button
          class="secondary"
          type="button"
          @click="showForm = false"
        >
          {{ t('Stäng') }}
        </button>
      </div>
    </form>
    <div
      v-if="data"
      class="panel ops-table-panel"
    >
      <div class="ops-filters">
        <label>{{ t('Sök på namn') }}<input v-model="filter"></label>
        <label class="ops-check"><input
          v-model="includeArchived"
          type="checkbox"
        >{{ t('Visa inaktiva') }}</label>
      </div>
      <p v-if="!rows.length">
        {{ t('Inga poster matchar urvalet.') }}
      </p>
      <table
        v-else
        class="ops-table"
      >
        <thead><tr><th>{{ t('Namn') }}</th><th>{{ t('Information') }}</th><th>{{ t('Status') }}</th><th>{{ t('Åtgärder') }}</th></tr></thead>
        <tbody>
          <tr
            v-for="row in rows"
            :key="row.id"
          >
            <th scope="row">
              {{ recordName(row) }}
            </th>
            <td>{{ details(row) }}</td>
            <td>{{ row.active ? t('Aktiv') : t('Inaktiv') }}</td>
            <td class="ops-actions">
              <button
                v-if="canEdit"
                class="secondary"
                type="button"
                @click="open(row)"
              >
                {{ t('Redigera') }}
              </button>
              <RouterLink
                v-if="entity === 'customers'"
                :to="{ name: 'bookings', query: { customer: row.id } }"
              >{{ t('Besök') }}</RouterLink>
              <a
                v-if="entity === 'customers' && canConfigure(role)"
                :href="`/api/v1/admin/operations/customers/${row.id}/export`"
              >{{ t('Kundexport') }}</a>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
</template>
