<template>
  <div class="pdf-annotator-shell d-flex flex-column h-100 border rounded overflow-hidden bg-dark">
    <!-- Top Toolbar -->
    <div class="pdf-toolbar bg-white border-bottom px-2 py-2 d-flex flex-wrap align-items-center justify-content-between gap-2 font-khmer">
      <!-- Left: Mode & Stamp Controls -->
      <div class="d-flex flex-wrap align-items-center gap-1">
        <div class="btn-group btn-group-sm mr-1">
          <button
            type="button"
            class="btn"
            :class="toolMode === 'select' ? 'btn-primary font-weight-bold' : 'btn-outline-secondary'"
            @click="toolMode = 'select'"
            title="ជ្រើសរើស និងអូសផ្លាស់ទីប្រអប់ចំណារ"
          >
            <i class="fas fa-mouse-pointer mr-1"></i> អូសចំណារ
          </button>
          <button
            type="button"
            class="btn"
            :class="toolMode === 'pen' ? 'btn-primary font-weight-bold' : 'btn-outline-secondary'"
            @click="toolMode = 'pen'"
            title="សរសេរ ឬគូសដោយដៃផ្ទាល់លើ PDF (Mouse / Touch / Stylus)"
          >
            <i class="fas fa-pen-nib mr-1"></i> ប៊ិចគូសផ្ទាល់
          </button>
        </div>

        <button
          v-if="mode !== 'sign_only'"
          type="button"
          class="btn btn-sm btn-outline-primary font-weight-bold mr-1"
          @click="placeOrFocusSyncedStamp"
          :disabled="!pdfLoaded"
          title="ដាក់ប្រអប់អក្សរចំណារពណ៌ខៀវលើទំព័រ PDF នេះ"
        >
          <i class="fas fa-stamp mr-1"></i>
          {{ hasSyncedStampOnCurrentPage ? 'តម្រង់ប្រអប់ចំណារ' : '+ ដាក់ចំណារលើ PDF' }}
        </button>

        <button
          type="button"
          class="btn btn-sm font-weight-bold mr-1"
          :class="mode === 'sign_only' ? 'btn-primary' : 'btn-outline-success'"
          @click="placeSignatureOnlyStamp"
          :disabled="!pdfLoaded"
          title="ដាក់តែរូបហត្ថលេខាឌីជីថលរបស់លោកអ្នកលើទំព័រ PDF នេះ (គ្មានអក្សរ ឬឈ្មោះស្ទួន)"
        >
          <i class="fas fa-signature mr-1"></i>
          {{ mode === 'sign_only' ? '+ ដាក់ហត្ថលេខារបស់ខ្ញុំ' : '+ ដាក់តែហត្ថលេខា' }}
        </button>

        <!-- Ink Color Picker -->
        <div class="d-inline-flex align-items-center bg-light border rounded px-1 py-0 mr-1" style="height: 29px;">
          <button
            v-for="c in inkColors"
            :key="c.value"
            type="button"
            class="ink-dot mx-1"
            :style="{ backgroundColor: c.value }"
            :class="{ active: inkColor === c.value }"
            :title="c.label"
            @click="setInkColor(c.value)"
          ></button>
        </div>

        <!-- Pen Size (Pen Mode) OR Font Size (Select Mode in annotate) -->
        <div v-if="toolMode === 'pen'" class="btn-group btn-group-sm mr-1">
          <button
            v-for="w in [2, 3.5, 5.5]"
            :key="w"
            type="button"
            class="btn btn-outline-secondary px-2"
            :class="{ active: penWidth === w }"
            @click="penWidth = w"
            :title="`កម្រាស់ប៊ិច ${w}px`"
          >
            <span class="d-inline-block rounded-circle bg-dark" :style="{ width: (w * 2) + 'px', height: (w * 2) + 'px' }"></span>
          </button>
        </div>
        <div v-else-if="mode !== 'sign_only'" class="btn-group btn-group-sm mr-1" title="ទំហំអក្សរចំណារ">
          <button type="button" class="btn btn-outline-secondary px-2" @click="adjustFontSize(-1)" :disabled="stampFontSize <= 11">A-</button>
          <span class="btn btn-light border disabled px-2 font-12">{{ stampFontSize }}</span>
          <button type="button" class="btn btn-outline-secondary px-2" @click="adjustFontSize(1)" :disabled="stampFontSize >= 24">A+</button>
        </div>

        <!-- Signature Toggle (for text stamp box in annotate mode) -->
        <label
          v-if="mode !== 'sign_only'"
          class="btn btn-sm mb-0 mr-1 cursor-pointer"
          :class="includeSignature ? 'btn-info text-white' : 'btn-outline-info'"
          title="ភ្ជាប់ហត្ថលេខា និងកាលបរិច្ឆេទនៅក្រោមអក្សរចំណារ"
        >
          <input type="checkbox" class="d-none" v-model="includeSignature" @change="onToggleSignature" />
          <i class="fas fa-signature mr-1"></i> ហត្ថលេខា & ថ្ងៃខែ
        </label>

        <!-- Undo / Clear -->
        <button
          type="button"
          class="btn btn-sm btn-outline-secondary"
          @click="undoLastStroke"
          :disabled="currentPageStrokes.length === 0"
          title="ត្រឡប់ក្រោយការគូសចុងក្រោយ (Undo)"
        >
          <i class="fas fa-undo"></i>
        </button>
        <button
          type="button"
          class="btn btn-sm btn-outline-danger"
          @click="clearCurrentPage"
          :disabled="!hasAnnotationsOnCurrentPage"
          title="សម្អាតចំណារលើទំព័រនេះ"
        >
          <i class="fas fa-eraser"></i>
        </button>
      </div>

      <!-- Right: Page & Zoom Controls -->
      <div class="d-flex align-items-center gap-1">
        <span v-if="isAnnotated" class="badge badge-success font-11 mr-1" title="ឯកសារនេះមានចំណារពីមុនរួចហើយ លោកអ្នកអាចចារបន្ថែមលើឯកសារដដែលនេះបាន">
          <i class="fas fa-layer-group mr-1"></i>មានចំណារស្រាប់
        </span>
        <div class="btn-group btn-group-sm mr-1" v-if="totalPages > 1">
          <button type="button" class="btn btn-outline-secondary" :disabled="currentPage <= 1" @click="goToPage(currentPage - 1)">
            <i class="fas fa-chevron-left"></i>
          </button>
          <span class="btn btn-light border disabled font-12 px-2">{{ currentPage }} / {{ totalPages }}</span>
          <button type="button" class="btn btn-outline-secondary" :disabled="currentPage >= totalPages" @click="goToPage(currentPage + 1)">
            <i class="fas fa-chevron-right"></i>
          </button>
        </div>
        <div class="btn-group btn-group-sm">
          <button type="button" class="btn btn-outline-secondary px-2" @click="changeZoom(-0.15)" :disabled="zoomScale <= 0.6">
            <i class="fas fa-search-minus"></i>
          </button>
          <span class="btn btn-light border disabled font-11 px-2">{{ Math.round(zoomScale * 100) }}%</span>
          <button type="button" class="btn btn-outline-secondary px-2" @click="changeZoom(0.15)" :disabled="zoomScale >= 1.8">
            <i class="fas fa-search-plus"></i>
          </button>
        </div>
      </div>
    </div>

    <!-- Subtle Help Strip -->
    <div class="bg-light border-bottom px-3 py-1 d-flex align-items-center justify-content-between font-khmer font-11 text-muted">
      <div>
        <span v-if="mode === 'sign_only' && toolMode === 'select'">
          <i class="fas fa-signature text-primary mr-1"></i>
          ចុច <strong>«+ ដាក់ហត្ថលេខារបស់ខ្ញុំ»</strong> ឬចុចផ្ទាល់លើកន្លែងហត្ថលេខាក្នុង PDF ដើម្បីដាក់រូបហត្ថលេខា រួចអូសតម្រង់ទីតាំង និងពង្រីក/បង្រួមតាមចិត្ត។
        </span>
        <span v-else-if="toolMode === 'select'">
          <i class="fas fa-info-circle text-primary mr-1"></i>
          ចុច <strong>«+ ដាក់ចំណារលើ PDF»</strong> ឬ <strong>«+ ដាក់តែហត្ថលេខា»</strong> រួចអូសតម្រង់ទីតាំងតាមចិត្ត។
        </span>
        <span v-else>
          <i class="fas fa-pen-nib text-primary mr-1"></i>
          កំពុងប្រើ <strong>ប៊ិចគូសផ្ទាល់</strong> — លោកអ្នកអាចសរសេរ ឬគូសផ្ទាល់លើទំព័រ PDF ដោយ Mouse / ម្រាមដៃ / ប៊ិច Stylus។
        </span>
      </div>
      <div v-if="totalAnnotationCount > 0" class="text-primary font-weight-bold text-nowrap ml-2">
        <i class="fas fa-check-circle mr-1"></i>{{ mode === 'sign_only' ? 'បានដាក់ហត្ថលេខាលើ PDF' : 'បានដាក់ចំណារលើ PDF' }} ({{ totalAnnotationCount }})
      </div>
    </div>

    <!-- Canvas Viewport -->
    <div
      ref="viewportRef"
      class="pdf-viewport flex-grow-1 position-relative p-3"
      style="overflow: auto; background: #4b5563; min-height: 460px;"
    >
      <!-- Loading State -->
      <div v-if="loading" class="text-center text-white my-auto py-5 font-khmer">
        <div class="spinner-border text-light mb-2" role="status"></div>
        <div class="font-13">កំពុងផ្ទុកឯកសារ PDF...</div>
      </div>

      <!-- No File / Error State -->
      <div v-else-if="loadError || (!fileUrl && !fileObject)" class="text-center text-white my-auto py-5 px-4 font-khmer">
        <i class="fas fa-file-pdf fa-3x text-warning mb-3 opacity-75"></i>
        <p class="mb-1 font-weight-bold">{{ loadError || 'ឯកសារនេះមិនទាន់មាន File Scan (PDF) ភ្ជាប់មកជាមួយឡើយ' }}</p>
        <small class="text-light opacity-75">
          {{ mode === 'sign_only' ? 'សូមជ្រើសរើសឯកសារ PDF ដើម្បីមើល និងដាក់ហត្ថលេខារបស់លោកអ្នក។' : 'លោកអ្នកនៅតែអាចកត់ត្រាចំណារជាអត្ថបទ និងចាត់ចែងនៅផ្នែកខាងស្តាំបានតាមធម្មតា។' }}
        </small>
      </div>

      <!-- Rendered PDF Page + Interactive Overlay -->
      <div
        v-show="pdfLoaded && !loading && !loadError"
        ref="stageRef"
        class="pdf-page-stage position-relative bg-white shadow-lg mx-auto"
        :style="{
          width: stageWidth + 'px',
          height: stageHeight + 'px',
          minWidth: stageWidth + 'px',
          minHeight: stageHeight + 'px',
          flexShrink: 0,
        }"
        @click="onStageClick"
      >
        <!-- Layer 1: Rendered PDF Canvas -->
        <canvas ref="pdfCanvasRef" class="d-block w-100 h-100" style="pointer-events: none;"></canvas>

        <!-- Layer 2: Freehand Drawing Canvas -->
        <canvas
          ref="drawCanvasRef"
          class="position-absolute"
          style="top: 0; left: 0; width: 100%; height: 100%; touch-action: none;"
          :style="{ cursor: toolMode === 'pen' ? 'crosshair' : 'default', pointerEvents: toolMode === 'pen' ? 'auto' : 'none' }"
          @pointerdown="onPointerDown"
          @pointermove="onPointerMove"
          @pointerup="onPointerUp"
          @pointercancel="onPointerUp"
          @pointerleave="onPointerUp"
        ></canvas>

        <!-- Layer 3: Draggable Khmer Blue-Ink Stamp Boxes -->
        <div
          v-for="box in currentPageBoxes"
          :key="box.id"
          class="pdf-stamp-box position-absolute font-khmer"
          :class="{ 'is-dragging': draggingBoxId === box.id, 'pen-passthrough': toolMode === 'pen' }"
          :style="getBoxStyle(box)"
          @pointerdown.stop="startDragBox($event, box)"
          @click.stop
        >
          <!-- Floating Box Mini Handle Bar (positioned outside above box so box.yPct aligns 1:1 with exported text) -->
          <div class="stamp-box-actions d-flex align-items-center justify-content-between">
            <span class="badge badge-primary font-10 px-1 shadow-xs" style="cursor: move;">
              <i class="fas fa-arrows-alt mr-1"></i>អូសផ្លាស់ទី
            </span>
            <button
              type="button"
              class="btn btn-xs btn-danger py-0 px-1 line-height-1 shadow-xs"
              style="font-size: 10px;"
              title="លុបប្រអប់ចំណារនេះ"
              @pointerdown.stop
              @click.stop="removeBox(box.id)"
            >
              &times;
            </button>
          </div>

          <!-- KIND A: Signature-Only Image Stamp (គ្មានអក្សរ/ថ្ងៃខែ/ឈ្មោះស្ទួន) -->
          <template v-if="box.kind === 'signature'">
            <img
              v-if="signatureBlobUrl"
              :src="signatureBlobUrl"
              alt="ហត្ថលេខា"
              class="d-block w-100 h-auto"
              style="object-fit: contain; pointer-events: none;"
            />
            <div v-else class="text-center text-danger font-11 py-2">
              <i class="fas fa-exclamation-circle mr-1"></i>មិនទាន់មានរូបហត្ថលេខា
            </div>
          </template>

          <!-- KIND B: Full Annotation Stamp Box (Text + Optional Date/Signature/Moul Name) -->
          <template v-else>
            <!-- Annotation Text Content (Centered) -->
            <div
              class="stamp-text-body text-center"
              :style="{
                color: box.color,
                fontSize: (box.fontSize * zoomScale) + 'px',
                lineHeight: 1.45,
              }"
            >
              {{ getBoxDisplayText(box) || '(សូមជ្រើសអ្នកទទួល ឬវាយចំណារនៅខាងស្តាំ...)' }}
            </div>

            <!-- Optional Signature + Date (no 'ថ្ងៃទី') + Signer Name (Khmer Moul font) -->
            <div
              v-if="box.includeSignature"
              class="stamp-signature-block text-center"
              :style="{ color: box.color, marginTop: (4 * zoomScale) + 'px' }"
            >
              <div
                :style="{
                  fontSize: (Math.max(9, box.fontSize - 3) * zoomScale) + 'px',
                  lineHeight: 1.45,
                  marginBottom: (2 * zoomScale) + 'px',
                }"
              >
                {{ todayFormattedKh }}
              </div>
              <img
                v-if="signatureBlobUrl"
                :src="signatureBlobUrl"
                alt="ហត្ថលេខា"
                class="d-block mx-auto"
                :style="{
                  maxHeight: (46 * zoomScale) + 'px',
                  maxWidth: (130 * zoomScale) + 'px',
                  objectFit: 'contain',
                  marginBottom: (4 * zoomScale) + 'px',
                }"
              />
              <div
                v-if="signerName"
                class="stamp-signer-moul"
                :style="{
                  fontSize: (Math.max(10, box.fontSize - 1) * zoomScale) + 'px',
                  lineHeight: 1.45,
                }"
              >
                {{ signerName }}
              </div>
            </div>
          </template>

          <!-- Resize Width Handle (Bottom-Right) -->
          <div
            class="stamp-resize-handle"
            title="អូសដើម្បីពង្រីក/បង្រួមទទឹងប្រអប់ចំណារ"
            @pointerdown.stop="startResizeBox($event, box)"
          ></div>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount, nextTick } from 'vue';
