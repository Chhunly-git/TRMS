// src/utils/letterComposer.js
// Templates, sanitizer, pagination and page renderer for LetterComposer.vue.
// The saved document is still one HTML string (backend unchanged), but it is made of
// marked regions:
//   data-region="header"     letterhead (locked, rendered on page 1 only)
//   data-field="subject|refs|recipient|closing|date-lunar|date-solar"  editable fields
//   data-region="body"       rich text (the only place with full formatting)
//   data-region="signature"  drafter signature table (locked; opinion boxes go here)
//   data-sys="doc-number"    filled from the documentNumber prop, never stored

export const DOC_VERSION_MARK = 'data-doc-v="2"';
export const PAGE_W = 794;   // A4 @ 96 dpi
export const PAGE_H = 1123;
export const PAD_T = 38;     // top margin (page 2+ and before the letterhead)
export const PAD_B = 56;     // bottom margin when there is no footer
export const PAD_L = 76;     // ≈ 2 cm
export const PAD_R = 57;     // ≈ 1.5 cm
export const NUM_H = 30;     // space reserved for "- ១ -"
export const FOOT_BOTTOM = 12;

const KH = ['០', '១', '២', '៣', '៤', '៥', '៦', '៧', '៨', '៩'];
export const toKhmerNum = (v) => String(v).replace(/[0-9]/g, (d) => KH[+d]);
const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

/** Strip trailing " ន.ប.ធ./..." when displaying inside the letterhead number slot so the suffix is never duplicated. */
export function extractDocNumberPrefix(value) {
  const s = String(value == null ? '' : value).trim();
  if (!s) return '';
  const stripped = s.replace(/\s*ន\.ប\.ធ\.(\/.*)?$/, '').trim();
  return stripped || s;
}

/**
 * គំរូ Footer សម្រាប់ទំព័រទី ១ (Page 1 Official Footer Template)
 * លោកអ្នកអាចចូលមកកែសម្រួលព័ត៌មាន (អាសយដ្ឋាន, លេខទូរស័ព្ទ, អ៊ីមែល, គេហទំព័រ...) ក្នុងប្លុកនេះបានតាមតម្រូវការ
 */
export const DEFAULT_PAGE1_FOOTER_HTML = `
<div class="lc-official-page1-footer" style="width: 100%; border-top: 2px solid #1a8a3a; padding-top: 5px; font-family: 'Khmer OS Siemreap', 'Siemreap', sans-serif; font-size: 8.5pt; line-height: 1.45; color: #222; box-sizing: border-box;">
  <table style="width: 100%; border-collapse: collapse; border: none; margin: 0; padding: 0;">
    <tr>
      <!-- ផ្នែកខាងឆ្វេង៖ ព័ត៌មានស្ថាប័ន អាសយដ្ឋាន (ខ្មែរ និងអង់គ្លេស) -->
      <td style="width: 60%; vertical-align: middle; text-align: left; padding: 0; border: none;">
        <div style="font-family: 'Khmer OS Siemreap', 'Siemreap', sans-serif; font-size: 7pt; color: #08a85a; line-height: 1.4;"><strong>អគារលេខ ១៦៨F (ជាន់ទី៨) ផ្លូវ៥៩៨ សង្កាត់ច្រាំងចំរេះ១ ខណ្ឌឫស្សីកែវ រាជធានីភ្នំពេញ ព្រះរាជាណាចក្រកម្ពុជា</strong></div>
        <div style="font-family: 'Khmer OS Siemreap', 'Siemreap', sans-serif; font-size: 7pt; color: #08a85a; line-height: 1.3; margin-top: 2px;"><strong>Building 168F (8th Floor), Street 598, Sangkat Chraing Chamres I, Khan Russey Keo,<br> Phnom Penh, Kingdom of Cambodia</strong></div>
      </td>
      <!-- ផ្នែកកណ្តាល៖ QR-Code ចំនួន ២ ទន្ទឹមគ្នា (Website & Facebook) -->
      <td style="width: 15%; vertical-align: middle; text-align: center; padding: 0 4px; border: none;">
        <table style="display: inline-table; border-collapse: collapse; border: none; margin: 0 auto;">
          <tr>
            <td style="text-align: center; padding: 0 4px; border: none; vertical-align: middle;">
              <img src="/qr_website.jpg" alt="Website QR" style="width: 38px; height: 38px; object-fit: contain; display: block;" />
            </td>
            <td style="text-align: center; padding: 0 4px; border: none; vertical-align: middle;">
              <img src="/qr-facebook.jpg" alt="Facebook QR" style="width: 38px; height: 38px; object-fit: contain; display: block;" />
            </td>
          </tr>
        </table>
      </td>
      <!-- ផ្នែកខាងស្តាំ៖ ទំនាក់ទំនង (ទូរសព្ទ អ៊ីមែល គេហទំព័រ) -->
      <td style="width: 25%; vertical-align: middle; text-align: right; padding: 0; border: none;"> 
        <div style="font-family: 'Khmer OS Siemreap', 'Siemreap', sans-serif; font-size: 7pt; color: #08a85a; line-height: 1.4;"><strong>ទូរសព្ទ: (+៨៥៥)២៣-២៣៧-៨៨៨</strong></div>
        <div style="font-family: 'Khmer OS Siemreap', 'Siemreap', sans-serif; font-size: 7pt; color: #08a85a; line-height: 1.4;"><strong>សារអេឡិចត្រូនិច: info@trustregulator.gov.kh</strong></div>
        <div style="font-family: 'Khmer OS Siemreap', 'Siemreap', sans-serif; font-size: 7pt; color: #08a85a; line-height: 1.4;"><strong>គេហទំព័រ: www.trustregulator.gov.kh</strong></div>
      </td>
    </tr>
  </table>
</div>
`.trim();

