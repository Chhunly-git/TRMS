import axios from 'axios';

const APP_API_URL = import.meta.env.VITE_APP_API_URL;

export function apiGetTelegramStatus() {
  return axios.get(`${APP_API_URL}/telegram/status`);
}

export function apiCreateTelegramLinkToken() {
  return axios.post(`${APP_API_URL}/telegram/link-token`);
}

export function apiVerifyTelegramLink(token) {
  return axios.post(`${APP_API_URL}/telegram/verify-link`, { token });
}

export function apiSaveTelegramSettings(data) {
  return axios.post(`${APP_API_URL}/telegram/settings`, data);
}

export function apiTestTelegram(chatId = '') {
  return axios.post(`${APP_API_URL}/telegram/test`, { chat_id: chatId || undefined });
}