import axios from 'axios';
import * as pdfjsLib from 'pdfjs-dist';
import pdfjsWorker from 'pdfjs-dist/build/pdf.worker.min.mjs?url';
import { PDFDocument, degrees } from 'pdf-lib';
import { apiGetMySignatureBlob } from '../../functions/api/inboundDocument';

pdfjsLib.GlobalWorkerOptions.workerSrc = pdfjsWorker;

const emit = defineEmits(['request-signature']);

const props = defineProps({
  fileUrl: { type: String, default: '' },
  fileObject: { type: Object, default: null },
  mode: { type: String, default: 'annotate' }, // 'annotate' | 'sign_only'
  isAnnotated: { type: Boolean, default: false },
  annotationText: { type: String, default: '' },
  signerName: { type: String, default: '' },
  signerTitle: { type: String, default: '' },
  hasSignatureImage: { type: Boolean, default: false },
});

const inkColors = [
  { label: 'ទឹកប៊ិចខៀវផ្លូវការ', value: '#003399' },
  { label: 'ទឹកប៊ិចក្រហម', value: '#c81e1e' },
  { label: 'ទឹកប៊ិចខ្មៅ', value: '#111827' },
];

const viewportRef = ref(null);
const stageRef = ref(null);
const pdfCanvasRef = ref(null);
const drawCanvasRef = ref(null);