// ---------------------------------------------------------------------------
// Document CSS (injected once into <head>; also used by print and Word export)
// ---------------------------------------------------------------------------
export const DOC_CSS = `
@font-face{font-family:'Tacteing';src:url('/Tacteing.ttf') format('truetype');font-weight:normal;font-style:normal;font-display:swap;}
@font-face{font-family:'Khmer OS Tacteing';src:url('/Tacteing.ttf') format('truetype');font-weight:normal;font-style:normal;font-display:swap;}
.lc-doc,.lc-doc p,.lc-doc li,.lc-doc td,.lc-doc th,.lc-doc span,.lc-doc div,.lc-doc strong,.lc-doc b,.lc-doc i,.lc-doc em,.lc-doc u,.lc-doc a,.lc-doc font{font-family:'Khmer OS Siemreap','Siemreap',sans-serif!important;}
.lc-doc .lc-header div,.lc-doc .lc-header span,.lc-doc .lc-subj td,.lc-doc .lc-doc-title,.lc-doc .lc-recipient,.lc-doc .lc-recipient div,.lc-doc .lc-body,.lc-doc .lc-body p,.lc-doc .lc-body li,.lc-doc .lc-body span,.lc-doc .lc-body td,.lc-doc .lc-body th,.lc-doc .lc-closing,.lc-doc .lc-closing p,.lc-doc .lc-closing span,.lc-doc .drafter-signature-table td:last-child>div:not(.digital-signature-placeholder),.lc-doc .lc-page-num{font-size:12pt!important;}
.lc-doc .moul,.lc-doc .lc-moul,.lc-doc .lc-moul div,.lc-doc .lc-moul p,.lc-doc .lc-recipient,.lc-doc .lc-recipient div,.lc-doc .lc-recipient p,.lc-doc td.lc-lbl,.lc-doc .drafter-signature-table td:last-child>div:not([data-field]):not(.digital-signature-placeholder){font-family:'Khmer OS Muol Light','Moul',serif!important;font-weight:normal!important;letter-spacing:normal;}
.lc-doc .tacteing,.lc-doc .lc-tacteing,.lc-doc .lc-orn,.lc-doc span.tacteing,.lc-doc font[face*="Tacteing" i],.tacteing,.lc-orn{font-family:'Tacteing','Khmer OS Tacteing',sans-serif!important;font-weight:normal!important;font-style:normal!important;}
.lc-doc .lc-orn,.lc-orn{font-size:13pt!important;letter-spacing:normal!important;line-height:1.2!important;margin:2px 0!important;}
.lc-doc .lc-green{color:#08a85a!important;}
.lc-sheet{position:absolute;left:0;top:0;width:${PAGE_W}px;min-height:${PAGE_H}px;box-sizing:border-box;padding:${PAD_T}px ${PAD_R}px ${PAD_B}px ${PAD_L}px;background:#fff;transform-origin:top left;outline:none;}
.lc-measure-sheet{position:absolute;left:-10000px;top:0;width:${PAGE_W}px;box-sizing:border-box;padding:${PAD_T}px ${PAD_R}px 0 ${PAD_L}px;visibility:hidden;}
.lc-measure{position:absolute;left:-10000px;top:0;visibility:hidden;}
.lc-page-wrap{position:relative;flex:none;background:#fff;box-shadow:0 2px 12px rgba(0,0,0,.35);}
.lc-page{position:absolute;left:0;top:0;width:${PAGE_W}px;height:${PAGE_H}px;background:#fff;overflow:hidden;transform-origin:top left;}
.lc-page-inner{position:absolute;left:${PAD_L}px;right:${PAD_R}px;top:${PAD_T}px;}
.lc-page-footer{position:absolute;left:34px;right:34px;bottom:${FOOT_BOTTOM}px;}
.lc-page-num{position:absolute;left:0;right:0;text-align:center;font-size:12pt;color:#222;}
.lc-blk{display:flow-root;}
/* letterhead */
.lc-header{margin:-14px -10px 8px -29px;}
.lc-lh{display:grid;grid-template-columns:minmax(0,32%) minmax(0,36%) minmax(0,32%);align-items:start;}
.lc-lh-l{text-align:center;}
.lc-lh-c{text-align:center;}
.lc-logo{width:112px;height:auto;display:inline-block;}
.lc-k1{font-size:12pt;line-height:1.5;}
.lc-k2{font-size:12pt;line-height:1.5;}
.lc-orn{font-family:'Tacteing','Khmer OS Tacteing',sans-serif!important;font-size:13pt;letter-spacing:normal;line-height:1.2;margin:2px 0;}
.lc-org{font-size:12pt;line-height:1.5;white-space:nowrap;}
.lc-num{font-size:12pt;border-bottom:1.5px solid #08a85a;display:inline-block;padding:0 4px;white-space:nowrap;line-height:1.8;}
.lc-recipient{margin:8px auto 4px;text-align:center;font-size:12pt;line-height:1.5;}
.lc-doc-title{text-align:center;font-size:12pt;margin:6px 0 10px;}
.lc-letter-to{margin:0 0 12px 45%;line-height:1;}
/* subject & references */
.lc-subj{width:100%!important;border-collapse:collapse;table-layout:fixed!important;margin:2px 0 10px;}
.lc-subj td{vertical-align:top!important;padding:0 0 3px 0!important;border:none!important;}
.lc-subj td.lc-lbl{width:80px!important;padding:0 6px 3px 0!important;white-space:nowrap;font-size:12pt;}
.lc-subj td[data-field],.lc-subj td:last-child{padding:0 0 3px 0!important;text-align:justify;text-justify:inter-word;}
.lc-ref:only-child::before{content:none!important;}
.lc-ref:not(:only-child){position:relative;}
.lc-ref:not(:only-child)::before{content:"-"!important;position:absolute!important;right:100%!important;margin-right:6px!important;top:0!important;line-height:inherit!important;pointer-events:none;}
/* body & closing */
.lc-body p,.lc-closing p{margin:0 0 4px;text-align:justify;text-justify:inter-word;text-indent:80px!important;}
.lc-body ul,.lc-body ol{margin:0 0 2px;padding-left:100px;}
.lc-body li{text-align:left;}
.lc-body table{border-collapse:collapse;width:100%;margin:6px 0 10px;line-height:1.6;}
.lc-body td,.lc-body th{border:1px solid #333;padding:4px 8px;vertical-align:top;text-indent:0;}
.lc-closing{margin-top:6px;}
.lc-doc .drafter-signature-table{margin-top:8px!important;margin-bottom:6px!important;}
.lc-doc .drafter-signature-report,.lc-doc .drafter-signature-table.drafter-signature-report{width:100%!important;max-width:100%!important;table-layout:fixed!important;}
.lc-doc .drafter-signature-report td.opinion-left-col{width:38%!important;border:none!important;vertical-align:top!important;text-align:center!important;padding-right:10px!important;box-sizing:border-box!important;}
.lc-doc .drafter-signature-report td.report-drafter-col{width:62%!important;border:none!important;vertical-align:top!important;text-align:center!important;padding-left:10px!important;box-sizing:border-box!important;}
.lc-doc .report-drafter-wrap{display:inline-block!important;text-align:center!important;width:100%!important;max-width:100%!important;line-height:1.5!important;}
.lc-doc .report-drafter-wrap [data-field="date-lunar"],.lc-doc .report-drafter-wrap [data-field="date-solar"]{white-space:nowrap!important;font-size:11.5pt!important;line-height:1.4!important;}
.lc-doc .report-drafter-wrap>div:not(.digital-signature-placeholder):not([data-field]){font-size:12pt!important;}
.lc-doc .report-drafter-wrap>div.lc-moul,.lc-doc .report-drafter-wrap>div:not([data-field]):not(.digital-signature-placeholder){font-family:'Khmer OS Muol Light','Moul',serif!important;}
.lc-doc .report-drafter-wrap .digital-signature-placeholder img{height:42px!important;max-height:46px!important;}
.lc-doc .draggable-opinion-box,.lc-page .draggable-opinion-box{display:inline-block!important;vertical-align:top!important;box-sizing:border-box!important;text-align:center!important;padding:2px 4px!important;}
.lc-doc .opinion-boxes-row,.lc-page .opinion-boxes-row,.opinion-boxes-row{display:flex!important;flex-direction:row!important;flex-wrap:nowrap!important;justify-content:space-between!important;align-items:flex-start!important;gap:12px!important;width:100%!important;margin-top:6px!important;clear:both!important;box-sizing:border-box!important;}
.lc-doc .opinion-boxes-row .draggable-opinion-box{flex:1 1 0!important;min-width:0!important;max-width:100%!important;width:auto!important;}
.lc-doc .opinion-left-col .draggable-opinion-box{width:100%!important;max-width:100%!important;}
/* Report Single-Page Compact Mode (applied dynamically or when report has leader opinions to guarantee 1 page) */
.lc-doc.lc-report-single-page .lc-body p:not([style*="line-height"]){line-height:1.6;margin:0 0 2px!important;}
.lc-doc.lc-report-single-page .lc-body p[style*="line-height"]{margin:0 0 2px!important;}
.lc-doc.lc-report-single-page .lc-subj{margin:2px 0 4px!important;}
.lc-doc.lc-report-single-page .lc-closing{margin-top:4px!important;}
.lc-doc.lc-report-single-page .drafter-signature-table{margin-top:4px!important;margin-bottom:2px!important;}
.lc-doc.lc-report-single-page .report-drafter-wrap{line-height:1.35!important;}
.lc-doc.lc-report-single-page .report-drafter-wrap .digital-signature-placeholder{min-height:40px!important;}
.lc-doc.lc-report-single-page .report-drafter-wrap .digital-signature-placeholder img{height:40px!important;max-height:42px!important;}
.lc-doc.lc-report-single-page .opinion-boxes-row{margin-top:4px!important;gap:8px!important;}
.lc-doc.lc-report-single-page .draggable-opinion-box .opinion-box-comment{font-size:10.5pt!important;line-height:1.35!important;margin-bottom:1px!important;}
.lc-doc.lc-report-single-page .draggable-opinion-box .opinion-box-sig{min-height:38px!important;margin:1px 0!important;}
.lc-doc.lc-report-single-page .draggable-opinion-box img{height:38px!important;max-height:40px!important;}
.lc-doc.lc-report-single-page .draggable-opinion-box .opinion-box-date{font-size:10.5pt!important;line-height:1.25!important;margin:0!important;}
.lc-doc.lc-report-single-page .draggable-opinion-box .opinion-box-signer{font-size:10.5pt!important;line-height:1.25!important;margin-top:1px!important;}
/* Submission Note (កំណត់បង្ហាញ) two-column layout */
.lc-doc .lc-header[data-doc-type="SUBMISSION_NOTE"]{margin:-16px -10px 2px -29px!important;}
.lc-doc .lc-header[data-doc-type="SUBMISSION_NOTE"] .lc-logo{width:94px!important;}
.lc-doc .lc-sn-title-row{width:100%!important;border-collapse:collapse!important;table-layout:fixed!important;margin:0 0 2px!important;}
.lc-doc .lc-sn-title-row td:first-child{width:29%!important;padding:0!important;border:none!important;}
.lc-doc .lc-sn-title-row td:last-child{width:71%!important;padding:0 0 0 10px!important;text-align:center!important;border:none!important;}
.lc-doc .lc-sn-title{text-align:center;font-size:12pt;text-decoration:underline;text-underline-offset:4px;margin:0;line-height:1.5;}
.lc-doc .lc-sn-grid{width:100%!important;height:1px!important;border-collapse:collapse!important;table-layout:fixed!important;border-top:1.5px solid #111!important;margin-top:2px!important;}
.lc-doc .lc-sn-left{width:29%!important;height:100%!important;vertical-align:top!important;border-right:1.5px solid #111!important;padding:6px 8px 16px 0!important;text-align:center!important;}
.lc-doc .lc-sn-left-inner{display:flex!important;flex-direction:column!important;justify-content:space-between!important;height:100%!important;min-height:520px!important;}
.lc-doc .lc-sn-right{width:71%!important;vertical-align:top!important;padding:6px 0 4px 10px!important;line-height:1.75!important;}
.lc-doc .lc-sn-right .lc-recipient{margin:0 auto 4px!important;line-height:1.7!important;}
.lc-doc .lc-sn-right .lc-subj{margin:2px 0 6px!important;}
.lc-doc .lc-sn-right .lc-subj td.lc-lbl{width:62px!important;}
.lc-doc .lc-sn-right .lc-subj .lc-ref::before{content:none!important;}
.lc-doc .lc-sn-right .lc-body p,.lc-doc .lc-sn-right .lc-closing p{text-indent:36px!important;margin:0 0 3px;line-height:1.75;}
.lc-doc .lc-body p.lc-sn-split-tail,.lc-doc .lc-sn-right .lc-body p.lc-sn-split-tail{text-indent:0!important;}
.lc-doc .lc-sn-right .lc-closing{margin-top:4px!important;}
.lc-doc .lc-sn-slot{margin-bottom:7px!important;text-align:center!important;}
.lc-doc .lc-sn-slot:last-child{margin-bottom:2px!important;}
.lc-doc .lc-sn-slot-title{font-size:12pt!important;line-height:1.5!important;color:#000!important;}
.lc-doc .lc-sn-slot-body{margin-top:2px!important;min-height:74px!important;}
.lc-doc .lc-sn-slot-office .lc-sn-slot-body{min-height:60px!important;}
.lc-doc .draggable-opinion-box .opinion-box-comment{font-size:11pt!important;color:#002060!important;font-weight:500!important;line-height:1.4!important;margin-bottom:2px!important;word-break:break-word!important;}
.lc-doc .draggable-opinion-box .opinion-box-sig{text-align:center!important;margin:2px 0!important;min-height:44px!important;display:flex!important;align-items:center!important;justify-content:center!important;}
.lc-doc .draggable-opinion-box img{height:44px!important;max-height:48px!important;max-width:100%!important;object-fit:contain!important;}
.lc-doc .draggable-opinion-box .opinion-box-date{font-size:11pt!important;color:#002060!important;line-height:1.3!important;margin:1px 0!important;}
.lc-doc .draggable-opinion-box .opinion-box-signer{font-family:'Khmer OS Muol Light','Moul',serif!important;font-size:11pt!important;color:#000!important;line-height:1.3!important;margin-top:2px!important;}
.lc-doc .lc-sn-slot .draggable-opinion-box{width:100%!important;max-width:195px!important;min-width:0!important;left:0!important;padding:2px 4px!important;line-height:1.5!important;}
.lc-doc .lc-sn-slot .draggable-opinion-box .opinion-box-comment{font-size:12pt!important;color:#002060!important;font-weight:500!important;line-height:1.5!important;margin-bottom:2px!important;}
.lc-doc .lc-sn-slot .draggable-opinion-box img{height:52px!important;max-width:170px!important;}
.lc-doc .lc-sn-slot .draggable-opinion-box > div:nth-of-type(2){min-height:52px!important;margin:2px 0!important;}
.lc-doc .lc-sn-slot .draggable-opinion-box > div:nth-of-type(2) span{font-size:18pt!important;padding:0 8px!important;}
.lc-doc .lc-sn-slot .draggable-opinion-box .opinion-box-date{font-size:12pt!important;color:#002060!important;margin:1px 0!important;}
.lc-doc .lc-sn-slot .draggable-opinion-box .opinion-box-signer{font-family:'Khmer OS Muol Light','Moul',serif!important;font-size:12pt!important;line-height:1.5!important;margin-top:2px!important;}
.lc-doc .lc-sn-drafter{margin:6px 0 0 auto!important;width:78%!important;text-align:center!important;line-height:1.65!important;}
.lc-doc .lc-sn-drafter [data-field="date-lunar"],.lc-doc .lc-sn-drafter [data-field="date-solar"]{font-style:italic!important;font-size:10.5pt!important;margin-bottom:1px!important;}
.lc-doc .lc-sn-drafter .digital-signature-placeholder{min-height:48px!important;margin:2px 0!important;}
.lc-doc .lc-sn-drafter img{height:58px!important;}
.lc-doc .lc-sn-office-row{width:100%!important;border-collapse:collapse!important;table-layout:fixed!important;margin-top:4px!important;page-break-inside:avoid!important;break-inside:avoid!important;}
/* Official Letter (លិខិត) */
.lc-doc .lc-letter-signer{margin:12px 0 0 auto!important;width:60%!important;text-align:center!important;line-height:1.65!important;}
.lc-doc .lc-letter-signer [data-field="date-lunar"],.lc-doc .lc-letter-signer [data-field="date-solar"]{font-style:italic!important;font-size:11pt!important;margin-bottom:1px!important;}
.lc-doc .lc-letter-signer .digital-signature-placeholder{min-height:64px!important;margin:4px 0!important;}
.lc-doc .lc-top-date-row{text-align:right!important;margin:4px 0 10px auto!important;width:65%!important;line-height:1.65!important;}
.lc-doc .lc-top-date-row [data-field="date-lunar"],.lc-doc .lc-top-date-row [data-field="date-solar"]{font-style:italic!important;font-size:11pt!important;}
.lc-doc .lc-letter-salutation{margin-bottom:10px!important;line-height:1.8!important;}
.lc-doc .lc-sn-office-title{font-size:8.5pt!important;color:#111!important;margin-bottom:1px!important;}
.lc-page .box-handle,.lc-page .opinion-box-actions{display:none!important;}
.lc-page .draggable-opinion-box{outline:none!important;box-shadow:none!important;cursor:default!important;}
/* editing affordances (only while editing; never printed) */
.lc-editing [data-field],.lc-editing [data-region="body"]{outline:1.5px dashed transparent;outline-offset:3px;border-radius:3px;transition:outline-color .12s,background-color .12s;}
.lc-editing [data-field]:hover,.lc-editing [data-region="body"]:hover{outline-color:#8cc3a1;background:#f6fbf7;}
.lc-editing [data-field]:focus,.lc-editing [data-region="body"]:focus{outline:1.5px solid #2457c5;background:#f5f8ff;}
.lc-editing [data-field]:empty::before{content:attr(data-ph);color:#9aa4b2;}
.lc-editing [data-sys="doc-number"]{outline:1px dashed rgba(26,138,58,.45);outline-offset:1px;border-radius:3px;min-width:48px;display:inline-block;padding:0 3px;cursor:text;transition:outline-color .12s,background-color .12s;}
.lc-editing [data-sys="doc-number"]:hover{outline-color:#1a8a3a;background:#f0fdf4;}
.lc-editing [data-sys="doc-number"]:focus{outline:1.5px solid #2457c5;background:#f5f8ff;color:#111;}
.lc-editing [data-sys="doc-number"]:empty::before{content:attr(data-ph);color:#9aa4b2;}
.lc-editing [data-region="header"]:hover,.lc-editing .drafter-signature-table td:last-child:hover{background:rgba(110,120,140,.05);border-radius:4px;cursor:default;}
@media (prefers-reduced-motion:reduce){.lc-editing [data-field],.lc-editing [data-region="body"],.lc-editing [data-sys="doc-number"]{transition:none;}}
@page{size:A4 portrait;margin:0;}
@media print{html,body.lc-print{margin:0!important;padding:0!important;background:#fff!important;-webkit-print-color-adjust:exact!important;print-color-adjust:exact!important;}
.lc-print .lc-page-wrap{position:relative!important;width:${PAGE_W}px!important;height:${PAGE_H}px!important;margin:0!important;padding:0!important;overflow:hidden!important;box-shadow:none!important;page-break-after:always!important;break-after:page!important;}
.lc-print .lc-page-wrap:last-child{page-break-after:auto!important;break-after:auto!important;}.lc-print .lc-page{position:absolute!important;left:0!important;top:0!important;width:${PAGE_W}px!important;height:${PAGE_H}px!important;transform:none!important;overflow:hidden!important;}
.lc-print .lc-page-inner{position:absolute!important;left:${PAD_L}px!important;right:${PAD_R}px!important;top:${PAD_T}px!important;}}
`;

