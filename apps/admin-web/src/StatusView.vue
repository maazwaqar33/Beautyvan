<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { apiIsAvailable } from './api'

const status = ref('Kontrollerar anslutningen')

onMounted(async () => {
  status.value = await apiIsAvailable() ? 'API tillgängligt' : 'API svarar inte'
})
</script>

<template>
  <h1>Översikt</h1>
  <section
    aria-labelledby="connection-title"
    class="panel"
  >
    <h2 id="connection-title">
      Testmiljö
    </h2>
    <p role="status">
      {{ status }}
    </p>
  </section>
</template>