const loading = ref(false);
const loadError = ref('');
const pdfLoaded = ref(false);
const totalPages = ref(0);
const currentPage = ref(1);
const zoomScale = ref(1.0);
const stageWidth = ref(595);
const stageHeight = ref(842);

const toolMode = ref('select'); // 'select' | 'pen'
const inkColor = ref('#003399');
const penWidth = ref(2.5);
const stampFontSize = ref(14);
const includeSignature = ref(true);

// Per-page state
// boxesByPage: { [pageNum]: Array<{ id, isSynced, customText, xPct, yPct, widthPct, fontSize, color, includeSignature }> }
// strokesByPage: { [pageNum]: Array<{ color, widthNorm, points: Array<{ xPct, yPct }> }> }
const boxesByPage = ref({});
const strokesByPage = ref({});

// Signature image cache
const signatureBlobUrl = ref('');
let signatureImgEl = null;
let signatureLoadedAttempted = false;

// Internal PDF binary & pdf.js document (non-reactive for performance & pdf.js proxy safety)
let originalPdfBytes = null;
let pdfJsDoc = null;
let currentRenderTask = null;
let pageBaseDimensions = {}; // { [pageNum]: { width, height } } at scale 1.0

// Pointer drawing state
let isDrawing = false;
let activeStroke = null;

// Drag / Resize box state
const draggingBoxId = ref(null);
let dragState = null;

const todayFormattedKh = computed(() => {
  const d = new Date();
  const dd = String(d.getDate()).padStart(2, '0');
  const mm = String(d.getMonth() + 1).padStart(2, '0');
  const yyyy = d.getFullYear();
  return `${dd}/${mm}/${yyyy}`;
});

