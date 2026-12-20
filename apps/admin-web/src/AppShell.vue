<script setup lang="ts">
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router'
import { ApiError, getAppearance, getSession, signOut, type AdminProfile, type Palette, type Theme } from './api'
import SignInView from './SignInView.vue'
import RecoveryView from './RecoveryView.vue'
import { canConfigure, canReport } from './operations'

import { language, t } from './i18n'
import {
  Building2, CalendarDays, CalendarCheck2, ChartNoAxesCombined, ChevronDown, ClipboardList, Flower2,
  Globe2, MapPinned, LayoutDashboard, LogOut, Menu, Monitor, Moon, Network, Palette as PaletteIcon, Route, Search, Settings2,
  Sparkles, Sun, Truck, UserRoundCog, UsersRound, X,
} from '@lucide/vue'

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
  { name: 'overview', label: 'Översikt', icon: LayoutDashboard, group: 'Drift' },
  { name: 'calendar', label: 'Kalender', icon: CalendarDays, group: 'Drift' },
  { name: 'bookings', label: 'Bokningar', icon: CalendarCheck2, group: 'Drift' },
  { name: 'fleet', label: 'Flotta', icon: Route, group: 'Drift' },
  { name: 'areas', label: 'Zoner', icon: MapPinned, group: 'Drift' },
  { name: 'messages', label: 'Meddelanden', icon: ClipboardList, group: 'Drift' },
  { name: 'customers', label: 'Kunder', icon: UsersRound, group: 'Verksamhet' },
  { name: 'services', label: 'Tjänster', icon: Sparkles, group: 'Verksamhet' },
  { name: 'staff', label: 'Personal', icon: UserRoundCog, group: 'Verksamhet' },
  { name: 'vans', label: 'Fordon', icon: Truck, group: 'Verksamhet' },
  { name: 'reports', label: 'Rapporter', icon: ChartNoAxesCombined, group: 'Verksamhet' },
  { name: 'branches', label: 'Franchiser', icon: Network, group: 'Verksamhet' },
  { name: 'settings', label: 'Inställningar', icon: Settings2, group: 'Administration' },
  { name: 'appearance', label: 'Utseende', icon: PaletteIcon, group: 'Administration' },
]
const visibleNavigation = computed(() => profile.value
  ? navigation.filter(({ name }) => allows(name, profile.value!)) : [])
const groups = computed(() => [...new Set(visibleNavigation.value.map(item => item.group))])
const roles: Record<string, string> = { owner: 'Ägare', accountant: 'Ekonomi', reception: 'Reception', operations: 'Driftansvarig' }
const menuOpen = ref(false)
const branchOpen = ref(false)
const searchDialog = ref<HTMLDialogElement>()
const searchInput = ref<HTMLInputElement>()
const searchTerm = ref('')
const matches = computed(() => visibleNavigation.value.filter(item =>
  t(item.label).toLowerCase().includes(searchTerm.value.toLowerCase().trim())))

async function openSearch() {
  searchTerm.value = ''
  searchDialog.value?.showModal()
  await nextTick()
  searchInput.value?.focus()
}

function closeMenus() {
  branchOpen.value = false
  menuOpen.value = false
  searchDialog.value?.close()
}

watch(() => route.fullPath, closeMenus)
watch(theme, (value) => localStorage.setItem('beautyvan-admin-theme', value))