// ---------------------------------------------------------------------------
// Templates
// ---------------------------------------------------------------------------
const H = '<span class="moul">ឯកឧត្តមអគ្គនាយក</span>';

const headerHtml = (type, ctx, recipientHtml = '') => `
<div class="lc-header" data-region="header" ${DOC_VERSION_MARK} data-doc-type="${esc(type)}">
  <div class="lc-lh">
    <div class="lc-lh-l"><img class="lc-logo" src="${ctx.logoUrl}" alt="Logo"></div>
    <div class="lc-lh-c"><div class="lc-moul lc-green lc-k1">ព្រះរាជាណាចក្រកម្ពុជា</div><div class="lc-green lc-k2">ជាតិ សាសនា ព្រះមហាក្សត្រ</div><div class="lc-green tacteing" style="font-family: 'Tacteing', 'Khmer OS Tacteing', sans-serif !important;">6</div></div>
    <div></div>
    <div class="lc-lh-l"><div class="lc-moul lc-green lc-org">${ctx.organizationName}</div><div class="lc-green lc-num">លេខ៖ <span data-sys="doc-number">.......................</span> ${type === 'LETTER' || !ctx.abbr ? 'ន.ប.ធ.' : `ន.ប.ធ./${ctx.abbr}`}</div></div>
    <div></div>
    <div></div>
  </div>
  ${recipientHtml}
</div>`;