const currentPageBoxes = computed(() => boxesByPage.value[currentPage.value] || []);
const currentPageStrokes = computed(() => strokesByPage.value[currentPage.value] || []);

const hasSyncedStampOnCurrentPage = computed(() =>
  currentPageBoxes.value.some(b => b.isSynced)
);

const hasAnnotationsOnCurrentPage = computed(() =>
  currentPageBoxes.value.length > 0 || currentPageStrokes.value.length > 0
);

const totalAnnotationCount = computed(() => {
  let count = 0;
  Object.values(boxesByPage.value).forEach(arr => { count += (arr?.length || 0); });
  Object.values(strokesByPage.value).forEach(arr => { count += (arr?.length || 0); });
  return count;
});

const getBoxDisplayText = (box) => {
  return box.isSynced ? (props.annotationText || '') : (box.customText || '');
};

const getBoxStyle = (box) => ({
  left: `${box.xPct * 100}%`,
  top: `${box.yPct * 100}%`,
  width: `${box.widthPct * 100}%`,
  padding: `${6 * zoomScale.value}px ${8 * zoomScale.value}px`,
  boxSizing: 'border-box',
});

const ensureSignatureLoaded = async (force = false) => {
  if (signatureLoadedAttempted && !force) return;
  signatureLoadedAttempted = true;
  if (!props.hasSignatureImage) {
    if (signatureBlobUrl.value) {
      URL.revokeObjectURL(signatureBlobUrl.value);
    }
    signatureBlobUrl.value = '';
    signatureImgEl = null;
    return;
  }
  try {
    const res = await apiGetMySignatureBlob();
    if (res?.data && res.data.size > 0) {
      if (signatureBlobUrl.value) {
        URL.revokeObjectURL(signatureBlobUrl.value);
      }
      const url = URL.createObjectURL(res.data);
      signatureBlobUrl.value = url;
      await new Promise((resolve) => {
        const img = new Image();
        img.onload = () => { signatureImgEl = img; resolve(); };
        img.onerror = () => resolve();
        img.src = url;
      });
    }
  } catch (e) {
    // User may not have uploaded a signature image yet — gracefully ignore
  }
};

const reloadSignature = async () => {
  await nextTick();
  await ensureSignatureLoaded(true);
};

const onToggleSignature = async () => {
  if (includeSignature.value) {
    await ensureSignatureLoaded();
  }
  // Sync flag to current page's synced stamp(s)
  currentPageBoxes.value.forEach(b => {
    if (b.isSynced) b.includeSignature = includeSignature.value;
  });
};

const setInkColor = (color) => {
  inkColor.value = color;
  currentPageBoxes.value.forEach(b => {
    if (b.isSynced) b.color = color;
  });
};

const adjustFontSize = (delta) => {
  const next = Math.min(24, Math.max(11, stampFontSize.value + delta));
  stampFontSize.value = next;
  currentPageBoxes.value.forEach(b => {
    if (b.isSynced) b.fontSize = next;
  });
};

// Convert image bytes (JPG/PNG) into a clean single-page PDF so images can also be annotated & exported as PDF
const wrapImageBytesAsPdf = async (arrayBuffer, contentType) => {
  const pdfDoc = await PDFDocument.create();
  const isPng = (contentType || '').toLowerCase().includes('png');
  const embedded = isPng
    ? await pdfDoc.embedPng(arrayBuffer)
    : await pdfDoc.embedJpg(arrayBuffer);

  // Fit to A4 width (595pt) preserving aspect ratio
  const targetWidth = 595;
  const scale = targetWidth / embedded.width;
  const targetHeight = embedded.height * scale;
  const page = pdfDoc.addPage([targetWidth, targetHeight]);
  page.drawImage(embedded, { x: 0, y: 0, width: targetWidth, height: targetHeight });
  return await pdfDoc.save();
};

const loadPdfDocument = async () => {
  loadError.value = '';
  pdfLoaded.value = false;
  totalPages.value = 0;
  currentPage.value = 1;
  boxesByPage.value = {};
  strokesByPage.value = {};
  pageBaseDimensions = {};
  originalPdfBytes = null;

  if (pdfJsDoc) {
    try { await pdfJsDoc.destroy(); } catch (_) {}
    pdfJsDoc = null;
  }

  if (!props.fileObject && !props.fileUrl) {
    return;
  }

  loading.value = true;
  try {
    let arrayBuffer;
    let contentType = '';
    if (props.fileObject) {
      arrayBuffer = await props.fileObject.arrayBuffer();
      contentType = props.fileObject.type || '';
    } else {
      const response = await axios.get(props.fileUrl, { responseType: 'arraybuffer' });
      arrayBuffer = response.data;
      contentType = response.headers?.['content-type'] || '';
    }
    const rawBytes = new Uint8Array(arrayBuffer);

    // Detect PDF header (%PDF)
    const isPdf = rawBytes.length >= 4
      && rawBytes[0] === 0x25 && rawBytes[1] === 0x50
      && rawBytes[2] === 0x44 && rawBytes[3] === 0x46;

    if (isPdf) {
      originalPdfBytes = rawBytes;
    } else if (contentType.startsWith('image/')) {
      originalPdfBytes = await wrapImageBytesAsPdf(arrayBuffer, contentType);
    } else {
      loadError.value = 'ឯកសារនេះមិនមែនជាប្រភេទ PDF ឬរូបភាពដែលអាចសរសេរចំណារផ្ទាល់បានឡើយ។';
      loading.value = false;
      return;
    }

    const loadingTask = pdfjsLib.getDocument({ data: originalPdfBytes.slice() });
    pdfJsDoc = await loadingTask.promise;
    totalPages.value = pdfJsDoc.numPages;

    // Auto-calculate comfortable initial zoom to fit viewport width
    const firstPage = await pdfJsDoc.getPage(1);
    const vp1 = firstPage.getViewport({ scale: 1.0 });
    pageBaseDimensions[1] = { width: vp1.width, height: vp1.height };

    await nextTick();
    if (viewportRef.value && viewportRef.value.clientWidth > 100) {
      const availW = viewportRef.value.clientWidth - 40;
      const fitScale = Math.min(1.25, Math.max(0.7, availW / vp1.width));
      zoomScale.value = Math.round(fitScale * 20) / 20;
    } else {
      zoomScale.value = 1.0;
    }

    pdfLoaded.value = true;
    loading.value = false;
    await nextTick();
    await renderCurrentPage();

    if (includeSignature.value) {
      ensureSignatureLoaded();
    }
  } catch (err) {
    console.error('PdfAnnotator load error:', err);
    loadError.value = 'មិនអាចផ្ទុកឯកសារ PDF បានឡើយ! សូមពិនិត្យឯកសារម្តងទៀត។';
    loading.value = false;
  }
};

