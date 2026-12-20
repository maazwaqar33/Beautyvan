<script setup lang="ts">
import { t } from './i18n'
import { reactive, ref } from 'vue'
import { completeRecovery, requestRecovery } from './api'

const emit = defineEmits<{ done: [reset: boolean] }>()
const details = reactive({ organization: '', email: '', token: '', password: '', code: '' })
const requested = ref(false)
const pending = ref(false)
const error = ref('')

async function submit() {
  pending.value = true
  error.value = ''
  try {
    if (requested.value) {
      await completeRecovery({ token: details.token.trim(), password: details.password, code: details.code.trim() })
      emit('done', true)
    } else {
      await requestRecovery({ organization: details.organization.trim().toLowerCase(), email: details.email.trim() })
      requested.value = true
    }
  } catch {
    error.value = requested.value
      ? 'Återställningen misslyckades. Kontrollera koderna och försök igen.'
      : 'Vi kunde inte begära en kod. Försök igen.'
  } finally {
    pending.value = false
  }
}
</script>

<template>
  <section class="login-card">
    <h1>{{ t('Återställ lösenord') }}</h1>
    <form
      class="login-form"
      @submit.prevent="submit"
    >
      <template v-if="requested">
        <p>{{ t('Om kontot finns kommer återställningskoden till testmiljöns e-postinkorg.') }}</p>
        <label>
          {{ t('Återställningskod') }}
          <input
            v-model="details.token"
            maxlength="64"
            pattern="[a-f0-9]{64}"
            required
          >
        </label>
        <label>
          {{ t('Nytt lösenord') }}
          <input
            v-model="details.password"
            type="password"
            autocomplete="new-password"
            minlength="12"
            maxlength="128"
            required
          >
        </label>
        <label>
          {{ t('Kod från autentiseringsapp') }}
          <input
            v-model="details.code"
            inputmode="numeric"
            autocomplete="one-time-code"
            pattern="[0-9]{6}"
            maxlength="6"
            required
          >
        </label>
      </template>
      <template v-else>
        <label>
          {{ t('Företagskod') }}
          <input
            v-model="details.organization"
            maxlength="80"
            required
          >
        </label>
        <label>
          {{ t('E-postadress') }}
          <input
            v-model="details.email"
            type="email"
            autocomplete="email"
            maxlength="254"
            required
          >
        </label>
      </template>
      <p
        v-if="error"
        role="alert"
      >
        {{ t(error) }}
      </p>
      <button
        class="primary"
        type="submit"
        :disabled="pending"
      >
        {{ requested ? t('Spara lösenord') : t('Begär återställningskod') }}
      </button>
    </form>
    <button
      class="secondary recovery-link"
      type="button"
      @click="emit('done', false)"
    >
      {{ t('Tillbaka till inloggning') }}
    </button>
  </section>
</template>
