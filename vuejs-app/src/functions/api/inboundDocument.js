import axios from 'axios';

const APP_API_URL = import.meta.env.VITE_APP_API_URL;

// 1. គណនាលេខចូលបន្ទាប់ដោយស្វ័យប្រវត្តិ
export function apiGenerateInboundNumber(params = {}) {
  return axios.get(`${APP_API_URL}/inbound-documents/generate-number`, { params });
}

// ជម្រើសនាយកដ្ឋាន ការិយាល័យ និងមន្ត្រីសម្រាប់ Dispatch
export function apiGetInboundRecipientsOptions() {
  return axios.get(`${APP_API_URL}/inbound-documents/recipients-options`);
}

// 2. ទាញយកបញ្ជីឯកសារចូល
export function apiGetInboundDocuments(params = {}) {
  return axios.get(`${APP_API_URL}/inbound-documents`, { params });
}

// 3. ទាញយកស្ថិតិឯកសារចូល
export function apiGetInboundDocumentStats() {
  return axios.get(`${APP_API_URL}/inbound-documents/stats`);
}

// 4. ទាញយកព័ត៌មានលម្អិតឯកសារចូល
export function apiGetInboundDocument(id) {
  return axios.get(`${APP_API_URL}/inbound-documents/${id}`);
}

// 5. ចុះបញ្ជីឯកសារចូលថ្មីដោយអ្នកទទួល (Receptionist Store)
export function apiCreateInboundDocument(formData) {
  return axios.post(`${APP_API_URL}/inbound-documents`, formData, {
    headers: { 'Content-Type': 'multipart/form-data' }
  });
}

// 6. កែប្រែព័ត៌មានឯកសារចូល
export function apiUpdateInboundDocument(id, formData) {
  return axios.post(`${APP_API_URL}/inbound-documents/${id}`, formData, {
    headers: { 'Content-Type': 'multipart/form-data' }
  });
}

// 7. អ្នកទទួលឯកសារបញ្ជូនទៅកាន់ជំនួយការអគ្គនាយក
export function apiSendToAssistant(id, comment = '') {
  return axios.patch(`${APP_API_URL}/inbound-documents/${id}/send-to-assistant`, { comment });
}

// 8. ជំនួយការចុះលេខជំនួយការអគ្គនាយក និងដាក់ជូនអគ្គនាយក
export function apiAssistantReceiveAndSubmitToDg(id, data) {
  return axios.post(`${APP_API_URL}/inbound-documents/${id}/assistant-receive`, data);
}

// 9. ឯកឧត្តមអគ្គនាយកធ្វើចំណារ និងចាត់ចែងលើឯកសារ
export function apiDgAnnotate(id, data) {
  if (data instanceof FormData) {
    return axios.post(`${APP_API_URL}/inbound-documents/${id}/dg-annotate`, data, {
      headers: { 'Content-Type': 'multipart/form-data' }
    });
  }
  return axios.post(`${APP_API_URL}/inbound-documents/${id}/dg-annotate`, data);
}

// 10. ជំនួយការ Scan និងចែកចាយឯកសារទៅកាន់ភាគីពាក់ព័ន្ធ
export function apiAssistantDispatch(id, formData) {
  return axios.post(`${APP_API_URL}/inbound-documents/${id}/assistant-dispatch`, formData, {
    headers: { 'Content-Type': 'multipart/form-data' }
  });
}

// 10B. ចាត់ចែង និងបញ្ជូនបន្តតាមឋានានុក្រម (Cascading Forward / Re-assign Downward)
export function apiForwardInboundDocument(id, data) {
  if (data instanceof FormData) {
    return axios.post(`${APP_API_URL}/inbound-documents/${id}/forward`, data, {
      headers: { 'Content-Type': 'multipart/form-data' }
    });
  }
  return axios.post(`${APP_API_URL}/inbound-documents/${id}/forward`, data);
}

