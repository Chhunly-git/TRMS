<template>
  <div class="telegram-settings-card">
    <!-- Connection Status Header -->
    <div
      class="p-3 rounded border mb-3 d-flex align-items-center justify-content-between flex-wrap"
      :class="isConnected ? 'bg-light border-success' : 'bg-light border-warning'"
      style="gap: 10px;"
    >
      <div class="d-flex align-items-center">
        <span
          class="d-inline-flex align-items-center justify-content-center rounded-circle mr-3 flex-shrink-0"
          :class="isConnected ? 'bg-success text-white' : 'bg-info text-white'"
          style="width: 44px; height: 44px;"
        >
          <i class="fab fa-telegram-plane fa-lg"></i>
        </span>
        <div>
          <div class="font-weight-bold text-dark">
            <span v-if="isConnected" class="text-success">
              <i class="fas fa-check-circle mr-1"></i>បានភ្ជាប់ Telegram រួចរាល់
            </span>
            <span v-else class="text-warning">
              <i class="fas fa-exclamation-circle mr-1"></i>មិនទាន់បានភ្ជាប់ Telegram ទេ
            </span>
          </div>
          <div class="small text-muted">
            <template v-if="isConnected">
              Chat ID: <code class="text-dark font-weight-bold">{{ form.chat_id }}</code>
              <span v-if="form.username" class="ml-2">
                (@{{ form.username.replace(/^@/, '') }})
              </span>
            </template>
            <template v-else>
              ភ្ជាប់ Telegram ដើម្បីទទួលការជូនដំណឹងផ្ទាល់ខ្លួនភ្លាមៗពេលមានឯកសារចូល ឯកសារត្រូវពិនិត្យ ច្បាប់ឈប់សម្រាក ឬបន្ទប់ប្រជុំ។
            </template>
          </div>
        </div>
      </div>

      <div class="d-flex align-items-center flex-wrap" style="gap: 6px;">
        <button
          v-if="isConnected"
          type="button"
          class="btn btn-sm btn-outline-info"
          :disabled="testing"
          @click="handleTest"
        >
          <i class="fas mr-1" :class="testing ? 'fa-spinner fa-spin' : 'fa-paper-plane'"></i>
          សាកល្បងផ្ញើសារ
        </button>
        <button
          v-if="isConnected"
          type="button"
          class="btn btn-sm btn-outline-danger"
          :disabled="saving"
          @click="handleDisconnect"
        >
          <i class="fas fa-unlink mr-1"></i>ផ្តាច់
        </button>
      </div>
    </div>

    <!-- Option 1: 1-Click Automatic Link -->
    <div class="card border shadow-none mb-3">
      <div class="card-body p-3">
        <div class="d-flex align-items-center justify-content-between flex-wrap mb-2" style="gap: 8px;">
          <div>
            <h6 class="font-weight-bold text-primary mb-0">
              <i class="fas fa-magic mr-1"></i>វិធីទី ១៖ ភ្ជាប់ដោយស្វ័យប្រវត្តិ (1-Click — ណែនាំ)
            </h6>
            <small class="text-muted">មិនបាច់ស្វែងរក Chat ID ដោយដៃឡើយ — គ្រាន់តែចុចបើក Bot រួចចុច Start</small>
          </div>
          <button
            type="button"
            class="btn btn-info btn-sm font-weight-bold px-3"
            :disabled="generatingLink || !botConfigured"
            @click="startAutoLink"
          >
            <i class="fas mr-1" :class="generatingLink ? 'fa-spinner fa-spin' : 'fa-link'"></i>
            {{ isConnected ? 'ភ្ជាប់ឡើងវិញដោយស្វ័យប្រវត្តិ' : 'ភ្ជាប់ Telegram ដោយស្វ័យប្រវត្តិ' }}
          </button>
        </div>

        <!-- Waiting / Deep Link Box -->
        <div v-if="linkSession.deep_link" class="alert alert-info mb-0 mt-2 py-2 px-3">
          <div class="small mb-2">
            <strong>ជំហានបន្ទាប់៖</strong>
            ១. ចុចបើក Bot ខាងក្រោម → ២. ចុចប៊ូតុង <b>Start</b> ក្នុង Telegram → ៣. ប្រព័ន្ធនឹងភ្ជាប់ស្វ័យប្រវត្តិក្នុងប៉ុន្មានវិនាទី!
          </div>
          <div class="d-flex align-items-center flex-wrap" style="gap: 8px;">
            <a
              :href="linkSession.deep_link"
              target="_blank"
              rel="noopener noreferrer"
              class="btn btn-sm btn-primary font-weight-bold"
            >
              <i class="fab fa-telegram-plane mr-1"></i>
              បើក Telegram (@{{ linkSession.bot_username }})
            </a>
            <button
              type="button"
              class="btn btn-sm btn-success font-weight-bold"
              :disabled="verifying"
              @click="checkAutoLink(true)"
            >
              <i class="fas mr-1" :class="verifying ? 'fa-spinner fa-spin' : 'fa-check'"></i>
              បញ្ជាក់ការភ្ជាប់ឥឡូវនេះ
            </button>
            <span v-if="polling" class="small text-dark">
              <i class="fas fa-circle-notch fa-spin mr-1 text-primary"></i>កំពុងរង់ចាំការចុច Start...
            </span>
          </div>
        </div>

        <div v-if="!botConfigured && statusLoaded" class="alert alert-warning small mb-0 mt-2 py-2">
          <i class="fas fa-exclamation-triangle mr-1"></i>
          Telegram Bot Token មិនទាន់ត្រូវបានកំណត់នៅលើ Server (<code>.env</code>) ឡើយ។
        </div>
      </div>
    </div>

    <!-- Option 2: Manual Chat ID Form -->
    <div class="card border shadow-none mb-0">
      <div class="card-body p-3">
        <div class="d-flex align-items-center justify-content-between mb-2">
          <h6 class="font-weight-bold text-secondary mb-0">
            <i class="fas fa-keyboard mr-1"></i>វិធីទី ២៖ បញ្ចូល Telegram Chat ID ដោយដៃ
          </h6>
          <a
            v-if="botUsername"
            :href="`https://t.me/${botUsername}`"
            target="_blank"
            rel="noopener noreferrer"
            class="small text-primary font-weight-bold"
          >
            @{{ botUsername }} <i class="fas fa-external-link-alt ml-1"></i>
          </a>
        </div>

        <form @submit.prevent="handleManualSave">
          <div class="row">
            <div class="col-md-6">
              <div class="form-group mb-2">
                <label class="small font-weight-bold text-dark mb-1">Telegram Chat ID</label>
                <input
                  v-model.trim="form.chat_id"
                  type="text"
                  class="form-control form-control-sm font-monospace"
                  placeholder="ឧ. 123456789"
                />
              </div>
            </div>
            <div class="col-md-6">
              <div class="form-group mb-2">
                <label class="small font-weight-bold text-dark mb-1">Telegram Username (បើមាន)</label>
                <div class="input-group input-group-sm">
                  <div class="input-group-prepend">
                    <span class="input-group-text">@</span>
                  </div>
                  <input
                    v-model.trim="form.username"
                    type="text"
                    class="form-control"
                    placeholder="ឧ. username"
                  />
                </div>
              </div>
            </div>
          </div>

          <div class="d-flex justify-content-between align-items-center flex-wrap mt-2" style="gap: 8px;">
            <small class="text-muted">
              អាចរក Chat ID តាម <code>@userinfobot</code> ហើយកុំភ្លេចចុច <b>Start</b> លើ Bot ជាមុន។
            </small>
            <div class="d-flex" style="gap: 6px;">
              <button
                type="button"
                class="btn btn-sm btn-outline-info"
                :disabled="testing || !form.chat_id"
                @click="handleTest"
              >
                <i class="fas mr-1" :class="testing ? 'fa-spinner fa-spin' : 'fa-paper-plane'"></i>
                សាកល្បង (Test)
              </button>
              <button
                type="submit"
                class="btn btn-sm btn-success px-3 font-weight-bold"
                :disabled="saving"
              >
                <i class="fas mr-1" :class="saving ? 'fa-spinner fa-spin' : 'fa-save'"></i>
                រក្សាទុក
              </button>
            </div>
          </div>
        </form>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, reactive, computed, onMounted, onBeforeUnmount } from 'vue';
