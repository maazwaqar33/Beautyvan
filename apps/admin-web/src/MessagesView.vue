<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { canConfigure, deliveryNames, notificationNames, ops, problem, stockholmLabel, type Message } from './operations'

const props = defineProps<{ csrfToken: string; role: string }>()
const emit = defineEmits<{ sessionExpired: [] }>()
const messages = ref<Message[] | null>(null)
const error = ref('')
const busy = ref(false)

async function load() {
  busy.value = true
  error.value = ''
  try {
    messages.value = (await ops.messages()).messages
  } catch (failure) {
    error.value = problem(failure, 'Meddelandekön kunde inte hämtas.', () => emit('sessionExpired'))
  } finally {
    busy.value = false
  }
}

async function retry(id: number) {
  busy.value = true
  try {
    await ops.write(`notifications/${id}/retry`, props.csrfToken)
    await load()
  } catch (failure) {
    error.value = problem(failure, 'Utskicket kunde inte köas igen.', () => emit('sessionExpired'))
  } finally {
    busy.value = false
  }
}

onMounted(load)
</script>

<template>
  <section>
    <div class="ops-heading">
      <h1>Meddelanden</h1>
      <button
        type="button"
        class="secondary"
        :disabled="busy"
        @click="load"
      >
        Uppdatera kön
      </button>
    </div>
    <p
      v-if="error"
      role="alert"
    >
      {{ error }}
    </p>
    <p v-if="messages?.length === 0">
      Inga testutskick har köats.
    </p>
    <div
      v-else-if="messages"
      class="panel ops-table-panel"
    >
      <table class="ops-table">
        <thead><tr><th>Meddelande</th><th>Bokning</th><th>Kanal</th><th>Tid</th><th>Status</th><th>Åtgärd</th></tr></thead>
        <tbody>
          <tr
            v-for="message in messages"
            :key="message.id"
          >
            <th scope="row">
              {{ notificationNames[message.template] ?? message.template }}
            </th>
            <td>{{ message.appointment_id }}</td>
            <td>{{ message.channel === 'sms' ? 'SMS' : 'Mejl' }}</td>
            <td>{{ stockholmLabel(message.available_at) }}</td>
            <td>{{ deliveryNames[message.state] }}</td>
            <td>
              <button
                v-if="message.state === 'dead' && canConfigure(role)"
                type="button"
                class="secondary"
                :disabled="busy"
                @click="retry(message.id)"
              >
                Försök igen
              </button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
</template>