// 11. ទទួលជ្រាប និងបញ្ចប់ដំណើរការ (Path A)
export function apiAcknowledgeInboundDocument(id, comment = '') {
  return axios.post(`${APP_API_URL}/inbound-documents/${id}/acknowledge`, { comment });
}

// 12. ទាញយកបញ្ជីបេក្ខភាពថ្នាក់ដឹកនាំសម្រាប់ឆ្លងលិខិតឆ្លើយតប
export function apiGetNextResponseApprovers(id) {
  return axios.get(`${APP_API_URL}/inbound-documents/${id}/next-response-approvers`);
}

// 13. ដាក់ស្នើព្រាងលិខិតឆ្លើយតប (Path B)
export function apiSubmitResponseDraft(id, formData) {
  return axios.post(`${APP_API_URL}/inbound-documents/${id}/submit-response`, formData, {
    headers: { 'Content-Type': 'multipart/form-data' }
  });
}

// 14. ដំណើរការឆ្លងលិខិតឆ្លើយតប (Forward, Return, DG Approve)
export function apiProcessResponseAction(id, formData) {
  return axios.post(`${APP_API_URL}/inbound-documents/${id}/response-action`, formData, {
    headers: { 'Content-Type': 'multipart/form-data' }
  });
}

// Helper: Get sanctum auth token for query string
function getAuthTokenQuery() {
  const token = localStorage.getItem('SANCTUM-TOKEN') || sessionStorage.getItem('SANCTUM-TOKEN');
  if (!token) return '';
  // ធ្វើការជំនួស (Acting): file links opened in a new tab cannot carry the header
  const actingFor = sessionStorage.getItem('ACTING_FOR_USER_ID');
  return `?token=${encodeURIComponent(token)}${actingFor ? `&acting_for=${encodeURIComponent(actingFor)}` : ''}`;
}

// 15. ទាញយកឯកសារដើម (Download Original)
export function getOriginalDownloadUrl(id) {
  return `${APP_API_URL}/inbound-documents/${id}/download-original${getAuthTokenQuery()}`;
}

// 16. ទាញយកឯកសារមានចំណារអគ្គនាយក (Download Annotated)
export function getAnnotatedDownloadUrl(id) {
  return `${APP_API_URL}/inbound-documents/${id}/download-annotated${getAuthTokenQuery()}`;
}

// 17. ទាញយកឯកសារឆ្លើយតប (Download Response)
export function getResponseDownloadUrl(responseId) {
  return `${APP_API_URL}/inbound-documents/responses/${responseId}/download${getAuthTokenQuery()}`;
}

// 17.1 មើលឯកសារដើមក្នុង Browser/Iframe (Inline View Original)
export function getViewOriginalUrl(id) {
  return `${APP_API_URL}/inbound-documents/${id}/view-original${getAuthTokenQuery()}`;
}

// 17.2 មើលឯកសារមានចំណារក្នុង Browser/Iframe (Inline View Annotated)
export function getViewAnnotatedUrl(id) {
  return `${APP_API_URL}/inbound-documents/${id}/view-annotated${getAuthTokenQuery()}`;
}

// 17.3 មើលឯកសារឆ្លើយតបក្នុង Browser/Iframe (Inline View Response)
export function getViewResponseUrl(responseId) {
  return `${APP_API_URL}/inbound-documents/responses/${responseId}/view${getAuthTokenQuery()}`;
}

// 17.4 មើលឯកសារ PDF ចំណារតាមសាខា (Inline View Branch Annotated PDF)
export function getViewAssignmentAnnotatedUrl(assignmentId) {
  return `${APP_API_URL}/inbound-documents/assignments/${assignmentId}/view-annotated${getAuthTokenQuery()}`;
}

// 17.5 ទាញយកឯកសារ PDF ចំណារតាមសាខា (Download Branch Annotated PDF)
export function getDownloadAssignmentAnnotatedUrl(assignmentId) {
  return `${APP_API_URL}/inbound-documents/assignments/${assignmentId}/download-annotated${getAuthTokenQuery()}`;
}