import Swal from 'sweetalert2';
import { useUserStore } from '@/stores/user';
import {
  apiGetTelegramStatus,
  apiCreateTelegramLinkToken,
  apiVerifyTelegramLink,
  apiSaveTelegramSettings,
  apiTestTelegram,
} from '@/functions/api/telegram';

const emit = defineEmits(['updated']);
const userStore = useUserStore();

const statusLoaded = ref(false);
const botConfigured = ref(true);
const botUsername = ref('');
const generatingLink = ref(false);
const verifying = ref(false);
const polling = ref(false);
const testing = ref(false);
const saving = ref(false);

const form = reactive({
  chat_id: userStore.telegram_chat_id || '',
  username: (userStore.telegram_username || '').replace(/^@/, ''),
});

const linkSession = reactive({
  token: '',
  deep_link: '',
  bot_username: '',
});

const isConnected = computed(() => Boolean(userStore.telegram_chat_id));

let pollTimer = null;
let pollCount = 0;

const stopPolling = () => {
  if (pollTimer) {
    clearInterval(pollTimer);
    pollTimer = null;
  }
  polling.value = false;
  pollCount = 0;
};

const syncStore = (chatId, username) => {
  userStore.telegram_chat_id = chatId || null;
  userStore.telegram_username = username || null;
  form.chat_id = chatId || '';
  form.username = (username || '').replace(/^@/, '');
  emit('updated', {
    telegram_chat_id: userStore.telegram_chat_id,
    telegram_username: userStore.telegram_username,
  });
};

