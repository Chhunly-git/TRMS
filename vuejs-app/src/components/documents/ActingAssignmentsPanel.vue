<template>
  <div class="acting-panel font-khmer">
    <!-- New acting assignment -->
    <div class="card card-outline card-warning shadow-sm mb-3">
      <div class="card-header bg-white">
        <h3 class="card-title font-weight-bold text-dark">
          <i class="fas fa-user-friends text-warning mr-1"></i> កំណត់ការធ្វើការជំនួស (Acting / Handover)
        </h3>
      </div>
      <div class="card-body">
        <p class="text-muted small mb-3">
          មន្ត្រីធ្វើការជំនួសនឹងធ្វើការក្នុងនាម (ឋានៈ និង Workflow Setup) របស់មន្ត្រីដែលត្រូវបានជំនួស
          និងមើលឃើញតែឯកសារដែលកំពុងដំណើរការប៉ុណ្ណោះ។ ប្រវត្តិនឹងកត់ត្រាឈ្មោះអ្នកដែលបានចុចពិតប្រាកដ។
        </p>
        <div class="row">
          <div class="col-md-3 form-group">
            <label class="font-weight-bold font-13">មន្ត្រីត្រូវបានជំនួស <span class="text-danger">*</span></label>
            <select v-model="form.principal_user_id" class="form-control form-control-sm">
              <option value="">-- ជ្រើសរើស --</option>
              <option v-for="u in users" :key="'p' + u.id" :value="u.id">{{ userLabel(u) }}</option>
            </select>
          </div>
          <div class="col-md-3 form-group">
            <label class="font-weight-bold font-13">មន្ត្រីធ្វើការជំនួស <span class="text-danger">*</span></label>
            <select v-model="form.acting_user_id" class="form-control form-control-sm">
              <option value="">-- ជ្រើសរើស --</option>
              <option
                v-for="u in users"
                :key="'a' + u.id"
                :value="u.id"
                :disabled="Number(u.id) === Number(form.principal_user_id)"
              >{{ userLabel(u) }}</option>
            </select>
          </div>
          <div class="col-md-2 form-group">
            <label class="font-weight-bold font-13">ចាប់ពីថ្ងៃ <span class="text-danger">*</span></label>
            <input v-model="form.starts_at" type="date" class="form-control form-control-sm" />
          </div>
          <div class="col-md-2 form-group">
            <label class="font-weight-bold font-13">ដល់ថ្ងៃ</label>
            <input v-model="form.ends_at" type="date" class="form-control form-control-sm" :min="form.starts_at" />
          </div>
          <div class="col-md-2 form-group d-flex align-items-end">
            <button class="btn btn-warning btn-sm btn-block font-weight-bold" :disabled="saving" @click="save">
              <i class="fas" :class="saving ? 'fa-spinner fa-spin' : 'fa-save'"></i> រក្សាទុក
            </button>
          </div>
          <div class="col-12 form-group mb-0">
            <input v-model="form.note" type="text" class="form-control form-control-sm" placeholder="កំណត់ចំណាំ (ឧ. បេសកកម្មក្រៅប្រទេស)" />
          </div>
        </div>
      </div>
    </div>

    <!-- List -->
    <div class="card shadow-sm border-0">
      <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <h3 class="card-title font-weight-bold text-dark mb-0">បញ្ជីការធ្វើការជំនួស</h3>
        <div class="ml-auto">
          <select v-model="status" class="form-control form-control-sm d-inline-block w-auto" @change="load">
            <option value="current">កំពុងអនុវត្ត / នាពេលខាងមុខ</option>
            <option value="all">ទាំងអស់ (រួមទាំងបានបញ្ចប់)</option>
          </select>
        </div>
      </div>
      <div class="card-body p-0 table-responsive">
        <table class="table table-hover table-sm mb-0">
          <thead class="thead-light">
            <tr>
              <th>មន្ត្រីត្រូវបានជំនួស</th>
              <th>មន្ត្រីធ្វើការជំនួស</th>
              <th>រយៈពេល</th>
              <th>ស្ថានភាព</th>
              <th>កំណត់ចំណាំ</th>
              <th class="text-right">សកម្មភាព</th>
            </tr>
          </thead>
          <tbody>
            <tr v-if="loading">
              <td colspan="6" class="text-center text-muted py-3"><i class="fas fa-spinner fa-spin mr-1"></i> កំពុងផ្ទុក...</td>
            </tr>
            <tr v-else-if="items.length === 0">
              <td colspan="6" class="text-center text-muted py-3">មិនទាន់មានការធ្វើការជំនួសនៅឡើយ</td>
            </tr>
            <tr v-for="item in items" v-else :key="item.id">
              <td>{{ userLabel(item.principal_user) }}</td>
              <td>{{ userLabel(item.acting_user) }}</td>
              <td class="text-nowrap">{{ formatDate(item.starts_at) }} → {{ item.ends_at ? formatDate(item.ends_at) : 'រហូតដល់បញ្ចប់' }}</td>
              <td>
                <span v-if="item.revoked_at" class="badge badge-secondary">បានបញ្ចប់</span>
                <span v-else-if="item.is_active" class="badge badge-success">កំពុងអនុវត្ត</span>
                <span v-else-if="isExpired(item)" class="badge badge-light border">ផុតកំណត់</span>
                <span v-else class="badge badge-info">នាពេលខាងមុខ</span>
              </td>
              <td class="small text-muted">{{ item.note || '-' }}</td>
              <td class="text-right">
                <button
                  v-if="!item.revoked_at && !isExpired(item)"
                  class="btn btn-outline-danger btn-xs"
                  @click="revoke(item)"
                >
                  <i class="fas fa-stop-circle mr-1"></i> បញ្ចប់
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, reactive, onMounted } from 'vue';
import Swal from 'sweetalert2';
import {
  apiGetActingAssignments,
  apiCreateActingAssignment,
  apiRevokeActingAssignment,
} from '@/functions/api/acting';

