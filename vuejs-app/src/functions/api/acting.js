import axios from 'axios';

const APP_API_URL = import.meta.env.VITE_APP_API_URL;

// ការធ្វើការជំនួស (Acting / Handover)

// បញ្ជីមន្ត្រីដែលខ្លួនកំពុងធ្វើការជំនួស
export function apiGetMyActing() {
  return axios.get(`${APP_API_URL}/acting/mine`);
}

// គ្រប់គ្រងការធ្វើការជំនួស (Admin / Workflow Setup)
export function apiGetActingAssignments(params = {}) {
  return axios.get(`${APP_API_URL}/manage/workflow-configs/acting`, { params });
}

export function apiCreateActingAssignment(data) {
  return axios.post(`${APP_API_URL}/manage/workflow-configs/acting`, data);
}

export function apiRevokeActingAssignment(id) {
  return axios.post(`${APP_API_URL}/manage/workflow-configs/acting/${id}/revoke`);
}