const renderCurrentPage = async () => {
  if (!pdfJsDoc || !pdfCanvasRef.value || !drawCanvasRef.value) return;

  if (currentRenderTask) {
    try { currentRenderTask.cancel(); } catch (_) {}
    currentRenderTask = null;
  }

  const page = await pdfJsDoc.getPage(currentPage.value);
  const baseVp = page.getViewport({ scale: 1.0 });
  pageBaseDimensions[currentPage.value] = { width: baseVp.width, height: baseVp.height };

  const dpr = Math.min(window.devicePixelRatio || 1, 2);
  const viewport = page.getViewport({ scale: zoomScale.value });

  stageWidth.value = Math.round(viewport.width);
  stageHeight.value = Math.round(viewport.height);

  const canvas = pdfCanvasRef.value;
  const ctx = canvas.getContext('2d');
  canvas.width = Math.round(viewport.width * dpr);
  canvas.height = Math.round(viewport.height * dpr);

  const renderContext = {
    canvasContext: ctx,
    viewport,
    transform: dpr !== 1 ? [dpr, 0, 0, dpr, 0, 0] : null,
  };

  currentRenderTask = page.render(renderContext);
  try {
    await currentRenderTask.promise;
  } catch (err) {
    if (err?.name !== 'RenderingCancelledException') {
      console.error('PDF render error:', err);
    }
  } finally {
    currentRenderTask = null;
  }

  // Resize & redraw overlay canvas
  const drawCanvas = drawCanvasRef.value;
  drawCanvas.width = Math.round(viewport.width * dpr);
  drawCanvas.height = Math.round(viewport.height * dpr);
  redrawStrokesCanvas();
};

const redrawStrokesCanvas = () => {
  const drawCanvas = drawCanvasRef.value;
  if (!drawCanvas) return;
  const ctx = drawCanvas.getContext('2d');
  ctx.clearRect(0, 0, drawCanvas.width, drawCanvas.height);

  const strokes = currentPageStrokes.value;
  if (!strokes.length) return;

  strokes.forEach(stroke => {
    if (!stroke.points || stroke.points.length === 0) return;
    ctx.save();
    ctx.strokeStyle = stroke.color;
    ctx.fillStyle = stroke.color;
    ctx.lineCap = 'round';
    ctx.lineJoin = 'round';
    ctx.lineWidth = Math.max(1.5, stroke.widthNorm * drawCanvas.width);

    if (stroke.points.length === 1) {
      const p = stroke.points[0];
      ctx.beginPath();
      ctx.arc(p.xPct * drawCanvas.width, p.yPct * drawCanvas.height, ctx.lineWidth / 2, 0, Math.PI * 2);
      ctx.fill();
    } else {
      ctx.beginPath();
      const first = stroke.points[0];
      ctx.moveTo(first.xPct * drawCanvas.width, first.yPct * drawCanvas.height);
      for (let i = 1; i < stroke.points.length - 1; i++) {
        const curr = stroke.points[i];
        const next = stroke.points[i + 1];
        const midX = ((curr.xPct + next.xPct) / 2) * drawCanvas.width;
        const midY = ((curr.yPct + next.yPct) / 2) * drawCanvas.height;
        ctx.quadraticCurveTo(curr.xPct * drawCanvas.width, curr.yPct * drawCanvas.height, midX, midY);
      }
      const last = stroke.points[stroke.points.length - 1];
      ctx.lineTo(last.xPct * drawCanvas.width, last.yPct * drawCanvas.height);
      ctx.stroke();
    }
    ctx.restore();
  });
};

// Freehand Pen Pointer Events
const getNormalizedPoint = (e) => {
  const rect = drawCanvasRef.value.getBoundingClientRect();
  return {
    xPct: Math.min(1, Math.max(0, (e.clientX - rect.left) / rect.width)),
    yPct: Math.min(1, Math.max(0, (e.clientY - rect.top) / rect.height)),
  };
};

const onPointerDown = (e) => {
  if (toolMode.value !== 'pen' || !pdfLoaded.value) return;
  e.preventDefault();
  drawCanvasRef.value?.setPointerCapture?.(e.pointerId);
  isDrawing = true;
  const pt = getNormalizedPoint(e);
  activeStroke = {
    color: inkColor.value,
    widthNorm: penWidth.value / Math.max(stageWidth.value, 400),
    points: [pt],
  };
  if (!strokesByPage.value[currentPage.value]) {
    strokesByPage.value[currentPage.value] = [];
  }
  strokesByPage.value[currentPage.value].push(activeStroke);
  redrawStrokesCanvas();
};

const onPointerMove = (e) => {
  if (!isDrawing || !activeStroke) return;
  e.preventDefault();
  const pt = getNormalizedPoint(e);
  const last = activeStroke.points[activeStroke.points.length - 1];
  const dist = Math.hypot(pt.xPct - last.xPct, pt.yPct - last.yPct);
  if (dist > 0.0015) {
    activeStroke.points.push(pt);
    redrawStrokesCanvas();
  }
};

const onPointerUp = (e) => {
  if (!isDrawing) return;
  isDrawing = false;
  activeStroke = null;
  try { drawCanvasRef.value?.releasePointerCapture?.(e.pointerId); } catch (_) {}
};

