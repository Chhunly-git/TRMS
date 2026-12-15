import { defineStore } from 'pinia';
import { apiGetMyActing } from '@/functions/api/acting';

const STORAGE_KEY = 'ACTING_FOR_USER_ID';

/**
 * ការធ្វើការជំនួស (Acting): អ្នកដែលខ្លួនអាចធ្វើការជំនួស និងអ្នកដែលកំពុងជ្រើសរើសធ្វើការជំនួស
 * When actingForId is set, Inbound API calls carry the `X-Acting-For` header (see main.js).
 */
export const useActingStore = defineStore('acting', {
  state: () => ({
    principals: [],
    actingForId: getActingForId(),
    loaded: false,
  }),
  getters: {
    actingFor: (state) => state.principals.find(p => Number(p.id) === Number(state.actingForId)) || null,
  },
  actions: {
    async load() {
      this.actingForId = getActingForId();
      try {
        const res = await apiGetMyActing();
        this.principals = res.data?.data || [];
      } catch {
        this.principals = [];
      }
      this.loaded = true;
      // The acting period may have ended: fall back to working as oneself
      if (this.actingForId && !this.actingFor) this.setActingFor(null);
    },
    setActingFor(id) {
      this.actingForId = id ? Number(id) : null;
      if (this.actingForId) sessionStorage.setItem(STORAGE_KEY, String(this.actingForId));
      else sessionStorage.removeItem(STORAGE_KEY);
    },
    reset() {
      this.principals = [];
      this.setActingFor(null);
      this.loaded = false;
    },
  },
});

/** Current acting selection (sessionStorage is cleared on logout, see user store reset()). */
export const getActingForId = () => Number(sessionStorage.getItem(STORAGE_KEY)) || null;

/** Should this API URL run in acting mode? */
export const isActingAwareUrl = (url = '') => (
  url.includes('/inbound-documents') || url.includes('/workflow-configs/my-config')
);