function allows(name: string, user: AdminProfile): boolean {
  if (name === 'branches') return user.role === 'owner'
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
  closeMenus()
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
    :class="{ authenticated: profile }"
    :data-theme="theme"
    :data-palette="palette"
    @keydown.esc="closeMenus"
    @click="branchOpen = false"
  >
    <a
      class="skip-link"
      href="#main"
    >{{ t('Gå till innehållet') }}</a>
    <header class="topbar">
      <RouterLink
        v-if="!profile"
        class="brand"
        :to="{name:'overview'}"
      ><Flower2 />Beauty Van</RouterLink>
      <template v-else>
        <button
          class="icon-btn menu-toggle"
          :aria-label="t('Öppna meny')"
          :aria-expanded="menuOpen"
          @click="menuOpen = !menuOpen"
        >
          <Menu />
        </button>
        <div
          class="branch-picker"
          @click.stop
          @focusout="!($event.currentTarget as HTMLElement).contains($event.relatedTarget as Node) && (branchOpen = false)"
        >
          <button
            class="branch-selector"
            :aria-expanded="branchOpen"
            @click="branchOpen = !branchOpen"
          >
            <Building2 /><span>{{ profile.organization }}</span><ChevronDown :size="15" />
          </button>
          <div
            v-if="branchOpen"
            class="branch-options panel"
          >
            <RouterLink
              v-if="profile.role === 'owner'"
              :to="{name:'branches'}"
              @click="closeMenus"
            ><Network />{{ t('Företagsjämförelse') }}</RouterLink>
            <button @click="endSession">
              <LogOut />{{ t('Logga in på ett annat företag') }}
            </button>
          </div>
        </div>
        <button
          class="icon-btn search-button"
          :aria-label="t('Sök i menyn')"
          @click="openSearch"
        >
          <Search />
        </button>
        <dialog
          ref="searchDialog"
          class="panel finder"
          @click.self="searchDialog?.close()"
        >
          <label><Search />{{ t('Sök efter sida') }}<input
            ref="searchInput"
            v-model="searchTerm"
            type="search"
          ></label>
          <RouterLink
            v-for="item in matches"
            :key="item.name"
            :to="{name:item.name}"
            @click="closeMenus"
          >
            <component :is="item.icon" />{{ t(item.label) }}
          </RouterLink>
          <p v-if="!matches.length">
            {{ t('Inga träffar') }}
          </p>
          <button
            class="close-search icon-btn"
            :aria-label="t('Stäng')"
            @click="closeMenus"
          >
            <X />
          </button>
        </dialog>
      </template>
      <div
        class="language"
        role="group"
        :aria-label="t('Språk')"
      >
        <Globe2 :size="17" />
        <button
          lang="sv"
          aria-label="Svenska"
          :aria-pressed="language === 'sv'"
          @click="language='sv'"
        >
          SV
        </button>
        <button
          lang="en"
          aria-label="English"
          :aria-pressed="language === 'en'"
          @click="language='en'"
        >
          EN
        </button>
      </div>
      <label
        class="theme-control"
        :title="t('Visningsläge')"
      >
        <component :is="theme === 'light' ? Sun : theme === 'dark' ? Moon : Monitor" />
        <select
          v-model="theme"
          :aria-label="t('Visningsläge')"
        >
          <option value="system">System</option>
          <option value="light">{{ t('Ljust') }}</option>
          <option value="dark">{{ t('Mörkt') }}</option>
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
        {{ t('Kontrollerar inloggningen…') }}
      </p>
      <section v-else-if="status">
        <p role="alert">
          {{ t(status) }}
        </p>
        <button
          class="primary"
          @click="restoreSession"
        >
          {{ t('Försök igen') }}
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
      <div
        v-if="menuOpen"
        class="nav-shade"
        @click="closeMenus"
      />
      <aside
        class="sidebar"
        :class="{ expanded: menuOpen }"
      >
        <RouterLink
          class="brand"
          :to="{name:'overview'}"
          @click="closeMenus"
        ><Flower2 :size="31" />Beauty Van</RouterLink>
        <button
          class="icon-btn menu-toggle"
          :aria-label="t('Stäng meny')"
          @click="closeMenus"
        >
          <X />
        </button>
        <nav aria-label="Administration">
          <div
            v-for="group in groups"
            :key="group"
            class="nav-group"
          >
            <p>{{ t(group) }}</p>
            <RouterLink
              v-for="item in visibleNavigation.filter(link => link.group === group)"
              :key="item.name"
              :to="{name:item.name}"
              @click="closeMenus"
            >
              <component
                :is="item.icon"
                :size="19"
              />{{ t(item.label) }}
            </RouterLink>
          </div>
        </nav>
        <div class="account">
          <span class="avatar">{{ profile.displayName.split(' ').map(word => word[0]).slice(0,2).join('') }}</span>
          <span><strong>{{ profile.displayName }}</strong><small>{{ t(roles[profile.role]) }}</small></span>
          <button
            class="icon-btn"
            :aria-label="t('Logga ut')"
            :title="t('Logga ut')"
            :disabled="signingOut"
            @click="endSession"
          >
            <LogOut />
          </button>
        </div>
      </aside>
      <main
        id="main"
        class="content"
      >
        <p
          v-if="status"
          role="alert"
        >
          {{ t(status) }}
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
            :theme-key="`${theme}-${palette}-${language}`"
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
