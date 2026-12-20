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
    { path: '/installningar/utseende', name: 'appearance', component: AppearanceView },
    { path: '/:pathMatch(.*)*', redirect: { name: 'overview' } },
  ],
})

createApp(AppShell).use(router).mount('#app')
