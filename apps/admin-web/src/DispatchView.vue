<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import { ArrowRight, ChevronRight, Clock3, MapPinned, Pause, Play, RotateCcw, StepForward, Truck } from '@lucide/vue'
import { t } from './i18n'
import { fromUtc, ops, problem, stockholmLabel, type Journey, type Point, type RecordRow } from './operations'
import ServiceMap from './ServiceMap.vue'
import { colourFor, type MapRoute } from './mock-map'

interface Trip extends MapRoute {
  driver: string
  district: string
  eta: number
  booking?: Journey
}

const props = defineProps<{ csrfToken: string; role: string }>()
const emit = defineEmits<{ sessionExpired: [] }>()
const map = ref<InstanceType<typeof ServiceMap>>()
const journeys = ref<Journey[]>([])
const zones = ref<RecordRow[]>([])
const showZones = ref(true)
const demo = ref(true)
const playing = ref(!window.matchMedia('(prefers-reduced-motion: reduce)').matches)
const selection = ref(1)
const loading = ref(true)
const busy = ref(false)
const error = ref('')
const now = ref(Date.now())
const demoUpdated = ref(now.value)
const samples: Trip[] = [
  { id:1, name:'Demo Van 01', driver:'Mika Lind', district:'Vasastan', color:'#116a58', progress:32, eta:18,
    path:[[18.002,59.366],[18.014,59.363],[18.022,59.361],[18.032,59.357],[18.041,59.354],
      [18.049,59.349],[18.055,59.345],[18.063,59.341],[18.073,59.341]] },
  { id:2, name:'Demo Van 02', driver:'Alex Berg', district:'Södermalm', color:'#7944a6', progress:56, eta:14,
    path:[[18.149,59.309],[18.134,59.308],[18.12,59.305],[18.106,59.308],[18.094,59.31],
      [18.082,59.315],[18.067,59.318],[18.054,59.319],[18.048,59.314]] },
  { id:3, name:'Demo Van 03', driver:'Kim Ek', district:'Kungsholmen', color:'#ac551e', progress:100, eta:0,
    path:[[17.959,59.344],[17.977,59.342],[17.994,59.337],[18.009,59.334],[18.035,59.334]] },
]
const progress = ref(samples.map(item => item.progress))

function bookingTrip(journey: Journey): Trip {
  const lng = Number(journey.longitude)
  const lat = Number(journey.latitude)
  const origin: Point = [lng - .046, lat + .018]
  return {
    id:journey.appointment_id, name:journey.van, driver:journey.driver, district:journey.area,
    color:colourFor(journey.van_id), progress:Number(journey.progress), eta:Number(journey.eta_minutes),
    path:[origin,[lng-.034,lat+.011],[lng-.024,lat+.01],[lng-.019,lat+.005],[lng,lat]], booking:journey,
  }
}
const demoTrips = computed(() => samples.map((trip,index) => ({
  ...trip, progress:progress.value[index],
  eta:Math.ceil(trip.eta * (100-progress.value[index]) / Math.max(1,100-trip.progress)),
})))
const active = computed(() => journeys.value.filter(journey => fromUtc(journey.valid_until).getTime() > now.value))
const trips = computed(() => demo.value ? demoTrips.value : active.value.map(bookingTrip))
const current = computed(() => trips.value.find(trip => trip.id === selection.value) ?? trips.value[0])
const moving = computed(() => trips.value.filter(trip => trip.progress < 100))
const demoEnded = computed(() => progress.value.every(value => value === 100))

