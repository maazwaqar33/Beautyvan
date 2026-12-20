<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import { ops, problem, stockholmLabel, type Journey } from './operations'

const props = defineProps<{ csrfToken: string; role: string }>()
const emit = defineEmits<{ sessionExpired: [] }>()
const journeys = ref<Journey[]>([])
const loading = ref(true)
const busy = ref(false)
const error = ref('')

async function load() {
  try {
    journeys.value = (await ops.fleet()).journeys
    if (!busy.value) error.value = ''
  } catch (failure) {
    error.value = problem(failure, 'Rutterna kunde inte hämtas.', () => emit('sessionExpired'))
  } finally {
    loading.value = false
  }
}

async function advance(id: number) {
  busy.value = true
  error.value = ''
  try {
    await ops.write(`fleet/${id}/advance`, props.csrfToken)
    await load()
  } catch (failure) {
    error.value = problem(failure, 'Rutten kunde inte uppdateras.', () => emit('sessionExpired'))
  } finally {
    busy.value = false
  }
}

let interval: number | undefined
onMounted(() => {
  void load()
  interval = window.setInterval(load, 15000)
})
onBeforeUnmount(() => window.clearInterval(interval))
</script>

<template>
  <section>
    <div class="ops-heading">
      <h1>Flotta</h1>
      <RouterLink
        class="secondary ops-link"
        :to="{ name: 'bookings' }"
      >Öppna bokningar</RouterLink>
    </div>
    <p>Aktiva simulerade rutter. Starta rutten med statusen På väg i bokningen.</p>
    <p
      v-if="error"
      role="alert"
    >
      {{ error }}
    </p>
    <p
      v-if="loading"
      role="status"
    >
      Hämtar rutter…
    </p>
    <p v-else-if="!journeys.length">
      Inga aktiva simulerade rutter.
    </p>
    <div class="ops-cards">
      <article
        v-for="journey in journeys"
        :key="journey.appointment_id"
        class="panel ops-editor"
      >
        <h2>{{ journey.van }}</h2>
        <p>{{ journey.driver }} · {{ journey.area }}</p>
        <p>Simulerad ankomst om {{ journey.eta_minutes }} minuter</p>
        <progress
          :value="journey.progress"
          max="100"
          aria-label="Simulerad rutt"
        />
        <p>Uppdaterad {{ stockholmLabel(journey.updated_at) }}</p>
        <button
          class="secondary"
          type="button"
          :disabled="busy || journey.progress >= 95"
          @click="advance(journey.appointment_id)"
        >
          Simulera nästa position
        </button>
      </article>
    </div>
  </section>
</template>
