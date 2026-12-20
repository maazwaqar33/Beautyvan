<script setup lang="ts">
import type { Hours } from './operations'

const hours = defineModel<Hours>({ required: true })
const days = ['Mån', 'Tis', 'Ons', 'Tor', 'Fre', 'Lör', 'Sön']
</script>

<template>
  <fieldset class="ops-fieldset">
    <legend>Arbetstider</legend>
    <div class="weekday-picker">
      <label
        v-for="(day, index) in days"
        :key="day"
      >
        <input
          v-model="hours.days"
          type="checkbox"
          :value="index + 1"
        >
        <span>{{ day }}</span>
      </label>
    </div>
    <div class="ops-form-grid">
      <label>Start<input
        v-model="hours.open"
        type="time"
        required
      ></label>
      <label>Slut<input
        v-model="hours.close"
        type="time"
        required
      ></label>
      <label>Paus från<input
        v-model="hours.breakStart"
        type="time"
      ></label>
      <label>Paus till<input
        v-model="hours.breakEnd"
        type="time"
      ></label>
    </div>
    <label>
      Stängda datum
      <input
        :value="hours.closedDates.join(', ')"
        placeholder="2026-12-24, 2026-12-25"
        @change="hours.closedDates = ($event.target as HTMLInputElement).value.split(',').map(value => value.trim()).filter(Boolean)"
      >
    </label>
  </fieldset>
</template>
