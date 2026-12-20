<script setup lang="ts">
import { t } from './i18n'
import { onMounted, ref } from 'vue'
import { ApiError, getAppearance, publishAppearance, type Appearance, type Palette } from './api'

const props = defineProps<{ csrfToken: string }>()
const emit = defineEmits<{ paletteChanged: [palette: Palette]; sessionExpired: [] }>()
const current = ref<Appearance | null>(null)
const selected = ref<Palette>('sage')
const busy = ref(false)
const message = ref('')
const failed = ref(false)

const palettes: {value: Palette; label: string}[] = [
  { value: 'sage', label: 'Salvia' },
  { value: 'champagne', label: 'Champagne' },
  { value: 'slate', label: 'Skiffer' },
]

async function load() {
  busy.value = true
  message.value = ''
  failed.value = false
  try {
    current.value = await getAppearance()
    selected.value = current.value.palette
  } catch (error) {
    if (error instanceof ApiError && error.status === 401) emit('sessionExpired')
    else {
      message.value = 'Vi kunde inte hämta utseendet.'
      failed.value = true
    }
  } finally {
    busy.value = false
  }
}

async function save() {
  if (!current.value) return
  busy.value = true
  message.value = ''
  failed.value = false
  try {
    current.value = await publishAppearance({ palette: selected.value, version: current.value.version }, props.csrfToken)
    emit('paletteChanged', current.value.palette)
    message.value = 'Utseendet har sparats.'
  } catch (error) {
    if (error instanceof ApiError && error.status === 401) emit('sessionExpired')
    else {
      message.value = error instanceof ApiError && error.status === 409
        ? 'Utseendet ändrades. Läs in den senaste versionen.'
        : 'Vi kunde inte spara utseendet.'
      failed.value = true
    }
  } finally {
    busy.value = false
  }
}

onMounted(load)
</script>

<template>
  <section aria-labelledby="appearance-title">
    <h1 id="appearance-title">
      {{ t('Utseende') }}
    </h1>
    <p
      v-if="!current && busy"
      role="status"
    >
      {{ t('Hämtar utseendet…') }}
    </p>
    <form
      v-if="current"
      class="panel appearance-form"
      @submit.prevent="save"
    >
      <fieldset :disabled="busy">
        <legend>{{ t('Färgpalett') }}</legend>
        <label
          v-for="palette in palettes"
          :key="palette.value"
          class="palette-choice"
        >
          <input
            v-model="selected"
            type="radio"
            name="palette"
            :value="palette.value"
          >
          <span
            class="swatch"
            :data-palette="palette.value"
            aria-hidden="true"
          />
          {{ t(palette.label) }}
        </label>
      </fieldset>
      <button
        class="primary"
        type="submit"
        :disabled="busy || selected === current.palette"
      >
        {{ t('Spara färgpalett') }}
      </button>
    </form>
    <p
      v-if="message"
      :role="failed ? 'alert' : 'status'"
    >
      {{ t(message) }}
    </p>
    <button
      v-if="failed"
      class="secondary"
      type="button"
      @click="load"
    >
      {{ t('Läs in igen') }}
    </button>
  </section>
</template>
