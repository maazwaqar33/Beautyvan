<script setup lang="ts">
import { nextTick, reactive, ref } from 'vue'
import { ApiError, signIn, type AdminProfile } from './api'

defineProps<{ passwordReset?: boolean }>()
const emit = defineEmits<{ signedIn: [profile: AdminProfile]; recover: [] }>()
const fields = reactive({ organization: '', email: '', password: '', code: '' })
const step = ref<'credentials' | 'authenticator'>('credentials')
const codeInput = ref<HTMLInputElement | null>(null)
const passwordInput = ref<HTMLInputElement | null>(null)
const pending = ref(false)
const message = ref('')
const demoPreview = import.meta.env.DEV ? import.meta.env.VITE_DEMO_PREVIEW_URL : undefined

async function continueToAuthenticator() {
  message.value = ''
  step.value = 'authenticator'
  await nextTick()
  codeInput.value?.focus()
}

async function returnToCredentials() {
  fields.password = ''
  fields.code = ''
  message.value = ''
  step.value = 'credentials'
  await nextTick()
  passwordInput.value?.focus()
}

async function verifyCode() {
  pending.value = true
  message.value = ''
  try {
    const profile = await signIn({
      organization: fields.organization.trim().toLowerCase(),
      email: fields.email.trim(),
      password: fields.password,
      code: fields.code.trim(),
    })
    fields.password = ''
    emit('signedIn', profile)
  } catch (error) {
    message.value = error instanceof ApiError && error.status === 429
      ? 'För många inloggningsförsök. Försök igen om en stund.'
      : 'Vi kunde inte verifiera inloggningen. Prova en ny kod eller gå tillbaka och kontrollera dina uppgifter.'
  } finally {
    fields.code = ''
    pending.value = false
  }
}
</script>

<template>
  <section class="login-card">
    <template v-if="step === 'credentials'">
      <h1>Logga in</h1>
      <p
        v-if="passwordReset"
        role="status"
      >
        Ditt lösenord har ändrats. Använd nästa kod från din autentiseringsapp när du loggar in.
      </p>
      <form
        class="login-form"
        @submit.prevent="continueToAuthenticator"
      >
        <label>
          Företagskod
          <input
            v-model="fields.organization"
            name="organization"
            placeholder="demo-north"
            maxlength="80"
            required
          >
        </label>
        <label>
          E-postadress
          <input
            v-model="fields.email"
            name="email"
            type="email"
            autocomplete="username"
            maxlength="254"
            required
          >
        </label>
        <label>
          Lösenord
          <input
            ref="passwordInput"
            v-model="fields.password"
            name="password"
            type="password"
            autocomplete="current-password"
            maxlength="128"
            required
          >
        </label>
        <button
          class="primary"
          type="submit"
        >
          Fortsätt
        </button>
      </form>
      <div class="sign-in-links">
        <button
          class="secondary"
          type="button"
          @click="emit('recover')"
        >
          Glömt lösenord?
        </button>
        <a
          v-if="demoPreview"
          :href="demoPreview"
        >Öppna demot med testuppgifter</a>
      </div>
    </template>
    <template v-else>
      <h1>Verifiera inloggningen</h1>
      <p class="verification-hint">
        Ange den sexsiffriga koden från din autentiseringsapp.
      </p>
      <form
        class="login-form"
        @submit.prevent="verifyCode"
      >
        <label>
          Kod från autentiseringsapp
          <input
            ref="codeInput"
            v-model="fields.code"
            name="code"
            inputmode="numeric"
            autocomplete="one-time-code"
            pattern="[0-9]{6}"
            maxlength="6"
            required
          >
        </label>
        <p
          v-if="message"
          role="alert"
        >
          {{ message }}
        </p>
        <button
          class="primary"
          type="submit"
          :disabled="pending"
        >
          {{ pending ? 'Verifierar…' : 'Verifiera och logga in' }}
        </button>
      </form>
      <button
        class="secondary recovery-link"
        type="button"
        :disabled="pending"
        @click="returnToCredentials"
      >
        Tillbaka
      </button>
    </template>
  </section>
</template>