// Text Stamp Placement & Dragging
const placeStampAt = async (xPct, yPct) => {
  if (!pdfLoaded.value) return;
  if (includeSignature.value) {
    await ensureSignatureLoaded();
  }
  if (!boxesByPage.value[currentPage.value]) {
    boxesByPage.value[currentPage.value] = [];
  }
  const existing = boxesByPage.value[currentPage.value].find(b => b.isSynced);
  if (existing) {
    existing.xPct = Math.min(0.65, Math.max(0.02, xPct));
    existing.yPct = Math.min(0.82, Math.max(0.02, yPct));
    existing.color = inkColor.value;
    existing.fontSize = stampFontSize.value;
    existing.includeSignature = includeSignature.value;
    return;
  }

  boxesByPage.value[currentPage.value].push({
    id: `box_${Date.now()}_${Math.random().toString(36).slice(2, 6)}`,
    isSynced: true,
    customText: '',
    xPct: Math.min(0.62, Math.max(0.02, xPct)),
    yPct: Math.min(0.80, Math.max(0.02, yPct)),
    widthPct: 0.36,
    fontSize: stampFontSize.value,
    color: inkColor.value,
    includeSignature: includeSignature.value,
  });
};

const placeOrFocusSyncedStamp = () => {
  toolMode.value = 'select';
  placeStampAt(0.06, 0.08);
};

const placeSignatureAt = async (xPct = 0.62, yPct = 0.72) => {
  if (!pdfLoaded.value) return;
  toolMode.value = 'select';
  if (!props.hasSignatureImage) {
    emit('request-signature');
    return;
  }
  await ensureSignatureLoaded();
  if (!signatureBlobUrl.value) {
    emit('request-signature');
    return;
  }
  if (!boxesByPage.value[currentPage.value]) {
    boxesByPage.value[currentPage.value] = [];
  }
  boxesByPage.value[currentPage.value].push({
    id: `sig_${Date.now()}_${Math.random().toString(36).slice(2, 6)}`,
    kind: 'signature',
    isSynced: false,
    customText: '',
    xPct: Math.min(0.75, Math.max(0.02, xPct)),
    yPct: Math.min(0.84, Math.max(0.02, yPct)),
    widthPct: 0.24,
    fontSize: stampFontSize.value,
    color: inkColor.value,
    includeSignature: false,
  });
};

const placeSignatureOnlyStamp = () => {
  placeSignatureAt(0.62, 0.72);
};

const onStageClick = (e) => {
  if (toolMode.value !== 'select' || !pdfLoaded.value || !stageRef.value) return;
  const rect = stageRef.value.getBoundingClientRect();
  const xPct = (e.clientX - rect.left) / rect.width;
  const yPct = (e.clientY - rect.top) / rect.height;

  if (props.mode === 'sign_only') {
    const hasSigOnPage = currentPageBoxes.value.some(b => b.kind === 'signature');
    if (!hasSigOnPage) {
      placeSignatureAt(Math.max(0.02, xPct - 0.10), Math.max(0.02, yPct - 0.04));
    }
    return;
  }

  // Clicking blank space on PDF places the synced stamp right where the user clicked (if not already placed)
  if (!hasSyncedStampOnCurrentPage.value) {
    placeStampAt(Math.max(0.02, xPct - 0.05), Math.max(0.02, yPct - 0.03));
  }
};

const removeBox = (boxId) => {
  const list = boxesByPage.value[currentPage.value];
  if (!list) return;
  boxesByPage.value[currentPage.value] = list.filter(b => b.id !== boxId);
};

const startDragBox = (e, box) => {
  if (toolMode.value !== 'select') return;
  e.preventDefault();
  draggingBoxId.value = box.id;
  dragState = {
    type: 'move',
    box,
    startX: e.clientX,
    startY: e.clientY,
    origXPct: box.xPct,
    origYPct: box.yPct,
  };
  window.addEventListener('pointermove', onWindowPointerMove);
  window.addEventListener('pointerup', onWindowPointerUp);
};

const startResizeBox = (e, box) => {
  if (toolMode.value !== 'select') return;
  e.preventDefault();
  draggingBoxId.value = box.id;
  dragState = {
    type: 'resize',
    box,
    startX: e.clientX,
    origWidthPct: box.widthPct,
  };
  window.addEventListener('pointermove', onWindowPointerMove);
  window.addEventListener('pointerup', onWindowPointerUp);
};

const onWindowPointerMove = (e) => {
  if (!dragState || !stageRef.value) return;
  const rect = stageRef.value.getBoundingClientRect();
  if (dragState.type === 'move') {
    const dxPct = (e.clientX - dragState.startX) / rect.width;
    const dyPct = (e.clientY - dragState.startY) / rect.height;
    dragState.box.xPct = Math.min(1 - dragState.box.widthPct, Math.max(0, dragState.origXPct + dxPct));
    dragState.box.yPct = Math.min(0.92, Math.max(0, dragState.origYPct + dyPct));
  } else if (dragState.type === 'resize') {
    const dxPct = (e.clientX - dragState.startX) / rect.width;
    dragState.box.widthPct = Math.min(0.92 - dragState.box.xPct, Math.max(0.18, dragState.origWidthPct + dxPct));
  }
};

const onWindowPointerUp = () => {
  draggingBoxId.value = null;
  dragState = null;
  window.removeEventListener('pointermove', onWindowPointerMove);
  window.removeEventListener('pointerup', onWindowPointerUp);
};

const undoLastStroke = () => {
  const list = strokesByPage.value[currentPage.value];
  if (list && list.length > 0) {
    list.pop();
    redrawStrokesCanvas();
  }
};

const clearCurrentPage = () => {
  boxesByPage.value[currentPage.value] = [];
  strokesByPage.value[currentPage.value] = [];
  redrawStrokesCanvas();
};

const goToPage = async (pageNum) => {
  if (pageNum < 1 || pageNum > totalPages.value) return;
  currentPage.value = pageNum;
  await renderCurrentPage();
};

const changeZoom = async (delta) => {
  const next = Math.min(1.8, Math.max(0.6, Math.round((zoomScale.value + delta) * 20) / 20));
  if (next === zoomScale.value) return;
  zoomScale.value = next;
  await renderCurrentPage();
};