const subjectHtml = (subject, refs, extraRows = '') => `
<table class="lc-subj">
  <tr><td class="lc-lbl">កម្មវត្ថុ៖</td><td data-field="subject">${subject}</td></tr>
  <tr><td class="lc-lbl">យោង៖</td><td data-field="refs">${refs.map((r) => `<div class="lc-ref">${r}</div>`).join('')}</td></tr>
  ${extraRows}
</table>`;

const submissionSlot = (slotKey, titleHtml = '', isOffice = false) => `
  <div class="lc-sn-slot${isOffice ? ' lc-sn-slot-office' : ''}" data-opinion-slot="${slotKey}">
    ${titleHtml ? `<div class="lc-sn-slot-title lc-moul">${titleHtml}</div>` : ''}
    <div class="lc-sn-slot-body"></div>
  </div>`;

export function buildTemplate(type, ctx) {
  if (type === 'SUBMISSION_NOTE') {
    const drafterInner = ctx.submissionDrafterHtml || ctx.drafterHtml;
    const lvl = Number(ctx.drafterLevel ?? 99);

    // Dynamic opinion slots on the left column based on drafter's position level:
    // 1. DG decision slot is always present
    const leftSlots = [];
    leftSlots.push(submissionSlot('dg', 'ការសម្រេចរបស់<br/>ឯកឧត្តមអគ្គនាយក'));

    // 2. DDG opinion slot: only when drafter is level > 2 (Dept Head, Dept Deputy, Office Head, Officer)
    if (lvl > 2) {
      leftSlots.push(submissionSlot('ddg', 'យោបល់របស់<br/>អគ្គនាយករង'));
    }

    // 3. Dept Head opinion slot: only when drafter is level > 4 (Dept Deputy, Office Head, Officer)
    if (lvl > 4) {
      leftSlots.push(submissionSlot('dept_head', 'យោបល់របស់<br/>ប្រធាននាយកដ្ឋាន'));
    }

    // 4. Dept Deputy opinion slot: only when drafter is level > 5 (Office Head, Officer)
    if (lvl > 5) {
      leftSlots.push(submissionSlot('dept_deputy', 'យោបល់របស់<br/>អនុប្រធាននាយកដ្ឋាន'));
    }

    // Office bottom row: only shown when drafter is at office level or officer (lvl > 5)
    const officeRowHtml = (lvl > 5) ? `
<table class="lc-sn-office-row" style="width:100%;border-collapse:collapse;margin-top:4px;">
  <tr>
    <td style="width:28%;vertical-align:top;text-align:center;padding:4px 6px;">
      ${submissionSlot('office_head', '', true)}
    </td>
    <td style="width:28%;vertical-align:top;text-align:center;padding:4px 6px;">
      ${lvl > 7 ? submissionSlot('office_deputy', '', true) : ''}
    </td>
    <td style="width:44%;"></td>
  </tr>
</table>` : '';

    return headerHtml(type, ctx) + `
<table class="lc-sn-title-row" style="width:100%;border-collapse:collapse;margin:0 0 2px;">
  <tr>
    <td style="width:29%;"></td>
    <td style="width:71%;padding-left:14px;text-align:center;"><div class="lc-sn-title lc-moul">កំណត់បង្ហាញ</div></td>
  </tr>
</table>
<table class="lc-sn-grid" style="width:100%;border-collapse:collapse;border-top:1.5px solid #111;margin-top:2px;">
  <tr>
    <td class="lc-sn-left" style="width:29%;vertical-align:top;border-right:1.5px solid #111;padding:6px 8px 16px 0;text-align:center;">
      <div class="lc-sn-left-inner">
        ${leftSlots.join('\n        ')}
      </div>
    </td>
    <td class="lc-sn-right" style="width:71%;vertical-align:top;padding:6px 0 4px 14px;">
      <div class="lc-recipient lc-moul" data-field="recipient">
        <div>សូមគោរពជូន</div>
        <div>ឯកឧត្តមអគ្គនាយកនៃ${ctx.organizationName}</div>
      </div>
      <table class="lc-subj">
        <tr><td class="lc-lbl">កម្មវត្ថុ៖</td><td data-field="subject">(បំពេញ)។</td></tr>
        <tr><td class="lc-lbl">យោង៖</td><td data-field="refs"><div class="lc-ref">(បំពេញ)។</div></td></tr>
      </table>
      <div class="lc-body" data-region="body">
        <p>សេចក្ដីដូចមានចែងក្នុងកម្មវត្ថុ និងយោងខាងលើ ខ្ញុំសូមគោរពជម្រាបជូន ${H} មេត្តាជ្រាបដ៏ខ្ពង់ខ្ពស់ថា៖ (សូមសរសេររៀបរាប់ខ្លឹមសារលម្អិតនៅទីនេះ...)។</p>
      </div>
      <div class="lc-closing" data-field="closing">
        <p>អាស្រ័យដូចបានគោរពជម្រាបជូនខាងលើ សូម ${H} មេត្តាពិនិត្យ សម្រេច និងផ្តល់ហត្ថលេខាដ៏ខ្ពង់ខ្ពស់លើលិខិត។</p>
        <p>សូម ${H} មេត្តាទទួលនូវការគោរពដ៏ខ្ពង់ខ្ពស់ពីខ្ញុំ។</p>
      </div>
      ${drafterInner}
    </td>
  </tr>
</table>
${officeRowHtml}`;
  }

  if (type === 'LETTER') {
    if (ctx.variant === 'top_date') {
      return headerHtml(type, ctx) + `
<div class="lc-top-date-row">
  <div data-field="date-lunar" style="font-family:'Khmer OS Siemreap',Siemreap,sans-serif;font-size:12pt;color:#222;font-style:italic;margin-bottom:2px;" title="កាលបរិច្ឆេទពុទ្ធសករាជ (ចុចដើម្បីកែ)">ថ្ងៃ........... ខែ.......... ឆ្នាំមមី អដ្ឋស័ក ព.ស.២៥៦៩</div>
  <div data-field="date-solar" style="font-family:'Khmer OS Siemreap',Siemreap,sans-serif;font-size:12pt;color:#111;font-style:italic;" title="កាលបរិច្ឆេទគ្រឹះសករាជ (ចុចដើម្បីកែ)">រាជធានីភ្នំពេញ ថ្ងៃទី..... ខែ.......... ឆ្នាំ២០២៦</div>
</div>
<div class="lc-doc-title lc-moul" data-field="title" style="text-align:center;font-size:13pt;margin:6px 0 12px;">លិខិតថ្លែងអំណរគុណ</div>
<div class="lc-letter-salutation" style="margin-bottom:12px;">
  <div class="lc-moul" data-field="recipient" style="font-size:12pt;margin-bottom:4px;">ឯកឧត្តម / លោកជំទាវ / លោកអ្នកឧកញ៉ា... (ស្ថាប័នទទួល)</div>
  <div class="lc-moul" data-field="salutation" style="font-size:12pt;">ជាទីរាប់អានដ៏ជ្រាលជ្រៅ!</div>
</div>
<div class="lc-body" data-region="body">
  <p>ខ្ញុំសូមសម្តែងនូវការកោតសរសើរ និងថ្លែងអំណរគុណយ៉ាងជ្រាលជ្រៅជូន... (សូមសរសេរខ្លឹមសារលម្អិតនៅទីនេះ...)។</p>
</div>
<div class="lc-closing" data-field="closing">
  <p>សូម ឯកឧត្តម / លោកជំទាវ / លោកអ្នកឧកញ៉ា ទទួលនូវការរាប់អានដ៏ជ្រាលជ្រៅពីខ្ញុំ។</p>
</div>
<div class="lc-letter-signer" data-region="signature">
  <div class="lc-moul" style="font-size:12pt;color:#000;margin-top:2px;">និយ័តករបរធនបាលកិច្ច</div>
  <div class="lc-moul" style="font-size:12pt;color:#000;">អគ្គនាយក</div>
  <div class="digital-signature-placeholder" data-role="dg-signature" style="min-height:68px;margin:4px 0;display:flex;align-items:center;justify-content:center;"></div>
  <div class="lc-moul" data-field="sign-name" style="font-size:12pt;color:#000;">${esc(ctx.dgName || 'សុខ ដារ៉ា')}</div>
</div>`;
    }

    // Standard Administrative Letter (Default)
    return headerHtml(type, ctx) + `
<div class="lc-recipient lc-moul" data-field="recipient" style="margin:8px auto 6px;text-align:center;">
  <div>សូមគោរពជូន</div>
  <div>ឯកឧត្តមបណ្ឌិត ជា វុធណា រដ្ឋលេខាធិការក្រសួងសេដ្ឋកិច្ច និងហិរញ្ញវត្ថុ</div>
</div>
<table class="lc-subj">
  <tr><td class="lc-lbl">កម្មវត្ថុ៖</td><td data-field="subject">សេចក្តីថ្លែងអំណរគុណចំពោះការផ្តល់ជូននូវសៀវភៅភាគនិទាន "ជីវិតខ្ញុំ" ដល់និយ័តករបរធនបាលកិច្ច។</td></tr>
  <tr><td class="lc-lbl">យោង៖</td><td data-field="refs"><div class="lc-ref">លិខិតចុះថ្ងៃទី... ខែ... ឆ្នាំ... របស់ក្រសួងសេដ្ឋកិច្ច និងហិរញ្ញវត្ថុ។</div></td></tr>
</table>
<div class="lc-body" data-region="body">
  <p>សេចក្តីដូចមានចែងក្នុងកម្មវត្ថុ និងយោងខាងលើ ខ្ញុំសូមគោរពជម្រាបជូន ឯកឧត្តមបណ្ឌិតរដ្ឋលេខាធិការ មេត្តាជ្រាបដ៏ខ្ពង់ខ្ពស់ថា៖ (សូមសរសេរខ្លឹមសារលម្អិតនៅទីនេះ...)។</p>
</div>
<div class="lc-closing" data-field="closing">
  <p>សូម ឯកឧត្តមបណ្ឌិតរដ្ឋលេខាធិការ មេត្តាទទួលនូវការគោរពដ៏ខ្ពង់ខ្ពស់ពីខ្ញុំ។</p>
</div>
<div class="lc-letter-signer" data-region="signature">
  <div data-field="date-lunar" style="font-family:'Khmer OS Siemreap',Siemreap,sans-serif;font-size:12pt;color:#222;font-style:italic;margin-bottom:2px;" title="កាលបរិច្ឆេទពុទ្ធសករាជ (ចុចដើម្បីកែ)">ថ្ងៃ........... ខែ.......... ឆ្នាំមមី អដ្ឋស័ក ព.ស.២៥៧០</div>
  <div data-field="date-solar" style="font-family:'Khmer OS Siemreap',Siemreap,sans-serif;font-size:12pt;color:#111;font-style:italic;margin-bottom:4px;" title="កាលបរិច្ឆេទគ្រឹះសករាជ (ចុចដើម្បីកែ)">រាជធានីភ្នំពេញ ថ្ងៃទី..... ខែ.......... ឆ្នាំ២០២៦</div>
  <div class="lc-moul" style="font-size:12pt;color:#000;margin-top:2px;">និយ័តករបរធនបាលកិច្ច</div>
  <div class="lc-moul" style="font-size:12pt;color:#000;">អគ្គនាយក</div>
  <div class="digital-signature-placeholder" data-role="dg-signature" style="min-height:68px;margin:4px 0;display:flex;align-items:center;justify-content:center;"></div>
  <div class="lc-moul" data-field="sign-name" style="font-size:12pt;color:#000;">${esc(ctx.dgName || 'សុខ ដារ៉ា')}</div>
</div>`;
  }

  // REPORT (default)
  return headerHtml('REPORT', ctx,
    `<div class="lc-recipient lc-moul" data-field="recipient"><div>សូមគោរពជូន</div><div>ឯកឧត្តមអគ្គនាយកនៃ${ctx.organizationName}</div></div>`) +
    subjectHtml('របាយការណ៍ស្តីពី...', ['លិខិតលេខ...', `ចំណារ${H}...`]) + `
<div class="lc-body" data-region="body">
  <p>សេចក្ដីដូចមានចែងក្នុងកម្មវត្ថុ និងយោងខាងលើ ខ្ញុំសូមគោរពជម្រាបជូន ${H} មេត្តាជ្រាបដ៏ខ្ពង់ខ្ពស់ថា៖ (សូមសរសេររៀបរាប់ខ្លឹមសារលម្អិតនៅទីនេះ...)។</p>
</div>
<div class="lc-closing" data-field="closing">
  <p>សេចក្ដីដូចបានគោរពជម្រាបជូនខាងលើ សូម ${H} មេត្តាពិនិត្យ ព្រមទាំងផ្តល់ការណែនាំបន្ថែមដោយមេត្តាអនុគ្រោះដ៏ខ្ពង់ខ្ពស់។</p>
  <p>សូម ${H} មេត្តាទទួលនូវការគោរពដ៏ខ្ពង់ខ្ពស់ពីខ្ញុំ។</p>
</div>
${ctx.reportDrafterHtml || ctx.drafterHtml}`;
}