function arrive(id:number) {
  progress.value[id-1] = 100
  demoUpdated.value = Date.now()
  if (demoEnded.value) playing.value = false
}
function step() {
  demoUpdated.value = Date.now()
  progress.value = progress.value.map(value => Math.min(100,value+5))
  if (demoEnded.value) playing.value = false
}
function replay() {
  demoUpdated.value = Date.now()
  progress.value = samples.map(item => item.progress)
  playing.value = true
  selection.value = 1
  map.value?.reset()
}
async function switchMode(value:boolean) {
  demo.value = value
  selection.value = trips.value[0]?.id ?? 0
  await nextTick()
  map.value?.reset()
}
function focus(id:number) {
  selection.value = id
  if (current.value) map.value?.focus(current.value.path)
}

let generation = 0
async function load() {
  const request = ++generation
  try {
    const response = await ops.fleet()
    if (request !== generation) return
    journeys.value = response.journeys
    if (loading.value && active.value.length) await switchMode(false)
    if (!busy.value) error.value = ''
  } catch (failure) {
    if (request !== generation) return
    journeys.value = []
    error.value = problem(failure, 'Rutterna kunde inte hämtas.', () => emit('sessionExpired'))
  } finally {
    if (request === generation) loading.value = false
  }
}

async function advance(journey:Journey, arrive=false) {
  busy.value = true
  error.value = ''
  try {
    if (arrive) {
      await ops.write('appointments/'+journey.appointment_id+'/status',props.csrfToken,
        {version:journey.version,status:'arrived'})
    } else {
      await ops.write('fleet/'+journey.appointment_id+'/advance',props.csrfToken)
    }
    await load()
  } catch (failure) {
    error.value = problem(failure,'Rutten kunde inte uppdateras.',() => emit('sessionExpired'))
  } finally {
    busy.value = false
  }
}

let poll: number | undefined
let timer: number | undefined
onMounted(async () => {
  poll = window.setInterval(load,15000)
  timer = window.setInterval(() => {
    now.value = Date.now()
    if (playing.value && demo.value && !document.hidden) step()
  },4000)
  await load()
  try {
    zones.value = (await ops.data()).areas.filter(item=>item.active)
  } catch (failure) {
    error.value = problem(failure,'Registret kunde inte hämtas.',() => emit('sessionExpired'))
  }
})
onBeforeUnmount(() => {
  window.clearInterval(poll)
  window.clearInterval(timer)
})
</script>

