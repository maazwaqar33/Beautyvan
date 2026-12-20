<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router'
import { ApiError, getAppearance, getSession, signOut, type AdminProfile, type Palette, type Theme } from './api'
import SignInView from './SignInView.vue'
import RecoveryView from './RecoveryView.vue'
import { canConfigure, canReport } from './operations'

const route = useRoute()
const router = useRouter()
const profile = ref<AdminProfile | null>(null)
const loading = ref(true)
const status = ref('')
const signingOut = ref(false)
const showRecovery = ref(false)
const passwordReset = ref(false)
const palette = ref<Palette>('sage')
const savedTheme = localStorage.getItem('beautyvan-admin-theme')
const theme = ref<Theme>(savedTheme === 'dark' || savedTheme === 'light' ? savedTheme : 'system')
const navigation = [
  { name: 'overview', label: 'Översikt' },
  { name: 'calendar', label: 'Kalender' },
  { name: 'bookings', label: 'Bokningar' },
  { name: 'services', label: 'Tjänster' },
  { name: 'customers', label: 'Kunder' },
  { name: 'vans', label: 'Fordon' },
  { name: 'staff', label: 'Personal' },
  { name: 'fleet', label: 'Flotta' },
  { name: 'messages', label: 'Meddelanden' },
  { name: 'reports', label: 'Rapporter' },
  { name: 'settings', label: 'Inställningar' },
]
const visibleNavigation = computed(() => profile.value
  ? navigation.filter(({ name }) => allows(name, profile.value!)) : [])

watch(theme, (value) => localStorage.setItem('beautyvan-admin-theme', value))

function allows(name: string, user: AdminProfile): boolean {
  if (name === 'overview') return true
  if (name === 'appearance') return user.canManageAppearance
  if (name === 'reports') return canReport(user.role)
  if (['fleet', 'settings', 'areas'].includes(name)) return canConfigure(user.role)
  return user.role !== 'accountant'
}

function redirectRestricted(user: AdminProfile) {
  if (!allows(String(route.name), user)) {
    void router.replace({ name: 'overview' })
  }
}

watch(() => route.name, () => {
  if (profile.value) redirectRestricted(profile.value)
})

async function applyProfile(user: AdminProfile) {
  profile.value = user
  redirectRestricted(user)
  try {
    palette.value = (await getAppearance()).palette
  } catch (error) {
    if (error instanceof ApiError && error.status === 401) sessionExpired()
  }
}

async function restoreSession() {
  loading.value = true
  status.value = ''
  try {
    await applyProfile(await getSession())
  } catch (error) {
    if (!(error instanceof ApiError && error.status === 401)) {
      status.value = 'Vi kunde inte ansluta till administrationen.'
    }
  } finally {
    loading.value = false
  }
}

function sessionExpired() {
  profile.value = null
  palette.value = 'sage'
  status.value = ''
}

function endRecovery(reset: boolean) {
  showRecovery.value = false
  passwordReset.value = reset
}

async function endSession() {
  if (!profile.value) return
  status.value = ''
  signingOut.value = true
  try {
    await signOut(profile.value.csrfToken)
    sessionExpired()
    await router.replace({ name: 'overview' })
  } catch (error) {
    if (error instanceof ApiError && error.status === 401) sessionExpired()
    else status.value = 'Utloggningen misslyckades. Försök igen.'
  } finally {
    signingOut.value = false
  }
}

onMounted(restoreSession)
</script>

<template>
  <div
    class="workspace"
    :data-theme="theme"
    :data-palette="palette"
  >
    <a
      class="skip-link"
      href="#main"
    >Gå till innehållet</a>
    <header class="topbar">
      <RouterLink
        class="brand"
        :to="{ name: 'overview' }"
      >
        Beauty Van
      </RouterLink>
      <label class="mode">
        <span>Visningsläge</span>
        <select v-model="theme">
          <option value="system">System</option>
          <option value="light">Ljust</option>
          <option value="dark">Mörkt</option>
        </select>
      </label>
    </header>
    <main
      v-if="loading || !profile"
      id="main"
      class="entry"
    >
      <p
        v-if="loading"
        role="status"
      >
        Kontrollerar inloggningen…
      </p>
      <section v-else-if="status">
        <p role="alert">
          {{ status }}
        </p>
        <button
          class="primary"
          type="button"
          @click="restoreSession"
        >
          Försök igen
        </button>
      </section>
      <RecoveryView
        v-else-if="showRecovery"
        @done="endRecovery"
      />
      <SignInView
        v-else
        :password-reset="passwordReset"
        @signed-in="applyProfile"
        @recover="showRecovery = true"
      />
    </main>
    <div
      v-else
      class="admin-layout"
    >
      <aside class="sidebar">
        <div class="company">
          <strong>{{ profile.organization }}</strong>
          <span>{{ profile.displayName }}</span>
        </div>
        <nav aria-label="Administration">
          <RouterLink
            v-for="item in visibleNavigation"
            :key="item.name"
            :to="{ name: item.name }"
          >{{ item.label }}</RouterLink>
          <RouterLink
            v-if="profile.canManageAppearance"
            :to="{ name: 'appearance' }"
          >Utseende</RouterLink>
        </nav>
        <button
          class="secondary"
          type="button"
          :disabled="signingOut"
          @click="endSession"
        >
          Logga ut
        </button>
      </aside>
      <main
        id="main"
        class="content"
      >
        <p
          v-if="status"
          role="alert"
        >
          {{ status }}
        </p>
        <RouterView v-slot="{ Component }">
          <component
            :is="Component"
            v-if="route.name === 'appearance' && profile.canManageAppearance"
            :csrf-token="profile.csrfToken"
            @palette-changed="palette = $event"
            @session-expired="sessionExpired"
          />
          <component
            :is="Component"
            v-else-if="route.name === 'overview'"
            :theme-key="`${theme}-${palette}`"
            :role="profile.role"
            @session-expired="sessionExpired"
          />
          <component
            :is="Component"
            v-else-if="allows(String(route.name), profile)"
            :key="route.name"
            :csrf-token="profile.csrfToken"
            :role="profile.role"
            @session-expired="sessionExpired"
          />
        </RouterView>
      </main>
    </div>
  </div>
</template>