const loadStatus = async () => {
  try {
    const res = await apiGetTelegramStatus();
    const d = res.data || {};
    botConfigured.value = d.configured !== false;
    botUsername.value = d.bot_username || '';
    syncStore(d.telegram_chat_id, d.telegram_username);
  } catch (err) {
    console.error('Failed to load Telegram status:', err);
  } finally {
    statusLoaded.value = true;
  }
};

const startAutoLink = async () => {
  stopPolling();
  generatingLink.value = true;
  try {
    const res = await apiCreateTelegramLinkToken();
    const d = res.data || {};
    if (d.success && d.deep_link) {
      linkSession.token = d.token;
      linkSession.deep_link = d.deep_link;
      linkSession.bot_username = d.bot_username || botUsername.value;
      botUsername.value = linkSession.bot_username;

      // Open Telegram link in a new tab
      window.open(d.deep_link, '_blank', 'noopener,noreferrer');

      // Start polling every 3 seconds (up to 40 attempts = 2 minutes)
      polling.value = true;
      pollCount = 0;
      pollTimer = setInterval(() => {
        pollCount += 1;
        if (pollCount > 40) {
          stopPolling();
          return;
        }
        checkAutoLink(false);
      }, 3000);
    } else {
      Swal.fire({ icon: 'error', title: 'មិនអាចបង្កើតតំណភ្ជាប់បាន', text: d.message || 'សូមព្យាយាមម្តងទៀត!' });
    }
  } catch (err) {
    Swal.fire({
      icon: 'error',
      title: 'បរាជ័យ',
      text: err.response?.data?.message || 'មិនអាចភ្ជាប់ទៅ Telegram Bot API បានឡើយ!',
    });
  } finally {
    generatingLink.value = false;
  }
};