// Wrap Khmer / Unicode text cleanly onto canvas lines
const wrapCanvasText = (ctx, text, maxWidth) => {
  const paragraphs = String(text || '').split('\n');
  const lines = [];
  for (const para of paragraphs) {
    if (!para.trim()) {
      lines.push('');
      continue;
    }
    // Split on spaces while keeping Khmer segments intact; fall back to char-level wrap if a single token exceeds maxWidth
    const words = para.split(/(\s+)/);
    let currentLine = '';
    for (const token of words) {
      const testLine = currentLine + token;
      if (ctx.measureText(testLine).width <= maxWidth) {
        currentLine = testLine;
      } else {
        if (currentLine.trim()) {
          lines.push(currentLine.trimEnd());
          currentLine = token.trimStart();
        } else {
          // Single long Khmer word without spaces — break gently by grapheme/char
          let chunk = '';
          for (const ch of token) {
            if (ctx.measureText(chunk + ch).width > maxWidth && chunk.length > 0) {
              lines.push(chunk);
              chunk = ch;
            } else {
              chunk += ch;
            }
          }
          currentLine = chunk;
        }
      }
    }
    if (currentLine) lines.push(currentLine.trimEnd());
  }
  return lines;
};

// Export flattened PDF with crisp High-DPI Khmer Unicode annotations + freehand strokes
const hasAnnotations = () => {
  const hasBoxes = Object.values(boxesByPage.value).some(arr =>
    (arr || []).some(b =>
      b.kind === 'signature'
      || getBoxDisplayText(b).trim().length > 0
      || b.includeSignature
    )
  );
  const hasStrokes = Object.values(strokesByPage.value).some(arr => (arr || []).length > 0);
  return hasBoxes || hasStrokes;
};

const exportAnnotatedPdfFile = async (filename = 'annotated_document.pdf') => {
  if (!originalPdfBytes || !hasAnnotations()) {
    return null;
  }

  // Ensure Siemreap & Moul fonts are fully loaded so Canvas renders Khmer script sharply
  if (document.fonts) {
    try {
      await Promise.all([
        document.fonts.load('400 20px "Moul"'),
        document.fonts.load('400 20px "Khmer OS Muol Light"'),
        document.fonts.load('400 20px "Siemreap"'),
        document.fonts.load('400 20px "Khmer OS Siemreap"'),
        document.fonts.ready,
      ]);
    } catch (_) {}
  }

  const pdfDoc = await PDFDocument.load(originalPdfBytes.slice());
  const pages = pdfDoc.getPages();
  const EXPORT_SCALE = 2.5;

  for (let i = 0; i < pages.length; i++) {
    const pageNum = i + 1;
    const boxes = (boxesByPage.value[pageNum] || []).filter(
      b => b.kind === 'signature' || getBoxDisplayText(b).trim().length > 0 || b.includeSignature
    );
    const strokes = strokesByPage.value[pageNum] || [];
    if (boxes.length === 0 && strokes.length === 0) continue;

    const page = pages[i];

    // 1. Compute exact visible CropBox (clamped inside MediaBox) & page /Rotate angle
    // This guarantees 1:1 coordinate parity with pdfjs-dist's rendered viewport!
    const media = page.getMediaBox();
    const rawCrop = page.getCropBox() || media;
    const cx = Math.max(media.x, rawCrop.x);
    const cy = Math.max(media.y, rawCrop.y);
    const cx2 = Math.min(media.x + media.width, rawCrop.x + rawCrop.width);
    const cy2 = Math.min(media.y + media.height, rawCrop.y + rawCrop.height);
    const cropW = Math.max(1, cx2 - cx);
    const cropH = Math.max(1, cy2 - cy);

    const rot = ((page.getRotation().angle % 360) + 360) % 360;
    const isRotated90 = rot === 90 || rot === 270;
    const visW = isRotated90 ? cropH : cropW;
    const visH = isRotated90 ? cropW : cropH;

    const cw = Math.round(visW * EXPORT_SCALE);
    const ch = Math.round(visH * EXPORT_SCALE);

    const offscreen = document.createElement('canvas');
    offscreen.width = cw;
    offscreen.height = ch;
    const ctx = offscreen.getContext('2d');

    // 2. Draw Freehand Strokes
    strokes.forEach(stroke => {
      if (!stroke.points || stroke.points.length === 0) return;
      ctx.save();
      ctx.strokeStyle = stroke.color;
      ctx.fillStyle = stroke.color;
      ctx.lineCap = 'round';
      ctx.lineJoin = 'round';
      ctx.lineWidth = Math.max(2, stroke.widthNorm * cw);

      if (stroke.points.length === 1) {
        const p = stroke.points[0];
        ctx.beginPath();
        ctx.arc(p.xPct * cw, p.yPct * ch, ctx.lineWidth / 2, 0, Math.PI * 2);
        ctx.fill();
      } else {
        ctx.beginPath();
        const first = stroke.points[0];
        ctx.moveTo(first.xPct * cw, first.yPct * ch);
        for (let j = 1; j < stroke.points.length - 1; j++) {
          const curr = stroke.points[j];
          const next = stroke.points[j + 1];
          const midX = ((curr.xPct + next.xPct) / 2) * cw;
          const midY = ((curr.yPct + next.yPct) / 2) * ch;
          ctx.quadraticCurveTo(curr.xPct * cw, curr.yPct * ch, midX, midY);
        }
        const last = stroke.points[stroke.points.length - 1];
        ctx.lineTo(last.xPct * cw, last.yPct * ch);
        ctx.stroke();
      }
      ctx.restore();
    });

    // 3. Draw Signature-Only Boxes AND Centered Khmer Blue-Ink Text Stamp Boxes
    boxes.forEach(box => {
      const boxX = box.xPct * cw;
      const boxY = box.yPct * ch;
      const boxW = box.widthPct * cw;
      const centerX = boxX + boxW / 2;
      const padY = 6 * EXPORT_SCALE;
      const padX = 8 * EXPORT_SCALE;

      // KIND A: Signature-Only Image Box (1:1 aspect-ratio match with CSS width: 100%; height: auto)
      if (box.kind === 'signature') {
        if (signatureImgEl && signatureImgEl.naturalWidth > 0) {
          const drawW = Math.max(20, boxW - padX * 2);
          const drawH = drawW * (signatureImgEl.naturalHeight / signatureImgEl.naturalWidth);
          ctx.drawImage(signatureImgEl, boxX + padX, boxY + padY, drawW, drawH);
        }
        return;
      }

      const fontPx = box.fontSize * EXPORT_SCALE;
      const lineHeight = fontPx * 1.45;

      ctx.save();
      ctx.fillStyle = box.color || '#003399';
      ctx.font = `500 ${fontPx}px "Khmer OS Siemreap", "Siemreap", "Battambang", sans-serif`;
      ctx.textAlign = 'center';
      ctx.textBaseline = 'top';

      let cursorY = boxY + padY;
      const text = getBoxDisplayText(box).trim();
      if (text) {
        const lines = wrapCanvasText(ctx, text, Math.max(40, boxW - padX * 2));
        for (const line of lines) {
          ctx.fillText(line, centerX, cursorY);
          cursorY += lineHeight;
        }
      }

      if (box.includeSignature) {
        cursorY += 4 * EXPORT_SCALE;

        // Date line (without 'ថ្ងៃទី')
        const dateFontPx = Math.max(9, box.fontSize - 3) * EXPORT_SCALE;
        ctx.font = `400 ${dateFontPx}px "Khmer OS Siemreap", "Siemreap", sans-serif`;
        ctx.fillText(todayFormattedKh.value, centerX, cursorY);
        cursorY += dateFontPx * 1.45 + 2 * EXPORT_SCALE;

        // Signature image
        if (signatureImgEl && signatureImgEl.naturalWidth > 0) {
          const maxSigW = Math.min(boxW * 0.72, 130 * EXPORT_SCALE);
          const maxSigH = 46 * EXPORT_SCALE;
          const ratio = Math.min(maxSigW / signatureImgEl.naturalWidth, maxSigH / signatureImgEl.naturalHeight);
          const drawW = signatureImgEl.naturalWidth * ratio;
          const drawH = signatureImgEl.naturalHeight * ratio;
          ctx.drawImage(signatureImgEl, centerX - drawW / 2, cursorY, drawW, drawH);
          cursorY += drawH + 4 * EXPORT_SCALE;
        }

        // Signer Name in Khmer Moul font
        if (props.signerName) {
          const nameFontPx = Math.max(10, box.fontSize - 1) * EXPORT_SCALE;
          ctx.font = `400 ${nameFontPx}px "Khmer OS Muol Light", "Moul", serif`;
          ctx.fillText(props.signerName, centerX, cursorY);
        }
      }
      ctx.restore();
    });

    const pngBlob = await new Promise(resolve => offscreen.toBlob(resolve, 'image/png'));
    if (pngBlob) {
      const pngBytes = await pngBlob.arrayBuffer();
      const pngImage = await pdfDoc.embedPng(pngBytes);

      // Wrap existing page content streams in q...Q so any leftover CTM matrix in scanned PDFs cannot shift our overlay!
      page.translateContent(0, 0);

      // Draw overlay mapped precisely to CropBox & page /Rotate angle
      let drawOpts;
      if (rot === 90) {
        drawOpts = { x: cx + cropW, y: cy, width: visW, height: visH, rotate: degrees(90) };
      } else if (rot === 180) {
        drawOpts = { x: cx + cropW, y: cy + cropH, width: visW, height: visH, rotate: degrees(180) };
      } else if (rot === 270) {
        drawOpts = { x: cx, y: cy + cropH, width: visW, height: visH, rotate: degrees(270) };
      } else {
        drawOpts = { x: cx, y: cy, width: visW, height: visH, rotate: degrees(0) };
      }

      page.drawImage(pngImage, drawOpts);
    }
  }

  const finalBytes = await pdfDoc.save();
  const safeName = filename.endsWith('.pdf') ? filename : `${filename}.pdf`;
  return new File([finalBytes], safeName, { type: 'application/pdf' });
};