// ---------------------------------------------------------------------------
// Paste sanitizer for the body (same allowlist the server enforces)
// ---------------------------------------------------------------------------
const BLOCKS = { P: 1, DIV: 1, H1: 1, H2: 1, H3: 1, H4: 1, H5: 1, H6: 1, BLOCKQUOTE: 1 };
const KEEP = { STRONG: 'strong', B: 'strong', EM: 'em', I: 'em', U: 'u', UL: 'ul', OL: 'ol', LI: 'li', TABLE: 'table', THEAD: 'thead', TBODY: 'tbody', TR: 'tr', TD: 'td', TH: 'th', BR: 'br' };
const DROP = { SCRIPT: 1, STYLE: 1, META: 1, LINK: 1, TITLE: 1, XML: 1, HEAD: 1, IFRAME: 1, OBJECT: 1, EMBED: 1, IMG: 1, SVG: 1, CANVAS: 1, INPUT: 1, BUTTON: 1, SELECT: 1, TEXTAREA: 1 };

function cleanNode(node, out) {
  node.childNodes.forEach((n) => {
    if (n.nodeType === 3) { out.appendChild(document.createTextNode(n.nodeValue.replace(/ /g, ' '))); return; }
    if (n.nodeType !== 1) return;
    const tag = n.tagName.toUpperCase();
    if (DROP[tag] || tag.includes(':')) return;
    const isMoul = (tag === 'SPAN' || tag === 'FONT') &&
      ((n.classList && n.classList.contains('moul')) || /muol|moul/i.test((n.getAttribute('style') || '') + (n.getAttribute('face') || '')));
    const isTacteing = (tag === 'SPAN' || tag === 'FONT') &&
      ((n.classList && n.classList.contains('tacteing')) || /tacteing/i.test((n.getAttribute('style') || '') + (n.getAttribute('face') || '')));
    let el = null;
    if (isMoul) { el = document.createElement('span'); el.className = 'moul'; }
    else if (isTacteing) { el = document.createElement('span'); el.className = 'tacteing'; }
    else if (KEEP[tag]) el = document.createElement(KEEP[tag]);
    else if (BLOCKS[tag]) el = document.createElement('p');
    if (el) {
      if (tag === 'TD' || tag === 'TH') ['colspan', 'rowspan'].forEach((a) => { const v = parseInt(n.getAttribute(a), 10); if (v > 1 && v < 20) el.setAttribute(a, v); });
      if (/^(P|LI|TD|TH)$/.test(el.tagName)) {
        const al = String((n.style && n.style.textAlign) || n.getAttribute('align') || '').toLowerCase();
        if (/^(left|center|right|justify)$/.test(al)) el.style.textAlign = al;
        if (n.classList && n.classList.contains('lc-keep-with-next')) el.classList.add('lc-keep-with-next');
      }
      if (el.tagName !== 'BR') cleanNode(n, el);
      out.appendChild(el);
    } else cleanNode(n, out); // unwrap unknown wrappers (span, font, a, o:p ...)
  });
}

export function cleanBodyHtml(html) {
  const doc = new DOMParser().parseFromString(`<body>${html || ''}</body>`, 'text/html');
  const tmp = document.createElement('div');
  cleanNode(doc.body, tmp);
  const res = document.createElement('div');
  let buf = null;
  Array.from(tmp.childNodes).forEach((n) => {
    const block = n.nodeType === 1 && /^(P|UL|OL|TABLE)$/.test(n.tagName);
    if (block) { buf = null; res.appendChild(n); return; }
    if (n.nodeType === 3 && !n.nodeValue.trim() && !buf) return;
    if (!buf) { buf = document.createElement('p'); res.appendChild(buf); }
    buf.appendChild(n);
  });
  res.querySelectorAll('li p, td p, th p').forEach((p) => {
    const f = document.createDocumentFragment();
    while (p.firstChild) f.appendChild(p.firstChild);
    if (p.nextSibling) f.appendChild(document.createElement('br'));
    p.replaceWith(f);
  });
  res.querySelectorAll('p').forEach((p) => { if (!p.textContent.trim() && !p.querySelector('br')) p.remove(); });
  return res.innerHTML;
}