const checkAutoLink = async (manual = false) => {
  if (!linkSession.token || verifying.value) return;
  verifying.value = true;
  try {
    const res = await apiVerifyTelegramLink(linkSession.token);
    const d = res.data || {};
    if (d.linked) {
      stopPolling();
      linkSession.token = '';
      linkSession.deep_link = '';
      syncStore(d.telegram_chat_id, d.telegram_username);
      Swal.fire({
        icon: 'success',
        title: 'ភ្ជាប់ជោគជ័យ!',
        text: d.message || 'គណនី Telegram របស់លោកអ្នកត្រូវបានភ្ជាប់ដោយស្វ័យប្រវត្តិ!',
        timer: 2500,
        showConfirmButton: false,
      });
    } else if (d.expired) {
      stopPolling();
      linkSession.token = '';
      linkSession.deep_link = '';
      if (manual) {
        Swal.fire({ icon: 'warning', title: 'ផុតកំណត់', text: d.message });
      }
    } else if (manual) {
      Swal.fire({
        icon: 'info',
        title: 'មិនទាន់ឃើញការចុច Start',
        text: 'សូមបើកតំណ Telegram ខាងលើ ហើយចុចប៊ូតុង Start ក្នុង Bot រួចចុចបញ្ជាក់ម្តងទៀត!',
      });
    }
  } catch (err) {
    if (manual) {
      Swal.fire({
        icon: 'error',
        title: 'បរាជ័យ',
        text: err.response?.data?.message || 'មានបញ្ហាក្នុងការផ្ទៀងផ្ទាត់!',
      });
    }
  } finally {
    verifying.value = false;
  }
};

const handleManualSave = async () => {
  saving.value = true;
  try {
    const res = await apiSaveTelegramSettings({
      telegram_chat_id: form.chat_id,
      telegram_username: form.username,
    });
    const d = res.data || {};
    syncStore(d.telegram_chat_id, d.telegram_username);
    Swal.fire({
      icon: 'success',
      title: 'ជោគជ័យ',
      text: d.message || 'បានរក្សាទុកការកំណត់ Telegram រួចរាល់!',
      timer: 1800,
      showConfirmButton: false,
    });
  } catch (err) {
    Swal.fire({
      icon: 'error',
      title: 'បរាជ័យ',
      text: err.response?.data?.message || 'មិនអាចរក្សាទុកការកំណត់ Telegram បានឡើយ!',
    });
  } finally {
    saving.value = false;
  }
};

const handleDisconnect = async () => {
  const confirm = await Swal.fire({
    icon: 'warning',
    title: 'ផ្តាច់ការភ្ជាប់ Telegram?',
    text: 'លោកអ្នកនឹងលែងទទួលបានសារជូនដំណឹងតាម Telegram រហូតដល់ភ្ជាប់ម្តងទៀត។',
    showCancelButton: true,
    confirmButtonText: 'បាទ/ចាស ផ្តាច់',
    cancelButtonText: 'បោះបង់',
    confirmButtonColor: '#dc3545',
  });
  if (!confirm.isConfirmed) return;

  saving.value = true;
  try {
    const res = await apiSaveTelegramSettings({
      telegram_chat_id: '',
      telegram_username: '',
    });
    stopPolling();
    linkSession.token = '';
    linkSession.deep_link = '';
    syncStore(null, null);
    Swal.fire({
      icon: 'success',
      title: 'បានផ្តាច់រួចរាល់',
      text: res.data?.message || 'បានផ្តាច់ការភ្ជាប់ Telegram!',
      timer: 1800,
      showConfirmButton: false,
    });
  } catch (err) {
    Swal.fire({ icon: 'error', title: 'បរាជ័យ', text: 'មិនអាចផ្តាច់ការភ្ជាប់បានឡើយ!' });
  } finally {
    saving.value = false;
  }
};

const handleTest = async () => {
  const cid = form.chat_id || userStore.telegram_chat_id;
  if (!cid) return;
  testing.value = true;
  try {
    const res = await apiTestTelegram(cid);
    Swal.fire({
      icon: 'success',
      title: 'ផ្ញើសារសាកល្បងជោគជ័យ!',
      text: res.data?.message || 'សូមពិនិត្យមើលសារក្នុង Telegram របស់លោកអ្នក!',
    });
  } catch (err) {
    Swal.fire({
      icon: 'error',
      title: 'ផ្ញើសារមិនបានជោគជ័យ',
      text: err.response?.data?.message || 'សូមពិនិត្យមើលថាអ្នកបានចុច Start លើ Bot រួចរាល់ហើយ ឬនៅ!',
    });
  } finally {
    testing.value = false;
  }
};

onMounted(loadStatus);
onBeforeUnmount(stopPolling);
</script>
