<script setup lang="ts">
import { computed, nextTick, onMounted, ref } from 'vue'
import { ChevronRight, MapPin, Pencil, Plus, ScanLine, Undo2 } from '@lucide/vue'
import { t } from './i18n'
import { ops, problem, type MasterData, type Point, type RecordRow } from './operations'
import { boundary, colourFor } from './mock-map'
import ServiceMap from './ServiceMap.vue'

const props = defineProps<{csrfToken:string; role:string}>()
const emit = defineEmits<{sessionExpired:[]}>()
const map = ref<InstanceType<typeof ServiceMap>>()
const data = ref<MasterData>()
const mode = ref<'list'|'draw'|'test'>('list')
const selected = ref<RecordRow>()
const name = ref('')
const active = ref(true)
const all = ref(true)
const services = ref<number[]>([])
const points = ref<Point[]>([])
const pin = ref<Point>()
const service = ref<number>()
const result = ref<string[]>()
const busy = ref(false)
const error = ref('')
const saved = ref(false)
const treatments = computed(() => data.value?.services.filter(item => item.kind === 'treatment') ?? [])
const areas = computed(() => data.value?.areas ?? [])
const nameInput = ref<HTMLInputElement>()
const latitude = ref<number>()
const longitude = ref<number>()
const canAdd = computed(() => typeof latitude.value === 'number' && Math.abs(latitude.value) <= 90
  && typeof longitude.value === 'number' && Math.abs(longitude.value) <= 180)

async function load() {
  error.value = ''
  try {
    data.value = await ops.data()
    service.value = treatments.value.find(item => item.active)?.id
  } catch (failure) {
    error.value = problem(failure,'Registret kunde inte hämtas.',() => emit('sessionExpired'))
  }
}

function reset() {
  selected.value = undefined
  pin.value = undefined
  latitude.value = longitude.value = undefined
  result.value = undefined
  mode.value = 'list'
  error.value = ''
  saved.value = false
  void nextTick(() => map.value?.reset())
}

function select(id: number) {
  const area = areas.value.find(item => item.id === id)
  if (!area) return
  selected.value = area
  map.value?.focus(boundary(area))
}

async function draw(area?: RecordRow) {
  error.value = ''
  saved.value = false
  mode.value = 'draw'
  selected.value = area
  points.value = area ? boundary(area).map(([lng,lat]) => [lng,lat]) : []
  name.value = area?.name ?? ''
  active.value = area ? !!area.active : true
  services.value = [...(area?.service_ids ?? [])]
  all.value = !services.value.length
  await nextTick()
  if (area) map.value?.focus(points.value)
  if (window.matchMedia('(min-width: 1051px)').matches) nameInput.value?.focus({preventScroll:true})
}

function pick(point: Point) {
  if (busy.value) return
  error.value = ''
  if (mode.value === 'test') {
    pin.value = point
    ;[longitude.value,latitude.value] = point
    void testPoint()
  } else if (points.value.length < 64) {
    points.value.push(point)
  } else {
    error.value = 'Zonen får ha högst 64 hörn.'
  }
}

function clearTest() {
  if (mode.value === 'test') {
    result.value = undefined
    pin.value = undefined
  }
}

function addManual() {
  if (busy.value || !canAdd.value || longitude.value === undefined || latitude.value === undefined) return
  pick([longitude.value,latitude.value])
  map.value?.focus(mode.value === 'test' ? [pin.value!] : points.value)
  if (mode.value === 'draw') latitude.value = longitude.value = undefined
}

async function testPoint() {
  if (!pin.value || !service.value) return
  busy.value = true
  error.value = ''
  result.value = undefined
  try {
    const response = await ops.write<{areas:{name:string}[]}>('coverage',props.csrfToken,{
      longitude:pin.value[0],latitude:pin.value[1],service_id:service.value,
    })
    result.value = response.areas.map(item => item.name)
  } catch (failure) {
    error.value = problem(failure,'Täckningen kunde inte kontrolleras.',() => emit('sessionExpired'))
  } finally {
    busy.value = false
  }
}