// ---------------------------------------------------------------------------
// Pagination
// ---------------------------------------------------------------------------
// Splits the document root into: letterhead, flowing blocks (body split per paragraph /
// list item) and the keep-together group (closing + signature + everything after it).
export function collectBlocks(root) {
  let header = null;
  const flow = [];
  const keep = [];
  let inKeep = false;
  Array.from(root.children).forEach((k) => {
    if (k.matches('[data-region="header"]')) { header = k; return; }
    if (k.matches('[data-region="body"]')) {
      Array.from(k.children).forEach((c) => {
        if (c.tagName === 'OL' || c.tagName === 'UL') {
          Array.from(c.children).forEach((li, index) => flow.push({ el: li, kind: 'li', list: c, index, keepWithNext: li.classList.contains('lc-keep-with-next') }));
        } else {
          flow.push({ el: c, kind: 'body', keepWithNext: c.classList.contains('lc-keep-with-next') || c.getAttribute('data-keep-with-next') === 'true' });
        }
      });
      return;
    }
    // Start keep block at drafter signature, submission office row, or opinion boxes flow row
    if (!inKeep && (k.matches('.drafter-signature-table') || k.matches('.lc-sn-office-row') || k.matches('.opinion-boxes-row'))) {
      inKeep = true;
    }
    if (inKeep) {
      keep.push({ el: k, kind: 'keep' });
      return;
    }
    flow.push({ el: k, kind: 'flow' });
  });
  return { header, flow, keep };
}

function layout(items, keep, headerH, footerH, reserve) {
  const r = reserve ? NUM_H : 0;
  const P1 = PAGE_H - PAD_T - headerH - (footerH ? FOOT_BOTTOM + footerH + 8 : PAD_B) - r;
  const PN = PAGE_H - PAD_T - PAD_B - r;
  const pages = [[]];
  let rem = P1;
  const newPage = () => { pages.push([]); rem = PN; };
  for (let i = 0; i < items.length; i += 1) {
    const it = items[i];
    // If this item has keepWithNext and there is a next item, check combined height
    let reqH = it.h;
    if (it.keepWithNext && i + 1 < items.length) {
      reqH = it.h + items[i + 1].h;
    }
    if (reqH > rem && pages[pages.length - 1].length) {
      newPage();
    }
    pages[pages.length - 1].push(it);
    rem -= it.h;
  }
  const total = keep.reduce((s, k) => s + k.h, 0);
  const putAll = () => keep.forEach((k) => { pages[pages.length - 1].push(k); rem -= k.h; });
  if (total <= rem) putAll();
  else if (total <= PN) { newPage(); putAll(); }
  else keep.forEach((it) => {
    if (it.h > rem && pages[pages.length - 1].length) newPage();
    pages[pages.length - 1].push(it);
    rem -= it.h;
  }); // block taller than a page: break between its units
  return pages;
}

// Page numbers only when there is more than one page (second pass reserves their space).
export function paginate(items, keep, headerH, footerH) {
  const first = layout(items, keep, headerH, footerH, false);
  if (first.length > 1) return { pages: layout(items, keep, headerH, footerH, true), multi: true };
  return { pages: first, multi: false };
}

// Splits a <p> at Khmer word boundaries so the head fits within maxH inside measureHost.
function splitParagraphToFit(pEl, maxH, measureHost, outerH) {
  const points = [];
  const seg = typeof Intl !== 'undefined' && Intl.Segmenter ? new Intl.Segmenter('km', { granularity: 'word' }) : null;
  const tw = document.createTreeWalker(pEl, NodeFilter.SHOW_TEXT);
  let node;
  while ((node = tw.nextNode())) {
    const txt = node.nodeValue || '';
    if (!txt) continue;
    if (seg) {
      for (const s of seg.segment(txt)) {
        if (s.index > 0) points.push({ node, offset: s.index });
      }
    } else {
      for (let i = 1; i < txt.length; i += 1) {
        if (/\s/.test(txt[i - 1]) && !/\s/.test(txt[i])) points.push({ node, offset: i });
      }
    }
    points.push({ node, offset: txt.length });
  }
  if (points.length < 2) return null;

  const probe = pEl.cloneNode(false);
  measureHost.appendChild(probe);
  const measureAt = (pt) => {
    const r = document.createRange();
    r.setStart(pEl, 0);
    r.setEnd(pt.node, pt.offset);
    probe.innerHTML = '';
    probe.appendChild(r.cloneContents());
    return outerH(probe);
  };

  let lo = 0;
  let hi = points.length - 1;
  let best = -1;
  while (lo <= hi) {
    const mid = (lo + hi) >> 1;
    if (measureAt(points[mid]) <= maxH) {
      best = mid;
      lo = mid + 1;
    } else {
      hi = mid - 1;
    }
  }
  probe.remove();
  if (best < 0 || best >= points.length - 1) return null;

  const cut = points[best];
  const rHead = document.createRange();
  rHead.setStart(pEl, 0);
  rHead.setEnd(cut.node, cut.offset);
  const headEl = pEl.cloneNode(false);
  headEl.appendChild(rHead.cloneContents());

  const rTail = document.createRange();
  rTail.setStart(cut.node, cut.offset);
  rTail.setEnd(pEl, pEl.childNodes.length);
  const tailEl = pEl.cloneNode(false);
  tailEl.classList.add('lc-sn-split-tail');
  tailEl.appendChild(rTail.cloneContents());

  if (!headEl.textContent.trim() || !tailEl.textContent.trim()) return null;
  return { headEl, tailEl };
}

function buildPageHtml(innerHtml, { first, pageIndex, multi, footerH, footerHtml, scale }) {
  const s = scale || 1;
  const numBottom = first && footerH ? FOOT_BOTTOM + footerH + 6 : 18;
  const showPageNum = multi && pageIndex > 0;
  return `<div class="lc-page-wrap" style="width:${PAGE_W * s}px;height:${PAGE_H * s}px">` +
    `<div class="lc-page lc-doc" style="transform:scale(${s})">` +
    `<div class="lc-page-inner">${innerHtml}</div>` +
    (showPageNum ? `<div class="lc-page-num" style="bottom:${numBottom}px">- ${toKhmerNum(pageIndex + 1)} -</div>` : '') +
    (first && footerHtml ? `<div class="lc-page-footer">${footerHtml}</div>` : '') +
    '</div></div>';
}

