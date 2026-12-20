import { ref, watchEffect } from 'vue'
import english from './english.json'

const translations: Record<string, string> = english
const storageKey = 'beautyvan-admin-language'
export const language = ref<'sv' | 'en'>(localStorage.getItem(storageKey) === 'en' ? 'en' : 'sv')

watchEffect(() => {
  document.documentElement.lang = language.value
  localStorage.setItem(storageKey, language.value)
})

export function t(text: string): string {
  if (language.value === 'sv') return text
  return Object.hasOwn(translations, text) ? translations[text] : text
}

export function dateLabel(date: string, options: Intl.DateTimeFormatOptions = { day: 'numeric', month: 'short' }) {
  return new Date(date + 'T12:00:00Z').toLocaleDateString(language.value === 'sv' ? 'sv-SE' : 'en-GB',
    { ...options, timeZone: 'Europe/Stockholm' })
}
