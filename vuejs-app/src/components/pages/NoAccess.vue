<template>
  <div class="content-wrapper d-flex align-items-center justify-content-center" style="min-height: calc(100vh - 114px); background-color: #f4f6f9;">
    <div class="card border-0 shadow-sm rounded-lg text-center p-5 mx-3" style="max-width: 520px; width: 100%;">
      <div class="mb-3">
        <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-light text-warning" style="width: 78px; height: 78px;">
          <i class="fas fa-user-lock fa-2x"></i>
        </span>
      </div>
      <h4 class="font-weight-bold text-dark mb-2">មិនទាន់មានសិទ្ធិប្រើប្រាស់ម៉ឺនុយ</h4>
      <p class="text-muted mb-4" style="line-height: 1.8;">
        គណនីរបស់លោកអ្នកមិនទាន់ត្រូវបានបើកសិទ្ធិប្រើប្រាស់ម៉ឺនុយណាមួយនៅឡើយទេ។
        សូមទាក់ទងអ្នកគ្រប់គ្រងប្រព័ន្ធ (Admin) ដើម្បីបើកសិទ្ធិប្រើប្រាស់ម៉ឺនុយសម្រាប់គណនីរបស់លោកអ្នក។
      </p>
      <div class="d-flex justify-content-center flex-wrap" style="gap: 10px;">
        <button type="button" class="btn btn-outline-primary px-4" @click="refreshPermissions" :disabled="refreshing">
          <i class="fas fa-sync-alt mr-1" :class="{ 'fa-spin': refreshing }"></i>
          ពិនិត្យសិទ្ធិឡើងវិញ
        </button>
        <router-link :to="{ name: 'auth.signout' }" class="btn btn-danger px-4">
          <i class="fas fa-sign-out-alt mr-1"></i> ចាកចេញ
        </router-link>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import { useUserStore } from '@/stores/user';
import { apiGetMyProfile } from '@/functions/api/user';

const router = useRouter();
const userStore = useUserStore();
const refreshing = ref(false);

const refreshPermissions = async () => {
  refreshing.value = true;
  try {
    const res = await apiGetMyProfile();
    const myData = res.data?.user || res.data?.data || res.data;
    if (myData) {
      userStore.setState(myData);
      const target = userStore.firstAllowedRoute;
      if (target && target.name !== 'no-access') {
        router.replace(target);
      }
    }
  } catch (err) {
    console.error('Failed to refresh permissions:', err);
  } finally {
    refreshing.value = false;
  }
};
</script>