function renderSubmissionNotePages(box, outerH, { footerH, footerHtml, scale }) {
  const snGrid = box.querySelector('.lc-sn-grid');
  const header = box.querySelector('[data-region="header"]');
  const titleRow = box.querySelector('.lc-sn-title-row');
  const officeRow = box.querySelector('.lc-sn-office-row');
  const snLeft = snGrid.querySelector('.lc-sn-left');
  const snRight = snGrid.querySelector('.lc-sn-right');

  const headerOuter = header ? header.outerHTML : '';
  const titleOuter = titleRow ? titleRow.outerHTML : '';
  const headerH = header ? outerH(header) : 0;
  const titleH = titleRow ? outerH(titleRow) : 0;
  const officeH = officeRow ? outerH(officeRow) : 0;
  const bottomPad = footerH ? FOOT_BOTTOM + footerH + 8 : PAD_B;
  const p1AvailNoNum = PAGE_H - PAD_T - headerH - titleH - bottomPad;

  // Case 1: Entire 2-column Submission Note fits on 1 A4 page
  if (outerH(snGrid) + officeH <= p1AvailNoNum) {
    const inner = headerOuter + titleOuter + snGrid.outerHTML + (officeRow ? officeRow.outerHTML : '');
    box.remove();
    return { html: buildPageHtml(inner, { first: true, pageIndex: 0, multi: false, footerH, footerHtml, scale }), count: 1 };
  }

  // Case 2: Multi-page Submission Note — Page 1 keeps 2 columns; Page 2+ flows full width
  const p1Avail = p1AvailNoNum - NUM_H;
  const rightChildren = Array.from(snRight.children);
  const items = [];
  let inKeep = false;
  rightChildren.forEach((k) => {
    if (!inKeep && (k.matches('[data-field="closing"]') || k.matches('.drafter-signature-table'))) inKeep = true;
    if (!inKeep && k.matches('[data-region="body"]')) {
      Array.from(k.children).forEach((c) => {
        if (c.tagName === 'OL' || c.tagName === 'UL') {
          Array.from(c.children).forEach((li, index) => items.push({ el: li, kind: 'li', list: c, index, h: li.offsetHeight + (index === c.children.length - 1 ? parseFloat(getComputedStyle(c).marginBottom || 0) : 0), keep: false }));
        } else {
          items.push({ el: c, kind: 'body', h: outerH(c), keep: false });
        }
      });
      return;
    }
    items.push({ el: k, kind: inKeep ? 'keep' : 'flow', h: outerH(k), keep: inKeep });
  });

  // Measure Page 1 right-column capacity (accounting for .lc-sn-right vertical padding + grid border)
  const rightPad = 14;
  let usedH = rightPad;
  const p1RightHtml = [];
  const p2PlusRaw = [];
  let overflowed = false;

  // Create a temporary .lc-body inside snRight for measuring split paragraph fragments at 71% width
  const bodyHost = snRight.querySelector('[data-region="body"]') || snRight;
  for (let i = 0; i < items.length; i += 1) {
    const it = items[i];
    if (!overflowed && !it.keep && usedH + it.h <= p1Avail) {
      p1RightHtml.push(it.kind === 'body' ? `<div class="lc-body">${it.el.outerHTML}</div>` : (it.kind === 'li' ? `<div class="lc-body"><${it.list.tagName.toLowerCase()}${it.list.tagName === 'OL' ? ` start="${parseInt(it.list.getAttribute('start') || '1', 10) + it.index}"` : ''}>${it.el.outerHTML}</${it.list.tagName.toLowerCase()}></div>` : it.el.outerHTML));
      usedH += it.h;
      continue;
    }
    if (!overflowed && it.kind === 'body' && it.el.tagName === 'P' && (p1Avail - usedH) >= 36) {
      const split = splitParagraphToFit(it.el, p1Avail - usedH, bodyHost, outerH);
      if (split) {
        p1RightHtml.push(`<div class="lc-body">${split.headEl.outerHTML}</div>`);
        p2PlusRaw.push({ html: `<div class="lc-body">${split.tailEl.outerHTML}</div>`, keep: false });
        overflowed = true;
        continue;
      }
    }
    overflowed = true;
    const html = it.kind === 'body'
      ? `<div class="lc-body">${it.el.outerHTML}</div>`
      : (it.kind === 'li'
        ? `<div class="lc-body"><${it.list.tagName.toLowerCase()}${it.list.tagName === 'OL' ? ` start="${parseInt(it.list.getAttribute('start') || '1', 10) + it.index}"` : ''}>${it.el.outerHTML}</${it.list.tagName.toLowerCase()}></div>`
        : it.el.outerHTML);
    p2PlusRaw.push({ html, keep: it.keep });
  }

  // Only show officeRow on last page if at least one office slot actually contains an opinion box
  if (officeRow && officeRow.querySelector('.draggable-opinion-box')) {
    p2PlusRaw.push({ html: officeRow.outerHTML, keep: true });
  }

  // Build Page 1 HTML (ensure .lc-sn-left-inner wrapper exists for space-between alignment)
  const leftInnerHtml = snLeft.querySelector('.lc-sn-left-inner')
    ? snLeft.innerHTML
    : `<div class="lc-sn-left-inner">${snLeft.innerHTML}</div>`;
  const p1Grid = `<table class="lc-sn-grid" style="width:100%;border-collapse:collapse;border-top:1.5px solid #111;margin-top:2px;"><tr>` +
    `<td class="lc-sn-left" style="${esc(snLeft.getAttribute('style') || '')}">${leftInnerHtml}</td>` +
    `<td class="lc-sn-right" style="${esc(snRight.getAttribute('style') || '')}">${p1RightHtml.join('')}</td>` +
    `</tr></table>`;
  const p1Inner = headerOuter + titleOuter + p1Grid;
  box.remove();

  // Measure Page 2+ items at full page width (original format: no left column / no grid on page 2+)
  const m2 = document.createElement('div');
  m2.className = 'lc-doc lc-measure-sheet';
  m2.innerHTML = p2PlusRaw.map((x) => `<div class="lc-blk">${x.html}</div>`).join('');
  document.body.appendChild(m2);
  const measured = Array.from(m2.children).map((el, idx) => ({ html: p2PlusRaw[idx].html, h: outerH(el), keep: p2PlusRaw[idx].keep }));
  m2.remove();

  const p2Flow = measured.filter((x) => !x.keep);
  const p2Keep = measured.filter((x) => x.keep);
  const PN = PAGE_H - PAD_T - PAD_B - NUM_H;
  const tailPages = [];
  if (p2Flow.length || p2Keep.length) {
    tailPages.push([]);
    let rem = PN;
    const newTailPage = () => { tailPages.push([]); rem = PN; };
    const placeTail = (it) => {
      if (it.h > rem && tailPages[tailPages.length - 1].length) newTailPage();
      tailPages[tailPages.length - 1].push(it);
      rem -= it.h;
    };
    p2Flow.forEach(placeTail);
    const keepTotal = p2Keep.reduce((s, k) => s + k.h, 0);
    if (keepTotal <= rem) p2Keep.forEach((k) => { tailPages[tailPages.length - 1].push(k); rem -= k.h; });
    else if (keepTotal <= PN) { newTailPage(); p2Keep.forEach((k) => { tailPages[tailPages.length - 1].push(k); rem -= k.h; }); }
    else p2Keep.forEach(placeTail);
  }

  const allInners = [
    p1Inner,
    ...tailPages.map((itemsList) => itemsList.map((it) => `<div class="lc-blk">${it.html}</div>`).join(''))
  ];
  const multi = allInners.length > 1;
  const html = allInners.map((inner, idx) => buildPageHtml(inner, { first: idx === 0, pageIndex: idx, multi, footerH, footerHtml, scale })).join('');
  return { html, count: allInners.length };
}

// Renders the saved HTML as real A4 pages (view mode, print, Word export).
export function renderPagesHtml(savedHtml, { documentNumber = '', footerHtml = '', scale = 1 } = {}) {
  const box = document.createElement('div');
  box.className = 'lc-doc lc-measure-sheet';
  box.innerHTML = savedHtml || '';
  document.body.appendChild(box);
  box.querySelectorAll('[data-sys="doc-number"]').forEach((el) => { el.textContent = extractDocNumberPrefix(documentNumber) || '.......................'; });
  // Restore saved drag coordinates & strip transient editor attributes before paginating
  box.querySelectorAll('.draggable-opinion-box').forEach((ob) => {
    const ox = ob.getAttribute('data-offset-x');
    const oy = ob.getAttribute('data-offset-y');
    if (ox !== null || oy !== null) {
      ob.style.position = 'relative';
      ob.style.left = `${parseFloat(ox) || 0}px`;
      ob.style.top = `${parseFloat(oy) || 0}px`;
    }
    ob.classList.remove('is-selected', 'is-dragging', 'is-resizing', 'is-locked-box', 'is-editable-box', 'is-blocked');
    ob.style.border = '1px dashed transparent';
    ob.style.background = 'transparent';
    ob.removeAttribute('title');
    ob.querySelectorAll('[contenteditable]').forEach((ed) => { ed.removeAttribute('contenteditable'); ed.removeAttribute('title'); });
  });

  let footerH = 0;
  if (footerHtml) {
    const f = document.createElement('div');
    f.className = 'lc-doc lc-measure';
    f.style.width = (PAGE_W - 68) + 'px';
    f.innerHTML = footerHtml;
    document.body.appendChild(f);
    footerH = Math.ceil(f.getBoundingClientRect().height);
    f.remove();
  }

  const outerH = (el) => { const cs = getComputedStyle(el); return el.offsetHeight + parseFloat(cs.marginTop || 0) + parseFloat(cs.marginBottom || 0); };
  if (box.querySelector('.lc-sn-grid')) {
    return renderSubmissionNotePages(box, outerH, { footerH, footerHtml, scale });
  }
  const { header, flow, keep } = collectBlocks(box);
  const toItem = (b) => {
    if (b.kind === 'li') {
      const tag = b.list.tagName.toLowerCase();
      const start = parseInt(b.list.getAttribute('start') || '1', 10) + b.index;
      const extra = b.index === b.list.children.length - 1 ? parseFloat(getComputedStyle(b.list).marginBottom || 0) : 0;
      return { html: `<div class="lc-body"><${tag}${tag === 'ol' ? ` start="${start}"` : ''}>${b.el.outerHTML}</${tag}></div>`, h: b.el.offsetHeight + extra, keepWithNext: b.keepWithNext };
    }
    if (b.kind === 'body') return { html: `<div class="lc-body">${b.el.outerHTML}</div>`, h: outerH(b.el), keepWithNext: b.keepWithNext };
    return { html: b.el.outerHTML, h: outerH(b.el), keepWithNext: b.keepWithNext };
  };
  const headerH = header ? outerH(header) : 0;
  const headerOuter = header ? header.outerHTML : '';
  let r = paginate(flow.map(toItem), keep.map(toItem), headerH, footerH);

  // AUTO 1-PAGE FIT FOR REPORTS:
  // If the document is a REPORT (has drafter-signature-report or opinion-boxes-row) and
  // was split into 2 pages where Page 2 contains ONLY keep blocks (signatures/opinions, no body text),
  // automatically re-measure with compact single-page styles to cleanly pull signatures onto Page 1!
  const isReport = !!(box.querySelector('.drafter-signature-report') || box.querySelector('.opinion-boxes-row') || headerOuter.includes('data-doc-type="REPORT"'));
  if (isReport && r.pages.length === 2) {
    const page2HasFlow = r.pages[1].some((it) => it.html.includes('class="lc-body"'));
    if (!page2HasFlow) {
      box.classList.add('lc-report-single-page');
      const compactHeaderH = header ? outerH(header) : 0;
      const compactFlow = flow.map(toItem);
      const compactKeep = keep.map(toItem);
      const compactR = paginate(compactFlow, compactKeep, compactHeaderH, footerH);
      if (compactR.pages.length === 1) {
        r = compactR;
      }
    }
  }

  const isCompactPass = box.classList.contains('lc-report-single-page') && r.pages.length === 1;
  box.remove();

  const s = scale || 1;
  const pageDocClass = isCompactPass ? 'lc-page lc-doc lc-report-single-page' : 'lc-page lc-doc';
  const html = r.pages.map((items, i) => {
    const first = i === 0;
    const numBottom = first && footerH ? FOOT_BOTTOM + footerH + 6 : 18;
    const showPageNum = r.multi && i > 0;
    return `<div class="lc-page-wrap" style="width:${PAGE_W * s}px;height:${PAGE_H * s}px">` +
      `<div class="${pageDocClass}" style="transform:scale(${s})">` +
      `<div class="lc-page-inner">${first ? headerOuter : ''}${items.map((it) => `<div class="lc-blk">${it.html}</div>`).join('')}</div>` +
      (showPageNum ? `<div class="lc-page-num" style="bottom:${numBottom}px">- ${toKhmerNum(i + 1)} -</div>` : '') +
      (first && footerHtml ? `<div class="lc-page-footer">${footerHtml}</div>` : '') +
      '</div></div>';
  }).join('');
  return { html, count: r.pages.length };
}

