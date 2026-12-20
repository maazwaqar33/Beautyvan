import { createApp } from 'vue'
import { createRouter, createWebHistory } from 'vue-router'
import AppShell from './AppShell.vue'
import StatusView from './StatusView.vue'
import './style.css'

const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/', name: 'overview', component: StatusView },
  ],
})

createApp(AppShell).use(router).mount('#app')