async function save() {
  if (busy.value || points.value.length < 3 || (!all.value && !services.value.length)) return
  const area = selected.value
  busy.value = true
  error.value = ''
  try {
    const response = await ops.write<{id:number}>('records/areas' + (area ? '/' + area.id : ''),props.csrfToken,{
      name:name.value.trim(), active:active.value, boundary:points.value, service_ids:all.value ? [] : services.value,
      ...(area ? {version:area.version} : {}),
    },area ? 'PUT' : 'POST')
    reset()
    saved.value = true
    await load()
    selected.value = areas.value.find(item => item.id === response.id)
    await nextTick()
    map.value?.reset()
  } catch (failure) {
    error.value = problem(failure,'Posten kunde inte sparas.',() => emit('sessionExpired'))
  } finally {
    busy.value = false
  }
}
onMounted(load)
</script>

<template>
  <section>
    <div class="dashboard-heading">
      <div><h1>{{ t('Zoner') }}</h1><p>{{ t('Välj var behandlingar kan bokas.') }}</p></div>
      <div
        v-if="mode === 'list'"
        class="ops-actions"
      >
        <button
          class="secondary map-action"
          :disabled="!data || !service"
          @click="reset(); mode='test'"
        >
          <MapPin :size="17" />{{ t('Testa täckning') }}
        </button>
        <button
          class="primary map-action"
          :disabled="!data"
          @click="draw()"
        >
          <Plus :size="18" />{{ t('Ny zon') }}
        </button>
      </div>
    </div>
    <p
      v-if="saved"
      role="status"
    >
      {{ t('Zonen har sparats.') }}
    </p>
    <p
      v-if="!data && error"
      role="alert"
    >
      {{ t(error) }} <button @click="load">
        {{ t('Försök igen') }}
      </button>
    </p>
    <p
      v-else-if="!data"
      role="status"
    >
      {{ t('Hämtar zoner…') }}
    </p>
    <div
      v-else
      class="map-layout"
    >
      <ServiceMap
        ref="map"
        :zones="areas"
        :selected="selected?.id"
        :draft="mode === 'draw' ? points : undefined"
        :pin="pin"
        :picking="mode !== 'list'"
        @pick="pick"
        @select="select"
        @move="(index,p) => points[index]=p"
      >
        <div
          v-if="mode !== 'list'"
          class="map-inset"
        >
          <MapPin :size="16" />{{ t(mode === 'draw' ? 'Klicka för att lägga till hörn' : 'Välj en plats på kartan') }}
        </div>
      </ServiceMap>
      <section
        v-if="mode === 'list'"
        class="panel map-panel"
      >
        <div class="panel-header">
          <h2>{{ t('Serviceområden') }}</h2>
          <button
            v-if="selected"
            class="icon-btn"
            :title="t('Visa alla')"
            :aria-label="t('Visa alla')"
            @click="reset"
          >
            <ScanLine />
          </button>
        </div>
        <p v-if="!areas.length">
          {{ t('Skapa din första zon för att erbjuda behandlingar.') }}
        </p>
        <button
          v-for="area in areas"
          :key="area.id"
          class="map-row"
          :aria-pressed="selected?.id===area.id"
          @click="select(area.id)"
        >
          <span
            class="map-swatch"
            :style="{background: area.active ? colourFor(area.id) : '#64748b'}"
          />
          <span><strong>{{ area.name }}</strong>
            <small>{{ t(area.active ? 'Aktiv' : 'Inaktiv') }} · {{ area.service_ids?.length
              ? treatments.filter(item => area.service_ids?.includes(item.id)).map(item => item.name).join(', ') : t('Alla behandlingar') }}</small>
          </span>
          <ChevronRight :size="16" />
        </button>
        <button
          v-if="selected"
          class="secondary"
          @click="draw(selected)"
        >
          <Pencil :size="16" />{{ t('Redigera zon') }}
        </button>
        <p>{{ t('Överlappande zoner erbjuder alla behandlingar som någon av dem tillåter.') }}</p>
        <RouterLink
          class="text-link"
          :to="{name:'fleet'}"
        >{{ t('Flotta') }}<ChevronRight :size="16" /></RouterLink>
      </section>
      <form
        v-else
        class="panel map-panel ops-editor zone-form"
        @submit.prevent="mode === 'draw' ? save() : addManual()"
      >
        <h2>{{ t(mode === 'test' ? 'Testa täckning' : selected ? 'Redigera zon' : 'Ny zon') }}</h2>
        <template v-if="mode === 'draw'">
          <label>{{ t('Zonens namn') }}<input
            ref="nameInput"
            v-model="name"
            required
            maxlength="160"
          ></label>
          <p>{{ t('Markera minst tre hörn. Dra punkterna för att justera gränsen.') }}</p>
          <div class="ops-actions">
            <small>{{ points.length }} / 64 {{ t('hörn') }}</small>
            <button
              type="button"
              :disabled="!points.length || busy"
              @click="points.pop()"
            >
              <Undo2 :size="16" />{{ t('Ångra') }}
            </button>
            <button
              type="button"
              :disabled="!points.length || busy"
              @click="points=[]"
            >
              {{ t('Rensa') }}
            </button>
          </div>
          <fieldset class="ops-fieldset">
            <legend>{{ t('Tjänster') }}</legend>
            <label class="ops-check"><input
              v-model="all"
              type="checkbox"
            >{{ t('Alla behandlingar') }}</label>
            <template v-if="!all">
              <label
                v-for="item in treatments"
                :key="item.id"
                class="ops-check"
              >
                <input
                  v-model="services"
                  type="checkbox"
                  :value="item.id"
                  :disabled="!item.active && !services.includes(item.id)"
                >
                {{ item.name }} {{ !item.active ? t('Inaktiv') : '' }}
              </label>
            </template>
          </fieldset>
          <label class="ops-check"><input
            v-model="active"
            type="checkbox"
          >{{ t('Aktiv') }}</label>
        </template>
        <template v-else>
          <label>{{ t('Tjänst') }}<select
            v-model="service"
            :disabled="busy"
            @change="testPoint"
          >
            <option
              v-for="item in treatments.filter(item=>item.active)"
              :key="item.id"
              :value="item.id"
            >{{ item.name }}</option>
          </select></label>
          <p
            v-if="result"
            role="status"
            class="zone-result"
            :class="{outside:!result.length}"
          >
            {{ result.length ? t('Tillgänglig i') + ' ' + result.join(', ') : t('Tjänsten erbjuds inte här.') }}
          </p>
        </template>
        <details :open="mode === 'test'">
          <summary>{{ t('Ange koordinater') }}</summary>
          <label>{{ t('Latitud') }}<input
            v-model.number="latitude"
            type="number"
            min="-90"
            max="90"
            step="0.000001"
            :disabled="busy"
            @input="clearTest"
          ></label>
          <label>{{ t('Longitud') }}<input
            v-model.number="longitude"
            type="number"
            min="-180"
            max="180"
            step="0.000001"
            :disabled="busy"
            @input="clearTest"
          ></label>
          <button
            type="button"
            :disabled="!canAdd || busy"
            @click="addManual"
          >
            {{ t(mode === 'draw' ? 'Lägg till hörn' : 'Testa täckning') }}
          </button>
        </details>
        <p
          v-if="error"
          role="alert"
        >
          {{ t(error) }}
        </p>
        <div class="ops-actions">
          <button
            v-if="mode === 'draw'"
            class="primary"
            :disabled="busy || !name.trim() || points.length < 3 || (!all && !services.length)"
          >
            {{ t('Spara zon') }}
          </button>
          <button
            type="button"
            :disabled="busy"
            @click="reset"
          >
            {{ t('Stäng') }}
          </button>
        </div>
      </form>
    </div>
  </section>
</template>

<style scoped>
.zone-form { margin:0; }
.zone-form > button { justify-self:stretch; }
.zone-form .ops-actions { margin-top:0; }
.zone-form details > * { margin-block:8px; }
.zone-form details label { display:grid; gap:4px; }
.zone-form summary { cursor:pointer; font-weight:500; }
.zone-result { padding:14px; border-radius:12px; background:var(--wash); color:var(--accent); }
.zone-result.outside { background:light-dark(#ffeadf,#533831); color:light-dark(#8e3520,#ffddd4); }
.zone-form [role=alert] { color:light-dark(#8a2424,#ffb5ae); }
</style>