/** Compute page-break Y offsets (in unscaled px) inside a mounted .lc-doc sheet element. */
export function computePageBreakTops(rootEl, { footerHtml = '' } = {}) {
  if (!rootEl) return [];
  const outerH = (el) => { const cs = getComputedStyle(el); return el.offsetHeight + parseFloat(cs.marginTop || 0) + parseFloat(cs.marginBottom || 0); };
  let footerH = 0;
  if (footerHtml) {
    const f = document.createElement('div');
    f.className = 'lc-doc lc-measure';
    f.style.width = (PAGE_W - 68) + 'px';
    f.innerHTML = footerHtml;
    document.body.appendChild(f);
    footerH = Math.ceil(f.getBoundingClientRect().height);
    f.remove();
  }
  const { header, flow, keep } = collectBlocks(rootEl);
  const headerH = header ? outerH(header) : 0;
  const measureItem = (b) => {
    if (b.kind === 'li') {
      const extra = b.index === b.list.children.length - 1 ? parseFloat(getComputedStyle(b.list).marginBottom || 0) : 0;
      return { el: b.el, h: b.el.offsetHeight + extra, keepWithNext: b.keepWithNext };
    }
    return { el: b.el, h: outerH(b.el), keepWithNext: b.keepWithNext };
  };
  let r = paginate(flow.map(measureItem), keep.map(measureItem), headerH, footerH);

  // Match renderPagesHtml auto 1-page fit so dashed guides don't erroneously show Page 2
  const isReport = !!(rootEl.querySelector('.drafter-signature-report') || rootEl.querySelector('.opinion-boxes-row') || rootEl.querySelector('[data-doc-type="REPORT"]'));
  if (isReport && r.pages.length === 2) {
    const page2HasFlow = r.pages[1].some((it) => it.el && (it.el.classList.contains('lc-body') || it.el.closest('.lc-body')));
    if (!page2HasFlow) {
      rootEl.classList.add('lc-report-single-page');
      const compactHeaderH = header ? outerH(header) : 0;
      const compactR = paginate(flow.map(measureItem), keep.map(measureItem), compactHeaderH, footerH);
      if (compactR.pages.length === 1) {
        r = compactR;
      } else {
        rootEl.classList.remove('lc-report-single-page');
      }
    }
  }

  const top0 = rootEl.getBoundingClientRect().top;
  return r.pages.slice(1).map((items, i) => ({
    page: i + 2,
    top: items[0] ? Math.round(items[0].el.getBoundingClientRect().top - top0 - 6) : 0,
  }));
}

/** Print paginated .lc-page-wrap markup via a hidden iframe (no blank popup tab). */
export function openPrintPagesWindow(pagesHtml, title = 'បោះពុម្ពឯកសារ') {
  const safeTitle = esc(title || 'បោះពុម្ពឯកសារ');
  const origin = typeof window !== 'undefined' ? window.location.origin : '';
  const docHtml = `<!DOCTYPE html><html><head><meta charset="utf-8"><title>${safeTitle}</title>
    <base href="${origin}/">
    <link id="lc-print-fonts" href="https://fonts.googleapis.com/css2?family=Battambang:wght@300;400;700;900&family=Kantumruy+Pro:ital,wght@0,300;0,400;0,500;0,600;0,700;1,300;1,400;1,600&family=Moul&family=Siemreap&display=swap" rel="stylesheet">
    <style>
      @page{size:A4 portrait;margin:0;}
      *,*::before,*::after{box-sizing:border-box;}
      p{margin-top:0;}
      ${DOC_CSS}
      html,body{margin:0;padding:0;background:#fff;font-family:'Khmer OS Siemreap','Siemreap',sans-serif;-webkit-font-smoothing:antialiased;-moz-osx-font-smoothing:grayscale;-webkit-print-color-adjust:exact;print-color-adjust:exact;}
      .lc-page-wrap{box-shadow:none!important;margin:0 auto!important;}
      .box-handle,.opinion-box-actions{display:none!important;}
      .draggable-opinion-box{outline:none!important;box-shadow:none!important;}
      @media print{
        html,body{width:${PAGE_W}px;margin:0;padding:0;background:#fff;}
        .lc-page-wrap{position:relative!important;width:${PAGE_W}px!important;height:${PAGE_H}px!important;margin:0!important;padding:0!important;overflow:hidden!important;box-shadow:none!important;page-break-after:always!important;break-after:page!important;}
        .lc-page-wrap:last-child{page-break-after:auto!important;break-after:auto!important;}
        .lc-page{position:absolute!important;left:0!important;top:0!important;width:${PAGE_W}px!important;height:${PAGE_H}px!important;transform:none!important;overflow:hidden!important;}
        .lc-page-inner{position:absolute!important;left:${PAD_L}px!important;right:${PAD_R}px!important;top:${PAD_T}px!important;}
      }
    </style>
    </head><body class="lc-print">${pagesHtml}</body></html>`;

  // Remove any leftover hidden print iframe before creating a fresh one
  document.querySelectorAll('iframe[data-lc-print-frame="1"]').forEach((el) => el.remove());

  const iframe = document.createElement('iframe');
  iframe.setAttribute('data-lc-print-frame', '1');
  iframe.setAttribute('aria-hidden', 'true');
  iframe.style.cssText = `position:fixed;left:-10000px;top:0;width:${PAGE_W}px;height:${PAGE_H}px;border:0;opacity:0;pointer-events:none;overflow:hidden;`;
  document.body.appendChild(iframe);

  const w = iframe.contentWindow;
  const d = w && w.document;
  if (!w || !d) {
    iframe.remove();
    return false;
  }

  d.open();
  d.write(docHtml);
  d.close();

  let printed = false;
  const cleanup = () => {
    setTimeout(() => { if (iframe.parentNode) iframe.remove(); }, 500);
  };
  const go = () => {
    if (printed) return;
    printed = true;
    w.addEventListener('afterprint', cleanup, { once: true });
    setTimeout(() => {
      try {
        w.focus();
        w.print();
      } catch {
        cleanup();
      }
      setTimeout(cleanup, 60000);
    }, 200);
  };

  const imgs = Array.prototype.slice.call(d.images || []);
  const imgReady = Promise.all(imgs.map((img) => {
    if (img.complete) return Promise.resolve();
    return new Promise((res) => { img.onload = res; img.onerror = res; });
  }));
  const fontLink = d.getElementById('lc-print-fonts');
  const cssReady = fontLink && !fontLink.sheet
    ? new Promise((res) => {
        fontLink.addEventListener('load', res, { once: true });
        fontLink.addEventListener('error', res, { once: true });
      })
    : Promise.resolve();
  const fontReady = cssReady.then(() => (d.fonts ? d.fonts.ready : Promise.resolve()));
  Promise.race([
    Promise.all([fontReady, imgReady]),
    new Promise((res) => setTimeout(res, 3000)),
  ]).then(go);

  return true;
}
