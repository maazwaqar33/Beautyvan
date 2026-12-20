import { createApp } from 'vue'
import { createRouter, createWebHistory } from 'vue-router'
import AppShell from './AppShell.vue'
import StatusView from './StatusView.vue'
import './style.css'

const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/', redirect: { name: 'booking' } },
    { path: '/bokning/boka-tid', name: 'booking', component: StatusView },
    { path: '/bokning/kolla-adress', name: 'address', component: StatusView },
  ],
})

createApp(AppShell).use(router).mount('#app')