defineProps({
  users: { type: Array, default: () => [] },
});

const today = () => new Date().toISOString().slice(0, 10);

const items = ref([]);
const loading = ref(false);
const saving = ref(false);
const status = ref('current');
const form = reactive({
  principal_user_id: '',
  acting_user_id: '',
  starts_at: today(),
  ends_at: '',
  note: '',
});

const userLabel = (u) => {
  if (!u) return '-';
  const name = u.name_kh || u.name || '';
  return u.position?.title_kh ? `${name} (${u.position.title_kh})` : name;
};

const formatDate = (value) => {
  if (!value) return '';
  const d = new Date(value);
  return Number.isNaN(d.getTime()) ? value : d.toLocaleDateString('en-GB');
};

const isExpired = (item) => !!item.ends_at && new Date(item.ends_at) < new Date();

const load = async () => {
  loading.value = true;
  try {
    const res = await apiGetActingAssignments({ status: status.value });
    items.value = res.data?.data || [];
  } catch (err) {
    console.error('Failed to load acting assignments:', err);
  } finally {
    loading.value = false;
  }
};

const save = async () => {
  if (!form.principal_user_id || !form.acting_user_id || !form.starts_at) {
    Swal.fire({ icon: 'warning', title: 'សូមបំពេញ', text: 'សូមជ្រើសរើសមន្ត្រីទាំងពីរ និងថ្ងៃចាប់ផ្តើម!' });
    return;
  }
  saving.value = true;
  try {
    await apiCreateActingAssignment({ ...form, ends_at: form.ends_at || null });
    Swal.fire({ icon: 'success', title: 'ជោគជ័យ!', text: 'បានកំណត់ការធ្វើការជំនួសដោយជោគជ័យ!', timer: 1600, showConfirmButton: false });
    Object.assign(form, { principal_user_id: '', acting_user_id: '', starts_at: today(), ends_at: '', note: '' });
    load();
  } catch (err) {
    Swal.fire({ icon: 'error', title: 'មិនអាចរក្សាទុកបាន', text: err.response?.data?.message || 'មានបញ្ហាក្នុងការរក្សាទុក!' });
  } finally {
    saving.value = false;
  }
};

const revoke = async (item) => {
  const ok = await Swal.fire({
    icon: 'question',
    title: 'បញ្ចប់ការធ្វើការជំនួស?',
    text: `${userLabel(item.acting_user)} នឹងឈប់ធ្វើការជំនួស ${userLabel(item.principal_user)} ចាប់ពីពេលនេះ។`,
    showCancelButton: true,
    confirmButtonText: 'បញ្ចប់',
    cancelButtonText: 'បោះបង់',
    confirmButtonColor: '#dc3545',
  });
  if (!ok.isConfirmed) return;
  try {
    await apiRevokeActingAssignment(item.id);
    load();
  } catch (err) {
    Swal.fire({ icon: 'error', title: 'មិនអាចបញ្ចប់បាន', text: err.response?.data?.message || 'មានបញ្ហា!' });
  }
};

onMounted(load);
</script>

<style scoped>
.font-13 { font-size: 13px; }
</style>