<template>
  <section>
    <div class="dashboard-heading">
      <div>
        <h1>{{ t('Flotta') }}</h1>
        <p>{{ t('Simulerade positioner och ankomsttider') }}</p>
      </div>
      <div class="ops-actions">
        <RouterLink
          class="map-action secondary"
          :to="{name:'areas'}"
        ><MapPinned :size="18" />{{ t('Zoner') }}</RouterLink>
        <RouterLink
          class="map-action primary"
          :to="{name:'bookings'}"
        >{{ t('Öppna bokningar') }}<ArrowRight :size="16" /></RouterLink>
      </div>
    </div>
    <div class="panel-header fleet-toolbar">
      <div class="ops-tabs">
        <button
          :aria-pressed="demo"
          @click="switchMode(true)"
        >
          {{ t('Demorutter') }}
        </button>
        <button
          :aria-pressed="!demo"
          @click="switchMode(false)"
        >
          {{ t('Bokningsrutter') }} · {{ active.length }}
        </button>
      </div>
      <div
        v-if="demo"
        class="ops-actions"
      >
        <button
          class="map-action"
          :disabled="demoEnded"
          @click="playing=!playing"
        >
          <component
            :is="playing ? Pause : Play"
            :size="15"
          />{{ t(playing ? 'Pausa' : 'Spela') }}
        </button>
        <button
          class="map-action"
          :disabled="demoEnded"
          @click="playing=false;step()"
        >
          <StepForward :size="15" />{{ t('Nästa steg') }}
        </button>
        <button
          class="icon-btn"
          :aria-label="t('Starta om')"
          :title="t('Starta om')"
          @click="replay"
        >
          <RotateCcw />
        </button>
      </div>
    </div>
    <p
      v-if="error"
      role="alert"
    >
      {{ t(error) }}
    </p>
    <p
      v-if="loading"
      role="status"
    >
      {{ t('Hämtar rutter…') }}
    </p>
    <div
      v-else
      class="map-layout"
    >
      <ServiceMap
        ref="map"
        :zones="showZones ? zones : []"
        :routes="trips"
        :current-route="current?.id"
        @route="focus"
      >
        <label class="map-inset"><input
          v-model="showZones"
          type="checkbox"
        >{{ t('Visa zoner') }}</label>
      </ServiceMap>
      <div class="panel map-panel">
        <div class="panel-header">
          <h2><Truck :size="20" />{{ t('Fordon') }} · {{ trips.length }}</h2>
          <span class="visit-status">{{ moving.length }} {{ t('På väg') }}</span>
        </div>
        <template v-if="current">
          <button
            v-for="trip in trips"
            :key="trip.id"
            class="map-row"
            :aria-pressed="current.id===trip.id"
            @click="focus(trip.id)"
          >
            <span
              class="map-swatch"
              :style="{background:trip.color}"
            />
            <span><strong>{{ trip.name }}</strong><small>{{ trip.driver }} · {{ trip.district }}</small></span>
            <span>{{ trip.progress === 100 ? t('Framme') : trip.eta+' min' }}</span>
            <ChevronRight :size="16" />
          </button>
          <section class="trip-detail">
            <h2>{{ current.name }}</h2>
            <p>{{ current.driver }} · {{ current.district }}</p>
            <div class="panel-header">
              <span><Clock3 :size="16" />{{ t('Ankomst') }}</span>
              <strong>{{ current.progress===100 ? t('Framme') : current.eta+' min' }}</strong>
            </div>
            <progress
              :value="current.progress"
              max="100"
              :style="{accentColor:current.color}"
              :aria-label="t('Simulerad rutt')"
            />
            <small>{{ current.progress }}% · {{ t('Uppdaterad') }} {{ current.booking
              ? stockholmLabel(current.booking.updated_at) : new Date(demoUpdated).toLocaleTimeString('sv-SE',{timeZone:'Europe/Stockholm'}) }}</small>
            <template v-if="current.booking">
              <RouterLink
                class="text-link"
                :to="{name:'calendar',query:{van:current.booking.van_id,
                                             first:stockholmLabel(current.booking.starts_at).slice(0,10),last:stockholmLabel(current.booking.starts_at).slice(0,10)}}"
              >
                {{ t('Visa kalender') }}<ArrowRight :size="16" />
              </RouterLink>
              <button
                :disabled="busy || current.progress>=95"
                @click="advance(current.booking)"
              >
                {{ t('Simulera nästa position') }}
              </button>
              <button
                class="primary"
                :disabled="busy"
                @click="advance(current.booking,true)"
              >
                {{ t('Markera framme') }}
              </button>
            </template>
            <button
              v-else-if="current.progress<100"
              class="secondary"
              @click="arrive(current.id)"
            >
              {{ t('Simulera ankomst') }}
            </button>
            <button
              v-else
              class="secondary"
              @click="replay"
            >
              {{ t('Starta om') }}
            </button>
          </section>
        </template>
        <template v-else>
          <p>{{ t('Inga aktiva simulerade rutter.') }}</p>
          <p>{{ t('Aktiva simulerade rutter. Starta rutten med statusen På väg i bokningen.') }}</p>
        </template>
      </div>
    </div>
  </section>
</template>

<style scoped>
.fleet-toolbar { margin-bottom:16px; }
.trip-detail { display:grid; gap:9px; margin-top:auto; padding-top:18px; border-top:1px solid var(--border); }
.trip-detail span { display:flex; align-items:center; gap:6px; }
.trip-detail progress { width:100%; height:12px; }
.trip-detail small { margin-bottom:6px; }
.fleet-toolbar .map-action { min-height:38px; padding:6px 12px; }
</style>
