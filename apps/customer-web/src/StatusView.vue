<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import { apiIsAvailable } from './api'

const route = useRoute()
const addressStep = computed(() => route.name === 'address')
const status = ref('Kontrollerar anslutningen')

onMounted(async () => {
  status.value = await apiIsAvailable() ? 'Testmiljön är ansluten' : 'Ingen anslutning till testmiljön'
})
</script>

<template>
  <h1>{{ addressStep ? 'Kontrollera din adress' : 'Boka tid' }}</h1>
  <section
    class="panel"
    aria-label="Testmiljö"
  >
    <p>Det här är en testmiljö. Bokningar kan ännu inte göras.</p>
    <p role="status">
      {{ status }}
    </p>
    <RouterLink :to="{ name: addressStep ? 'booking' : 'address' }">
      {{ addressStep ? 'Tillbaka till bokning' : 'Öppna adressidan' }}
    </RouterLink>
  </section>
</template>