// 18. លុបឯកសារចូល (មានមូលហេតុសវនកម្ម)
export function apiDeleteInboundDocument(id, deleteReason = '') {
  return axios.delete(`${APP_API_URL}/inbound-documents/${id}`, {
    data: { delete_reason: deleteReason }
  });
}

// 18B. ទាញប្រវត្តិឯកសារចូលដែលបានលុប (Audit Log)
export function apiGetDeletedInboundDocuments(params = {}) {
  return axios.get(`${APP_API_URL}/inbound-documents/deleted-history`, { params });
}

// 18C. ទាញរូបភាពហត្ថលេខាផ្ទាល់ខ្លួនជា Blob (CORS-safe សម្រាប់ PDF Annotator)
export function apiGetMySignatureBlob() {
  return axios.get(`${APP_API_URL}/inbound-documents/my-signature`, {
    responseType: 'blob'
  });
}

// 19. ទាញយកទិន្នន័យសម្រាប់បោះពុម្ពសន្លឹកតាមដានឯកសារ (Routing Slip Data)
export function apiGetRoutingSlipData(id) {
  return axios.get(`${APP_API_URL}/inbound-documents/${id}/routing-slip-data`);
}

// 20. កំណត់ ឬកែសម្រួលព័ត៌មាន Telegram Chat ID
export function apiUpdateTelegramSettings(data) {
  return axios.post(`${APP_API_URL}/inbound-documents/telegram-settings`, data);
}

// 21. សាកល្បងផ្ញើសារតាម Telegram Bot (Test Connection)
export function apiTestTelegramConnection(data = {}) {
  return axios.post(`${APP_API_URL}/inbound-documents/test-telegram`, data);
}

// 22. បញ្ជីអង្គភាព/ស្ថាប័នផ្ញើឯកសារដែលបានកំណត់ទុកមុន
export function apiGetSenderOrganizations(params = {}) {
  return axios.get(`${APP_API_URL}/inbound-documents/sender-organizations`, { params });
}

// 23. បន្ថែមអង្គភាព/ស្ថាប័នថ្មី
export function apiCreateSenderOrganization(data) {
  return axios.post(`${APP_API_URL}/inbound-documents/sender-organizations`, data);
}

// 24. លុបអង្គភាព/ស្ថាប័ន
export function apiDeleteSenderOrganization(id) {
  return axios.delete(`${APP_API_URL}/inbound-documents/sender-organizations/${id}`);
}

// 25. ទាញយកលំហូរតាមដានឯកសារទាំងមូល (Visual Document Flow Tracking)
export function apiGetInboundTrackingFlow(id) {
  return axios.get(`${APP_API_URL}/inbound-documents/${id}/tracking-flow`);
}

// 26. ទាញយកព័ត៌មានលម្អិតនៃលិខិតឆ្លើយតប
export function apiGetResponseDetail(responseId) {
  return axios.get(`${APP_API_URL}/inbound-documents/responses/${responseId}`);
}

// 27. កែប្រែសេចក្តីព្រាងលិខិតឆ្លើយតប
export function apiUpdateResponseDraft(responseId, formData) {
  return axios.post(`${APP_API_URL}/inbound-documents/responses/${responseId}`, formData, {
    headers: { 'Content-Type': 'multipart/form-data' }
  });
}

// 28. ជំនួយការអគ្គនាយកចុច «បានពិនិត្យរួចរាល់»
export function apiMarkAssistantReviewed(id, notes = '') {
  return axios.post(`${APP_API_URL}/inbound-documents/${id}/assistant-review`, { notes });
}

// 29. ទាញយកការចាត់ចែងមកវិញ (Recall)
export function apiRecallInboundDocument(id) {
  return axios.post(`${APP_API_URL}/inbound-documents/${id}/recall`);
}



