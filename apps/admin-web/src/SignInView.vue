<script setup lang="ts">
import { reactive, ref } from 'vue'
import { ApiError, signIn, type AdminProfile } from './api'

defineProps<{ passwordReset?: boolean }>()
const emit = defineEmits<{ signedIn: [profile: AdminProfile]; recover: [] }>()
const fields = reactive({ organization: '', email: '', password: '', code: '' })
const pending = ref(false)
const message = ref('')

async function submit() {
  pending.value = true
  message.value = ''
  try {
    emit('signedIn', await signIn({
      organization: fields.organization.trim().toLowerCase(),
      email: fields.email.trim(),
      password: fields.password,
      code: fields.code.trim(),
    }))
  } catch (error) {
    message.value = error instanceof ApiError && error.status === 429
      ? 'För många inloggningsförsök. Försök igen om en stund.'
      : 'Inloggningen misslyckades. Kontrollera dina uppgifter och använd en ny kod.'
  } finally {
    fields.code = ''
    pending.value = false
  }
}
</script>

<template>
  <section class="login-card">
    <h1>Logga in</h1>
    <p
      v-if="passwordReset"
      role="status"
    >
      Ditt lösenord har ändrats. Använd nästa kod från din autentiseringsapp när du loggar in.
    </p>
    <form
      class="login-form"
      @submit.prevent="submit"
    >
      <label>
        Företagskod
        <input
          v-model="fields.organization"
          placeholder="demo-north"
          maxlength="80"
          required
        >
      </label>
      <label>
        E-postadress
        <input
          v-model="fields.email"
          type="email"
          autocomplete="username"
          maxlength="254"
          required
        >
      </label>
      <label>
        Lösenord
        <input
          v-model="fields.password"
          type="password"
          autocomplete="current-password"
          maxlength="128"
          required
        >
      </label>
      <label>
        Kod från autentiseringsapp
        <input
          v-model="fields.code"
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
        {{ pending ? 'Loggar in…' : 'Logga in' }}
      </button>
    </form>
    <button
      class="secondary recovery-link"
      type="button"
      @click="emit('recover')"
    >
      Glömt lösenord?
    </button>
  </section>
</template>
