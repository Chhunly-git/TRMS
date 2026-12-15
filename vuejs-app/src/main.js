// 1. Import CSS Packages ដោយផ្ទាល់ក្នុង JS
import '@fortawesome/fontawesome-free/css/all.min.css';
import 'icheck-bootstrap/icheck-bootstrap.min.css';
import 'admin-lte/dist/css/adminlte.min.css';
import './main.css';
import 'bootstrap/dist/js/bootstrap.bundle.min.js';
import 'admin-lte/dist/js/adminlte.min.js';
import { createApp } from 'vue';
import { createPinia } from 'pinia';
import piniaPluginPersistedstate from 'pinia-plugin-persistedstate';
import App from './App.vue';
import router from './router';
import axios from 'axios';
import { useUserStore } from '@/stores/user';
import { getActingForId, isActingAwareUrl } from '@/stores/acting';

const app = createApp(App);

const pinia = createPinia();
pinia.use(piniaPluginPersistedstate);

app.use(pinia);
app.use(router);

// Axios Interceptors
axios.interceptors.request.use((config) => {
  const userStore = useUserStore();
  const token = userStore.getSanctumToken();
  if (token && !config.headers.Authorization) {
    config.headers.Authorization = `Bearer ${token}`;
  }
  // ធ្វើការជំនួស (Acting): Inbound API ដំណើរការក្នុងនាមមន្ត្រីដែលកំពុងជំនួស
  const actingForId = getActingForId();
  if (actingForId && isActingAwareUrl(config.url || '')) {
    config.headers['X-Acting-For'] = String(actingForId);
  }
  return config;
});

// Response Interceptor: ចាប់ 401 Unauthorized ពេល Token ផុតកំណត់
axios.interceptors.response.use(
  (response) => response,
  (error) => {
    if (error.response && error.response.status === 401) {
      const userStore = useUserStore();
      userStore.reset();
      if (router.currentRoute.value.name !== 'auth.signin') {
        router.replace({ name: 'auth.signin' });
      }
    }
    return Promise.reject(error);
  }
);

// ✅ Router Guard ដែលបានកែសម្រួល
router.beforeEach((to, from) => {
  const userStore = useUserStore();
  const token = userStore.getSanctumToken();
  const isAuth = userStore.isAuthenticated || !!token;
  const { guarded } = to.meta;

  if (guarded === undefined) return true;

  // ១. បើ Route ត្រូវការសិទ្ធិ (guarded: true) តែមិនទាន់ Login -> បញ្ជូនទៅ Signin
  if (guarded && !isAuth) {
    if (to.name !== 'auth.signin') return { name: 'auth.signin' };
  }

  // ២. បើបាន Login រួចហើយ តែព្យាយាមចូលទំព័រ Public/Signin -> បញ្ជូនទៅទំព័រដំបូងដែលមានសិទ្ធិ
  if (!guarded && isAuth) {
    const target = userStore.firstAllowedRoute;
    if (to.name !== target.name) return target;
  }

  return true;
});

app.mount('#app');