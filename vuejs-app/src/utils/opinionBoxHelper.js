export const KHMER_DIGITS = ['០', '១', '២', '៣', '៤', '៥', '៦', '៧', '៨', '៩'];

/**
 * Escape HTML special characters to prevent XSS.
 */
export const escapeHtml = (str) => {
  if (str === null || str === undefined) return '';
  return String(str)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
};

/**
 * Validate and sanitize URL (blocks javascript:, data:, vbscript: schemes).
 */
export const sanitizeUrl = (url) => {
  if (!url) return '';
  const s = String(url).trim();
  if (/^(?:javascript|data|vbscript):/i.test(s)) {
    return '';
  }
  return escapeHtml(s);
};

/**
 * Extract relative file path from signed URL or legacy bucket URL if it points to users/signatures/.
 */
export const extractFilePathFromUrl = (url) => {
  if (!url) return '';
  const match = String(url).match(/(?:[?&]path=|\/trms-bucket\/)([^&"'>\s]+)/i);
  if (match) {
    try {
      const decoded = decodeURIComponent(match[1]);
      if (decoded.startsWith('users/signatures/')) {
        return escapeHtml(decoded);
      }
    } catch {
      return '';
    }
  }
  return '';
};

export const toKhmerNum = (num) => {
  return String(num).split('').map(c => KHMER_DIGITS[c] || c).join('');
};

/**
 * Format date to short Khmer representation: D/M/YY (e.g., ៤/១១/២៦)
 */
export const getShortKhmerDateString = (input = new Date()) => {
  let d = input instanceof Date ? input : new Date(input);
  if (isNaN(d.getTime())) {
    d = new Date();
  }
  const day = toKhmerNum(d.getDate());
  const month = toKhmerNum(d.getMonth() + 1);
  const year2 = toKhmerNum(String(d.getFullYear()).slice(-2));
  return `${day}/${month}/${year2}`;
};

/**
 * Generate official administrative draggable opinion & signature box
 * - Font Siemreap for comment (small size)
 * - Date editable
 * - No "(ហត្ថលេខា)" text
 * - 8 Resizing & Drag handles
 */
export const generateDraggableOpinionBoxHtml = ({
  comment = '',
  signatureUrl = '',
  reviewerName = '',
  shortDateKh = '',
  ownerId = '',
  width = 205,
}) => {
  const safeComment = escapeHtml(comment);
  const safeReviewerName = escapeHtml(reviewerName);
  const safeDateStr = escapeHtml(shortDateKh || getShortKhmerDateString(new Date()));
  const safeOwnerId = escapeHtml(ownerId);
  const safeSigUrl = sanitizeUrl(signatureUrl);
  const safeWidth = Number(width) > 0 ? Number(width) : 205;
  const filePath = extractFilePathFromUrl(signatureUrl);
  const dataPathAttr = filePath ? ` data-file-path="${filePath}"` : '';

  const sigHtml = safeSigUrl
    ? `<img src="${safeSigUrl}"${dataPathAttr} alt="ហត្ថលេខា" style="height: 44px; max-height: 48px; max-width: 100%; object-fit: contain; display: inline-block; vertical-align: middle;" />`
    : `<span style="font-family: 'Brush Script MT', 'Segoe Script', cursive, serif; font-size: 16pt; color: #002060; font-weight: bold; border-bottom: 1.5px dashed #002060; padding: 1px 10px; letter-spacing: 1px; display: inline-block;">${safeReviewerName}</span>`;

  return `
    <div class="draggable-opinion-box"
         data-draggable="true"
         data-owner-id="${safeOwnerId}"
         data-signer-name="${safeReviewerName}"
         style="position: relative; border: 1px dashed transparent; padding: 2px 4px; text-align: center; width: 100%; background: transparent; user-select: none; display: inline-block; vertical-align: top; box-sizing: border-box; line-height: 1.4; margin: 0;">
      <!-- 8 Selection & Resize Handles -->
      <span class="box-handle handle-tl" data-handle="tl"></span>
      <span class="box-handle handle-tc" data-handle="tc"></span>
      <span class="box-handle handle-tr" data-handle="tr"></span>
      <span class="box-handle handle-ml" data-handle="ml"></span>
      <span class="box-handle handle-mr" data-handle="mr"></span>
      <span class="box-handle handle-bl" data-handle="bl"></span>
      <span class="box-handle handle-bc" data-handle="bc"></span>
      <span class="box-handle handle-br" data-handle="br"></span>

      <!-- 1. Opinion Comment: Khmer OS Siemreap, 11pt -->
      <div class="opinion-box-comment" style="font-family: 'Khmer OS Siemreap', 'Siemreap', sans-serif; font-size: 11pt; color: #000; line-height: 1.4; margin-bottom: 2px; white-space: pre-line; outline: none; word-break: break-word;">${safeComment}</div>

      <!-- 2. Signature image or styled text -->
      <div class="opinion-box-sig" style="text-align: center; margin: 2px 0; min-height: 44px; display: flex; align-items: center; justify-content: center;">
        ${sigHtml}
      </div>

      <!-- 3. Date in Siemreap, 11pt -->
      <div class="opinion-box-date" style="font-size: 11pt; color: #111; margin: 1px 0; font-family: 'Khmer OS Siemreap', 'Siemreap', sans-serif; outline: none; line-height: 1.3;">${safeDateStr}</div>

      <!-- 4. Reviewer Name in Siemreap, 11pt -->
      <div class="opinion-box-signer" style="font-family: 'Khmer OS Siemreap', 'Siemreap', sans-serif; font-size: 11pt; color: #000; margin-top: 1px; line-height: 1.3;">
        ${safeReviewerName}
      </div>
    </div>
  `;
};

/**
 * Programmatically scale an opinion box (width, font-sizes, signature height, padding)
 * ratio: 0.65 to 1.25 (default 1.0)
 */
export const setBoxScaleRatio = (box, ratio = 1) => {
  if (!box) return;
  const r = Math.max(0.65, Math.min(1.25, Number(ratio) || 1));
  box.setAttribute('data-scale-ratio', String(r.toFixed(2)));
  box.style.width = `${Math.round(205 * r)}px`;
  box.style.minWidth = `${Math.round(145 * r)}px`;
  box.style.maxWidth = `${Math.round(320 * r)}px`;
  box.style.padding = `${Math.round(4 * r)}px ${Math.round(6 * r)}px`;
  box.style.boxSizing = 'border-box';

  const commentEl = box.querySelector('.opinion-box-comment');
  if (commentEl) {
    commentEl.style.fontSize = `${(12 * r).toFixed(1)}pt`;
    commentEl.style.lineHeight = `${Math.max(1.25, 1.55 * r).toFixed(2)}`;
    commentEl.style.marginBottom = `${Math.round(4 * r)}px`;
  }
  const dateEl = box.querySelector('.opinion-box-date');
  if (dateEl) {
    dateEl.style.fontSize = `${(12 * r).toFixed(1)}pt`;
    dateEl.style.margin = `${Math.round(2 * r)}px 0`;
  }
  const signerEl = box.querySelector('.opinion-box-signer');
  if (signerEl) {
    signerEl.style.fontSize = `${(12 * r).toFixed(1)}pt`;
    signerEl.style.marginTop = `${Math.round(2 * r)}px`;
  }
  const imgEl = box.querySelector('img');
  if (imgEl) {
    imgEl.style.height = `${Math.round(60 * r)}px`;
    imgEl.style.maxHeight = `${Math.round(60 * r)}px`;
    imgEl.style.maxWidth = `${Math.round(185 * r)}px`;
  }
  const sigTextEl = box.querySelector('span[style*="font-family"]');
  if (sigTextEl) {
    sigTextEl.style.fontSize = `${Math.round(18 * r)}pt`;
  }
};

const createOpinionFlowRow = () => {
  const row = document.createElement('div');
  row.className = 'opinion-boxes-row';
  row.setAttribute('data-region', 'opinion-flow');
  row.style.cssText = 'width: 100%; text-align: center; margin-top: 6px; clear: both; display: flex; flex-direction: row; flex-wrap: nowrap; justify-content: space-between; align-items: flex-start; gap: 12px; box-sizing: border-box;';
  return row;
};

const ensureOpinionFlowRow = (rootEl, drafterTable, position = 'afterend') => {
  if (drafterTable && position === 'afterend') {
    const next = drafterTable.nextElementSibling;
    if (next && next.classList.contains('opinion-boxes-row')) return next;
    const row = createOpinionFlowRow();
    drafterTable.insertAdjacentElement('afterend', row);
    return row;
  }
  if (drafterTable && position === 'beforebegin') {
    const prev = drafterTable.previousElementSibling;
    if (prev && prev.classList.contains('opinion-boxes-row')) return prev;
    const row = createOpinionFlowRow();
    drafterTable.insertAdjacentElement('beforebegin', row);
    return row;
  }
  const existingRows = rootEl.querySelectorAll('.opinion-boxes-row');
  if (existingRows.length > 0) return existingRows[existingRows.length - 1];
  const row = createOpinionFlowRow();
  const target = rootEl.querySelector('.document-page') || rootEl;
  target.appendChild(row);
  return row;
};

/**
 * Map TRMS position level to the fixed role slots in SUBMISSION_NOTE (កំណត់បង្ហាញ).
 */
export const getOpinionSlotKeyByLevel = (positionLevel, userLevel = '') => {
  const lvl = Number(positionLevel);
  if (lvl === 1 || (!lvl && String(userLevel).toUpperCase() === 'ADMIN')) return 'dg';
  if (lvl === 2) return 'ddg';
  if (lvl === 3 || lvl === 4) return 'dept_head';
  if (lvl === 5) return 'dept_deputy';
  if (lvl === 6 || lvl === 7) return 'office_head';
  if (lvl === 8) return 'office_deputy';
  return null;
};

/**
 * Place or update an opinion box inside an existing DOM container using spacious multi-column auto-placement
 * or role-matched SUBMISSION_NOTE (កំណត់បង្ហាញ) slots when present.
 */
export const embedOpinionBoxIntoDom = (rootEl, boxHtml, placement = 'AUTO', options = {}) => {
  if (!rootEl || !boxHtml) return;

  // Enforce 1 box per reviewer: replace in-place if owner already exists
  const ownerMatch = boxHtml.match(/data-owner-id=["'](\d+)["']/);
  if (ownerMatch && ownerMatch[1]) {
    const existing = rootEl.querySelector(`.draggable-opinion-box[data-owner-id="${ownerMatch[1]}"]`);
    if (existing) {
      existing.outerHTML = boxHtml;
      return;
    }
  }

  // SUBMISSION_NOTE fixed role slot placement
  const slotKey = options?.slotKey || null;
  if (slotKey) {
    const slotWrap = rootEl.querySelector(`[data-opinion-slot="${slotKey}"]`);
    if (slotWrap) {
      const slotBody = slotWrap.querySelector('.lc-sn-slot-body') || slotWrap;
      slotBody.querySelectorAll('.lc-sn-ph').forEach((ph) => ph.remove());
      slotBody.insertAdjacentHTML('beforeend', boxHtml);
      return;
    }
  }

  const mode = placement || 'AUTO';
  const drafterTable = rootEl.querySelector('.drafter-signature-table');
  let leftCol = drafterTable?.querySelector('.opinion-left-col') || null;

  // If drafterTable exists but has no left column (e.g. single-column report drafter),
  // dynamically attach opinion-left-col so Leader 1 sits side-by-side with 0px extra height!
  if (!leftCol && drafterTable) {
    const row = drafterTable.querySelector('tr');
    const existingTd = row?.querySelector('td');
    if (row && existingTd) {
      leftCol = document.createElement('td');
      leftCol.className = 'opinion-left-col';
      leftCol.style.cssText = 'width: 38%; border: none; vertical-align: top; text-align: center; padding-right: 10px; box-sizing: border-box;';
      existingTd.style.width = '62%';
      existingTd.style.maxWidth = '62%';
      existingTd.style.paddingLeft = '10px';
      existingTd.style.boxSizing = 'border-box';
      row.insertBefore(leftCol, existingTd);
    }
  }

  const leftBoxesCount = leftCol ? leftCol.querySelectorAll('.draggable-opinion-box').length : 0;

  // AUTO (or SIDE_BY_SIDE_LEFT): use leftCol beside drafter for box #1, then compact 3-column grid row below drafter for remaining leaders
  if (mode === 'AUTO' || mode === 'SIDE_BY_SIDE_LEFT') {
    if (leftCol && leftBoxesCount === 0) {
      leftCol.insertAdjacentHTML('beforeend', boxHtml);
      return;
    }
    const flowRow = drafterTable
      ? ensureOpinionFlowRow(rootEl, drafterTable, 'afterend')
      : ensureOpinionFlowRow(rootEl, null);
    flowRow.insertAdjacentHTML('beforeend', boxHtml);
    return;
  }

  if (mode === 'ABOVE_DRAFTER' && drafterTable) {
    const flowRow = ensureOpinionFlowRow(rootEl, drafterTable, 'beforebegin');
    flowRow.insertAdjacentHTML('beforeend', boxHtml);
    return;
  }

  if (mode === 'BELOW_DRAFTER' && drafterTable) {
    const flowRow = ensureOpinionFlowRow(rootEl, drafterTable, 'afterend');
    flowRow.insertAdjacentHTML('beforeend', boxHtml);
    return;
  }

  const flowRow = ensureOpinionFlowRow(rootEl, null);
  flowRow.insertAdjacentHTML('beforeend', boxHtml);
};

/**
 * Embed opinion box into document HTML based on placement preference (defaults to AUTO spacious layout)
 */
export const embedOpinionBoxIntoHtml = (htmlContent, boxHtml, placement = 'AUTO', options = {}) => {
  if (!htmlContent) return boxHtml;

  // Clean up any stray (ហត្ថលេខា) in existing content if present
  let content = htmlContent.replace(/<[^>]*>\s*\(ហត្ថលេខា\)\s*<\/[^>]*>/gi, '');
  content = content.replace(/\(ហត្ថលេខា\)/g, '');

  if (typeof document !== 'undefined') {
    const tempDiv = document.createElement('div');
    tempDiv.innerHTML = content;
    embedOpinionBoxIntoDom(tempDiv, boxHtml, placement, options);
    return tempDiv.innerHTML;
  }

  // String fallback (non-DOM environments)
  const ownerMatch = boxHtml.match(/data-owner-id=["'](\d+)["']/);
  const mode = placement || 'AUTO';
  const flowOpen = '<div class="opinion-boxes-row" data-region="opinion-flow" style="width: 100%; text-align: center; margin-top: 8px; clear: both;">';

  if (mode === 'AUTO' || mode === 'SIDE_BY_SIDE_LEFT') {
    const leftColMatch = content.match(/<td[^>]*class=["'][^"']*opinion-left-col[^"']*["'][^>]*>/i);
    if (leftColMatch) {
      const insertIdx = leftColMatch.index + leftColMatch[0].length;
      const tdClose = content.indexOf('</td>', insertIdx);
      const colInner = tdClose !== -1 ? content.slice(insertIdx, tdClose) : '';
      if (!colInner.includes('draggable-opinion-box')) {
        return content.slice(0, insertIdx) + boxHtml + content.slice(insertIdx);
      }
    }
    const drafterIdx = content.indexOf('drafter-signature-table');
    if (drafterIdx !== -1) {
      const afterDrafterIdx = content.indexOf('</table>', drafterIdx);
      if (afterDrafterIdx !== -1) {
        const insertPoint = afterDrafterIdx + '</table>'.length;
        return content.slice(0, insertPoint) + flowOpen + boxHtml + '</div>' + content.slice(insertPoint);
      }
    }
  } else if (mode === 'ABOVE_DRAFTER') {
    const drafterIdx = content.indexOf('drafter-signature-table');
    if (drafterIdx !== -1) {
      const tableStart = content.lastIndexOf('<table', drafterIdx);
      if (tableStart !== -1) {
        return content.slice(0, tableStart) + flowOpen + boxHtml + '</div>' + content.slice(tableStart);
      }
    }
  } else if (mode === 'BELOW_DRAFTER') {
    const drafterIdx = content.indexOf('drafter-signature-table');
    if (drafterIdx !== -1) {
      const afterDrafterIdx = content.indexOf('</table>', drafterIdx);
      if (afterDrafterIdx !== -1) {
        const insertPoint = afterDrafterIdx + '</table>'.length;
        return content.slice(0, insertPoint) + flowOpen + boxHtml + '</div>' + content.slice(insertPoint);
      }
    }
  }

  const wrappedBox = ownerMatch ? `${flowOpen}${boxHtml}</div>` : boxHtml;
  const lastClosingDiv = content.lastIndexOf('</div>');
  if (lastClosingDiv !== -1 && content.includes('document-page')) {
    return content.slice(0, lastClosingDiv) + wrappedBox + content.slice(lastClosingDiv);
  }

  return content + wrappedBox;
};

const BOX_GAP = 6;

const isBoxOwnedByUser = (box, currentUserId) => {
  const ownerId = box.getAttribute('data-owner-id');
  if (!ownerId) return true;
  return Boolean(currentUserId) && Number(ownerId) === Number(currentUserId);
};

const rectsOverlap = (a, b, gap = BOX_GAP) => !(
  a.right + gap <= b.left ||
  a.left - gap >= b.right ||
  a.bottom + gap <= b.top ||
  a.top - gap >= b.bottom
);

const getObstacleRects = (containerEl, excludeBox) => {
  const rects = [];
  containerEl.querySelectorAll('.draggable-opinion-box').forEach((other) => {
    if (other !== excludeBox) {
      rects.push({ kind: 'box', rect: other.getBoundingClientRect() });
    }
  });
  containerEl.querySelectorAll('.drafter-signature-table').forEach((tbl) => {
    const cells = tbl.querySelectorAll('tr > td');
    const sigCell = cells.length > 1 ? cells[cells.length - 1] : null;
    if (sigCell && !sigCell.contains(excludeBox)) {
      rects.push({ kind: 'sig', rect: sigCell.getBoundingClientRect() });
    }
  });
  containerEl.querySelectorAll('.lc-sn-drafter').forEach((drafterEl) => {
    if (!drafterEl.contains(excludeBox)) {
      rects.push({ kind: 'sig', rect: drafterEl.getBoundingClientRect() });
    }
  });
  return rects;
};

const isInsideContainer = (boxRect, containerEl, pad = 6) => {
  const cr = containerEl.getBoundingClientRect();
  return (
    boxRect.left >= cr.left + pad &&
    boxRect.right <= cr.right - pad &&
    boxRect.top >= cr.top + pad
  );
};

const hasBoxCollision = (box, containerEl, { checkContainer = true } = {}) => {
  const r = box.getBoundingClientRect();
  if (checkContainer && !isInsideContainer(r, containerEl)) return true;
  const obstacles = getObstacleRects(containerEl, box);
  return obstacles.some((o) => rectsOverlap(r, o.rect, BOX_GAP));
};

const applyBoxOffset = (box, x, y) => {
  box.style.position = 'relative';
  box.style.left = `${Math.round(x)}px`;
  box.style.top = `${Math.round(y)}px`;
  box.setAttribute('data-offset-x', String(Math.round(x)));
  box.setAttribute('data-offset-y', String(Math.round(y)));
};

const resolveInitialOverlap = (box, containerEl) => {
  if (!hasBoxCollision(box, containerEl)) return;

  const baseX = parseFloat(box.getAttribute('data-offset-x') ?? box.style.left) || 0;
  const baseY = parseFloat(box.getAttribute('data-offset-y') ?? box.style.top) || 0;
  const cr = containerEl.getBoundingClientRect();
  const r0 = box.getBoundingClientRect();
  if (r0.width <= 0 || r0.height <= 0) return;

  const scaleX = (containerEl.offsetWidth ? cr.width / containerEl.offsetWidth : 1) || 1;
  const scaleY = (containerEl.offsetHeight ? cr.height / containerEl.offsetHeight : 1) || 1;
  const pad = 6;

  // Minimum and maximum horizontal dx keeping box inside containerEl
  const minDx = (cr.left + pad - r0.left) / scaleX;
  const maxDx = (cr.right - pad - r0.right) / scaleX;
  const obstacles = getObstacleRects(containerEl, box);

  const buildRowXOffsets = () => {
    const cands = [0];
    obstacles.forEach((o) => {
      cands.push((o.rect.right + BOX_GAP + 4 - r0.left) / scaleX);
      cands.push((o.rect.left - BOX_GAP - 4 - r0.right) / scaleX);
    });
    for (let x = minDx; x <= maxDx; x += 28) cands.push(x);
    return Array.from(new Set(cands.map((v) => Math.round(v))))
      .filter((v) => v >= minDx - 1 && v <= maxDx + 1)
      .sort((a, b) => Math.abs(a) - Math.abs(b));
  };

  const rowYOffsets = [0];
  obstacles.forEach((o) => {
    const belowDy = Math.round((o.rect.bottom + BOX_GAP + 4 - r0.top) / scaleY);
    if (belowDy > 0) rowYOffsets.push(belowDy);
  });
  for (let dy = 36; dy <= 520; dy += 36) rowYOffsets.push(dy);
  const sortedY = Array.from(new Set(rowYOffsets)).sort((a, b) => a - b);
  const xOffsets = buildRowXOffsets();

  // Search horizontal open spots on the current row before stepping downward to avoid blank white rows
  for (const dy of sortedY) {
    for (const dx of xOffsets) {
      applyBoxOffset(box, baseX + dx, baseY + dy);
      if (!hasBoxCollision(box, containerEl)) {
        return;
      }
    }
  }

  // Fallback restore if no free spot found
  applyBoxOffset(box, baseX, baseY);
};

/**
 * Clone a container and strip transient drag/edit UI attributes before saving HTML.
 */
export const serializeCleanOpinionHtml = (containerEl) => {
  if (!containerEl) return '';
  const clone = containerEl.cloneNode(true);
  clone.querySelectorAll('.draggable-opinion-box').forEach((b) => {
    b.classList.remove('is-selected', 'is-dragging', 'is-resizing', 'is-locked-box', 'is-editable-box', 'is-blocked');
    b.removeAttribute('title');
    b.querySelectorAll('div').forEach((d) => {
      if (d.textContent.trim() === '(ហត្ថលេខា)') {
        d.remove();
      }
    });
    b.querySelectorAll('[contenteditable]').forEach((el) => {
      el.removeAttribute('contenteditable');
      el.removeAttribute('title');
    });
  });
  return clone.innerHTML;
};

/**
 * Setup interactive mouse drag & resize & inline editing for .draggable-opinion-box elements
 */
export const setupDraggableOpinionBoxes = (containerEl, onDragEnd, options = {}) => {
  if (!containerEl) return () => {};

  const { currentUserId, canMove: canMoveOpt = true, canEdit = true } = options;

  // Ensure table columns align to top and multi-column opinion flow rows stay flex-wrapped
  containerEl.querySelectorAll('.drafter-signature-table td').forEach(td => {
    td.style.verticalAlign = 'top';
  });
  containerEl.querySelectorAll('.opinion-boxes-row').forEach(row => {
    row.style.display = 'flex';
    row.style.flexDirection = 'row';
    row.style.flexWrap = 'nowrap';
    row.style.justifyContent = 'space-between';
    row.style.alignItems = 'flex-start';
    row.style.gap = '12px';
    row.style.width = '100%';
    row.style.marginTop = '6px';
    row.style.clear = 'both';
    row.style.boxSizing = 'border-box';
  });

  // Initialize visual attributes & editability strictly based on box ownership
  const updateBoxPermissions = () => {
    containerEl.querySelectorAll('.draggable-opinion-box').forEach(box => {
      // 1. Remove border, set transparent, inline-block, and vertical-align: top
      box.style.display = 'inline-block';
      box.style.boxSizing = 'border-box';
      box.style.border = '1px dashed transparent';
      box.style.background = 'transparent';
      box.style.verticalAlign = 'top';
      box.style.margin = '0';

      const inGrid = box.closest('.opinion-left-col, .opinion-boxes-row');
      if (inGrid) {
        box.style.position = 'relative';
        box.style.left = '0px';
        box.style.top = '0px';
        box.removeAttribute('data-offset-x');
        box.removeAttribute('data-offset-y');
        if (box.closest('.opinion-boxes-row')) {
          box.style.flex = '1 1 0';
          box.style.maxWidth = '100%';
          box.style.minWidth = '0';
          box.style.width = 'auto';
        }
      } else {
        // Restore position from data-offset-x and data-offset-y
        const attrX = box.getAttribute('data-offset-x');
        const attrY = box.getAttribute('data-offset-y');
        if (attrX !== null || attrY !== null) {
          const posX = parseFloat(attrX) || 0;
          const posY = parseFloat(attrY) || 0;
          box.style.position = 'relative';
          box.style.left = `${posX}px`;
          box.style.top = `${posY}px`;
        }
      }

      // 2. Remove any old (ហត្ថលេខា)
      box.querySelectorAll('*').forEach(el => {
        if (el.textContent.trim() === '(ហត្ថលេខា)') {
          el.remove();
        }
      });
      Array.from(box.childNodes).forEach(node => {
        if (node.nodeType === Node.TEXT_NODE && node.textContent.includes('(ហត្ថលេខា)')) {
          node.textContent = node.textContent.replace(/\(ហត្ថលេខា\)/g, '').trim();
        }
      });

      // 3. Enforce uniform opinion-box fonts (matching View / Print)
      const commentEl = box.querySelector('.opinion-box-comment');
      if (commentEl) {
        commentEl.style.fontFamily = "'Khmer OS Siemreap', 'Siemreap', sans-serif";
        commentEl.style.fontSize = "11pt";
        commentEl.style.lineHeight = "1.4";
      }
      const dateEl = box.querySelector('.opinion-box-date');
      if (dateEl) {
        dateEl.style.fontFamily = "'Khmer OS Siemreap', 'Siemreap', sans-serif";
        dateEl.style.fontSize = "11pt";
      }
      const signerEl = box.querySelector('.opinion-box-signer');
      if (signerEl) {
        signerEl.style.fontFamily = "'Khmer OS Siemreap', 'Siemreap', sans-serif";
        signerEl.style.fontSize = "11pt";
      }

      // 4. Ensure handles have data-handle attribute
      const handleClasses = ['tl', 'tc', 'tr', 'ml', 'mr', 'bl', 'bc', 'br'];
      handleClasses.forEach(h => {
        const el = box.querySelector(`.handle-${h}`);
        if (el && !el.getAttribute('data-handle')) {
          el.setAttribute('data-handle', h);
        }
      });

      const signerName = box.getAttribute('data-signer-name') || 'ថ្នាក់ដឹកនាំ';
      const isOwner = isBoxOwnedByUser(box, currentUserId);

      // Strict ownership rule: even DG/admin cannot move or edit another user's opinion box
      const canMove = isOwner && (canMoveOpt !== false) && (canEdit !== false);
      const canEditContent = isOwner && (canEdit !== false) && (canMoveOpt !== false);

      if (!canMove) {
        box.classList.add('is-locked-box');
        box.classList.remove('is-editable-box', 'is-selected');
        box.style.cursor = 'default';
        const tooltip = !isOwner
          ? `ប្រអប់មតិយោបល់របស់ ${signerName} (អាចកែ និងរំកិលបានតែដោយសាមីខ្លួន)`
          : 'ឯកសារបានបញ្ជូនចេញរួចរាល់ (មិនអាចរំកិលបានឡើយ)';
        box.setAttribute('title', tooltip);
        if (commentEl) commentEl.removeAttribute('contenteditable');
        if (dateEl) dateEl.removeAttribute('contenteditable');
      } else {
        box.classList.remove('is-locked-box');
        box.style.cursor = 'move';
        const inGrid = box.closest('.opinion-left-col, .opinion-boxes-row');
        if (!inGrid && !box.getAttribute('data-offset-x')) {
          resolveInitialOverlap(box, containerEl);
        }
        if (canEditContent) {
          box.classList.add('is-editable-box');
          box.setAttribute('title', 'ចុចហើយអូសដើម្បីផ្លាស់ប្តូរទីតាំង, អូសចំណុចដើម្បីពង្រីក-បង្រួម, ឬចុចលើអត្ថបទដើម្បីកែ');
          if (commentEl) {
            commentEl.setAttribute('contenteditable', 'true');
            commentEl.setAttribute('title', 'ចុចទីនេះដើម្បីកែសម្រួលមតិយោបល់');
          }
          if (dateEl) {
            dateEl.setAttribute('contenteditable', 'true');
            dateEl.setAttribute('title', 'ចុចទីនេះដើម្បីកែសម្រួលកាលបរិច្ឆេទ');
          }
        } else {
          box.classList.remove('is-editable-box');
          box.setAttribute('title', 'ចុចហើយអូសដើម្បីផ្លាស់ប្តូរទីតាំង');
          if (commentEl) commentEl.removeAttribute('contenteditable');
          if (dateEl) dateEl.removeAttribute('contenteditable');
        }
      }
    });
  };

  updateBoxPermissions();

  let activeEl = null;
  let startX = 0;
  let startY = 0;
  let origLeft = 0;
  let origTop = 0;
  let origWidth = 0;
  let origHeight = 0;
  let lastValidLeft = 0;
  let lastValidTop = 0;
  let lastValidResize = null;
  let isDragging = false;
  let isResizing = false;
  let resizeHandle = '';

  const getScale = () => {
    const cr = containerEl.getBoundingClientRect();
    return {
      x: containerEl.offsetWidth ? cr.width / containerEl.offsetWidth : 1,
      y: containerEl.offsetHeight ? cr.height / containerEl.offsetHeight : 1,
    };
  };

  const onMouseDown = (e) => {
    const box = e.target.closest('.draggable-opinion-box');
    if (!box || !containerEl.contains(box)) {
      containerEl.querySelectorAll('.draggable-opinion-box').forEach(b => b.classList.remove('is-selected'));
      return;
    }

    const isOwner = isBoxOwnedByUser(box, currentUserId);
    const canMove = isOwner && (canMoveOpt !== false) && (canEdit !== false);

    if (!canMove) {
      containerEl.querySelectorAll('.draggable-opinion-box').forEach(b => b.classList.remove('is-selected'));
      return;
    }

    // If clicking inside an editable element, do NOT drag or resize - allow typing!
    if (e.target.isContentEditable || e.target.closest('[contenteditable="true"]')) {
      containerEl.querySelectorAll('.draggable-opinion-box').forEach(b => b.classList.remove('is-selected'));
      box.classList.add('is-selected');
      return;
    }

    const handle = e.target.closest('.box-handle');
    if (handle) {
      // RESIZE MODE
      containerEl.querySelectorAll('.draggable-opinion-box').forEach(b => b.classList.remove('is-selected'));
      box.classList.add('is-selected');
      activeEl = box;
      isResizing = true;
      isDragging = false;
      resizeHandle = handle.getAttribute('data-handle') || handle.className.match(/handle-([a-z]+)/)?.[1] || 'br';
      startX = e.clientX;
      startY = e.clientY;
      origWidth = box.offsetWidth;
      origHeight = box.offsetHeight;
      origLeft = parseFloat(box.style.left) || 0;
      origTop = parseFloat(box.style.top) || 0;
      lastValidResize = {
        width: box.style.width,
        minWidth: box.style.minWidth,
        minHeight: box.style.minHeight,
        left: box.style.left,
        top: box.style.top,
        ox: box.getAttribute('data-offset-x'),
        oy: box.getAttribute('data-offset-y'),
      };
      activeEl.classList.add('is-resizing');
      e.preventDefault();
      e.stopPropagation();

      window.addEventListener('mousemove', onMouseMove);
      window.addEventListener('mouseup', onMouseUp);
      return;
    }

    // DRAG MODE
    containerEl.querySelectorAll('.draggable-opinion-box').forEach(b => b.classList.remove('is-selected'));
    box.classList.add('is-selected');

    activeEl = box;
    startX = e.clientX;
    startY = e.clientY;
    origLeft = parseFloat(box.style.left) || 0;
    origTop = parseFloat(box.style.top) || 0;
    lastValidLeft = origLeft;
    lastValidTop = origTop;
    isDragging = false;
    isResizing = false;

    e.preventDefault();

    window.addEventListener('mousemove', onMouseMove);
    window.addEventListener('mouseup', onMouseUp);
  };

  const onMouseMove = (e) => {
    if (!activeEl) return;
    const sc = getScale();
    const dx = (e.clientX - startX) / (sc.x || 1);
    const dy = (e.clientY - startY) / (sc.y || 1);

    if (isResizing) {
      let newWidth = origWidth;
      if (resizeHandle.includes('r')) {
        newWidth = Math.max(130, Math.min(320, origWidth + dx));
      } else if (resizeHandle.includes('l')) {
        newWidth = Math.max(130, Math.min(320, origWidth - dx));
        const actualDx = origWidth - newWidth;
        applyBoxOffset(activeEl, origLeft + actualDx, origTop);
      }
      setBoxScaleRatio(activeEl, newWidth / 205);
      return;
    }

    // Normal dragging
    if (!isDragging && (Math.abs(dx) > 3 || Math.abs(dy) > 3)) {
      isDragging = true;
      activeEl.classList.add('is-dragging');
    }

    if (isDragging) {
      const cr = containerEl.getBoundingClientRect();
      const br = activeEl.getBoundingClientRect();
      const scX = sc.x || 1;
      const minLeft = origLeft - (br.left - (cr.left + 8)) / scX;
      const maxLeft = origLeft + (cr.right - 8 - br.right) / scX;
      const candLeft = Math.round(Math.max(minLeft, Math.min(maxLeft, origLeft + dx)));
      const candTop = Math.round(origTop + dy);

      applyBoxOffset(activeEl, candLeft, candTop);
      if (!hasBoxCollision(activeEl, containerEl)) {
        lastValidLeft = candLeft;
        lastValidTop = candTop;
        activeEl.classList.remove('is-blocked');
        return;
      }

      // Slide cleanly along X or Y axis if one direction is clear
      applyBoxOffset(activeEl, candLeft, lastValidTop);
      if (!hasBoxCollision(activeEl, containerEl)) {
        lastValidLeft = candLeft;
        activeEl.classList.add('is-blocked');
        return;
      }

      applyBoxOffset(activeEl, lastValidLeft, candTop);
      if (!hasBoxCollision(activeEl, containerEl)) {
        lastValidTop = candTop;
        activeEl.classList.add('is-blocked');
        return;
      }

      // Blocked in both directions: hold last non-overlapping position
      applyBoxOffset(activeEl, lastValidLeft, lastValidTop);
      activeEl.classList.add('is-blocked');
    }
  };

  const onMouseUp = () => {
    window.removeEventListener('mousemove', onMouseMove);
    window.removeEventListener('mouseup', onMouseUp);

    if (activeEl) {
      const wasResizing = isResizing;
      const wasDragging = isDragging;
      activeEl.classList.remove('is-dragging', 'is-resizing', 'is-blocked');

      if ((wasDragging || wasResizing) && typeof onDragEnd === 'function') {
        onDragEnd(activeEl, wasResizing ? 'resize' : 'drag');
      }
      activeEl = null;
    }
    lastValidResize = null;
    isDragging = false;
    isResizing = false;
  };

  const onInput = (e) => {
    const box = e.target.closest('.draggable-opinion-box');
    if (box && typeof options.onContentChange === 'function') {
      options.onContentChange(box);
    }
  };

  containerEl.addEventListener('mousedown', onMouseDown);
  containerEl.addEventListener('input', onInput);

  return () => {
    containerEl.removeEventListener('mousedown', onMouseDown);
    containerEl.removeEventListener('input', onInput);
    window.removeEventListener('mousemove', onMouseMove);
    window.removeEventListener('mouseup', onMouseUp);
  };
};
