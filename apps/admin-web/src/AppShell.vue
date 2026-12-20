<script setup lang="ts">
import { RouterView } from 'vue-router'
</script>

<template>
  <header class="site-header">
    <span class="brand">Beauty Van</span>
    <span>Administration</span>
  </header>
  <main
    id="main"
    class="page"
  >
    <RouterView />
  </main>
</template>