watch(() => [props.fileObject, props.fileUrl], () => {
  loadPdfDocument();
});

watch(() => props.hasSignatureImage, (hasSig) => {
  if (hasSig) {
    reloadSignature();
  }
});

onMounted(() => {
  if (props.fileObject || props.fileUrl) {
    loadPdfDocument();
  }
});

onBeforeUnmount(() => {
  window.removeEventListener('pointermove', onWindowPointerMove);
  window.removeEventListener('pointerup', onWindowPointerUp);
  if (pdfJsDoc) {
    try { pdfJsDoc.destroy(); } catch (_) {}
  }
  if (signatureBlobUrl.value) {
    URL.revokeObjectURL(signatureBlobUrl.value);
  }
});

defineExpose({
  hasAnnotations,
  exportAnnotatedPdfFile,
  placeStampOnCurrentPage: placeOrFocusSyncedStamp,
  placeSignatureOnCurrentPage: placeSignatureOnlyStamp,
  reloadSignature,
  reload: loadPdfDocument,
});
</script>

<style scoped>
.ink-dot {
  width: 18px;
  height: 18px;
  border-radius: 50%;
  border: 2px solid transparent;
  padding: 0;
  cursor: pointer;
  transition: transform 0.12s ease;
}
.ink-dot.active {
  border-color: #ffffff;
  box-shadow: 0 0 0 2px #0d6efd;
  transform: scale(1.1);
}
.pdf-page-stage {
  user-select: none;
}
.pdf-stamp-box {
  border: 1.5px dashed rgba(0, 51, 153, 0.65);
  background: rgba(255, 255, 255, 0.72);
  border-radius: 4px;
  cursor: move;
  z-index: 10;
  min-width: 120px;
  box-shadow: 0 2px 8px rgba(0, 0, 0, 0.12);
}
.pdf-stamp-box.is-dragging {
  border-color: #0d6efd;
  background: rgba(255, 255, 255, 0.9);
  box-shadow: 0 4px 14px rgba(13, 110, 253, 0.25);
}
.pdf-stamp-box.pen-passthrough {
  pointer-events: none;
  border-style: dotted;
  opacity: 0.9;
}
.stamp-box-actions {
  position: absolute;
  top: -23px;
  left: -1px;
  right: -1px;
  opacity: 0.95;
  pointer-events: auto;
}
.stamp-text-body {
  white-space: pre-wrap;
  word-break: break-word;
  font-weight: 500;
  text-align: center;
}
.stamp-signer-moul {
  font-family: 'Khmer OS Muol Light', 'Moul', serif !important;
  font-weight: 400 !important;
}
.stamp-resize-handle {
  position: absolute;
  right: -4px;
  bottom: -4px;
  width: 12px;
  height: 12px;
  background: #0d6efd;
  border: 2px solid #fff;
  border-radius: 2px;
  cursor: nwse-resize;
}
</style>
