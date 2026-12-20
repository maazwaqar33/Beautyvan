import { createApp } from 'vue'
import { createRouter, createWebHistory } from 'vue-router'
import AppShell from './AppShell.vue'
import OverviewView from './OverviewView.vue'
import AppearanceView from './AppearanceView.vue'
import './style.css'

const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/', name: 'overview', component: OverviewView },
    { path: '/kalender', name: 'calendar', component: () => import('./BookingsView.vue'), props: { mode: 'calendar' } },
    { path: '/bokningar', name: 'bookings', component: () => import('./BookingsView.vue'), props: { mode: 'bookings' } },
    { path: '/tjanster', name: 'services', component: () => import('./RegisterView.vue'), props: { entity: 'services' } },
    { path: '/kunder', name: 'customers', component: () => import('./RegisterView.vue'), props: { entity: 'customers' } },
    { path: '/fordon', name: 'vans', component: () => import('./RegisterView.vue'), props: { entity: 'vans' } },
    { path: '/personal', name: 'staff', component: () => import('./RegisterView.vue'), props: { entity: 'staff' } },
    { path: '/flotta', name: 'fleet', component: () => import('./DispatchView.vue') },
    { path: '/meddelanden', name: 'messages', component: () => import('./MessagesView.vue') },
    { path: '/franchiser', name: 'branches', component: () => import('./BranchesView.vue') },
    { path: '/rapporter', name: 'reports', component: () => import('./ReportsView.vue') },
    { path: '/installningar', name: 'settings', component: () => import('./OperationsSettingsView.vue') },
    { path: '/installningar/serviceomraden', name: 'areas', component: () => import('./RegisterView.vue'), props: { entity: 'areas' } },
    { path: '/installningar/utseende', name: 'appearance', component: AppearanceView },
    { path: '/:pathMatch(.*)*', redirect: { name: 'overview' } },
  ],
})

createApp(AppShell).use(router).mount('#app')
