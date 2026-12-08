<template>
  <div class="content-wrapper font-khmer">
    <!-- Content Header (Page header) -->
    <section class="content-header py-3 bg-white border-bottom shadow-xs">
      <div class="container-fluid">
        <div class="row align-items-center">
          <div class="col-sm-6">
            <h1 class="m-0 font-weight-bold text-dark font-20 d-flex align-items-center">
              <i class="fas fa-file-export text-primary mr-2"></i>
              ឯកសារចេញ
            </h1>
            <small class="text-muted">ការរៀបចំ និងឆ្លងលិខិតឆ្លើយតប របាយការណ៍ និងកំណត់បង្ហាញតាមឋានានុក្រម</small>
          </div>
          <div class="col-sm-6 text-right mt-2 mt-sm-0" v-if="!isDg">
            <button
              type="button"
              class="btn btn-primary shadow-sm font-weight-bold"
              @click="openCreateModal"
            >
              <i class="fas fa-plus-circle mr-1"></i> បង្កើត
            </button>
          </div>
        </div>
      </div>
    </section>

    <!-- Main content -->
    <section class="content py-3">
      <div class="container-fluid">
        <!-- Stats & Tabs Bar (All, Doing, In Progress, Complete) -->
        <div class="row mb-3">
          <!-- Tab 0: All (ឯកសារទាំងអស់ដែលខ្លួនមានសិទ្ធិ) -->
          <div class="col-xl-3 col-md-6 mb-2">
            <div
              class="card stat-card shadow-sm cursor-pointer border-0 h-100"
              :class="{ 'active-tab border-primary shadow': activeTab === 'all' }"
              @click="switchTab('all')"
            >
              <div class="card-body p-3 d-flex align-items-center justify-content-between">
                <div>
                  <div class="text-uppercase small font-weight-bold text-muted">ឯកសារទាំងអស់ (All)</div>
                  <div class="h3 font-weight-bold m-0 text-primary">{{ stats.all || 0 }}</div>
                  <small class="text-muted">ឯកសារទាំងអស់</small>
                </div>
                <div class="stat-icon bg-primary-subtle text-primary rounded-circle p-3">
                  <i class="fas fa-layer-group fa-2x"></i>
                </div>
              </div>
            </div>
          </div>

          <!-- Tab 1: Doing (ត្រូវធ្វើ / កំពុងរៀបចំ / ត្រូវពិនិត្យ) -->
          <div class="col-xl-3 col-md-6 mb-2">
            <div
              class="card stat-card shadow-sm cursor-pointer border-0 h-100"
              :class="{ 'active-tab border-warning shadow': activeTab === 'doing' }"
              @click="switchTab('doing')"
            >
              <div class="card-body p-3 d-flex align-items-center justify-content-between">
                <div>
                  <div class="text-uppercase small font-weight-bold text-muted">{{ isDg ? '១. រង់ចាំការពិនិត្យ (Pending)' : '១. ត្រូវរៀបចំ (Pending)' }}</div>
                  <div class="h3 font-weight-bold m-0 text-warning">{{ stats.doing || 0 }}</div>
                  <small class="text-muted">{{ isDg ? 'ឯកសាររង់ចាំឯកឧត្តមអគ្គនាយកពិនិត្យ និងសម្រេច' : 'ឯកសាររង់ចាំលោកអ្នកពិនិត្យ ឬកំពុងព្រាង' }}</small>
                </div>
                <div class="stat-icon bg-warning-subtle text-warning rounded-circle p-3">
                  <i class="fas fa-edit fa-2x"></i>
                </div>
              </div>
            </div>
          </div>

          <!-- Tab 2: In Progress (កំពុងដំណើរការ / បានឆ្លងបន្ត) -->
          <div class="col-xl-3 col-md-6 mb-2">
            <div
              class="card stat-card shadow-sm cursor-pointer border-0 h-100"
              :class="{ 'active-tab border-info shadow': activeTab === 'in_progress' }"
              @click="switchTab('in_progress')"
            >
              <div class="card-body p-3 d-flex align-items-center justify-content-between">
                <div>
                  <div class="text-uppercase small font-weight-bold text-muted">២. កំពុងដំណើរការ (In Progress)</div>
                  <div class="h3 font-weight-bold m-0 text-info">{{ stats.in_progress || 0 }}</div>
                  <small class="text-muted">ឯកសារកំពុងរង់ចាំថ្នាក់ដឹកនាំពិនិត្យ</small>
                </div>
                <div class="stat-icon bg-info-subtle text-info rounded-circle p-3">
                  <i class="fas fa-tasks fa-2x"></i>
                </div>
              </div>
            </div>
          </div>

          <!-- Tab 3: Complete (បានអនុម័ត / រួចរាល់) -->
          <div class="col-xl-3 col-md-6 mb-2">
            <div
              class="card stat-card shadow-sm cursor-pointer border-0 h-100"
              :class="{ 'active-tab border-success shadow': activeTab === 'complete' }"
              @click="switchTab('complete')"
            >
              <div class="card-body p-3 d-flex align-items-center justify-content-between">
                <div>
                  <div class="text-uppercase small font-weight-bold text-muted">៣. បានអនុម័តស្ថាពរ (Complete)</div>
                  <div class="h3 font-weight-bold m-0 text-success">{{ stats.complete || 0 }}</div>
                  <small class="text-muted">បានឯកភាពដោយឯកឧត្តមអគ្គនាយក</small>
                </div>
                <div class="stat-icon bg-success-subtle text-success rounded-circle p-3">
                  <i class="fas fa-check-double fa-2x"></i>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Latest Highest Document Numbers Overview Strip -->
        <div class="card border-0 shadow-xs mb-3 bg-white" v-if="myDeptLatestNumbers && Object.keys(myDeptLatestNumbers).length > 0">
          <div class="card-body py-2 px-3 d-flex flex-wrap align-items-center justify-content-between" style="gap: 8px;">
            <div class="d-flex align-items-center flex-wrap" style="gap: 8px;">
              <span class="font-weight-bold text-dark font-13">
                <i class="fas fa-hashtag text-primary mr-1"></i>លេខឯកសារចុងក្រោយ៖
              </span>
              <span class="badge badge-light border px-2 py-1 font-12">
                <span class="text-primary font-weight-bold">របាយការណ៍ & កំណត់បង្ហាញ (នាយកដ្ឋាន)៖</span>
                <span class="ml-1 text-dark font-weight-bold">{{ myDeptLatestNumbers.REPORT?.latest_number || 'មិនទាន់មាន' }}</span>
              </span>
              <span class="badge badge-light border px-2 py-1 font-12">
                <span class="text-secondary font-weight-bold">លិខិតចេញ (ន.ប.ធ.)៖</span>
                <span class="ml-1 text-dark font-weight-bold">{{ myDeptLatestNumbers.LETTER?.latest_number || 'មិនទាន់មាន' }}</span>
              </span>
            </div>
          </div>
        </div>

        <!-- Filter Bar -->
        <div class="card border-0 shadow-sm mb-3">
          <div class="card-body p-3">
            <div class="row align-items-center">
              <div class="col-md-4 mb-2 mb-md-0">
                <div class="input-group">
                  <div class="input-group-prepend">
                    <span class="input-group-text bg-light border-right-0"><i class="fas fa-search text-muted"></i></span>
                  </div>
                  <input
                    type="text"
                    class="form-control border-left-0"
                    placeholder="ស្វែងរកតាមកម្មវត្ថុ លេខចេញ ឬយោង..."
                    v-model="filters.search"
                    @keyup.enter="loadDocuments"
                  />
                </div>
              </div>

              <div class="col-md-3 mb-2 mb-md-0">
                <select class="form-control" v-model="filters.response_type" @change="loadDocuments">
                  <option value="">-- ប្រភេទលិខិតទាំងអស់ --</option>
                  <option value="REPORT">របាយការណ៍ (REPORT)</option>
                  <option value="SUBMISSION_NOTE">កំណត់បង្ហាញ (SUBMISSION NOTE)</option>
                  <option value="LETTER">លិខិតទូទៅ (LETTER)</option>
                </select>
              </div>

              <div class="col-md-3 mb-2 mb-md-0">
                <input
                  type="date"
                  class="form-control"
                  v-model="filters.from_date"
                  @change="loadDocuments"
                  title="កាលបរិច្ឆេទចាប់ពី"
                />
              </div>

              <div class="col-md-2 text-right">
                <button type="button" class="btn btn-outline-secondary btn-block" @click="resetFilters">
                  <i class="fas fa-sync-alt mr-1"></i> សម្អាត
                </button>
              </div>
            </div>
          </div>
        </div>

        <!-- Table Card -->
        <div class="card border-0 shadow-sm">
          <div class="card-body p-0 table-responsive">
            <table class="table table-hover table-striped align-middle m-0">
              <thead class="bg-light text-dark">
                <tr>
                  <th style="width: 60px;" class="text-center">ល.រ</th>
                  <th style="width: 150px;">លេខលិខិតចេញ</th>
                  <th style="width: 130px;">ប្រភេទ</th>
                  <th>កម្មវត្ថុ & យោង</th>
                  <th style="width: 200px;" class="text-center">ស្ថានភាព</th>
                  <th style="width: 160px;" class="text-center">សកម្មភាព</th>
                </tr>
              </thead>
              <tbody>
                <tr v-if="loading">
                  <td colspan="6" class="text-center py-5 text-muted">
                    <i class="fas fa-spinner fa-spin fa-2x mb-2 d-block"></i>
                    កំពុងទាញយកទិន្នន័យ...
                  </td>
                </tr>
                <tr v-else-if="documents.length === 0">
                  <td colspan="6" class="text-center py-5 text-muted">
                    <i class="fas fa-folder-open fa-3x text-black-50 mb-2 d-block"></i>
                    ពុំមានឯកសារចេញក្នុងផ្នែកនេះឡើយ
                  </td>
                </tr>
                <tr v-for="(doc, idx) in documents" :key="doc.id">
                  <td class="text-center font-weight-bold text-muted">
                    {{ (pagination.current_page - 1) * pagination.per_page + idx + 1 }}
                  </td>
                  <td>
                    <span v-if="doc.response_number" class="badge badge-dark px-2 py-1 font-13 font-weight-bold">
                      {{ doc.response_number }}
                    </span>
                    <span v-else class="text-muted font-italic small">មិនទាន់ចុះលេខ</span>
                    <div class="small text-muted mt-1" v-if="doc.created_at">
                      <i class="far fa-calendar-alt mr-1"></i>{{ formatDateShort(doc.created_at) }}
                    </div>
                  </td>
                  <td>
                    <span
                      class="badge font-12 px-2 py-1"
                      :class="{
                        'badge-primary': doc.response_type === 'REPORT',
                        'badge-info': doc.response_type === 'SUBMISSION_NOTE',
                        'badge-secondary': doc.response_type === 'LETTER',
                      }"
                    >
                      <i
                        class="fas mr-1"
                        :class="{
                          'fa-file-alt': doc.response_type === 'REPORT',
                          'fa-file-signature': doc.response_type === 'SUBMISSION_NOTE',
                          'fa-envelope': doc.response_type === 'LETTER',
                        }"
                      ></i>
                      {{ doc.response_type_kh || (doc.response_type === 'SUBMISSION_NOTE' ? 'កំណត់បង្ហាញ' : (doc.response_type === 'LETTER' ? 'លិខិត' : 'របាយការណ៍')) }}
                    </span>
                    <span
                      v-if="isPdfOutboundDoc(doc)"
                      class="badge badge-danger font-10 px-1 py-1 ml-1"
                      title="ឯកសារបង្ហោះជា PDF (រៀបចំពី Word)"
                    >
                      <i class="fas fa-file-pdf mr-1"></i>PDF
                    </span>
                  </td>
                  <td>
                    <div class="font-weight-bold text-dark font-14">{{ doc.title }}</div>
                    <div v-if="doc.reference_note" class="text-muted small">
                      <i class="fas fa-quote-left mr-1 text-black-50"></i>{{ formatReferenceText(doc.reference_note) }}
                    </div>
                    <!-- Linked Inbound Documents (1 or multiple) -->
                    <div v-if="getLinkedInboundDocs(doc).length > 0" class="mt-1 d-flex flex-wrap align-items-center" style="gap: 4px;">
                      <span
                        v-for="inDoc in getLinkedInboundDocs(doc).slice(0, 2)"
                        :key="'tbl-in-' + doc.id + '-' + inDoc.id"
                        class="badge badge-light border text-primary small"
                        :title="inDoc.title"
                      >
                        <i class="fas fa-link mr-1"></i>ឯកសារចូល៖ {{ inDoc.general_inbound_number || ('#' + inDoc.id) }}
                        <span v-if="inDoc.received_date" class="text-muted ml-1">({{ formatDateShort(inDoc.received_date) }})</span>
                      </span>
                      <span
                        v-if="getLinkedInboundDocs(doc).length > 2"
                        class="badge badge-info small"
                        :title="getLinkedInboundDocs(doc).map(d => (d.general_inbound_number || ('#' + d.id)) + ' - ' + (d.title || '')).join('\n')"
                      >
                        +{{ getLinkedInboundDocs(doc).length - 2 }} ឯកសារទៀត
                      </span>
                    </div>
                  </td>
                  <td class="text-center align-middle" style="min-width: 180px;">
                    <!-- Status Badge -->
                    <div class="mb-1">
                      <span
                        class="badge px-2 py-1 font-12"
                        :class="{
                          'badge-secondary': doc.status === 'DRAFT',
                          'badge-warning text-dark': doc.status === 'UNDER_REVIEW',
                          'badge-danger': doc.status === 'RETURNED',
                          'badge-success': doc.status === 'APPROVED_BY_DG',
                        }"
                      >
                        <i
                          class="fas mr-1"
                          :class="{
                            'fa-pencil-alt': doc.status === 'DRAFT',
                            'fa-clock': doc.status === 'UNDER_REVIEW',
                            'fa-undo': doc.status === 'RETURNED',
                            'fa-check-circle': doc.status === 'APPROVED_BY_DG',
                          }"
                        ></i>
                        {{ doc.status_kh || (doc.status === 'APPROVED_BY_DG' ? 'ឯកភាពដោយអគ្គនាយក' : (doc.status === 'UNDER_REVIEW' ? 'កំពុងឆ្លង' : (doc.status === 'RETURNED' ? 'បញ្ជូនត្រឡប់' : 'ព្រាង'))) }}
                      </span>
                    </div>

                    <!-- Single Avatar: Person who currently holds the document in hand -->
                    <div class="d-flex align-items-center justify-content-center mt-1" v-if="getOutboundCurrentHolder(doc)">
                      <div
                        class="workflow-avatar-wrapper position-relative"
                        :title="getOutboundCurrentHolder(doc).title"
                      >
                        <img
                          v-if="getOutboundCurrentHolder(doc).avatarUrl"
                          :src="getOutboundCurrentHolder(doc).avatarUrl"
                          :alt="getOutboundCurrentHolder(doc).name"
                          class="workflow-avatar"
                          :class="getOutboundCurrentHolder(doc).borderClass"
                          @error="(e) => { e.target.style.display = 'none'; if (e.target.nextElementSibling) e.target.nextElementSibling.style.display = 'flex'; }"
                        />
                        <div
                          class="workflow-avatar-fallback font-weight-bold"
                          :class="getOutboundCurrentHolder(doc).fallbackClass"
                          :style="{ display: getOutboundCurrentHolder(doc).avatarUrl ? 'none' : 'flex' }"
                        >
                          {{ getOutboundCurrentHolder(doc).initial }}
                        </div>
                      </div>
                    </div>
                  </td>
                  <td class="text-center">
                    <div class="d-flex align-items-center justify-content-center flex-nowrap" style="gap: 4px;">
                      <!-- 1-Click Primary Review / Approve Button (modeled after Inbound table UX) -->
                      <button
                        v-if="canReview(doc)"
                        type="button"
                        class="btn btn-xs font-weight-bold text-nowrap shadow-xs px-2 py-1"
                        :class="isDg ? 'btn-danger' : (doc.status === 'RETURNED' ? 'btn-warning text-dark' : 'btn-primary')"
                        :title="isDg ? 'ពិនិត្យ និងចារឯកភាពលើឯកសារ' : (doc.status === 'RETURNED' ? 'ពិនិត្យការបញ្ជូនត្រឡប់ / បញ្ជូនបន្ត' : 'ពិនិត្យ និងចារឆ្លងបន្ត')"
                        @click="openReviewActionModal(doc)"
                      >
                        <i class="fas mr-1" :class="isDg ? 'fa-pen-nib' : (doc.status === 'RETURNED' ? 'fa-undo' : 'fa-directions')"></i>
                        {{ isDg ? 'ចំណារ' : (doc.status === 'RETURNED' ? 'ចាត់ចែងត្រឡប់' : (isPdfOutboundDoc(doc) ? 'ចារឆ្លង PDF' : 'ចារឆ្លង')) }}
                      </button>

                      <!-- 1-Click Primary Edit & Resubmit Button for Returned Document held by Drafter -->
                      <button
                        v-else-if="doc.status === 'RETURNED' && canEdit(doc)"
                        type="button"
                        class="btn btn-xs btn-danger font-weight-bold text-nowrap shadow-xs px-2 py-1"
                        title="កែសម្រួលតាមមតិថ្នាក់ដឹកនាំ និងដាក់ស្នើឆ្លងឡើងវិញ"
                        @click="openEditModal(doc)"
                      >
                        <i class="fas fa-edit mr-1"></i> កែ &amp; ដាក់ស្នើវិញ
                      </button>

                      <div class="btn-group btn-group-sm">
                        <!-- View Button -->
                        <button
                          type="button"
                          class="btn btn-outline-info"
                          title="មើលព័ត៌មានលម្អិត, ប្រវត្តិកែប្រែ & ប្រវត្តិឆ្លង"
                          @click="openViewModal(doc)"
                        >
                          <i class="fas fa-eye"></i>
                        </button>

                        <!-- Edit Button (If Drafter OR if Superior Approver during review) -->
                        <button
                          v-if="canEdit(doc)"
                          type="button"
                          class="btn btn-outline-warning"
                          :title="doc.status === 'UNDER_REVIEW' ? 'កែសម្រួលរបាយការណ៍ (ក្នុងនាមជាថ្នាក់ដឹកនាំ)' : 'កែសម្រួលលិខិត'"
                          @click="openEditModal(doc)"
                        >
                          <i class="fas fa-edit"></i>
                        </button>

                        <!-- Recall Button (If I drafted and currently UNDER_REVIEW) -->
                        <button
                          v-if="canRecall(doc)"
                          type="button"
                          class="btn btn-outline-danger"
                          title="ទាញយកមកវិញដើម្បីកែសម្រួល"
                          @click="recallAction(doc)"
                        >
                          <i class="fas fa-undo"></i>
                        </button>

                        <!-- Delete Button -->
                        <button
                          v-if="canDelete(doc)"
                          type="button"
                          class="btn btn-outline-danger"
                          :title="deleteButtonLabel(doc)"
                          @click="deleteAction(doc)"
                        >
                          <i class="fas fa-trash"></i>
                        </button>
                      </div>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <!-- Pagination -->
          <div class="card-footer bg-white border-top d-flex justify-content-between align-items-center py-2" v-if="pagination.total > 0">
            <small class="text-muted">
              បង្ហាញ {{ documents.length }} នៃ {{ pagination.total }} ឯកសារ
            </small>
            <ul class="pagination pagination-sm m-0">
              <li class="page-item" :class="{ disabled: pagination.current_page <= 1 }">
                <a class="page-link" href="#" @click.prevent="changePage(pagination.current_page - 1)">« មុន</a>
              </li>
              <li class="page-item disabled">
                <span class="page-link font-weight-bold">ទំព័រ {{ pagination.current_page }} / {{ pagination.last_page }}</span>
              </li>
              <li class="page-item" :class="{ disabled: pagination.current_page >= pagination.last_page }">
                <a class="page-link" href="#" @click.prevent="changePage(pagination.current_page + 1)">បន្ទាប់ »</a>
              </li>
            </ul>
          </div>
        </div>
      </div>
    </section>

    <!-- ==========================================
         MODAL 1: CREATE / EDIT OUTBOUND DOCUMENT
         ========================================== -->
    <Teleport to="body">
      <div class="custom-modal-backdrop" v-if="showCreateModal">
        <div class="modal-dialog modal-xl modal-dialog-centered my-auto" style="width: 100%; max-width: 1180px;">
          <div class="modal-content shadow-2xl border-0 rounded-lg overflow-hidden d-flex flex-column" style="max-height: 94vh;">
            <div class="modal-header bg-dark text-white py-3 px-4 flex-shrink-0 align-items-center">
              <div class="d-flex align-items-center">
                <i class="fas fa-file-signature text-warning mr-2 fa-lg"></i>
                <div>
                  <h5 class="modal-title font-weight-bold mb-0">
                    <span v-if="isApproverEditing">កែសម្រួល</span>
                    <span v-else-if="isEditing">កែសម្រួល</span>
                    <span v-else>រៀបចំឯកសារ</span>
                  </h5>
                  <small class="text-white-50">សរសេរផ្ទាល់លើប្រព័ន្ធ</small>
                </div>
              </div>
              <button type="button" class="close text-white" @click="showCreateModal = false">
                <span>&times;</span>
              </button>
            </div>

            <div class="modal-body p-4 flex-grow-1" style="overflow-y: auto; background-color: #f8f9fa;">
              <!-- Mode Switcher: Upload PDF (from Word) vs Built-in Editor -->
              <div class="card border-0 rounded-lg p-2 bg-white mb-3 shadow-xs">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                  <div class="btn-group btn-group-sm" role="group">
                    <button
                      type="button"
                      class="btn font-khmer font-weight-bold px-3"
                      :class="createMode === 'PDF_UPLOAD' ? 'btn-danger shadow-xs' : 'btn-outline-secondary'"
                      :disabled="isEditing && createMode !== 'PDF_UPLOAD'"
                      @click="createMode = 'PDF_UPLOAD'"
                    >
                      <i class="fas fa-file-pdf mr-1"></i> ឯកសារជា PDF
                    </button>
                    <button
                      type="button"
                      class="btn font-khmer font-weight-bold px-3"
                      :class="createMode === 'EDITOR' ? 'btn-primary shadow-xs' : 'btn-outline-secondary'"
                      :disabled="isEditing && createMode !== 'EDITOR'"
                      @click="createMode = 'EDITOR'"
                    >
                      <i class="fas fa-edit mr-1"></i> សរសេរផ្ទាល់លើប្រព័ន្ធ (Editor)
                    </button>
                  </div>
                  <small class="text-muted font-12">
                    <i class="fas fa-info-circle text-info mr-1"></i>
                    <span v-if="createMode === 'PDF_UPLOAD'">រៀបចំក្នុង Microsoft Word រួច Export ជា PDF ហើយបង្ហោះចូលប្រព័ន្ធ ដើម្បីឆ្លងតាមឋានានុក្រម</span>
                    <span v-else>សរសេរខ្លឹមសារផ្ទាល់លើកម្មវិធី WordEditor ក្នុងប្រព័ន្ធ</span>
                  </small>
                </div>
              </div>

              <!-- Superior Editing Notice Banner -->
              <div class="alert alert-warning border-warning shadow-xs py-2 px-3 mb-3 d-flex align-items-center rounded-lg" v-if="isApproverEditing">
                <i class="fas fa-user-edit fa-2x text-warning mr-3"></i>
                <div>
                  <div class="font-weight-bold text-dark font-15">លោកអ្នកកំពុងកែសម្រួលរបាយការណ៍ក្នុងនាមជាថ្នាក់ដឹកនាំពិនិត្យ</div>
                  <div class="small text-muted">
                    រាល់ការកែប្រែទាំងអស់នឹងត្រូវបានកត់ត្រាទុកក្នុង <strong>«ប្រវត្តិកែប្រែ (Revisions & Diff)»</strong> ដោយស្វ័យប្រវត្តិដើម្បីឱ្យអ្នករៀបចំ និងថ្នាក់លើមើលឃើញច្បាស់នូវចំណុចដែលបានកែប្រែ។
                  </div>
                </div>
              </div>

              <!-- Return Feedback Banner (when editing a RETURNED document) -->
              <div
                v-if="isEditing && currentEditingDoc?.status === 'RETURNED'"
                class="alert alert-danger border border-danger rounded-lg p-3 mb-3 shadow-xs"
              >
                <div class="d-flex align-items-start justify-content-between flex-wrap" style="gap: 6px;">
                  <div class="font-weight-bold text-danger">
                    <i class="fas fa-undo mr-1"></i>
                    ឯកសារនេះត្រូវបានបញ្ជូនត្រឡប់ដើម្បីកែសម្រួលឡើងវិញ
                  </div>
                  <small class="text-muted" v-if="getLatestReturnApproval(currentEditingDoc)?.created_at">
                    <i class="far fa-clock mr-1"></i>{{ formatDate(getLatestReturnApproval(currentEditingDoc).created_at) }}
                  </small>
                </div>
                <div class="mt-2 small text-dark" v-if="getLatestReturnApproval(currentEditingDoc)">
                  <div>
                    <strong>បញ្ជូនត្រឡប់ដោយ៖</strong>
                    {{ getLatestReturnApproval(currentEditingDoc).user?.name_kh || getLatestReturnApproval(currentEditingDoc).user?.name || 'ថ្នាក់ដឹកនាំ' }}
                    <span v-if="getLatestReturnApproval(currentEditingDoc).user?.position?.title_kh" class="text-muted">
                      ({{ getLatestReturnApproval(currentEditingDoc).user.position.title_kh }})
                    </span>
                  </div>
                  <div class="mt-1 p-2 bg-white rounded border border-danger-subtle font-weight-bold text-danger">
                    <i class="fas fa-comment-dots mr-1"></i>
                    មូលហេតុ / ចំណុចត្រូវកែសម្រួល៖ {{ getLatestReturnApproval(currentEditingDoc).comment }}
                  </div>
                </div>
                <div v-if="createMode === 'PDF_UPLOAD'" class="mt-2 d-flex align-items-center justify-content-between flex-wrap" style="gap: 8px;">
                  <div class="small text-dark">
                    <i class="fas fa-info-circle text-danger mr-1"></i>
                    សូមពិនិត្យគំនូស/មតិណែនាំលើ PDF រួច <strong>បង្ហោះឯកសារ PDF កំណែថ្មីស្អាតជំនួស</strong> — ក្រោយដាក់ស្នើ ឯកសារត្រូវ <strong>ឆ្លងសារដើមឡើងវិញ</strong> ហើយ PDF ដែលថ្នាក់ដឹកនាំបានគូសកែនឹងត្រូវរក្សាទុកក្នុងប្រវត្តិសម្រាប់ផ្ទៀងផ្ទាត់។
                  </div>
                  <button
                    v-if="currentEditingDoc?.file_path || getPdfRevisions(currentEditingDoc).length > 0"
                    type="button"
                    class="btn btn-xs btn-danger font-khmer font-weight-bold shadow-xs flex-shrink-0"
                    @click="openRefPdfPreview(currentEditingDoc, getLatestReturnPdfRevision(currentEditingDoc)?.id || null)"
                  >
                    <i class="fas fa-file-pdf mr-1"></i> មើល PDF ដែលថ្នាក់ដឹកនាំបានគូសកែ
                  </button>
                </div>
              </div>

              <!-- 1. Optional Multi-Link to Accessible Inbound Documents (Searchable Multi-Select) -->
              <div class="card border rounded-lg p-3 bg-white mb-3 shadow-xs">
                <div class="d-flex align-items-center justify-content-between flex-wrap mb-2" style="gap: 6px;">
                  <label class="form-label font-weight-bold text-dark d-flex align-items-center mb-0">
                    <i class="fas fa-link text-primary mr-2"></i>
                    ភ្ជាប់ជាមួយឯកសារចូលឧបសម្ព័ន្ធ (បើមាន)
                    <span v-if="selectedInboundDocs.length > 0" class="badge badge-primary ml-2">
                      បានជ្រើសរើស {{ selectedInboundDocs.length }} ឯកសារ
                    </span>
                  </label>
                  <div class="d-flex align-items-center" style="gap: 6px;">
                    <button
                      v-if="selectedInboundDocs.length > 0"
                      type="button"
                      class="btn btn-xs btn-outline-danger font-khmer py-0 px-2"
                      @click="clearSelectedInboundDocs"
                    >
                      <i class="fas fa-times mr-1"></i>លុបការជ្រើសរើសទាំងអស់
                    </button>
                    <button
                      type="button"
                      class="btn btn-xs btn-outline-primary font-khmer py-0 px-2"
                      @click="toggleInboundPicker"
                    >
                      <i class="fas mr-1" :class="inboundPickerOpen ? 'fa-chevron-up' : 'fa-search'"></i>
                      {{ inboundPickerOpen ? 'បង្រួមបញ្ជី' : 'ស្វែងរក / ជ្រើសរើសឯកសារចូល' }}
                    </button>
                  </div>
                </div>

                <!-- Selected Inbound Document Chips / Summary Cards -->
                <div v-if="selectedInboundDocs.length > 0" class="mb-2 d-flex flex-column" style="gap: 6px;">
                  <div
                    v-for="(selDoc, idx) in selectedInboundDocs"
                    :key="'sel-in-' + selDoc.id"
                    class="p-2 rounded border bg-light d-flex align-items-start justify-content-between"
                    style="gap: 8px;"
                  >
                    <div class="small" style="min-width: 0;">
                      <div class="font-weight-bold text-dark">
                        <span class="badge badge-primary mr-1">{{ idx + 1 }}</span>
                        <span class="text-primary">[លេខ៖ {{ selDoc.general_inbound_number || ('#' + selDoc.id) }}]</span>
                        <span v-if="selDoc.dg_inbound_number" class="badge badge-danger ml-1">{{ selDoc.dg_inbound_number }}</span>
                        <span class="ml-1">{{ selDoc.title }}</span>
                      </div>
                      <div class="text-muted mt-1" style="font-size: 11.5px;">
                        <span v-if="selDoc.sender_organization"><i class="fas fa-building mr-1"></i>{{ selDoc.sender_organization }}</span>
                        <span v-if="selDoc.received_date" class="ml-2"><i class="far fa-calendar-alt mr-1"></i>{{ formatDateShort(selDoc.received_date) }}</span>
                        <span v-if="selDoc.dg_annotation" class="d-block text-danger mt-1">
                          <i class="fas fa-pen-nib mr-1"></i>ចំណារ ឯ.ឧ អគ្គនាយក៖ <strong>{{ selDoc.dg_annotation }}</strong>
                        </span>
                      </div>
                    </div>
                    <button
                      type="button"
                      class="btn btn-xs btn-outline-danger flex-shrink-0"
                      title="ដកឯកសារចូលនេះចេញ"
                      @click="removeInboundDocSelection(selDoc.id)"
                    >
                      <i class="fas fa-times"></i>
                    </button>
                  </div>
                </div>

                <!-- Search Input (always visible for quick discovery) -->
                <div class="input-group input-group-sm">
                  <div class="input-group-prepend">
                    <span class="input-group-text bg-white border-right-0">
                      <i class="fas" :class="inboundSearchLoading ? 'fa-spinner fa-spin text-primary' : 'fa-search text-muted'"></i>
                    </span>
                  </div>
                  <input
                    type="text"
                    class="form-control border-left-0 font-khmer"
                    v-model="inboundSearchQuery"
                    placeholder="ស្វែងរកតាមលេខចូល, លេខ អគ្គនាយក, កម្មវត្ថុ ឬស្ថាប័នផ្ញើ (អាចជ្រើសរើសលើសពី ១)..."
                    @focus="inboundPickerOpen = true"
                    @input="onInboundSearchInput"
                  />
                  <div v-if="inboundSearchQuery" class="input-group-append">
                    <button type="button" class="btn btn-outline-secondary" @click="clearInboundSearch" title="សម្អាតពាក្យស្វែងរក">
                      <i class="fas fa-times"></i>
                    </button>
                  </div>
                </div>

                <!-- Scrollable Multi-Select List of Accessible Inbound Documents -->
                <div
                  v-if="inboundPickerOpen"
                  class="mt-2 border rounded bg-white"
                  style="max-height: 220px; overflow-y: auto;"
                >
                  <div v-if="inboundSearchLoading" class="text-center text-muted small py-3">
                    <i class="fas fa-spinner fa-spin mr-1 text-primary"></i>កំពុងស្វែងរកឯកសារចូល...
                  </div>
                  <div v-else-if="filteredInboundOptions.length === 0" class="text-center text-muted small py-3 px-2">
                    <i class="fas fa-inbox mr-1"></i>
                    ពុំមានឯកសារចូលដែលលោកអ្នកមានសិទ្ធិមើល ឬត្រូវនឹងពាក្យស្វែងរកឡើយ
                  </div>
                  <div
                    v-else
                    v-for="inDoc in filteredInboundOptions"
                    :key="'opt-in-' + inDoc.id"
                    class="px-2 py-2 border-bottom d-flex align-items-start cursor-pointer"
                    :class="isInboundDocSelected(inDoc.id) ? 'bg-light' : ''"
                    style="gap: 8px; transition: background 0.15s;"
                    @click="toggleInboundDocSelection(inDoc)"
                  >
                    <input
                      type="checkbox"
                      class="mt-1 flex-shrink-0 cursor-pointer"
                      :checked="isInboundDocSelected(inDoc.id)"
                      @click.stop="toggleInboundDocSelection(inDoc)"
                    />
                    <div class="small flex-grow-1" style="min-width: 0;">
                      <div class="d-flex align-items-center justify-content-between flex-wrap" style="gap: 4px;">
                        <span class="font-weight-bold text-dark">
                          <span class="text-primary">[{{ inDoc.general_inbound_number || ('#' + inDoc.id) }}]</span>
                          <span v-if="inDoc.dg_inbound_number" class="badge badge-danger ml-1">{{ inDoc.dg_inbound_number }}</span>
                          <span class="ml-1">{{ inDoc.title }}</span>
                        </span>
                        <span
                          class="badge flex-shrink-0"
                          :class="inDoc.status === 'COMPLETED' ? 'badge-success' : 'badge-info'"
                          style="font-size: 10px;"
                        >
                          {{ inDoc.status === 'COMPLETED' ? 'បានបញ្ចប់' : 'កំពុងអនុវត្ត' }}
                        </span>
                      </div>
                      <div class="text-muted" style="font-size: 11px;">
                        <span>ពី៖ {{ inDoc.sender_organization || 'ទូទៅ' }}</span>
                        <span v-if="inDoc.received_date" class="ml-2">• ថ្ងៃទី {{ formatDateShort(inDoc.received_date) }}</span>
                      </div>
                    </div>
                  </div>
                </div>
                <small class="text-muted mt-1 d-block" style="font-size: 11px;">
                  <i class="fas fa-shield-alt text-success mr-1"></i>
                  បង្ហាញតែឯកសារចូលដែលថ្នាក់ដឹកនាំចាត់មកលោកអ្នក ឬឯកសារដែលលោកអ្នកមានសិទ្ធិមើលប៉ុណ្ណោះ (អាចជ្រើសរើសលើសពី ១ ឯកសារ)
                </small>
              </div>

              <!-- 2. Document Type & Title -->
              <div class="card border rounded-lg p-3 bg-white mb-3 shadow-xs">
                <div class="row">
                  <div class="col-md-4 mb-2">
                    <label class="form-label font-weight-bold">នាយកដ្ឋានចេញលិខិត <span class="text-danger">*</span></label>
                    <select
                      class="form-control form-control-sm font-khmer font-weight-bold"
                      v-model="form.department_id"
                      :disabled="isEditing || (!isAdmin && !!userStore.department_id)"
                    >
                      <option v-for="d in options.departments" :key="d.id" :value="d.id">
                        {{ d.name_kh }} ({{ d.abbreviation_kh }})
                      </option>
                    </select>
                  </div>

                  <div class="col-md-4 mb-2">
                    <label class="form-label font-weight-bold">ទម្រង់លិខិតចេញ <span class="text-danger">*</span></label>
                    <div class="btn-group btn-group-toggle w-100">
                      <label class="btn btn-outline-primary btn-sm font-khmer cursor-pointer" :class="{ active: form.response_type === 'REPORT' }">
                        <input type="radio" value="REPORT" v-model="form.response_type" />
                        <i class="fas fa-file-alt mr-1"></i> របាយការណ៍
                      </label>
                      <label class="btn btn-outline-info btn-sm font-khmer cursor-pointer" :class="{ active: form.response_type === 'SUBMISSION_NOTE' }">
                        <input type="radio" value="SUBMISSION_NOTE" v-model="form.response_type" />
                        <i class="fas fa-file-signature mr-1"></i> កំណត់បង្ហាញ
                      </label>
                      <label class="btn btn-outline-secondary btn-sm font-khmer cursor-pointer" :class="{ active: form.response_type === 'LETTER' }">
                        <input type="radio" value="LETTER" v-model="form.response_type" />
                        <i class="fas fa-envelope mr-1"></i> លិខិតផ្លូវការ
                      </label>
                    </div>
                  </div>

                  <div class="col-md-4 mb-2">
                    <label class="form-label font-weight-bold mb-1">
                      លេខឯកសារ (Document No.)
                      <span v-if="!canEditDocumentNumber" class="text-danger font-weight-normal ml-1" title="បានចាក់សោ ព្រោះប្រធាននាយកដ្ឋានបានចុះហត្ថលេខារួច">
                        <i class="fas fa-lock"></i> (ចាក់សោ)
                      </span>
                    </label>
                    <input
                      type="text"
                      class="form-control form-control-sm font-weight-bold text-primary"
                      placeholder="ឧ. ០០១ ឬ ០០១ ន.ប.ធ."
                      v-model="form.response_number"
                      :disabled="!canEditDocumentNumber"
                      :title="!canEditDocumentNumber ? 'មិនអាចកែបានទេ ព្រោះប្រធាននាយកដ្ឋានបានចុះហត្ថលេខារួចហើយ' : 'លេខឯកសារផ្លូវការ (អាចស្ទួនគ្នាបាន)'"
                    />
                    <div class="mt-1 d-flex align-items-center justify-content-between flex-wrap" style="gap: 4px; font-size: 11px;">
                      <span class="text-muted">
                        <i class="fas fa-history text-info mr-1"></i>លេខធំចុងក្រោយគេ ({{ form.response_type === 'LETTER' ? 'លិខិតផ្លូវការរួមទាំងអង្គភាព' : 'របាយការណ៍ & កំណត់បង្ហាញ' }})៖
                        <strong class="text-dark">{{ currentLatestDocNumberInfo?.latest_number || 'មិនទាន់មាន' }}</strong>
                      </span>
                      <span v-if="canEditDocumentNumber" class="d-inline-flex align-items-center" style="gap: 4px;">
                        <button
                          v-if="currentLatestDocNumberInfo?.latest_number"
                          type="button"
                          class="btn btn-xs btn-outline-secondary py-0 px-1"
                          style="font-size: 10px;"
                          @click="form.response_number = currentLatestDocNumberInfo.latest_number"
                          title="ប្រើលេខធំចុងក្រោយគេ (អាចស្ទួនគ្នាបាន)"
                        >
                          ប្រើលេខចុងក្រោយ
                        </button>
                        <button
                          v-if="currentLatestDocNumberInfo?.next_number"
                          type="button"
                          class="btn btn-xs btn-outline-primary py-0 px-1"
                          style="font-size: 10px;"
                          @click="form.response_number = currentLatestDocNumberInfo.next_number"
                          title="ប្រើលេខបន្ទាប់ (+១)"
                        >
                          +១
                        </button>
                      </span>
                    </div>
                    <div v-if="isFormDocNumberDuplicateOfLatest" class="text-info mt-1" style="font-size: 11px;">
                      <i class="fas fa-info-circle mr-1"></i>លេខស្ទួនជាមួយលេខចុងក្រោយ (ប្រព័ន្ធអនុញ្ញាតឱ្យរក្សាទុកបាន)
                    </div>
                  </div>

                  <div class="col-md-8 mt-2">
                    <label class="form-label font-weight-bold">កម្មវត្ថុលិខិត <span class="text-danger">*</span></label>
                    <input
                      type="text"
                      class="form-control form-control-sm"
                      placeholder="ឧ. របាយការណ៍ស្តីពី..."
                      v-model="form.title"
                      required
                    />
                  </div>

                  <div class="col-md-4 mt-2">
                    <label class="form-label font-weight-bold small text-muted">យោង (Reference Note)</label>
                    <input
                      type="text"
                      class="form-control form-control-sm"
                      placeholder="យោងតាម..."
                      v-model="form.reference_note"
                    />
                  </div>

                  <!-- Change summary input when approver is editing -->
                  <div class="col-12 mt-2" v-if="isApproverEditing">
                    <label class="form-label font-weight-bold small text-primary">
                      <i class="fas fa-comment-dots mr-1"></i> សង្ខេបចំណុចកែប្រែ (Change Summary - បើមាន)
                    </label>
                    <input
                      type="text"
                      class="form-control form-control-sm border-primary"
                      placeholder="ឧ. បានកែសម្រួលកម្មវត្ថុ និងបន្ថែមព័ត៌មានក្នុងកថាខណ្ឌទី២..."
                      v-model="form.change_summary"
                    />
                  </div>
                </div>
              </div>

              <!-- 3A. PDF UPLOAD MODE (រៀបចំពី Word -> Upload PDF) -->
              <div v-if="createMode === 'PDF_UPLOAD'" class="card border border-danger-subtle rounded-lg p-3 bg-white mb-3 shadow-xs">
                <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
                  <label class="form-label font-weight-bold text-dark mb-0 font-15">
                    <i class="fas fa-file-pdf text-danger mr-2"></i>
                    បង្ហោះឯកសារ PDF (រៀបចំពី Word) <span class="text-danger" v-if="!isEditing">*</span>
                  </label>
                  <div class="d-flex align-items-center flex-wrap" style="gap: 8px;">
                    <span v-if="selectedFileName || form.file_name" class="badge badge-success font-12 px-2 py-1">
                      <i class="fas fa-check-circle mr-1"></i>{{ selectedFileName || form.file_name }}
                    </span>
                    <button
                      type="button"
                      class="btn btn-xs btn-outline-primary font-khmer font-weight-bold"
                      @click="showReviewSignatureModal = true"
                      title="គូស ឬបង្ហោះរូបហត្ថលេខាផ្ទាល់ខ្លួនសម្រាប់ដាក់លើ PDF"
                    >
                      <i class="fas fa-signature mr-1"></i>
                      {{ userStore.signature_image ? 'ប្តូរហត្ថលេខា' : '+ គូស/បង្ហោះហត្ថលេខា' }}
                    </button>
                  </div>
                </div>

                <div class="custom-file mb-2">
                  <input
                    type="file"
                    class="custom-file-input"
                    id="outboundPdfUploadInput"
                    @change="handleFileChange"
                    accept=".pdf,.jpg,.jpeg,.png"
                  />
                  <label class="custom-file-label font-khmer" for="outboundPdfUploadInput">
                    {{ selectedFileName || (form.file_name ? `ឯកសារបច្ចុប្បន្ន៖ ${form.file_name} (ចុចដើម្បីបង្ហោះកំណែថ្មីជំនួស)` : 'ជ្រើសរើសឯកសារ PDF (អតិបរមា 50MB)...') }}
                  </label>
                </div>
                <small class="text-muted d-block mb-2">
                  * គាំទ្រឯកសារ PDF (ឬរូបភាព JPG/PNG) — អ្នករៀបចំអាចចុះហត្ថលេខាផ្ទាល់លើ PDF ខាងក្រោមមុនបញ្ជូន ហើយថ្នាក់ដឹកនាំគ្រប់ជាន់ថ្នាក់នឹងអាចដាក់មតិយោបល់ ហត្ថលេខា និងគូសប៊ិចបន្តផ្ទាល់លើ PDF នេះ។
                </small>

                <!-- Interactive PDF Viewer & Drafter Signature Placement (Sign-Only Mode) -->
                <div
                  v-if="selectedFile || (isEditing && form.file_name)"
                  class="border rounded overflow-hidden mt-2"
                  style="height: 520px;"
                >
                  <PdfAnnotator
                    ref="createPdfAnnotatorRef"
                    mode="sign_only"
                    :file-object="selectedFile"
                    :file-url="!selectedFile && isEditing && form.file_name ? getOutboundFileViewUrl(editingDocId) : ''"
                    :signer-name="userStore.name_kh || userStore.name || ''"
                    :signer-title="userStore.position?.title_kh || ''"
                    :has-signature-image="Boolean(userStore.signature_image)"
                    @request-signature="showReviewSignatureModal = true"
                  />
                </div>
              </div>

              <!-- 3B. BUILT-IN EDITOR MODE (Existing WordEditor Workflow) -->
              <template v-else>
                <!-- 3. Document Tabs (Main vs Attached Letters) -->
                <div class="d-flex align-items-center justify-content-between mb-2 flex-wrap gap-2">
                  <div class="d-flex align-items-center flex-wrap" style="gap: 6px;">
                    <button
                      type="button"
                      class="btn btn-sm"
                      :class="activeDocTab === 'MAIN' ? 'btn-primary font-weight-bold shadow-sm' : 'btn-light border text-dark'"
                      @click="activeDocTab = 'MAIN'"
                    >
                      <i class="fas fa-file-alt mr-1"></i>
                      {{ form.response_type === 'SUBMISSION_NOTE' ? 'កំណត់បង្ហាញ (មេ)' : (form.response_type === 'LETTER' ? 'លិខិតផ្លូវការ (មេ)' : 'របាយការណ៍ (មេ)') }}
                    </button>
                    <div
                      v-for="(att, idx) in form.attached_letters"
                      :key="idx"
                      class="btn-group btn-group-sm shadow-xs"
                    >
                      <button
                        type="button"
                        class="btn"
                        :class="activeDocTab === 'ATTACHED_' + idx ? 'btn-info font-weight-bold text-white' : 'btn-light border text-dark'"
                        @click="activeDocTab = 'ATTACHED_' + idx"
                      >
                        <i class="fas fa-paperclip mr-1"></i>
                        <span>{{ att.title || ('លិខិតភ្ជាប់ទី ' + toKhmerNum(idx + 1)) }}</span>
                      </button>
                      <button
                        v-if="!isApproverEditing"
                        type="button"
                        class="btn btn-outline-danger px-2"
                        title="លុបលិខិតភ្ជាប់នេះ"
                        @click.stop="removeAttachedLetter(idx)"
                      >
                        <i class="fas fa-times"></i>
                      </button>
                    </div>
                  </div>

                  <!-- Add Attached Letter button (only when drafting main doc, e.g. SUBMISSION_NOTE or REPORT) -->
                  <button
                    v-if="form.response_type !== 'LETTER' && !isApproverEditing"
                    type="button"
                    class="btn btn-sm btn-outline-success font-weight-bold shadow-xs"
                    @click="addAttachedLetter"
                    title="បន្ថែមសេចក្តីព្រាងលិខិតភ្ជាប់ជាមួយកំណត់បង្ហាញ ឬរបាយការណ៍"
                  >
                    <i class="fas fa-plus mr-1"></i> បន្ថែមលិខិតភ្ជាប់
                  </button>
                </div>

                <!-- Attached Letter Title Input when active tab is an attached letter -->
                <div
                  v-if="activeDocTab.startsWith('ATTACHED_') && form.attached_letters[Number(activeDocTab.replace('ATTACHED_', ''))]"
                  class="card p-2 bg-light border-info mb-2"
                >
                  <div class="row align-items-center">
                    <div class="col-md-3 font-weight-bold small text-info">
                      <i class="fas fa-heading mr-1"></i> ចំណងជើងលិខិតភ្ជាប់៖
                    </div>
                    <div class="col-md-9">
                      <input
                        type="text"
                        class="form-control form-control-sm"
                        v-model="form.attached_letters[Number(activeDocTab.replace('ATTACHED_', ''))].title"
                        placeholder="ឧ. លិខិតថ្លែងអំណរគុណជូន..."
                      />
                    </div>
                  </div>
                </div>

                <!-- Word-like Editor Component -->
                <div class="mb-3">
                  <WordEditor
                    :key="activeDocTab + '_' + (form.department_id || '') + '_' + drafterPositionLevel"
                    v-model="activeEditorContent"
                    :doc-type="activeEditorDocType"
                    :organization-name="form.header_organization || 'និយ័តករបរធនបាលកិច្ច'"
                    :department-name="selectedDepartmentName"
                    :office-name="userStore.office?.name_kh || ''"
                    :officer-name="form.sign_name || userStore.name_kh || userStore.name"
                    :officer-position="form.sign_title || userStore.position?.title_kh || 'អ្នកធ្វើរបាយការណ៍'"
                    :officer-signature="userStore.signature_image || ''"
                    :approvals="activeEditorApprovals"
                    :is-approver="isApproverEditing"
                    :document-number="form.response_number"
                    :can-edit-document-number="canEditDocumentNumber"
                    @update:document-number="(val) => (form.response_number = val)"
                    :department-abbr="selectedDepartmentAbbr"
                    :drafter-position-level="drafterPositionLevel"
                    :logo-url="'/logo.png'"
                    :footer-html="defaultFooterHtml"
                  />
                </div>
              </template>

              <!-- 4. Next Approver & Scanned Attachment -->
              <div class="card border rounded-lg p-3 bg-white mb-2 shadow-xs">
                <div class="row">
                  <div :class="createMode === 'PDF_UPLOAD' ? 'col-12' : 'col-md-6 mb-3 mb-md-0'">
                    <label class="form-label font-weight-bold">
                      <i class="fas fa-user-check text-success mr-1"></i> ជ្រើសរើសថ្នាក់ដឹកនាំដើម្បីឆ្លងបន្ត
                      <span v-if="isReturnedDrafterResubmit" class="badge badge-warning text-dark ml-1 font-11">
                        <i class="fas fa-redo-alt mr-1"></i>ឆ្លងសារដើមឡើងវិញ
                      </span>
                    </label>
                    <select class="form-control font-weight-bold text-dark" v-model="form.forwarded_to_id">
                      <option value="">-- ជ្រើសរើសថ្នាក់ដឹកនាំបន្ទាប់ (ឬទុកទទេបើគ្រាន់តែរក្សាទុកកែប្រែ) --</option>
                      <option v-for="r in editFormRecipients" :key="r.id" :value="r.id">
                        {{ r.name_kh || r.name }} - {{ r.position?.title_kh || '' }} ({{ r.office?.name_kh || r.department?.name_kh || '' }})
                      </option>
                    </select>
                    <small v-if="isReturnedDrafterResubmit" class="text-primary font-weight-bold d-block mt-1">
                      <i class="fas fa-info-circle mr-1"></i> ឯកសារកែសម្រួលថ្មីត្រូវឆ្លងសារដើមឡើងវិញតាមលំដាប់ថ្នាក់ (ចាប់ផ្ដើមពីថ្នាក់លើដំបូងដូចជុំទី ១)។
                    </small>
                    <small v-else class="text-muted">ជ្រើសរើសដើម្បីចារឆ្លងឡើងលើបន្ត ឬទុកទទេបើចង់រក្សាទុកក្នុងដៃសិន</small>
                  </div>

                  <div class="col-md-6" v-if="createMode !== 'PDF_UPLOAD'">
                    <label class="form-label font-weight-bold">
                      <i class="fas fa-paperclip text-primary mr-1"></i> ភ្ជាប់ឯកសារ Scan បន្ថែម (បើមាន)
                    </label>
                    <div class="custom-file">
                      <input
                        type="file"
                        class="custom-file-input"
                        id="outboundFileInput"
                        @change="handleFileChange"
                        accept=".pdf,.doc,.docx,.jpg,.jpeg,.png"
                      />
                      <label class="custom-file-label" for="outboundFileInput">
                        {{ selectedFileName || (form.file_name ? form.file_name : 'ជ្រើសរើសឯកសារភ្ជាប់...') }}
                      </label>
                    </div>
                  </div>
                </div>

                <div class="mt-2" v-if="form.forwarded_to_id">
                  <label class="form-label font-weight-bold small text-muted">កំណត់សម្គាល់ឆ្លង / មតិគោរពជូន</label>
                  <input
                    type="text"
                    class="form-control form-control-sm"
                    placeholder="សូមគោរពជូនឯកឧត្តម/លោក/លោកស្រី..."
                    v-model="form.comment"
                  />
                </div>
              </div>
            </div>

            <!-- Modal Footer -->
            <div class="modal-footer bg-light py-2 px-4 justify-content-between flex-shrink-0">
              <div class="d-flex align-items-center">
                <button type="button" class="btn btn-secondary px-3" @click="showCreateModal = false">
                  បិទផ្ទាំង
                </button>
                <button
                  v-if="isEditing && currentEditingDoc && canDelete(currentEditingDoc)"
                  type="button"
                  class="btn btn-outline-danger btn-sm ml-2 font-weight-bold"
                  @click="deleteAction(currentEditingDoc)"
                  :title="deleteButtonLabel(currentEditingDoc)"
                >
                  <i class="fas fa-trash mr-1"></i> {{ deleteButtonLabel(currentEditingDoc) }}
                </button>
              </div>

              <!-- Footer Buttons: Distinct actions for Approver editing vs Drafter -->
              <div v-if="isApproverEditing">
                <button
                  type="button"
                  class="btn btn-warning px-3 mr-2 font-weight-bold text-dark"
                  @click="submitForm(false, false)"
                  :disabled="submitting"
                  title="រក្សាទុកកំណែថ្មីដែលបានកែសម្រួល ដោយមិនទាន់បញ្ជូនបន្ត"
                >
                  <i class="fas fa-save mr-1"></i> រក្សាទុកការកែប្រែ (Save Changes)
                </button>
                <button
                  type="button"
                  class="btn btn-primary px-4 font-weight-bold"
                  @click="submitForm(false, true)"
                  :disabled="submitting || !form.forwarded_to_id"
                  title="រក្សាទុកកំណែថ្មី និងចារឆ្លងបន្តទៅថ្នាក់ដឹកនាំបន្ទាប់"
                >
                  <i class="fas fa-paper-plane mr-1"></i> រក្សាទុក & ចារឆ្លងបន្ត
                </button>
              </div>

              <div v-else>
                <button
                  type="button"
                  class="btn btn-outline-primary px-3 mr-2"
                  @click="submitForm(true, false)"
                  :disabled="submitting"
                >
                  <i class="fas fa-save mr-1"></i> រក្សាទុកជាព្រាង
                </button>
                <button
                  type="button"
                  class="btn btn-primary px-4 font-weight-bold"
                  @click="submitForm(false, true)"
                  :disabled="submitting || !form.forwarded_to_id"
                >
                  <i class="fas fa-paper-plane mr-1"></i>
                  {{ isReturnedDrafterResubmit ? 'ដាក់ស្នើឆ្លងសារដើមឡើងវិញ' : 'ដាក់ស្នើឆ្លង' }}
                </button>
              </div>
            </div>
          </div>
        </div>
      </div>
    </Teleport>

    <!-- ==========================================
         MODAL 2: REVIEW ACTION (FORWARD / RETURN / APPROVE)
         ========================================== -->
    <Teleport to="body">
      <div class="custom-modal-backdrop" v-if="showReviewModal && currentReviewDoc">
        <div
          class="modal-dialog modal-dialog-centered my-auto"
          :style="isPdfOutboundDoc(currentReviewDoc) ? 'width: 96vw; max-width: 1400px;' : (reviewStep === 'position' ? 'width: 100%; max-width: 980px;' : 'width: 100%; max-width: 750px;')"
        >
          <div class="modal-content shadow-2xl border-0 rounded-lg overflow-hidden d-flex flex-column" style="max-height: 94vh;">
            <div
              class="modal-header text-white py-2 px-4 d-flex justify-content-between align-items-center flex-shrink-0"
              :class="isPdfOutboundDoc(currentReviewDoc) && isDg ? 'bg-danger' : 'bg-primary'"
            >
              <h5 class="modal-title font-weight-bold mb-0 font-16">
                <i class="fas mr-2" :class="isPdfOutboundDoc(currentReviewDoc) ? (isDg ? 'fa-pen-nib' : 'fa-directions') : 'fa-clipboard-check'"></i>
                <span v-if="isPdfOutboundDoc(currentReviewDoc)">
                  {{ isDg ? 'ចំណារឯកភាពឯកឧត្តមអគ្គនាយកលើ PDF' : 'ចារឆ្លងឯកសារតាម PDF' }}
                  <span
                    class="badge badge-light ml-2 font-monospace font-12"
                    :class="isDg ? 'text-danger' : 'text-primary'"
                  >
                    {{ currentReviewDoc.response_number || 'PDF' }}
                  </span>
                </span>
                <span v-else-if="reviewStep === 'form'">
                  {{ isDg ? 'ពិនិត្យ និងសម្រេចលើលិខិតឆ្លើយតប' : 'ពិនិត្យ និងចារឆ្លងលិខិត' }}
                </span>
                <span v-else>
                  <i class="fas fa-arrows-alt mr-2"></i>រៀបចំទីតាំងមតិយោបល់ & ហត្ថលេខាលើរបាយការណ៍
                </span>
              </h5>
              <div class="d-flex align-items-center">
                <span v-if="!isPdfOutboundDoc(currentReviewDoc) && reviewStep === 'position'" class="badge badge-light text-primary font-weight-bold mr-3 px-2 py-1">
                  ជំហានទី ២ / ២
                </span>
                <button type="button" class="close text-white" @click="showReviewModal = false">
                  <span>&times;</span>
                </button>
              </div>
            </div>

            <!-- PDF-MODE SPLIT-VIEW REVIEW (គំរូដូចឯកសារចូល ១០០%) -->
            <template v-if="isPdfOutboundDoc(currentReviewDoc)">
              <div class="modal-body p-3 bg-light flex-grow-1 overflow-hidden font-khmer">
                <div class="row h-100" style="max-height: calc(94vh - 125px);">
                  <!-- Left Panel: Interactive Direct PDF Annotator -->
                  <div class="col-lg-7 mb-3 mb-lg-0 d-flex flex-column" style="height: calc(94vh - 135px); min-height: 440px;">
                    <PdfAnnotator
                      ref="reviewPdfAnnotatorRef"
                      :file-url="getOutboundFileViewUrl(currentReviewDoc.id)"
                      :is-annotated="(currentReviewDoc.approvals?.length || 0) > 1"
                      :annotation-text="reviewForm.comment"
                      :signer-name="userStore.name_kh || userStore.name || ''"
                      :signer-title="userStore.position?.title_kh || ''"
                      :has-signature-image="Boolean(userStore.signature_image)"
                      @request-signature="showReviewSignatureModal = true"
                    />
                  </div>

                  <!-- Right Panel: Summary, Previous Remarks, Segmented Action, 1-Click Leader Pills & Smart Auto-Fill Comment -->
                  <div class="col-lg-5" style="max-height: calc(94vh - 135px); overflow-y: auto;">
                    <!-- 1. Summary & Previous Remarks Card (modeled after Inbound Forward modal) -->
                    <div class="card border rounded-lg p-2 bg-white mb-3 shadow-xs">
                      <div class="font-weight-bold font-13 text-dark mb-1">
                        <span class="text-muted font-weight-normal">កម្មវត្ថុ៖</span> {{ currentReviewDoc.title }}
                      </div>
                      <div class="small text-muted">
                        ប្រភេទ៖ <strong class="text-primary">{{ currentReviewDoc.response_type_kh || currentReviewDoc.response_type }}</strong>
                        <span class="mx-2">•</span>
                        អ្នករៀបចំ៖ <strong>{{ currentReviewDoc.drafted_by_user?.name_kh || currentReviewDoc.drafted_by_user?.name }}</strong>
                      </div>

                      <!-- Quick Button to View Previous Leader-Marked-Up PDF Revision (without disturbing active PdfAnnotator) -->
                      <div
                        v-if="currentReviewPreviousPdfRev"
                        class="mt-2 p-2 rounded border d-flex align-items-center justify-content-between flex-wrap"
                        :class="currentReviewPreviousPdfRev.revision_type === 'RETURN_MARKUP' ? 'bg-danger-subtle border-danger' : 'bg-warning-subtle border-warning'"
                        style="gap: 6px; background-color: #fff5f5;"
                      >
                        <div style="font-size: 11px; line-height: 1.35;">
                          <div class="font-weight-bold text-danger">
                            <i class="fas fa-history mr-1"></i>
                            {{ currentReviewPreviousPdfRev.revision_type === 'RETURN_MARKUP' ? 'មានឯកសារ PDF មុនដែលថ្នាក់ដឹកនាំបានគូសកែ' : 'មានឯកសារ PDF កំណែមុន' }}
                            <span class="badge badge-danger ml-1">{{ currentReviewPdfRevisions.length }} កំណែ</span>
                          </div>
                          <div class="text-muted">
                            កំណែ #{{ currentReviewPreviousPdfRev.revision_number }}
                            <span v-if="currentReviewPreviousPdfRev.round_number">• ជុំទី {{ toKhmerNum(currentReviewPreviousPdfRev.round_number) }}</span>
                            <span v-if="currentReviewPreviousPdfRev.user">
                              • ដោយ {{ currentReviewPreviousPdfRev.user.name_kh || currentReviewPreviousPdfRev.user.name }}
                            </span>
                          </div>
                        </div>
                        <button
                          type="button"
                          class="btn btn-xs btn-danger font-khmer font-weight-bold shadow-xs flex-shrink-0"
                          @click="openRefPdfPreview(currentReviewDoc, currentReviewPreviousPdfRev.id)"
                        >
                          <i class="fas fa-eye mr-1"></i> មើល PDF កំណែមុន
                        </button>
                      </div>

                      <div v-if="reviewPriorRemarks.length > 0" class="mt-2 pt-2 border-top">
                        <span class="text-primary font-weight-bold d-block mb-1" style="font-size: 11px;">
                          <i class="fas fa-history mr-1"></i>ប្រវត្តិមតិយោបល់មុនៗ ({{ reviewPriorRemarks.length }})៖
                        </span>
                        <div style="max-height: 92px; overflow-y: auto;">
                          <div
                            v-for="app in reviewPriorRemarks"
                            :key="'prior_' + app.id"
                            class="py-1 px-2 mb-1 rounded bg-light border"
                            style="font-size: 11px; line-height: 1.4;"
                          >
                            <div class="d-flex justify-content-between align-items-center" style="font-size: 10.5px; line-height: 1.35;">
                              <strong class="text-dark">
                                {{ app.user?.name_kh || app.user?.name }}
                                <span v-if="app.user?.position?.title_kh" class="text-muted font-weight-normal">({{ app.user.position.title_kh }})</span>
                              </strong>
                              <span class="text-muted" style="font-size: 10px;">{{ formatDateShort(app.created_at) }}</span>
                            </div>
                            <div class="text-dark mt-0" style="font-size: 11px; line-height: 1.45; white-space: pre-line;">{{ app.comment }}</div>
                          </div>
                        </div>
                      </div>
                    </div>

                    <!-- 2. Segmented Action Toggle (1-Click Pills) -->
                    <div class="form-group mb-3">
                      <label class="font-weight-bold text-dark font-13 mb-1">សកម្មភាពសម្រេច <span class="text-danger">*</span></label>
                      <div class="btn-group btn-group-sm w-100 shadow-xs">
                        <button
                          v-if="!isDg"
                          type="button"
                          class="btn font-khmer font-weight-bold"
                          :class="reviewForm.action === 'FORWARD' ? 'btn-primary' : 'btn-outline-primary bg-white'"
                          @click="onReviewActionChange('FORWARD')"
                        >
                          <i class="fas fa-share mr-1"></i> ចារបញ្ជូនបន្ត
                        </button>
                        <button
                          v-if="isDg"
                          type="button"
                          class="btn font-khmer font-weight-bold"
                          :class="reviewForm.action === 'DG_APPROVE' ? 'btn-success' : 'btn-outline-success bg-white'"
                          @click="onReviewActionChange('DG_APPROVE')"
                        >
                          <i class="fas fa-check-double mr-1"></i> ឯកភាព
                        </button>
                        <button
                          type="button"
                          class="btn font-khmer font-weight-bold"
                          :class="reviewForm.action === 'RETURN' ? 'btn-danger' : 'btn-outline-danger bg-white'"
                          @click="onReviewActionChange('RETURN')"
                        >
                          <i class="fas fa-undo mr-1"></i> បញ្ជូនត្រឡប់
                        </button>
                      </div>
                    </div>

                    <!-- 3. Strictly Single-Select Leader Radio Pills (ជ្រើសបានតែ ១ រូបប៉ុណ្ណោះ — មិនចាប់ចូលប្រអប់ចំណារទេ) -->
                    <div class="mb-3" v-if="reviewForm.action === 'FORWARD'">
                      <div class="card border rounded-lg p-2 bg-white mb-0 shadow-xs">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                          <label class="font-weight-bold text-dark m-0 font-13">
                            <i class="fas fa-user-tie text-primary mr-1"></i> ជ្រើសរើសថ្នាក់ដឹកនាំដើម្បីឆ្លងបន្ត <span class="text-danger">*</span>
                          </label>
                          <span
                            class="badge"
                            :class="reviewForm.forwarded_to_id ? 'badge-primary' : 'badge-secondary'"
                          >
                            {{ reviewForm.forwarded_to_id ? '✓ បានជ្រើស ១ រូប' : 'ជ្រើសបានតែ ១ រូប' }}
                          </span>
                        </div>
                        <div v-if="availableRecipients.length > 5" class="input-group input-group-sm mb-2">
                          <input
                            type="text"
                            class="form-control"
                            placeholder="ស្វែងរកឈ្មោះ ឬតួនាទីថ្នាក់ដឹកនាំ..."
                            v-model="reviewRecipientSearch"
                          />
                        </div>
                        <div class="d-flex flex-wrap" style="gap: 6px; max-height: 140px; overflow-y: auto;">
                          <button
                            v-for="r in filteredReviewRecipients"
                            :key="'pdf_rev_pill_' + r.id"
                            type="button"
                            class="btn btn-xs text-left font-khmer border px-2 py-1"
                            :class="Number(reviewForm.forwarded_to_id) === Number(r.id) ? 'btn-primary text-white font-weight-bold shadow-xs' : 'btn-light text-dark'"
                            @click="selectReviewRecipient(r)"
                          >
                            <i
                              class="mr-1"
                              :class="Number(reviewForm.forwarded_to_id) === Number(r.id) ? 'fas fa-dot-circle' : 'far fa-circle text-muted'"
                            ></i>
                            <span>{{ r.name_kh || r.name }}</span>
                            <small
                              v-if="r.position?.title_kh"
                              class="ml-1"
                              :class="Number(reviewForm.forwarded_to_id) === Number(r.id) ? 'text-white-50' : 'text-muted'"
                            >
                              ({{ r.position.title_kh }})
                            </small>
                          </button>
                          <div v-if="filteredReviewRecipients.length === 0" class="text-muted font-12 p-1">
                            ពុំមានថ្នាក់ដឹកនាំដែលអាចឆ្លងបន្តបានឡើយ
                          </div>
                        </div>
                      </div>
                    </div>

                    <!-- 3B. Return Target Selector (1A: Default Drafter or previous lower-ranked leader in chain) -->
                    <div class="mb-3" v-if="reviewForm.action === 'RETURN'">
                      <div class="card border border-danger rounded-lg p-2 bg-white mb-0 shadow-xs">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                          <label class="font-weight-bold text-danger m-0 font-13">
                            <i class="fas fa-undo mr-1"></i> បញ្ជូនត្រឡប់ទៅកាន់ <span class="text-danger">*</span>
                          </label>
                          <span class="badge badge-danger">បញ្ជូនត្រឡប់កែសម្រួល</span>
                        </div>
                        <div class="d-flex flex-wrap" style="gap: 6px;">
                          <button
                            v-for="cand in returnTargetCandidates"
                            :key="'ret_cand_' + cand.id"
                            type="button"
                            class="btn btn-xs text-left font-khmer border px-2 py-1"
                            :class="Number(reviewForm.return_to_user_id) === Number(cand.id) ? 'btn-danger text-white font-weight-bold shadow-xs' : 'btn-light text-dark'"
                            @click="reviewForm.return_to_user_id = cand.id"
                          >
                            <i
                              class="mr-1"
                              :class="Number(reviewForm.return_to_user_id) === Number(cand.id) ? 'fas fa-dot-circle' : 'far fa-circle text-muted'"
                            ></i>
                            <span>{{ cand.name }}</span>
                            <small
                              class="ml-1"
                              :class="Number(reviewForm.return_to_user_id) === Number(cand.id) ? 'text-white-50' : 'text-muted'"
                            >
                              ({{ cand.roleLabel }})
                            </small>
                          </button>
                        </div>
                        <div class="small text-muted mt-2" style="font-size: 11.5px;">
                          <i class="fas fa-pen-fancy text-danger mr-1"></i>
                          លោកអ្នកអាចគូសប៊ិក ឬដាក់មតិណែនាំលើ PDF ខាងឆ្វេង ដើម្បីឱ្យអ្នកទទួលមើលឃើញចំណុចត្រូវកែសម្រួលបានច្បាស់។
                        </div>
                      </div>
                    </div>

                    <!-- Response Number (DG Approve) -->
                    <div class="form-group mb-3" v-if="reviewForm.action === 'DG_APPROVE'">
                      <label class="font-weight-bold text-dark font-13">លេខលិខិតចេញផ្លូវការ (Response Number)</label>
                      <input type="text" class="form-control form-control-sm" placeholder="ឧ. ១២៣ ន.ប.ធ./..." v-model="reviewForm.response_number" />
                      <div class="mt-1 d-flex align-items-center justify-content-between flex-wrap" style="gap: 4px; font-size: 11px;">
                        <span class="text-muted">
                          លេខធំចុងក្រោយគេ ({{ currentReviewDoc?.response_type === 'LETTER' ? 'លិខិតផ្លូវការរួមទាំងអង្គភាព' : 'របាយការណ៍ & កំណត់បង្ហាញ' }})៖ <strong class="text-dark">{{ reviewLatestDocNumberInfo?.latest_number || 'មិនទាន់មាន' }}</strong>
                        </span>
                        <span class="d-inline-flex align-items-center" style="gap: 4px;">
                          <button
                            v-if="reviewLatestDocNumberInfo?.latest_number"
                            type="button"
                            class="btn btn-xs btn-outline-secondary py-0 px-1"
                            style="font-size: 10px;"
                            @click="reviewForm.response_number = reviewLatestDocNumberInfo.latest_number"
                          >
                            ប្រើលេខចុងក្រោយ
                          </button>
                          <button
                            v-if="reviewLatestDocNumberInfo?.next_number"
                            type="button"
                            class="btn btn-xs btn-outline-primary py-0 px-1"
                            style="font-size: 10px;"
                            @click="reviewForm.response_number = reviewLatestDocNumberInfo.next_number"
                          >
                            +១
                          </button>
                        </span>
                      </div>
                    </div>

                    <!-- 4. Comment Box + Personal Saved Quick Phrases + Default Quick Phrases -->
                    <div class="form-group mb-2">
                      <div class="d-flex justify-content-between align-items-center mb-1 flex-wrap" style="gap: 4px;">
                        <label class="font-weight-bold font-13 mb-0" :class="reviewForm.action === 'RETURN' ? 'text-danger' : 'text-dark'">
                          {{ reviewForm.action === 'RETURN' ? 'មូលហេតុ / ចំណុចត្រូវកែសម្រួល' : (isDg ? 'ខ្លឹមសារចំណារឯកឧត្តមអគ្គនាយក' : 'ខ្លឹមសារចំណារ / មតិយោបល់') }}
                          <span v-if="reviewForm.action === 'RETURN'" class="text-danger">*</span>
                        </label>
                        <button
                          type="button"
                          class="btn btn-xs btn-outline-primary font-khmer py-0 px-2"
                          style="font-size: 11px;"
                          :disabled="savingQuickPhrase"
                          @click="saveCurrentQuickPhrase"
                          title="រក្សាទុកខ្លឹមសារមតិយោបល់នេះទុកប្រើជាឃ្លាគំរូរហ័សផ្ទាល់ខ្លួននៅលើកក្រោយ"
                        >
                          <i class="fas fa-bookmark mr-1"></i>
                          {{ savingQuickPhrase ? 'កំពុងរក្សាទុក...' : '+ រក្សាទុកជាឃ្លាគំរូ' }}
                        </button>
                      </div>
                      <textarea
                        class="form-control font-13"
                        rows="3"
                        placeholder="វាយមតិយោបល់ ឬជ្រើសឃ្លាគំរូរហ័សខាងក្រោម (Sync ចូល «ប្រអប់ចំណារ» លើ PDF)..."
                        v-model="reviewForm.comment"
                      ></textarea>

                      <!-- Personal Saved Quick Phrases (ឃ្លាគំរូផ្ទាល់ខ្លួនរបស់ថ្នាក់ដឹកនាំ) -->
                      <div v-if="myQuickPhrases.length > 0" class="mt-2 p-2 rounded bg-white border">
                        <div class="text-primary font-weight-bold mb-1" style="font-size: 11px;">
                          <i class="fas fa-star text-warning mr-1"></i>ឃ្លាគំរូផ្ទាល់ខ្លួនរបស់ខ្ញុំ ({{ myQuickPhrases.length }})៖
                        </div>
                        <div class="d-flex flex-wrap" style="gap: 4px;">
                          <span
                            v-for="(phrase, pIdx) in myQuickPhrases"
                            :key="'my_qp_' + pIdx"
                            class="btn-group btn-group-xs"
                          >
                            <button
                              type="button"
                              class="btn btn-xs btn-outline-dark bg-light py-0 px-2 font-khmer text-left"
                              style="font-size: 11px; max-width: 240px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;"
                              :title="phrase"
                              @click="applyOutboundQuickPhrase(phrase)"
                            >
                              {{ phrase }}
                            </button>
                            <button
                              type="button"
                              class="btn btn-xs btn-outline-danger py-0 px-1"
                              style="font-size: 10px;"
                              title="លុបឃ្លាគំរូនេះ"
                              @click="deleteSavedQuickPhrase(pIdx)"
                            >
                              &times;
                            </button>
                          </span>
                        </div>
                      </div>

                      <!-- Built-in Default Quick Phrases -->
                      <div class="d-flex flex-wrap align-items-center mt-1">
                        <small class="text-muted mr-1" style="font-size: 11px;">ឃ្លាគំរូទូទៅ៖</small>
                        <button
                          v-for="phrase in currentReviewQuickPhrases"
                          :key="'ob_q_' + phrase"
                          type="button"
                          class="btn btn-xs mr-1 mb-1 py-0 px-2"
                          style="font-size: 11px;"
                          :class="reviewForm.action === 'RETURN' ? 'btn-outline-danger' : (reviewForm.action === 'DG_APPROVE' ? 'btn-outline-success font-weight-bold' : 'btn-outline-primary')"
                          @click="applyOutboundQuickPhrase(phrase)"
                        >
                          {{ phrase }}
                        </button>
                      </div>
                    </div>

                    <!-- 5. Signature Setup Shortcut -->
                    <div class="d-flex align-items-center justify-content-between p-2 rounded bg-white border mt-2">
                      <div class="small text-muted">
                        <i class="fas fa-signature text-primary mr-1"></i>
                        {{ userStore.signature_image ? 'មានរូបហត្ថលេខារួចរាល់' : 'មិនទាន់មានរូបហត្ថលេខា' }}
                      </div>
                      <button type="button" class="btn btn-xs btn-outline-primary font-weight-bold" @click="showReviewSignatureModal = true">
                        <i class="fas fa-pen mr-1"></i> {{ userStore.signature_image ? 'កែប្រែហត្ថលេខា' : '+ បង្ហោះហត្ថលេខា' }}
                      </button>
                    </div>
                  </div>
                </div>
              </div>

              <div class="modal-footer bg-light py-2 px-4 border-top justify-content-between flex-shrink-0 font-khmer">
                <small class="text-muted d-none d-md-inline">
                  <i class="fas fa-layer-group text-primary mr-1"></i>
                  បើបានចារបន្ថែមលើ PDF ប្រព័ន្ធនឹងរក្សាទុកចំណាររបស់លោកអ្នកបន្តលើ PDF ដោយស្វ័យប្រវត្តិ។
                </small>
                <div class="ml-auto">
                  <button type="button" class="btn btn-secondary mr-2 px-3" @click="showReviewModal = false">បោះបង់</button>
                  <button
                    v-if="reviewForm.action !== 'RETURN'"
                    type="button"
                    class="btn btn-warning px-3 font-weight-bold mr-2 text-dark shadow-xs"
                    @click="saveAndHoldReview"
                    :disabled="submittingReview"
                    title="រក្សាទុកចំណារលើ PDF ក្នុងដៃសិន"
                  >
                    <i class="fas fa-save mr-1"></i> រក្សាទុកក្នុងដៃសិន
                  </button>
                  <button
                    type="button"
                    class="btn px-4 font-weight-bold"
                    :class="reviewForm.action === 'RETURN' ? 'btn-danger' : (reviewForm.action === 'DG_APPROVE' ? 'btn-success' : 'btn-primary')"
                    @click="submitReviewAction"
                    :disabled="submittingReview"
                  >
                    <span v-if="submittingReview" class="spinner-border spinner-border-sm mr-1"></span>
                    <i v-else class="fas mr-1" :class="reviewForm.action === 'RETURN' ? 'fa-undo' : (reviewForm.action === 'DG_APPROVE' ? 'fa-check-double' : 'fa-paper-plane')"></i>
                    {{ reviewForm.action === 'RETURN' ? 'បញ្ជូនត្រឡប់កែសម្រួល' : (reviewForm.action === 'DG_APPROVE' ? 'ឯកភាព & រក្សាទុក PDF' : 'យល់ព្រម & ចារឆ្លងបន្ត') }}
                  </button>
                </div>
              </div>
            </template>

            <!-- EXISTING EDITOR-MODE REVIEW (2 Steps — 100% Untouched) -->
            <template v-else>
            <!-- STEP 1: FORM -->
            <div class="modal-body p-4 bg-light" v-if="reviewStep === 'form'">
              <!-- Summary Card -->
              <div class="card border rounded-lg p-3 bg-white mb-3 shadow-xs">
                <div class="font-weight-bold font-15 text-dark mb-1">{{ currentReviewDoc.title }}</div>
                <div class="small text-muted mb-2">
                  ប្រភេទ៖ <strong class="text-primary">{{ currentReviewDoc.response_type_kh || currentReviewDoc.response_type }}</strong>
                  <span class="mx-2">•</span>
                  អ្នករៀបចំ៖ <strong>{{ currentReviewDoc.drafted_by_user?.name_kh || currentReviewDoc.drafted_by_user?.name }}</strong>
                </div>
                <div v-if="currentReviewDoc.reference_note" class="small text-muted">
                  យោង៖ {{ currentReviewDoc.reference_note }}
                </div>
              </div>

              <!-- Action Choices -->
              <div class="form-group mb-3">
                <label class="font-weight-bold text-dark">ជ្រើសរើសសកម្មភាព <span class="text-danger">*</span></label>
                <div class="d-flex flex-wrap gap-3">
                  <!-- Option 1: Forward (for Subordinates) -->
                  <div class="custom-control custom-radio mr-4" v-if="!isDg">
                    <input
                      type="radio"
                      id="revActionForward"
                      class="custom-control-input"
                      value="FORWARD"
                      v-model="reviewForm.action"
                    />
                    <label class="custom-control-label font-weight-bold text-primary cursor-pointer" for="revActionForward">
                      <i class="fas fa-share mr-1"></i> ចារបញ្ជូនបន្តទៅថ្នាក់លើ (Forward Upward)
                    </label>
                  </div>

                  <!-- Option 2: DG Approve (for DG / Admin) -->
                  <div class="custom-control custom-radio mr-4" v-if="isDg">
                    <input
                      type="radio"
                      id="revActionApprove"
                      class="custom-control-input"
                      value="DG_APPROVE"
                      v-model="reviewForm.action"
                    />
                    <label class="custom-control-label font-weight-bold text-success cursor-pointer" for="revActionApprove">
                      <i class="fas fa-check-double mr-1"></i> ឯកភាពលើលិខិត (DG Approve)
                    </label>
                  </div>

                  <!-- Option 3: Return for Edit (Available for all approvers) -->
                  <div class="custom-control custom-radio">
                    <input
                      type="radio"
                      id="revActionReturn"
                      class="custom-control-input"
                      value="RETURN"
                      v-model="reviewForm.action"
                    />
                    <label class="custom-control-label font-weight-bold text-danger cursor-pointer" for="revActionReturn">
                      <i class="fas fa-undo mr-1"></i> បញ្ជូនត្រឡប់ទៅអ្នករៀបចំឱ្យកែសម្រួល (Return for Edit)
                    </label>
                  </div>
                </div>
              </div>

              <!-- Next Approver (if FORWARD) -->
              <div class="form-group mb-3" v-if="reviewForm.action === 'FORWARD'">
                <label class="font-weight-bold text-dark">ជ្រើសរើសថ្នាក់ដឹកនាំដើម្បីឆ្លងបន្ត <span class="text-danger">*</span></label>
                <select class="form-control" v-model="reviewForm.forwarded_to_id" required>
                  <option value="" disabled>-- សូមជ្រើសរើសថ្នាក់ដឹកនាំ --</option>
                  <option v-for="r in availableRecipients" :key="'rev_' + r.id" :value="r.id">
                    {{ r.name_kh || r.name }} - {{ r.position?.title_kh || '' }} ({{ r.office?.name_kh || r.department?.name_kh || '' }})
                  </option>
                </select>
              </div>

              <!-- Return Target Selector in Editor Mode (if RETURN) -->
              <div class="form-group mb-3" v-if="reviewForm.action === 'RETURN' && returnTargetCandidates.length > 0">
                <label class="font-weight-bold text-danger">បញ្ជូនត្រឡប់ទៅកាន់ <span class="text-danger">*</span></label>
                <select class="form-control border-danger" v-model="reviewForm.return_to_user_id">
                  <option v-for="cand in returnTargetCandidates" :key="'ed_ret_' + cand.id" :value="cand.id">
                    {{ cand.name }} ({{ cand.roleLabel }})
                  </option>
                </select>
              </div>

              <!-- Response Number (if DG_APPROVE) -->
              <div class="form-group mb-3" v-if="reviewForm.action === 'DG_APPROVE'">
                <label class="font-weight-bold text-dark">លេខលិខិតចេញផ្លូវការ (Response Number)</label>
                <input
                  type="text"
                  class="form-control"
                  placeholder="ឧ. ១២៣ ន.ប.ធ./..."
                  v-model="reviewForm.response_number"
                />
                <div class="mt-1 d-flex align-items-center justify-content-between flex-wrap" style="gap: 4px; font-size: 12px;">
                  <small class="text-muted">
                    លេខធំចុងក្រោយគេ ({{ currentReviewDoc?.response_type === 'LETTER' ? 'លិខិតផ្លូវការរួមទាំងអង្គភាព' : 'របាយការណ៍ & កំណត់បង្ហាញ' }})៖ <strong class="text-dark">{{ reviewLatestDocNumberInfo?.latest_number || 'មិនទាន់មាន' }}</strong> (អាចស្ទួនគ្នាបាន)
                  </small>
                  <span class="d-inline-flex align-items-center" style="gap: 4px;">
                    <button
                      v-if="reviewLatestDocNumberInfo?.latest_number"
                      type="button"
                      class="btn btn-xs btn-outline-secondary py-0 px-2"
                      @click="reviewForm.response_number = reviewLatestDocNumberInfo.latest_number"
                    >
                      ប្រើលេខចុងក្រោយ
                    </button>
                    <button
                      v-if="reviewLatestDocNumberInfo?.next_number"
                      type="button"
                      class="btn btn-xs btn-outline-primary py-0 px-2"
                      @click="reviewForm.response_number = reviewLatestDocNumberInfo.next_number"
                    >
                      លេខបន្ទាប់ (+១)
                    </button>
                  </span>
                </div>
              </div>

              <!-- Comment -->
              <div class="form-group mb-0">
                <div class="d-flex justify-content-between align-items-center mb-1">
                  <label class="font-weight-bold text-dark mb-0">មតិយោបល់ / ចំណារពិនិត្យ</label>
                  <div class="d-flex flex-wrap gap-1">
                    <button
                      type="button"
                      class="btn btn-xs btn-outline-primary mr-1 mb-1 font-weight-bold"
                      @click="reviewForm.comment = 'សូមគោរពជូនឯកឧត្តមអគ្គនាយក\nមេត្តាពិនិត្យ និងសម្រេច'"
                    >
                      + គោរពជូន ឯ.ឧ អគ្គនាយក
                    </button>
                    <button
                      type="button"
                      class="btn btn-xs btn-outline-info mr-1 mb-1 font-weight-bold"
                      @click="reviewForm.comment = 'សូមគោរពជូនលោកប្រធាននាយកដ្ឋាន\nមេត្តាពិនិត្យ និងសម្រេច'"
                    >
                      + គោរពជូន ប្រធាននាយកដ្ឋាន
                    </button>
                    <button
                      type="button"
                      class="btn btn-xs btn-outline-success mr-1 mb-1 font-weight-bold"
                      @click="reviewForm.comment = 'បានពិនិត្យ និងឯកភាព'"
                    >
                      + បានពិនិត្យ និងឯកភាព
                    </button>
                  </div>
                </div>
                <textarea
                  class="form-control"
                  rows="3"
                  placeholder="កត់ត្រាមតិយោបល់ ឬចំណារណែនាំ..."
                  v-model="reviewForm.comment"
                ></textarea>
              </div>

              <!-- Leader's Review & Signature Placement onto Report -->
              <div class="card border rounded-lg p-3 bg-white mt-3 shadow-xs" v-if="reviewForm.action !== 'RETURN'">
                <div class="custom-control custom-checkbox mb-2">
                  <input
                    type="checkbox"
                    class="custom-control-input"
                    id="embedReviewCheck"
                    v-model="reviewForm.embed_into_document"
                  />
                  <label class="custom-control-label font-weight-bold text-primary cursor-pointer" for="embedReviewCheck">
                    <i class="fas fa-file-signature mr-1"></i> បញ្ចូលមតិយោបល់ និងហត្ថលេខាទៅក្នុងឯកសាររបាយការណ៍
                  </label>
                </div>

                <div v-if="reviewForm.embed_into_document" class="pl-3 border-left ml-2">
                  <div class="row align-items-end">
                    <div class="col-md-6 mb-2">
                      <label class="small font-weight-bold text-dark mb-1">
                        <i class="fas fa-calendar-alt text-primary mr-1"></i> កាលបរិច្ឆេទចុះហត្ថលេខា៖
                      </label>
                      <input type="text" class="form-control form-control-sm" v-model="reviewForm.sign_date" placeholder="ឧ. ៤/១១/២៦" />
                    </div>
                    <div class="col-md-6 mb-2">
                      <div class="small text-primary bg-light border rounded px-2 py-1">
                        <i class="fas fa-magic mr-1"></i> ទីតាំងប្រអប់៖ <strong>Auto</strong> (រៀបចំកន្លែងទូលាយ និងមិនត្រួតគ្នា)
                      </div>
                    </div>
                  </div>

                  <!-- Signature Preview & Drawing -->
                  <div class="d-flex align-items-center justify-content-between p-2 rounded bg-light border mt-1">
                    <div class="d-flex align-items-center">
                      <span class="small font-weight-bold text-muted mr-2">ហត្ថលេខា៖</span>
                      <img v-if="userStore.signature_image" :src="userStore.signature_image" alt="ហត្ថលេខា" style="height: 38px; max-width: 140px; object-fit: contain;" />
                      <span v-else class="small text-primary font-weight-bold" style="font-family: 'Brush Script MT', 'Segoe Script', cursive; font-size: 16pt;">
                        {{ userStore.name_kh || userStore.name }}
                      </span>
                    </div>
                    <button
                      type="button"
                      class="btn btn-xs btn-outline-primary font-weight-bold"
                      @click="showReviewSignatureModal = true"
                    >
                      <i class="fas fa-pen mr-1"></i> {{ userStore.signature_image ? 'កែប្រែហត្ថលេខា' : '+ គូស/បង្ហោះហត្ថលេខា' }}
                    </button>
                  </div>
                </div>
              </div>
            </div>

            <!-- STEP 2: POSITION ON REPORT (DRAGGABLE) -->
            <div class="modal-body p-3 bg-light" v-if="reviewStep === 'position'">
              <!-- Control & Scale Bar -->
              <div class="card border rounded p-2 mb-3 bg-white shadow-xs">
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                  <div class="d-flex align-items-center flex-wrap gap-2">
                    <span class="small font-weight-bold text-dark">
                      <i class="fas fa-expand-alt text-primary mr-1"></i>ទំហំប្រអប់មតិយោបល់៖
                    </span>
                    <div class="btn-group btn-group-sm">
                      <button
                        type="button"
                        class="btn btn-xs"
                        :class="reviewBoxScaleMode === 'normal' ? 'btn-primary font-weight-bold' : 'btn-outline-primary'"
                        @click="setReviewBoxScale(1.0, 'normal')"
                        title="ទំហំធម្មតា ១០០% (សម្រាប់មតិ ១-២ នាក់)"
                      >
                        ធម្មតា (១០០%)
                      </button>
                      <button
                        type="button"
                        class="btn btn-xs"
                        :class="reviewBoxScaleMode === 'compact' ? 'btn-primary font-weight-bold' : 'btn-outline-primary'"
                        @click="setReviewBoxScale(0.88, 'compact')"
                        title="បង្រួមមធ្យម ៨៨% (សម្រាប់មតិ ៣-៤ នាក់)"
                      >
                        បង្រួមមធ្យម (៨៨%)
                      </button>
                      <button
                        type="button"
                        class="btn btn-xs"
                        :class="reviewBoxScaleMode === 'mini' ? 'btn-primary font-weight-bold' : 'btn-outline-primary'"
                        @click="setReviewBoxScale(0.78, 'mini')"
                        title="បង្រួមតូច ៧៨% (សម្រាប់មតិ ៥-៦ នាក់ ឱ្យនៅ ១ទំព័រ)"
                      >
                        បង្រួមតូច (៧៨%)
                      </button>
                    </div>

                    <div class="btn-group btn-group-sm ml-1">
                      <button type="button" class="btn btn-outline-secondary btn-xs px-2" @click="adjustReviewBoxScale(-0.05)" title="បង្រួម 5%">
                        <i class="fas fa-minus"></i>
                      </button>
                      <span class="btn btn-xs btn-light disabled px-2 font-weight-bold text-primary">{{ Math.round(reviewBoxScaleRatio * 100) }}%</span>
                      <button type="button" class="btn btn-outline-secondary btn-xs px-2" @click="adjustReviewBoxScale(0.05)" title="ពង្រីក 5%">
                        <i class="fas fa-plus"></i>
                      </button>
                    </div>
                  </div>

                  <button type="button" class="btn btn-xs btn-outline-danger font-weight-bold" @click="resetReviewPosition">
                    <i class="fas fa-undo mr-1"></i> កំណត់ទីតាំងដើម (Reset)
                  </button>
                </div>
              </div>

              <!-- Document Sheet Scroll Area -->
              <div class="review-paper-scroll" style="max-height: 62vh; overflow-y: auto; background-color: #525659; padding: 20px; border-radius: 6px; display: flex; justify-content: center;">
                <div
                  ref="reviewPositionPaperRef"
                  :class="['review-position-paper bg-white shadow-lg', { 'lc-doc': isReviewWorkingV2 }]"
                  :style="reviewPositionPaperStyle"
                  v-html="reviewWorkingHtml"
                ></div>
              </div>
            </div>

            <div class="modal-footer bg-white py-2 px-4 justify-content-between">
              <div v-if="reviewStep === 'position'">
                <button type="button" class="btn btn-outline-secondary px-3" @click="reviewStep = 'form'">
                  <i class="fas fa-arrow-left mr-1"></i> ត្រឡប់ក្រោយកែព័ត៌មាន
                </button>
              </div>
              <div v-else>
                <button type="button" class="btn btn-secondary px-3" @click="showReviewModal = false">
                  បោះបង់
                </button>
              </div>

              <div>
                <!-- In Step 1 -->
                <template v-if="reviewStep === 'form'">
                  <button
                    v-if="reviewForm.embed_into_document && reviewForm.action !== 'RETURN' && currentReviewDoc.content"
                    type="button"
                    class="btn btn-primary px-4 font-weight-bold"
                    @click="goToReviewPositionStep"
                  >
                    <span>រៀបចំទីតាំងលើរបាយការណ៍ <i class="fas fa-arrow-right ml-1"></i></span>
                  </button>
                  <button
                    v-else
                    type="button"
                    class="btn px-4 font-weight-bold"
                    :class="reviewForm.action === 'RETURN' ? 'btn-danger' : 'btn-success'"
                    @click="submitReviewAction"
                    :disabled="submittingReview"
                  >
                    <i class="fas fa-check mr-1"></i> {{ reviewForm.action === 'RETURN' ? 'បញ្ជូនត្រឡប់កែសម្រួល' : 'អនុវត្តសកម្មភាព' }}
                  </button>
                </template>

                <!-- In Step 2 -->
                <template v-else>
                  <button
                    type="button"
                    class="btn btn-warning px-3 font-weight-bold mr-2 text-dark shadow-xs"
                    @click="saveAndHoldReview"
                    :disabled="submittingReview"
                    title="រក្សាទុកមតិយោបល់ និងទីតាំងក្នុងដៃសិន ដោយមិនទាន់បញ្ជូនទៅថ្នាក់លើ"
                  >
                    <i class="fas fa-save mr-1"></i> រក្សាទុកក្នុងដៃសិន (ចាំចារឆ្លងតាមក្រោយ)
                  </button>
                  <button
                    type="button"
                    class="btn btn-success px-4 font-weight-bold"
                    @click="submitReviewAction"
                    :disabled="submittingReview"
                  >
                    <i class="fas fa-paper-plane mr-1"></i> {{ reviewForm.action === 'DG_APPROVE' ? 'ឯកភាព & ចុះហត្ថលេខាផ្លូវការ' : 'យល់ព្រម & ចារឆ្លងបន្ត' }}
                  </button>
                </template>
              </div>
            </div>
            </template>
          </div>
        </div>
      </div>
    </Teleport>

    <!-- ==========================================
         MODAL 3: VIEW DETAIL, REVISIONS & DIFF, APPROVAL TIMELINE
         ========================================== -->
    <Teleport to="body">
      <div class="custom-modal-backdrop" v-if="showViewModal && currentViewDoc">
        <div class="modal-dialog modal-xl modal-dialog-centered my-auto" style="width: 100%; max-width: 1200px;">
          <div class="modal-content shadow-2xl border-0 rounded-lg overflow-hidden d-flex flex-column" style="max-height: 94vh;">
            <div class="modal-header bg-dark text-white py-3 px-4 flex-shrink-0 align-items-center">
              <div class="d-flex align-items-center">
                <i class="fas fa-file-alt text-info mr-2 fa-lg"></i>
                <div>
                  <h5 class="modal-title font-weight-bold mb-0">
                    {{ currentViewDoc.title }}
                  </h5>
                  <small class="text-white-50">លេខ៖ {{ currentViewDoc.response_number || 'មិនទាន់ចុះលេខ' }} • ប្រភេទ៖ {{ currentViewDoc.response_type_kh || currentViewDoc.response_type }}</small>
                </div>
              </div>
              <button type="button" class="close text-white" @click="showViewModal = false">
                <span>&times;</span>
              </button>
            </div>

            <div class="modal-body p-4 flex-grow-1" style="overflow-y: auto; background-color: #525659;">
              <!-- 3 Tabs Navigation Bar -->
              <div class="bg-white p-2 rounded-lg mb-3 shadow-xs d-flex flex-wrap justify-content-between align-items-center">
                <ul class="nav nav-pills m-0">
                  <li class="nav-item mr-2">
                    <a
                      class="nav-link font-weight-bold cursor-pointer"
                      :class="{ active: viewTab === 'doc' }"
                      @click="viewTab = 'doc'"
                    >
                      <i class="fas fa-file-alt mr-1"></i> ខ្លឹមសារលិខិតផ្លូវការ
                    </a>
                  </li>
                  <li class="nav-item mr-2">
                    <a
                      class="nav-link font-weight-bold cursor-pointer"
                      :class="{ active: viewTab === 'revisions' }"
                      @click="viewTab = 'revisions'"
                    >
                      <i class="fas fa-code-branch mr-1 text-warning"></i>
                      ប្រវត្តិកែប្រែ & ផ្ទៀងផ្ទាត់ (Revisions & Diff)
                      <span class="badge badge-warning ml-1" v-if="docRevisions.length > 1">
                        {{ docRevisions.length }} កំណែ
                      </span>
                    </a>
                  </li>
                  <li class="nav-item">
                    <a
                      class="nav-link font-weight-bold cursor-pointer"
                      :class="{ active: viewTab === 'timeline' }"
                      @click="viewTab = 'timeline'"
                    >
                      <i class="fas fa-history mr-1"></i> ប្រវត្តិឆ្លង និងចំណារ (Timeline)
                    </a>
                  </li>
                </ul>

                <!-- Action button on tab 1: Print & View mode toggle -->
                <div v-if="viewTab === 'doc'" class="d-flex align-items-center flex-wrap gap-2">
                  <button
                    v-if="canEdit(currentViewDoc)"
                    type="button"
                    class="btn btn-sm btn-warning font-weight-bold text-dark shadow-xs mr-2"
                    @click="editFromViewModal"
                    title="កែសម្រួលឯកសារនេះ"
                  >
                    <i class="fas fa-edit mr-1"></i> កែសម្រួល
                  </button>
                  <button
                    v-if="canReview(currentViewDoc)"
                    type="button"
                    class="btn btn-sm btn-primary font-weight-bold shadow-xs mr-2"
                    @click="reviewFromViewModal"
                    :title="isDg ? 'ពិនិត្យ និងចុះហត្ថលេខាឯកភាព' : 'ពិនិត្យ និងចារឆ្លងបន្ត'"
                  >
                    <i class="fas fa-clipboard-check mr-1"></i> បំពេញយោបល់
                  </button>
                  <button
                    v-if="!isPdfOutboundDoc(currentViewDoc) && isViewDocV2 && canEditPositionInDetail"
                    type="button"
                    class="btn btn-sm font-weight-bold mr-2"
                    :class="previewAsPages ? 'btn-success' : 'btn-outline-secondary'"
                    @click="togglePreviewAsPages"
                  >
                    <i class="fas mr-1" :class="previewAsPages ? 'fa-edit' : 'fa-file-alt'"></i>
                    {{ previewAsPages ? 'រៀបចំទីតាំងយោបល់' : 'មើលជាទំព័រ (ដូច Print)' }}
                  </button>
                  <a
                    v-if="isPdfOutboundDoc(currentViewDoc) && currentViewDoc.file_path"
                    :href="getOutboundFileDownloadUrl(currentViewDoc.id)"
                    download
                    class="btn btn-sm btn-danger font-weight-bold"
                  >
                    <i class="fas fa-download mr-1"></i> ទាញយក PDF
                  </a>
                  <button v-else type="button" class="btn btn-sm btn-outline-dark font-weight-bold" @click="printCurrentViewDoc">
                    <i class="fas fa-print mr-1"></i> បោះពុម្ព / ទាញយក PDF
                  </button>
                </div>
              </div>

              <!-- TAB 1: PDF DOCUMENT VIEWER OR FORMATTED WORD DOCUMENT PREVIEW -->
              <div v-show="viewTab === 'doc'">
                <!-- Return Feedback Banner in Detail Modal -->
                <div
                  v-if="currentViewDoc?.status === 'RETURNED' && getLatestReturnApproval(currentViewDoc)"
                  class="alert alert-danger border border-danger rounded-lg p-3 mb-3 mx-auto shadow-sm"
                  style="max-width: 980px;"
                >
                  <div class="d-flex align-items-center justify-content-between flex-wrap" style="gap: 6px;">
                    <strong class="text-danger">
                      <i class="fas fa-undo mr-1"></i>
                      បញ្ជូនត្រឡប់ដោយ៖ {{ getLatestReturnApproval(currentViewDoc).user?.name_kh || getLatestReturnApproval(currentViewDoc).user?.name || 'ថ្នាក់ដឹកនាំ' }}
                      <span v-if="getLatestReturnApproval(currentViewDoc).user?.position?.title_kh" class="font-weight-normal text-muted">
                        ({{ getLatestReturnApproval(currentViewDoc).user.position.title_kh }})
                      </span>
                    </strong>
                    <small class="text-muted">{{ formatDate(getLatestReturnApproval(currentViewDoc).created_at) }}</small>
                  </div>
                  <div class="mt-2 p-2 bg-white rounded border border-danger-subtle text-danger font-weight-bold small">
                    <i class="fas fa-comment-dots mr-1"></i>
                    មូលហេតុត្រូវកែសម្រួល៖ {{ getLatestReturnApproval(currentViewDoc).comment }}
                  </div>
                </div>

                <!-- PDF Mode Inline Viewer -->
                <div v-if="isPdfOutboundDoc(currentViewDoc)" class="mx-auto" style="max-width: 980px;">
                  <!-- PDF Version Switcher Bar (when multiple PDF revisions exist) -->
                  <div
                    v-if="viewPdfRevisions.length > 1"
                    class="bg-white border rounded-lg px-3 py-2 mb-2 shadow-sm d-flex align-items-center justify-content-between flex-wrap"
                    style="gap: 8px;"
                  >
                    <div class="d-flex align-items-center flex-wrap" style="gap: 6px;">
                      <span class="small font-weight-bold text-dark">
                        <i class="fas fa-layer-group text-primary mr-1"></i> កំណែឯកសារ PDF៖
                      </span>
                      <button
                        type="button"
                        class="btn btn-xs font-khmer font-weight-bold"
                        :class="activeViewPdfRevId === null ? 'btn-primary' : 'btn-outline-primary'"
                        @click="loadViewPdfBlob(currentViewDoc.id, 'view', null)"
                      >
                        <i class="fas fa-file-pdf mr-1"></i> កំណែបច្ចុប្បន្ន (ថ្មីបំផុត)
                      </button>
                      <button
                        v-if="viewLatestReturnPdfRev && Number(viewLatestReturnPdfRev.id) !== Number(viewPdfRevisions[viewPdfRevisions.length - 1]?.id)"
                        type="button"
                        class="btn btn-xs font-khmer font-weight-bold"
                        :class="Number(activeViewPdfRevId) === Number(viewLatestReturnPdfRev.id) ? 'btn-danger' : 'btn-outline-danger'"
                        @click="loadViewPdfBlob(currentViewDoc.id, 'view', viewLatestReturnPdfRev.id)"
                      >
                        <i class="fas fa-undo mr-1"></i> PDF មុនដែលថ្នាក់ដឹកនាំបានគូសកែ (#{{ viewLatestReturnPdfRev.revision_number }})
                      </button>
                    </div>
                    <div class="d-flex align-items-center" style="gap: 6px;">
                      <select
                        class="form-control form-control-sm font-khmer"
                        style="width: auto; max-width: 290px;"
                        :value="activeViewPdfRevId || ''"
                        @change="loadViewPdfBlob(currentViewDoc.id, 'view', $event.target.value ? Number($event.target.value) : null)"
                      >
                        <option value="">-- កំណែបច្ចុប្បន្ន (ថ្មីបំផុត) --</option>
                        <option v-for="rev in viewPdfRevisions" :key="'view_sw_' + rev.id" :value="rev.id">
                          #{{ rev.revision_number }} (ជុំទី {{ toKhmerNum(rev.round_number || 1) }}) • {{ getRevisionTypeBadge(rev).label }} — {{ rev.user?.name_kh || rev.user?.name }}
                        </option>
                      </select>
                      <a
                        :href="activeViewPdfRevId ? getOutboundRevisionDownloadUrl(currentViewDoc.id, activeViewPdfRevId) : getOutboundFileDownloadUrl(currentViewDoc.id)"
                        download
                        class="btn btn-xs btn-outline-secondary font-khmer"
                        title="ទាញយក PDF កំណែនេះ"
                      >
                        <i class="fas fa-download"></i>
                      </a>
                    </div>
                  </div>

                  <div v-if="loadingViewPdf" class="text-center text-white py-5">
                    <div class="spinner-border text-light mb-2" role="status"></div>
                    <div class="font-13">កំពុងផ្ទុកឯកសារ PDF...</div>
                  </div>
                  <div v-else-if="viewPdfBlobUrl" class="bg-white rounded shadow-lg overflow-hidden" style="height: 70vh; min-height: 520px;">
                    <iframe
                      :src="viewPdfBlobUrl"
                      class="w-100 h-100 border-0"
                      title="មើលឯកសារ PDF"
                    ></iframe>
                  </div>
                  <div v-else class="alert alert-warning text-center">
                    <i class="fas fa-exclamation-triangle mr-1"></i> មិនអាចបង្ហាញឯកសារ PDF ផ្ទាល់បានឡើយ —
                    <a :href="activeViewPdfRevId ? getOutboundRevisionDownloadUrl(currentViewDoc.id, activeViewPdfRevId) : getOutboundFileDownloadUrl(currentViewDoc.id)" download class="font-weight-bold text-primary">ចុចទីនេះដើម្បីទាញយក PDF</a>
                  </div>
                </div>

                <!-- Existing HTML Editor Preview -->
                <template v-else>
                <!-- Floating Draggable Save Bar (shown only when boxes have been dragged AND user has document in hand) -->
                <div v-if="hasMovedOpinionBox && canEditPositionInDetail" class="alert alert-warning shadow-sm border d-flex justify-content-between align-items-center py-2 px-3 mx-auto mb-3" style="max-width: 794px;">
                  <div>
                    <i class="fas fa-arrows-alt text-primary mr-2"></i>
                    <strong class="text-dark">លោកអ្នកបានផ្លាស់ប្តូរទីតាំងមតិយោបល់ ឬហត្ថលេខា!</strong>
                    <span class="small text-muted ml-1">សូមចុច «រក្សាទុកទីតាំងថ្មី» ដើម្បីរក្សាទុកការផ្លាស់ប្តូរ</span>
                  </div>
                  <div class="d-flex gap-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary font-weight-bold mr-2" @click="resetOpinionBoxPosition">
                      <i class="fas fa-undo mr-1"></i> ត្រឡប់ដើម
                    </button>
                    <button type="button" class="btn btn-sm btn-success font-weight-bold shadow-xs" :disabled="savingMovedPosition" @click="saveNewOpinionBoxPosition">
                      <i class="fas fa-save mr-1"></i> {{ savingMovedPosition ? 'កំពុងរក្សាទុក...' : 'រក្សាទុកទីតាំងថ្មី' }}
                    </button>
                  </div>
                </div>

                <!-- Document Tabs in View Modal when attached letters exist -->
                <div
                  v-if="currentViewDoc.attached_letters && currentViewDoc.attached_letters.length > 0"
                  class="d-flex align-items-center justify-content-center mb-3"
                >
                  <div class="btn-group shadow-xs" role="group">
                    <button
                      type="button"
                      class="btn btn-sm"
                      :class="activeViewTab === 'ALL' ? 'btn-dark font-weight-bold shadow-xs' : 'btn-light border text-dark'"
                      @click="activeViewTab = 'ALL'"
                    >
                      <i class="fas fa-layer-group mr-1 text-warning"></i>
                      ឯកសារទាំងអស់ (បន្តគ្នា)
                    </button>
                    <button
                      type="button"
                      class="btn btn-sm"
                      :class="activeViewTab === 'MAIN' ? 'btn-primary font-weight-bold' : 'btn-light border text-dark'"
                      @click="activeViewTab = 'MAIN'"
                    >
                      <i class="fas fa-file-alt mr-1"></i>
                      {{ currentViewDoc.response_type === 'SUBMISSION_NOTE' ? 'កំណត់បង្ហាញ (មេ)' : (currentViewDoc.response_type === 'LETTER' ? 'លិខិតផ្លូវការ (មេ)' : 'របាយការណ៍ (មេ)') }}
                    </button>
                    <button
                      v-for="(att, idx) in currentViewDoc.attached_letters"
                      :key="idx"
                      type="button"
                      class="btn btn-sm"
                      :class="activeViewTab === 'ATTACHED_' + idx ? 'btn-info font-weight-bold text-white' : 'btn-light border text-dark'"
                      @click="activeViewTab = 'ATTACHED_' + idx"
                    >
                      <i class="fas fa-paperclip mr-1"></i>
                      {{ att.title || ('លិខិតភ្ជាប់ទី ' + toKhmerNum(idx + 1)) }}
                    </button>
                  </div>
                </div>

                <div class="d-flex justify-content-center">
                  <div
                    v-if="isViewDocV2 && (!canEditPositionInDetail || previewAsPages || activeViewTab !== 'MAIN')"
                    class="lc-pages-detail"
                    v-html="viewDocPagesHtml"
                  ></div>
                  <div v-else class="lc-preview-sheet-wrap" style="position: relative; width: fit-content;">
                    <div ref="previewPaperRef" :class="['document-paper-preview bg-white shadow-lg rounded-sm', { 'lc-doc': isViewDocV2 }]" :style="previewPaperStyle" v-html="currentViewDoc.content || '<em class=\'text-muted\'>ពុំមានខ្លឹមសារ</em>'"></div>
                    <div v-if="isViewDocV2 && viewDocGuides.length" class="lc-guides-overlay">
                      <div v-for="g in viewDocGuides" :key="g.page" class="lc-guide-line" :style="{ top: g.top + 'px' }">
                        <span>ចុងទំព័រ {{ toKhmerNum(g.page - 1) }} · ទំព័រ {{ toKhmerNum(g.page) }}</span>
                      </div>
                    </div>
                  </div>
                </div>
                </template>

                <!-- References & Attachments Card (ឯកសារយោង ឬឧបសម្ព័ន្ធ) -->
                <div class="card border rounded-lg p-3 bg-white shadow-xs mt-4 mx-auto" style="max-width: 794px;">
                  <div class="d-flex align-items-center justify-content-between mb-3 border-bottom pb-2">
                    <div class="font-weight-bold text-dark font-15">
                      <i class="fas fa-paperclip text-primary mr-2"></i>
                      ឯកសារយោង ឬឧបសម្ព័ន្ធ (References & Attachments)
                    </div>
                    <span
                      class="badge px-2 py-1"
                      :class="(getLinkedInboundDocs(currentViewDoc).length > 0 || currentViewDoc.reference_note || currentViewDoc.file_path) ? 'badge-primary' : 'badge-light text-muted'"
                    >
                      <i class="fas fa-folder-open mr-1"></i>
                      {{ (getLinkedInboundDocs(currentViewDoc).length > 0 || currentViewDoc.reference_note || currentViewDoc.file_path) ? 'មានឯកសារយោង/ឧបសម្ព័ន្ធ' : 'គ្មានឯកសារយោង' }}
                    </span>
                  </div>

                  <!-- 1. Linked Inbound Documents (ឯកសារចូលយោង - ១ ឬច្រើន) -->
                  <div
                    v-for="(inDoc, inIdx) in getLinkedInboundDocs(currentViewDoc)"
                    :key="'view-in-' + inDoc.id"
                    class="mb-3 p-3 rounded border bg-light"
                  >
                    <div class="d-flex align-items-center justify-content-between mb-2 flex-wrap gap-2">
                      <div class="font-weight-bold text-primary font-14">
                        <i class="fas fa-link mr-1"></i>
                        ឯកសារចូលយោង
                        <span v-if="getLinkedInboundDocs(currentViewDoc).length > 1">ទី {{ toKhmerNum(inIdx + 1) }}</span>
                        (Linked Inbound Document)
                      </div>
                      <span v-if="inDoc.received_date" class="small text-muted">
                        <i class="far fa-calendar-alt mr-1"></i> កាលបរិច្ឆេទទទួល៖ {{ formatDateShort(inDoc.received_date) }}
                      </span>
                    </div>

                    <div class="row small mb-2">
                      <div class="col-md-6 mb-1">
                        <span class="text-muted">លេខចូលទូទៅ៖</span>
                        <strong class="text-dark ml-1">{{ inDoc.general_inbound_number || '-' }}</strong>
                      </div>
                      <div class="col-md-6 mb-1" v-if="inDoc.dg_inbound_number">
                        <span class="text-muted">លេខចូល ឯ.ឧ អគ្គនាយក៖</span>
                        <strong class="text-danger ml-1">{{ inDoc.dg_inbound_number }}</strong>
                      </div>
                      <div class="col-12 mb-1" v-if="inDoc.sender_organization">
                        <span class="text-muted">មកពីស្ថាប័ន/អង្គភាព៖</span>
                        <strong class="text-dark ml-1">{{ inDoc.sender_organization }}</strong>
                      </div>
                      <div class="col-12 mb-1">
                        <span class="text-muted">កម្មវត្ថុ៖</span>
                        <strong class="text-dark ml-1">{{ inDoc.title }}</strong>
                      </div>
                    </div>

                    <!-- DG Annotation if any -->
                    <div v-if="inDoc.dg_annotation" class="p-2 mb-2 rounded bg-white border border-danger-subtle small">
                      <span class="font-weight-bold text-danger"><i class="fas fa-pen-nib mr-1"></i> ចំណារ ឯ.ឧ អគ្គនាយក៖</span>
                      <span class="text-dark ml-1">{{ inDoc.dg_annotation }}</span>
                    </div>

                    <!-- Inbound File View/Download Buttons -->
                    <div class="d-flex flex-wrap gap-2 mt-2 pt-2 border-top">
                      <a
                        v-if="inDoc.original_file_path"
                        :href="getViewOriginalUrl(inDoc.id)"
                        target="_blank"
                        class="btn btn-sm btn-outline-primary"
                      >
                        <i class="fas fa-eye mr-1"></i> មើលឯកសារចូលដើម
                      </a>
                      <a
                        v-if="inDoc.original_file_path"
                        :href="getOriginalDownloadUrl(inDoc.id)"
                        target="_blank"
                        class="btn btn-sm btn-outline-secondary"
                      >
                        <i class="fas fa-download mr-1"></i> ទាញយកច្បាប់ដើម
                      </a>
                      <a
                        v-if="inDoc.annotated_file_path"
                        :href="getViewAnnotatedUrl(inDoc.id)"
                        target="_blank"
                        class="btn btn-sm btn-outline-danger"
                      >
                        <i class="fas fa-file-signature mr-1"></i> មើលឯកសារមានចំណារ
                      </a>
                      <a
                        v-if="inDoc.annotated_file_path"
                        :href="getAnnotatedDownloadUrl(inDoc.id)"
                        target="_blank"
                        class="btn btn-sm btn-outline-secondary"
                      >
                        <i class="fas fa-download mr-1"></i> ទាញយកច្បាប់មានចំណារ
                      </a>
                    </div>
                  </div>

                  <!-- 2. Reference Note (កំណត់ត្រាឯកសារយោង) -->
                  <div v-if="currentViewDoc.reference_note" class="mb-3 p-3 rounded border bg-light">
                    <div class="font-weight-bold text-dark font-14 mb-1">
                      <i class="fas fa-quote-left text-info mr-1"></i> កំណត់ត្រាឯកសារយោង (Reference Note)
                    </div>
                    <div class="text-dark small font-weight-bold" style="white-space: pre-wrap;">
                      {{ formatReferenceText(currentViewDoc.reference_note) }}
                    </div>
                  </div>

                  <!-- 3. Scanned Attachment / Annex File (ឯកសារភ្ជាប់ Scan បន្ថែម ឬឧបសម្ព័ន្ធ) -->
                  <div v-if="currentViewDoc.file_path" class="p-3 rounded border bg-light">
                    <div class="font-weight-bold text-dark font-14 mb-2">
                      <i class="fas fa-file-pdf text-danger mr-1"></i> ឯកសារភ្ជាប់ Scan បន្ថែម ឬឧបសម្ព័ន្ធ (Attached Annex)
                    </div>
                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                      <div class="text-dark small">
                        <i class="fas fa-paperclip mr-1 text-muted"></i>
                        <strong>{{ currentViewDoc.file_name || 'ឯកសារឧបសម្ព័ន្ធ' }}</strong>
                      </div>
                      <div class="d-flex gap-2">
                        <a
                          :href="getOutboundFileViewUrl(currentViewDoc.id)"
                          target="_blank"
                          class="btn btn-sm btn-outline-primary"
                        >
                          <i class="fas fa-eye mr-1"></i> មើលឯកសារ (Preview)
                        </a>
                        <a
                          :href="getOutboundFileDownloadUrl(currentViewDoc.id)"
                          target="_blank"
                          class="btn btn-sm btn-primary"
                        >
                          <i class="fas fa-download mr-1"></i> ទាញយក (Download)
                        </a>
                      </div>
                    </div>
                  </div>

                  <!-- 4. Empty State Fallback -->
                  <div
                    v-if="getLinkedInboundDocs(currentViewDoc).length === 0 && !currentViewDoc.reference_note && !currentViewDoc.file_path"
                    class="text-center py-4 text-muted small"
                  >
                    <i class="fas fa-folder-open fa-2x mb-2 text-black-50 d-block"></i>
                    របាយការណ៍/លិខិតនេះពុំមានឯកសារយោង ឬឧបសម្ព័ន្ធភ្ជាប់ជាមួយឡើយ
                  </div>
                </div>
              </div>

              <!-- TAB 2: APPROVAL TIMELINE -->
              <div v-show="viewTab === 'timeline'">
                <div class="card border rounded-lg p-4 bg-white shadow-xs mx-auto" style="max-width: 900px;">
                  <div class="timeline m-0" v-if="currentViewDoc.approvals && currentViewDoc.approvals.length > 0">
                    <div v-for="app in currentViewDoc.approvals" :key="app.id" class="mb-3">
                      <i
                        class="fas"
                        :class="{
                          'fa-paper-plane bg-primary text-white': app.action === 'SUBMIT',
                          'fa-edit bg-warning text-dark': app.action === 'EDIT',
                          'fa-share bg-info text-white': app.action === 'FORWARD',
                          'fa-undo bg-danger text-white': app.action === 'RETURN',
                          'fa-check-circle bg-success text-white': app.action === 'DG_APPROVE',
                        }"
                      ></i>
                      <div class="timeline-item shadow-none border rounded">
                        <span class="time text-muted"><i class="fas fa-clock mr-1"></i>{{ formatDate(app.created_at) }}</span>
                        <h3 class="timeline-header font-14 font-weight-bold">
                          {{ app.user?.name_kh || app.user?.name }}
                          <span class="badge badge-light border ml-1">{{ app.user?.position?.title_kh || app.stage }}</span>
                          <span class="text-muted font-normal ml-1">បានអនុវត្តសកម្មភាព៖</span>
                          <span
                            class="badge ml-1 px-2 py-1"
                            :class="{
                              'badge-primary': app.action === 'SUBMIT',
                              'badge-warning text-dark': app.action === 'EDIT',
                              'badge-info': app.action === 'FORWARD',
                              'badge-danger': app.action === 'RETURN',
                              'badge-success': app.action === 'DG_APPROVE',
                            }"
                          >
                            {{ formatActionName(app.action) }}
                          </span>
                        </h3>
                        <div class="timeline-body font-13 text-dark">
                          {{ app.comment || 'ពុំមានចំណារបន្ថែម' }}
                          <div v-if="app.forwarded_to" class="mt-1 small text-muted">
                            <i class="fas fa-arrow-right text-primary mr-1"></i> ចារជូនបន្តទៅកាន់៖
                            <strong>{{ app.forwarded_to.name_kh || app.forwarded_to.name }}</strong>
                            ({{ app.forwarded_to.position?.title_kh || '' }})
                          </div>
                        </div>
                      </div>
                    </div>
                  </div>
                  <div v-else class="text-center py-5 text-muted">
                    <i class="fas fa-history fa-3x mb-2 d-block text-black-50"></i>
                    ពុំទាន់មានប្រវត្តិឆ្លងនៅឡើយ
                  </div>
                </div>
              </div>

              <!-- TAB 3: REVISIONS & DIFF VIEWER (ផ្ទៀងផ្ទាត់ចំណុចកែប្រែ) -->
              <div v-show="viewTab === 'revisions'">
                <!-- PDF MODE: PDF Revision History & Side-by-Side Compare -->
                <div
                  v-if="isPdfOutboundDoc(currentViewDoc)"
                  class="card border rounded-lg p-3 bg-white shadow-xs mx-auto mb-3"
                  style="max-width: 1200px;"
                >
                  <div v-if="viewPdfRevisions.length === 0" class="text-center py-4">
                    <i class="fas fa-file-pdf fa-3x text-danger mb-2 d-block"></i>
                    <h5 class="font-weight-bold text-dark">មិនទាន់មានប្រវត្តិកំណែឯកសារ PDF ច្រើនកំណែនៅឡើយទេ</h5>
                    <p class="text-muted small m-0">ពេលថ្នាក់ដឹកនាំគូសណែនាំបញ្ជូនត្រឡប់ ឬអ្នករៀបចំបង្ហោះ PDF កំណែថ្មី ប្រព័ន្ធនឹងរក្សាទុកគ្រប់កំណែនៅទីនេះសម្រាប់ផ្ទៀងផ្ទាត់។</p>
                  </div>
                  <div v-else>
                    <!-- PDF Compare Controls -->
                    <div class="d-flex flex-wrap justify-content-between align-items-end border-bottom pb-3 mb-3" style="gap: 10px;">
                      <div class="d-flex flex-wrap align-items-end" style="gap: 10px;">
                        <div>
                          <label class="small font-weight-bold text-danger d-block mb-1">
                            <i class="fas fa-undo mr-1"></i>កំណែមុន (ខាងឆ្វេង)៖
                          </label>
                          <select class="form-control form-control-sm font-weight-bold" v-model="selectedFromRevId" style="min-width: 260px;">
                            <option v-for="rev in viewPdfRevisions" :key="'pdf_from_' + rev.id" :value="rev.id">
                              #{{ rev.revision_number }} (ជុំទី {{ toKhmerNum(rev.round_number || 1) }}) • {{ getRevisionTypeBadge(rev).label }} — {{ rev.user?.name_kh || rev.user?.name }}
                            </option>
                          </select>
                        </div>
                        <div class="pb-1 text-muted"><i class="fas fa-exchange-alt"></i></div>
                        <div>
                          <label class="small font-weight-bold text-primary d-block mb-1">
                            <i class="fas fa-file-pdf mr-1"></i>កំណែថ្មី / ប្រៀបធៀប (ខាងស្តាំ)៖
                          </label>
                          <select class="form-control form-control-sm font-weight-bold" v-model="selectedToRevId" style="min-width: 260px;">
                            <option v-for="rev in viewPdfRevisions" :key="'pdf_to_' + rev.id" :value="rev.id">
                              #{{ rev.revision_number }} (ជុំទី {{ toKhmerNum(rev.round_number || 1) }}) • {{ getRevisionTypeBadge(rev).label }} — {{ rev.user?.name_kh || rev.user?.name }}
                            </option>
                          </select>
                        </div>
                      </div>
                      <button
                        type="button"
                        class="btn btn-sm btn-outline-primary font-weight-bold"
                        @click="loadPdfCompareBlobs"
                        :disabled="loadingPdfCompare"
                      >
                        <i class="fas fa-sync-alt mr-1" :class="{ 'fa-spin': loadingPdfCompare }"></i> ផ្ទុក PDF ប្រៀបធៀបឡើងវិញ
                      </button>
                    </div>

                    <!-- Side-by-Side PDF Preview Frames -->
                    <div v-if="loadingPdfCompare" class="text-center py-5 text-muted">
                      <div class="spinner-border text-primary mb-2" role="status"></div>
                      <div class="small">កំពុងផ្ទុកឯកសារ PDF សម្រាប់ផ្ទៀងផ្ទាត់...</div>
                    </div>
                    <div v-else class="row">
                      <div :class="fromRevision && toRevision && fromRevision.id !== toRevision.id ? 'col-lg-6 mb-3' : 'col-12 mb-3'">
                        <div class="card border h-100 mb-0">
                          <div class="card-header py-2 px-3 bg-light d-flex justify-content-between align-items-center flex-wrap" style="gap: 6px;">
                            <div class="small">
                              <span class="badge mr-1" :class="getRevisionTypeBadge(fromRevision).cls">{{ getRevisionTypeBadge(fromRevision).label }}</span>
                              <strong>កំណែ #{{ fromRevision?.revision_number }}</strong>
                              <span class="text-muted ml-1">(ជុំទី {{ toKhmerNum(fromRevision?.round_number || 1) }})</span>
                              <div class="text-muted" style="font-size: 11px;">
                                ដោយ {{ fromRevision?.user?.name_kh || fromRevision?.user?.name }} • {{ formatDate(fromRevision?.created_at) }}
                              </div>
                            </div>
                            <a
                              v-if="fromRevision?.file_path"
                              :href="getOutboundRevisionDownloadUrl(currentViewDoc.id, fromRevision.id)"
                              download
                              class="btn btn-xs btn-outline-secondary"
                              title="ទាញយក PDF កំណែនេះ"
                            >
                              <i class="fas fa-download mr-1"></i>ទាញយក
                            </a>
                          </div>
                          <div v-if="fromRevision?.change_summary" class="px-3 py-1 bg-white border-bottom small text-dark">
                            <i class="fas fa-comment-dots text-muted mr-1"></i>{{ fromRevision.change_summary }}
                          </div>
                          <div class="card-body p-0" style="height: 520px;">
                            <iframe v-if="pdfCompareLeftBlobUrl" :src="pdfCompareLeftBlobUrl" class="w-100 h-100 border-0" title="PDF កំណែមុន"></iframe>
                            <div v-else class="text-center py-5 text-muted small">មិនមានឯកសារ PDF សម្រាប់កំណែនេះ</div>
                          </div>
                        </div>
                      </div>

                      <div v-if="fromRevision && toRevision && fromRevision.id !== toRevision.id" class="col-lg-6 mb-3">
                        <div class="card border border-primary h-100 mb-0">
                          <div class="card-header py-2 px-3 bg-primary text-white d-flex justify-content-between align-items-center flex-wrap" style="gap: 6px;">
                            <div class="small">
                              <span class="badge badge-light text-primary mr-1">{{ getRevisionTypeBadge(toRevision).label }}</span>
                              <strong>កំណែ #{{ toRevision?.revision_number }}</strong>
                              <span class="ml-1" style="opacity: 0.9;">(ជុំទី {{ toKhmerNum(toRevision?.round_number || 1) }})</span>
                              <div style="font-size: 11px; opacity: 0.9;">
                                ដោយ {{ toRevision?.user?.name_kh || toRevision?.user?.name }} • {{ formatDate(toRevision?.created_at) }}
                              </div>
                            </div>
                            <a
                              v-if="toRevision?.file_path"
                              :href="getOutboundRevisionDownloadUrl(currentViewDoc.id, toRevision.id)"
                              download
                              class="btn btn-xs btn-light text-primary"
                              title="ទាញយក PDF កំណែនេះ"
                            >
                              <i class="fas fa-download mr-1"></i>ទាញយក
                            </a>
                          </div>
                          <div v-if="toRevision?.change_summary" class="px-3 py-1 bg-white border-bottom small text-dark">
                            <i class="fas fa-comment-dots text-primary mr-1"></i>{{ toRevision.change_summary }}
                          </div>
                          <div class="card-body p-0" style="height: 520px;">
                            <iframe v-if="pdfCompareRightBlobUrl" :src="pdfCompareRightBlobUrl" class="w-100 h-100 border-0" title="PDF កំណែថ្មី"></iframe>
                            <div v-else class="text-center py-5 text-muted small">មិនមានឯកសារ PDF សម្រាប់កំណែនេះ</div>
                          </div>
                        </div>
                      </div>
                    </div>

                    <!-- All PDF Revisions History Table -->
                    <div class="mt-2 pt-3 border-top">
                      <div class="font-weight-bold text-dark font-14 mb-2">
                        <i class="fas fa-history text-secondary mr-1"></i> បញ្ជីប្រវត្តិកំណែ PDF ទាំងអស់ ({{ viewPdfRevisions.length }} កំណែ)
                      </div>
                      <div class="table-responsive">
                        <table class="table table-sm table-hover border mb-0">
                          <thead class="bg-light text-muted small">
                            <tr>
                              <th style="width: 90px;" class="text-center">កំណែ / ជុំ</th>
                              <th style="width: 170px;">ប្រភេទកំណែ</th>
                              <th style="width: 170px;">អ្នកកែសម្រួល / ចំណារ</th>
                              <th style="width: 145px;">កាលបរិច្ឆេទ</th>
                              <th>សេចក្តីសង្ខេប</th>
                              <th style="width: 180px;" class="text-center">សកម្មភាព</th>
                            </tr>
                          </thead>
                          <tbody>
                            <tr
                              v-for="rev in viewPdfRevisions"
                              :key="'pdf_tbl_rev_' + rev.id"
                              :class="{ 'table-danger': rev.revision_type === 'RETURN_MARKUP', 'table-success': rev.revision_type === 'REVISED_UPLOAD' }"
                            >
                              <td class="text-center font-weight-bold">
                                <span class="badge badge-dark">#{{ rev.revision_number }}</span>
                                <small class="d-block text-muted">ជុំទី {{ toKhmerNum(rev.round_number || 1) }}</small>
                              </td>
                              <td>
                                <span class="badge" :class="getRevisionTypeBadge(rev).cls">
                                  {{ getRevisionTypeBadge(rev).label }}
                                </span>
                              </td>
                              <td class="font-weight-bold text-dark small">
                                {{ rev.user?.name_kh || rev.user?.name }}
                                <small class="d-block text-muted font-weight-normal">{{ rev.user?.position?.title_kh || 'មន្ត្រី' }}</small>
                              </td>
                              <td class="small text-muted">{{ formatDate(rev.created_at) }}</td>
                              <td class="small text-dark">{{ rev.change_summary || rev.file_name || '--' }}</td>
                              <td class="text-center">
                                <button
                                  type="button"
                                  class="btn btn-xs btn-outline-primary font-weight-bold mr-1"
                                  @click="openRefPdfPreview(currentViewDoc, rev.id)"
                                  title="បើកមើលឯកសារ PDF កំណែនេះពេញផ្ទាំង"
                                >
                                  <i class="fas fa-eye mr-1"></i>មើល PDF
                                </button>
                                <a
                                  :href="getOutboundRevisionDownloadUrl(currentViewDoc.id, rev.id)"
                                  download
                                  class="btn btn-xs btn-outline-secondary"
                                  title="ទាញយក PDF កំណែនេះ"
                                >
                                  <i class="fas fa-download"></i>
                                </a>
                              </td>
                            </tr>
                          </tbody>
                        </table>
                      </div>
                    </div>
                  </div>
                </div>

                <!-- WORD EDITOR MODE: Existing HTML Revisions & Diff Viewer -->
                <div v-else class="card border rounded-lg p-3 bg-white shadow-xs mx-auto mb-3" style="max-width: 1050px;">
                  <!-- No Revisions Alert -->
                  <div v-if="docRevisions.length <= 1" class="text-center py-4">
                    <i class="fas fa-info-circle fa-3x text-info mb-2 d-block"></i>
                    <h5 class="font-weight-bold text-dark">ឯកសារនេះមានត្រឹមតែ ១ កំណែដើម (Original Draft) ប៉ុណ្ណោះ</h5>
                    <p class="text-muted small m-0">ពុំទាន់មានការកែសម្រួលខ្លឹមសារពីថ្នាក់ដឹកនាំនៅឡើយទេ។ នៅពេលមានថ្នាក់លើចូលកែសម្រួល ប្រព័ន្ធនឹងរំលេចពណ៌បង្ហាញការកែប្រែនៅទីនេះ។</p>
                  </div>

                  <!-- Has Multiple Revisions: Show Diff Tools -->
                  <div v-else>
                    <!-- Controls Bar -->
                    <div class="d-flex flex-wrap justify-content-between align-items-center border-bottom pb-3 mb-3">
                      <div class="d-flex flex-wrap align-items-center">
                        <!-- From Revision Selector -->
                        <div class="mr-2 mb-1">
                          <label class="small font-weight-bold text-muted d-block mb-1">កំណែដើម / កំណែចាស់ (From)៖</label>
                          <select class="form-control form-control-sm font-weight-bold" v-model="selectedFromRevId" style="min-width: 220px;">
                            <option v-for="rev in docRevisions" :key="'from_' + rev.id" :value="rev.id">
                              កំណែទី {{ rev.revision_number }} - {{ rev.user?.name_kh || rev.user?.name }} ({{ formatDateShort(rev.created_at) }})
                            </option>
                          </select>
                        </div>

                        <div class="mr-2 mb-1 text-center align-self-end pb-1">
                          <i class="fas fa-arrow-right text-muted fa-lg"></i>
                        </div>

                        <!-- To Revision Selector -->
                        <div class="mr-3 mb-1">
                          <label class="small font-weight-bold text-muted d-block mb-1">កំណែថ្មី / កំណែប្រៀបធៀប (To)៖</label>
                          <select class="form-control form-control-sm font-weight-bold" v-model="selectedToRevId" style="min-width: 220px;">
                            <option v-for="rev in docRevisions" :key="'to_' + rev.id" :value="rev.id">
                              កំណែទី {{ rev.revision_number }} - {{ rev.user?.name_kh || rev.user?.name }} ({{ formatDateShort(rev.created_at) }})
                            </option>
                          </select>
                        </div>
                      </div>

                      <!-- Diff View Mode Toggle & Legend -->
                      <div class="d-flex align-items-center flex-wrap mb-1">
                        <div class="btn-group btn-group-sm mr-3">
                          <button
                            type="button"
                            class="btn font-weight-bold"
                            :class="diffMode === 'inline' ? 'btn-primary' : 'btn-outline-secondary'"
                            @click="diffMode = 'inline'"
                            title="បង្ហាញពណ៌រំលេចបន្ថែម និងលុបផ្ទាល់ក្នុងឯកសារ"
                          >
                            <i class="fas fa-stream mr-1"></i> រំលេចផ្ទាល់ (Inline Diff)
                          </button>
                          <button
                            type="button"
                            class="btn font-weight-bold"
                            :class="diffMode === 'split' ? 'btn-primary' : 'btn-outline-secondary'"
                            @click="diffMode = 'split'"
                            title="មើលផ្ទឹមសងខាង"
                          >
                            <i class="fas fa-columns mr-1"></i> ផ្ទឹមសងខាង (Side-by-Side)
                          </button>
                        </div>

                        <!-- Color Legend -->
                        <div class="d-inline-flex align-items-center small font-weight-bold">
                          <span class="badge badge-success px-2 py-1 mr-2" style="background-color: #d1e7dd; color: #0f5132; border: 1px solid #badbcc;">
                            <i class="fas fa-plus mr-1"></i> បន្ថែមថ្មី
                          </span>
                          <span class="badge badge-danger px-2 py-1" style="background-color: #f8d7da; color: #842029; border: 1px solid #f5c2c7;">
                            <i class="fas fa-minus mr-1"></i> លុបចេញ
                          </span>
                        </div>
                      </div>
                    </div>

                    <!-- Change Details Banner -->
                    <div class="alert alert-light border rounded-lg p-3 mb-3 d-flex justify-content-between align-items-center" v-if="toRevision">
                      <div>
                        <div class="font-weight-bold text-dark font-14">
                          <i class="fas fa-user-edit text-primary mr-1"></i>
                          កែសម្រួលដោយ៖ <strong>{{ toRevision.user?.name_kh || toRevision.user?.name }}</strong>
                          <span class="badge badge-info ml-1">{{ toRevision.user?.position?.title_kh || 'ថ្នាក់ដឹកនាំ' }}</span>
                          <span class="text-muted ml-2 font-normal">({{ formatDate(toRevision.created_at) }})</span>
                        </div>
                        <div class="small text-muted mt-1" v-if="toRevision.change_summary">
                          <i class="fas fa-quote-left mr-1 text-black-50"></i>
                          សេចក្តីសង្ខេប៖ <strong>{{ toRevision.change_summary }}</strong>
                        </div>
                      </div>
                      <div>
                        <span class="badge badge-warning px-3 py-2 font-13 font-weight-bold">
                          កំណែទី {{ toRevision.revision_number }}
                        </span>
                      </div>
                    </div>

                    <!-- Diff 1: Title Diff (if changed) -->
                    <div class="card border rounded p-3 mb-3 bg-light" v-if="diffTitle && fromRevision?.title !== toRevision?.title">
                      <div class="small font-weight-bold text-muted mb-1">
                        <i class="fas fa-heading mr-1 text-primary"></i> ការកែប្រែកម្មវត្ថុ (Subject / Title Change)៖
                      </div>
                      <div class="font-15 font-weight-bold p-2 bg-white border rounded" v-html="diffTitle"></div>
                    </div>

                    <!-- Diff 2: Reference Diff (if changed) -->
                    <div class="card border rounded p-3 mb-3 bg-light" v-if="diffReference && fromRevision?.reference_note !== toRevision?.reference_note">
                      <div class="small font-weight-bold text-muted mb-1">
                        <i class="fas fa-quote-right mr-1 text-info"></i> ការកែប្រែយោង (Reference Note Change)៖
                      </div>
                      <div class="font-14 p-2 bg-white border rounded" v-html="diffReference"></div>
                    </div>

                    <!-- Diff 3: Content Body Diff -->
                    <div class="mb-3">
                      <div class="small font-weight-bold text-muted mb-2">
                        <i class="fas fa-file-alt mr-1 text-primary"></i> ខ្លឹមសារលម្អិតដែលបានកែសម្រួល (Content Diff)៖
                      </div>

                      <!-- Mode A: Inline Diff -->
                      <div v-if="diffMode === 'inline'" class="document-paper-preview bg-white shadow-sm p-4 rounded border" style="min-height: 450px; line-height: 1.8;">
                        <div v-html="diffContent || '<em class=\'text-muted\'>ពុំមានការកែប្រែខ្លឹមសារ</em>'"></div>
                      </div>

                      <!-- Mode B: Side-by-Side Split Diff -->
                      <div v-else class="row">
                        <!-- Left: Old Revision -->
                        <div class="col-md-6 mb-2">
                          <div class="card border h-100 shadow-none">
                            <div class="card-header bg-light py-2 px-3 font-weight-bold text-muted small d-flex justify-content-between">
                              <span>កំណែទី {{ fromRevision?.revision_number }} (ចាស់)</span>
                              <span>{{ fromRevision?.user?.name_kh || fromRevision?.user?.name }}</span>
                            </div>
                            <div class="card-body p-3 font-14" style="max-height: 500px; overflow-y: auto;" v-html="fromRevision?.content || ''"></div>
                          </div>
                        </div>

                        <!-- Right: New Revision -->
                        <div class="col-md-6 mb-2">
                          <div class="card border border-primary h-100 shadow-none">
                            <div class="card-header bg-primary text-white py-2 px-3 font-weight-bold small d-flex justify-content-between">
                              <span>កំណែទី {{ toRevision?.revision_number }} (ថ្មី)</span>
                              <span>{{ toRevision?.user?.name_kh || toRevision?.user?.name }}</span>
                            </div>
                            <div class="card-body p-3 font-14" style="max-height: 500px; overflow-y: auto;" v-html="toRevision?.content || ''"></div>
                          </div>
                        </div>
                      </div>
                    </div>

                    <!-- All Revisions History Table -->
                    <div class="mt-4 pt-3 border-top">
                      <div class="font-weight-bold text-dark font-14 mb-2">
                        <i class="fas fa-history text-secondary mr-1"></i> បញ្ជីប្រវត្តិកំណែទាំងអស់ (All Revision History)
                      </div>
                      <div class="table-responsive">
                        <table class="table table-sm table-hover border">
                          <thead class="bg-light text-muted small">
                            <tr>
                              <th style="width: 80px;" class="text-center">កំណែ</th>
                              <th style="width: 180px;">អ្នកកែសម្រួល</th>
                              <th style="width: 160px;">កាលបរិច្ឆេទ</th>
                              <th>សេចក្តីសង្ខេបនៃការកែប្រែ</th>
                              <th style="width: 140px;" class="text-center">សកម្មភាព</th>
                            </tr>
                          </thead>
                          <tbody>
                            <tr v-for="rev in docRevisions" :key="'tbl_rev_' + rev.id" :class="{ 'table-warning': rev.id === toRevision?.id }">
                              <td class="text-center font-weight-bold">
                                <span class="badge badge-dark">#{{ rev.revision_number }}</span>
                              </td>
                              <td class="font-weight-bold text-dark">
                                {{ rev.user?.name_kh || rev.user?.name }}
                                <small class="d-block text-muted">{{ rev.user?.position?.title_kh || 'មន្ត្រី' }}</small>
                              </td>
                              <td class="small text-muted">{{ formatDate(rev.created_at) }}</td>
                              <td class="small text-dark">{{ rev.change_summary || '--' }}</td>
                              <td class="text-center">
                                <button
                                  type="button"
                                  class="btn btn-xs btn-outline-primary font-weight-bold"
                                  @click="selectRevisionForCompare(rev)"
                                  title="ជ្រើសរើសកំណែនេះដើម្បីប្រៀបធៀប"
                                >
                                  <i class="fas fa-check mr-1"></i> ផ្ទៀងផ្ទាត់
                                </button>
                              </td>
                            </tr>
                          </tbody>
                        </table>
                      </div>
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <div class="modal-footer bg-light py-2 px-4 d-flex justify-content-between align-items-center flex-shrink-0">
              <div>
                <button
                  v-if="currentViewDoc && canDelete(currentViewDoc)"
                  type="button"
                  class="btn btn-outline-danger btn-sm font-weight-bold"
                  @click="deleteAction(currentViewDoc)"
                  :title="deleteButtonLabel(currentViewDoc)"
                >
                  <i class="fas fa-trash mr-1"></i> {{ deleteButtonLabel(currentViewDoc) }}
                </button>
                <button
                  v-if="currentViewDoc && canEdit(currentViewDoc)"
                  type="button"
                  class="btn btn-outline-primary btn-sm font-weight-bold ml-2"
                  @click="editFromViewModal(currentViewDoc)"
                >
                  <i class="fas fa-edit mr-1"></i> កែសម្រួល
                </button>
              </div>
              <button type="button" class="btn btn-secondary px-4" @click="showViewModal = false">
                បិទ
              </button>
            </div>
          </div>
        </div>
      </div>
    </Teleport>

    <!-- Reference PDF Revision Preview Modal (standalone overlay above Review/Edit/Detail modals) -->
    <Teleport to="body">
      <div class="custom-modal-backdrop" v-if="showRefPdfModal && refPdfDoc" style="z-index: 1090;">
        <div class="modal-dialog modal-dialog-centered my-auto" style="width: 94vw; max-width: 1120px;">
          <div class="modal-content shadow-2xl border-0 rounded-lg overflow-hidden d-flex flex-column font-khmer" style="height: 90vh;">
            <div class="modal-header bg-danger text-white py-2 px-4 d-flex justify-content-between align-items-center flex-shrink-0">
              <h5 class="modal-title font-weight-bold mb-0 font-15">
                <i class="fas fa-file-pdf mr-2"></i>
                មើលឯកសារ PDF កំណែមុន (ប្រវត្តិឯកសារ)
                <span v-if="selectedRefPdfRevision" class="badge badge-light text-danger ml-2 font-12">
                  កំណែ #{{ selectedRefPdfRevision.revision_number }} • ជុំទី {{ toKhmerNum(selectedRefPdfRevision.round_number || 1) }}
                </span>
              </h5>
              <button type="button" class="close text-white" @click="closeRefPdfModal">
                <span>&times;</span>
              </button>
            </div>

            <!-- Revision Selector & Summary Bar -->
            <div class="bg-light border-bottom px-4 py-2 d-flex align-items-center justify-content-between flex-wrap flex-shrink-0" style="gap: 8px;">
              <div class="d-flex align-items-center flex-wrap" style="gap: 8px;">
                <label class="small font-weight-bold text-dark mb-0">
                  <i class="fas fa-history text-danger mr-1"></i>ជ្រើសកំណែ PDF៖
                </label>
                <select
                  v-if="refPdfRevisions.length > 0"
                  class="form-control form-control-sm font-weight-bold font-khmer"
                  style="width: auto; min-width: 300px;"
                  v-model="selectedRefPdfRevId"
                  @change="onRefPdfRevChange"
                >
                  <option v-for="rev in refPdfRevisions" :key="'ref_opt_' + rev.id" :value="rev.id">
                    #{{ rev.revision_number }} (ជុំទី {{ toKhmerNum(rev.round_number || 1) }}) • {{ getRevisionTypeBadge(rev).label }} — {{ rev.user?.name_kh || rev.user?.name }} ({{ formatDateShort(rev.created_at) }})
                  </option>
                </select>
                <span v-if="selectedRefPdfRevision" class="badge" :class="getRevisionTypeBadge(selectedRefPdfRevision).cls">
                  {{ getRevisionTypeBadge(selectedRefPdfRevision).label }}
                </span>
              </div>
              <a
                :href="selectedRefPdfRevId ? getOutboundRevisionDownloadUrl(refPdfDoc.id, selectedRefPdfRevId) : getOutboundFileDownloadUrl(refPdfDoc.id)"
                download
                class="btn btn-xs btn-outline-danger font-weight-bold"
              >
                <i class="fas fa-download mr-1"></i> ទាញយក PDF នេះ
              </a>
            </div>

            <!-- Revision Note / Leader Feedback -->
            <div
              v-if="selectedRefPdfRevision?.change_summary"
              class="px-4 py-2 bg-white border-bottom small text-dark flex-shrink-0"
            >
              <strong class="text-danger">
                <i class="fas fa-comment-dots mr-1"></i>
                {{ selectedRefPdfRevision.user?.name_kh || selectedRefPdfRevision.user?.name }}
                <span v-if="selectedRefPdfRevision.user?.position?.title_kh" class="text-muted font-weight-normal">
                  ({{ selectedRefPdfRevision.user.position.title_kh }})
                </span>៖
              </strong>
              <span class="ml-1">{{ selectedRefPdfRevision.change_summary }}</span>
              <span class="text-muted ml-2">({{ formatDate(selectedRefPdfRevision.created_at) }})</span>
            </div>

            <!-- PDF Viewer Body -->
            <div class="modal-body p-0 bg-dark flex-grow-1 position-relative">
              <div v-if="loadingRefPdf" class="d-flex flex-column align-items-center justify-content-center h-100 text-white">
                <div class="spinner-border text-light mb-2" role="status"></div>
                <div class="small">កំពុងផ្ទុកឯកសារ PDF កំណែមុន...</div>
              </div>
              <iframe
                v-else-if="refPdfBlobUrl"
                :src="refPdfBlobUrl"
                class="w-100 h-100 border-0 bg-white"
                title="មើលឯកសារ PDF កំណែមុន"
              ></iframe>
              <div v-else class="d-flex flex-column align-items-center justify-content-center h-100 text-white p-4 text-center">
                <i class="fas fa-exclamation-triangle fa-2x text-warning mb-2"></i>
                <div>មិនអាចបង្ហាញឯកសារ PDF ផ្ទាល់បានឡើយ</div>
                <a
                  :href="selectedRefPdfRevId ? getOutboundRevisionDownloadUrl(refPdfDoc.id, selectedRefPdfRevId) : getOutboundFileDownloadUrl(refPdfDoc.id)"
                  download
                  class="btn btn-sm btn-light text-danger font-weight-bold mt-2"
                >
                  <i class="fas fa-download mr-1"></i> ចុចទីនេះដើម្បីទាញយក PDF
                </a>
              </div>
            </div>

            <div class="modal-footer bg-light py-2 px-4 justify-content-end flex-shrink-0">
              <button type="button" class="btn btn-secondary px-4" @click="closeRefPdfModal">
                បិទផ្ទាំង
              </button>
            </div>
          </div>
        </div>
      </div>
    </Teleport>

    <!-- Reviewer / Drafter Signature Modal -->
    <Teleport to="body">
      <SignatureModal v-model:show="showReviewSignatureModal" @saved="onSignatureSaved" />
    </Teleport>
  </div>
</template>

<script setup>
import { ref, reactive, computed, watch, onMounted, onUnmounted, nextTick } from 'vue';
import { useRoute } from 'vue-router';
import axios from 'axios';
import Swal from 'sweetalert2';
import { useUserStore } from '@/stores/user';
import SignatureModal from '@/components/common/SignatureModal.vue';
import PdfAnnotator from '@/components/common/PdfAnnotator.vue';
import WordEditor from '@/components/common/WordEditor.vue';
import { renderDiffHtml } from '@/utils/diffHelper';
import { DOC_CSS, extractDocNumberPrefix, renderPagesHtml, openPrintPagesWindow, computePageBreakTops, buildTemplate, DEFAULT_PAGE1_FOOTER_HTML } from '@/utils/letterComposer';

// គំរូ Footer ទំព័រទី ១ (Page 1 Footer)
const defaultFooterHtml = ref(DEFAULT_PAGE1_FOOTER_HTML);
import {
  apiGetOutboundOptions,
  apiSearchOutboundInboundOptions,
  apiGetOutboundDocuments,
  apiGetOutboundDocument,
  apiCreateOutboundDocument,
  apiUpdateOutboundDocument,
  apiUpdateOutboundContent,
  apiReviewOutboundAction,
  apiRecallOutboundDocument,
  apiDeleteOutboundDocument,
  apiSaveMyQuickPhrase,
  apiDeleteMyQuickPhrase,
  getOutboundFileDownloadUrl,
  getOutboundFileViewUrl,
  getOutboundRevisionViewFileUrl,
  getOutboundRevisionDownloadUrl,
} from '@/functions/api/outboundDocument';
import {
  getViewOriginalUrl,
  getViewAnnotatedUrl,
  getOriginalDownloadUrl,
  getAnnotatedDownloadUrl,
} from '@/functions/api/inboundDocument';
import {
  getShortKhmerDateString,
  generateDraggableOpinionBoxHtml,
  embedOpinionBoxIntoHtml,
  getOpinionSlotKeyByLevel,
  setupDraggableOpinionBoxes,
  serializeCleanOpinionHtml,
  setBoxScaleRatio,
} from '@/utils/opinionBoxHelper';

const userStore = useUserStore();
const route = useRoute();

const activeTab = ref('all'); // all, doing, in_progress, complete
const loading = ref(false);
const documents = ref([]);
const stats = reactive({ all: 0, doing: 0, in_progress: 0, complete: 0 });

const pagination = reactive({
  current_page: 1,
  last_page: 1,
  per_page: 15,
  total: 0,
});

const filters = reactive({
  search: '',
  response_type: '',
  from_date: '',
});

const isAdmin = computed(() => (userStore.level || '').toUpperCase() === 'ADMIN');

const options = reactive({
  inbound_documents: [],
  recipients: [],
  departments: [],
  next_numbers: {},
  next_numbers_by_dept: {},
  latest_numbers: {},
  latest_numbers_by_dept: {},
});

const myDeptLatestNumbers = computed(() => {
  const deptId = userStore.department_id || 1;
  return options.latest_numbers_by_dept?.[deptId] || options.latest_numbers || {};
});

const currentLatestDocNumberInfo = computed(() => {
  const deptId = form.department_id || userStore.department_id || 1;
  const type = form.response_type || 'REPORT';
  return options.latest_numbers_by_dept?.[deptId]?.[type] || options.latest_numbers?.[type] || null;
});

const isFormDocNumberDuplicateOfLatest = computed(() => {
  const current = (form.response_number || '').trim();
  const latest = (currentLatestDocNumberInfo.value?.latest_number || '').trim();
  if (!current || !latest) return false;
  if (isEditing.value && (currentEditingDoc.value?.response_number || '').trim() === current) {
    return false;
  }
  return current === latest;
});

const reviewLatestDocNumberInfo = computed(() => {
  const doc = currentReviewDoc.value;
  const deptId = doc?.department_id || doc?.issuing_unit_id || userStore.department_id || 1;
  const type = doc?.response_type || 'REPORT';
  return options.latest_numbers_by_dept?.[deptId]?.[type] || options.latest_numbers?.[type] || null;
});

// Modals
const showCreateModal = ref(false);
const isEditing = ref(false);
const editingDocId = ref(null);
const currentEditingDoc = ref(null);
const currentEditingApprovals = ref([]);
const isApproverEditing = ref(false);
const submitting = ref(false);
const selectedFile = ref(null);
const selectedFileName = ref('');
const createMode = ref('PDF_UPLOAD'); // 'PDF_UPLOAD' (default) | 'EDITOR'
const selectedFilePreviewUrl = ref('');
const createPdfAnnotatorRef = ref(null);
const reviewPdfAnnotatorRef = ref(null);
const viewPdfBlobUrl = ref('');
const loadingViewPdf = ref(false);
const activeViewPdfRevId = ref(null); // null = latest active PDF; number = specific archived revision ID

// Reference PDF Preview Modal (for viewing previous leader-marked-up PDF without disturbing active PdfAnnotator)
const showRefPdfModal = ref(false);
const refPdfDoc = ref(null);
const selectedRefPdfRevId = ref(null);
const refPdfBlobUrl = ref('');
const loadingRefPdf = ref(false);

// Side-by-Side PDF Compare in Detail Modal -> Revisions Tab
const pdfCompareLeftBlobUrl = ref('');
const pdfCompareRightBlobUrl = ref('');
const loadingPdfCompare = ref(false);

const onSignatureSaved = () => {
  createPdfAnnotatorRef.value?.reloadSignature?.();
  reviewPdfAnnotatorRef.value?.reloadSignature?.();
};

const isPdfOutboundDoc = (doc) => {
  if (!doc) return false;
  return Number(doc.format_version) === 3 || (!doc.content && Boolean(doc.file_path));
};

const getPdfRevisions = (doc) => {
  if (!doc || !Array.isArray(doc.revisions)) return [];
  return [...doc.revisions]
    .filter((r) => Boolean(r.file_path))
    .sort((a, b) => Number(a.revision_number) - Number(b.revision_number));
};

const getLatestReturnPdfRevision = (doc) => {
  const pdfRevs = getPdfRevisions(doc);
  if (!pdfRevs.length) return null;
  for (let i = pdfRevs.length - 1; i >= 0; i--) {
    if (pdfRevs[i].revision_type === 'RETURN_MARKUP') {
      return pdfRevs[i];
    }
  }
  // Fallback: if multiple PDF revisions exist, pick the previous revision before the current active one
  if (pdfRevs.length >= 2) {
    return pdfRevs[pdfRevs.length - 2];
  }
  return null;
};

const getRevisionTypeBadge = (rev) => {
  switch (rev?.revision_type) {
    case 'RETURN_MARKUP':
      return { label: 'គំនូសណែនាំបញ្ជូនត្រឡប់', cls: 'badge-danger' };
    case 'REVISED_UPLOAD':
      return { label: 'កំណែកែសម្រួលថ្មី', cls: 'badge-success' };
    case 'LEADER_ANNOTATION':
      return { label: 'ចំណារថ្នាក់ដឹកនាំ', cls: 'badge-primary' };
    case 'INITIAL':
      return { label: 'កំណែដើម', cls: 'badge-secondary' };
    default:
      return { label: 'កែសម្រួលខ្លឹមសារ', cls: 'badge-info' };
  }
};

const getInitialSubmitApproval = (doc) => {
  if (!doc || !Array.isArray(doc.approvals)) return null;
  const drafterId = Number(doc.drafted_by || 0);
  const submits = doc.approvals.filter(
    (a) => a.action === 'SUBMIT' && a.forwarded_to_id && (!drafterId || Number(a.user_id) === drafterId)
  );
  if (submits.length > 0) {
    return submits[0];
  }
  return doc.approvals.find((a) => a.forwarded_to_id) || null;
};

const clearSelectedFilePreviewUrl = () => {
  if (selectedFilePreviewUrl.value && selectedFilePreviewUrl.value.startsWith('blob:')) {
    URL.revokeObjectURL(selectedFilePreviewUrl.value);
  }
  selectedFilePreviewUrl.value = '';
};

const clearViewPdfBlobUrl = () => {
  if (viewPdfBlobUrl.value && viewPdfBlobUrl.value.startsWith('blob:')) {
    URL.revokeObjectURL(viewPdfBlobUrl.value);
  }
  viewPdfBlobUrl.value = '';
};

const clearRefPdfBlobUrl = () => {
  if (refPdfBlobUrl.value && refPdfBlobUrl.value.startsWith('blob:')) {
    URL.revokeObjectURL(refPdfBlobUrl.value);
  }
  refPdfBlobUrl.value = '';
};

const clearPdfCompareBlobUrls = () => {
  if (pdfCompareLeftBlobUrl.value && pdfCompareLeftBlobUrl.value.startsWith('blob:')) {
    URL.revokeObjectURL(pdfCompareLeftBlobUrl.value);
  }
  if (pdfCompareRightBlobUrl.value && pdfCompareRightBlobUrl.value.startsWith('blob:')) {
    URL.revokeObjectURL(pdfCompareRightBlobUrl.value);
  }
  pdfCompareLeftBlobUrl.value = '';
  pdfCompareRightBlobUrl.value = '';
};

const loadViewPdfBlob = async (docId, target = 'view', revisionId = null) => {
  if (!docId) return;
  if (target === 'view') {
    clearViewPdfBlobUrl();
    loadingViewPdf.value = true;
    activeViewPdfRevId.value = revisionId ? Number(revisionId) : null;
  } else {
    clearSelectedFilePreviewUrl();
  }
  try {
    const url = revisionId
      ? getOutboundRevisionViewFileUrl(docId, revisionId)
      : getOutboundFileViewUrl(docId);
    const res = await axios.get(url, { responseType: 'blob' });
    const mime = res.headers?.['content-type'] || 'application/pdf';
    const blobUrl = URL.createObjectURL(new Blob([res.data], { type: mime }));
    if (target === 'view') {
      viewPdfBlobUrl.value = blobUrl;
    } else {
      selectedFilePreviewUrl.value = blobUrl;
    }
  } catch (e) {
    console.error('Failed to load outbound PDF blob:', e);
  } finally {
    if (target === 'view') {
      loadingViewPdf.value = false;
    }
  }
};

const refPdfRevisions = computed(() => getPdfRevisions(refPdfDoc.value));
const selectedRefPdfRevision = computed(() => {
  if (!refPdfRevisions.value.length) return null;
  return refPdfRevisions.value.find((r) => Number(r.id) === Number(selectedRefPdfRevId.value))
    || refPdfRevisions.value[refPdfRevisions.value.length - 1];
});

const loadRefPdfBlob = async (docId, revId = null) => {
  if (!docId) return;
  clearRefPdfBlobUrl();
  loadingRefPdf.value = true;
  try {
    const url = revId
      ? getOutboundRevisionViewFileUrl(docId, revId)
      : getOutboundFileViewUrl(docId);
    const res = await axios.get(url, { responseType: 'blob' });
    const mime = res.headers?.['content-type'] || 'application/pdf';
    refPdfBlobUrl.value = URL.createObjectURL(new Blob([res.data], { type: mime }));
  } catch (e) {
    console.error('Failed to load reference PDF revision blob:', e);
  } finally {
    loadingRefPdf.value = false;
  }
};

const openRefPdfPreview = async (doc, preferredRevId = null) => {
  if (!doc) return;
  refPdfDoc.value = doc;
  const pdfRevs = getPdfRevisions(doc);
  let targetRevId = preferredRevId ? Number(preferredRevId) : null;
  if (!targetRevId && pdfRevs.length > 0) {
    const retRev = getLatestReturnPdfRevision(doc);
    targetRevId = retRev ? Number(retRev.id) : Number(pdfRevs[pdfRevs.length - 1].id);
  }
  selectedRefPdfRevId.value = targetRevId;
  showRefPdfModal.value = true;
  await loadRefPdfBlob(doc.id, targetRevId);
};

const closeRefPdfModal = () => {
  showRefPdfModal.value = false;
  clearRefPdfBlobUrl();
};

const onRefPdfRevChange = () => {
  if (refPdfDoc.value && selectedRefPdfRevId.value) {
    loadRefPdfBlob(refPdfDoc.value.id, selectedRefPdfRevId.value);
  }
};

const loadPdfCompareBlobs = async () => {
  if (!currentViewDoc.value || !isPdfOutboundDoc(currentViewDoc.value)) return;
  const fromRev = fromRevision.value;
  const toRev = toRevision.value;
  clearPdfCompareBlobUrls();
  if (!fromRev?.file_path && !toRev?.file_path) return;
  loadingPdfCompare.value = true;
  try {
    const fetchBlob = async (rev) => {
      if (!rev || !rev.file_path) return '';
      const res = await axios.get(getOutboundRevisionViewFileUrl(currentViewDoc.value.id, rev.id), { responseType: 'blob' });
      const mime = res.headers?.['content-type'] || 'application/pdf';
      return URL.createObjectURL(new Blob([res.data], { type: mime }));
    };
    const [leftUrl, rightUrl] = await Promise.all([
      fetchBlob(fromRev),
      toRev && fromRev && Number(toRev.id) === Number(fromRev.id) ? Promise.resolve('') : fetchBlob(toRev),
    ]);
    pdfCompareLeftBlobUrl.value = leftUrl;
    pdfCompareRightBlobUrl.value = rightUrl || leftUrl;
  } catch (e) {
    console.error('Failed to load PDF compare blobs:', e);
  } finally {
    loadingPdfCompare.value = false;
  }
};

const form = reactive({
  inbound_document_id: null,
  inbound_document_ids: [],
  department_id: null,
  response_type: 'REPORT',
  response_number: '',
  title: '',
  header_organization: '',
  reference_note: '',
  content: '',
  sign_title: '',
  sign_name: '',
  forwarded_to_id: '',
  comment: '',
  change_summary: '',
  file_name: '',
  attached_letters: [],
});

const selectedDepartment = computed(() => {
  const deptId = form.department_id || userStore.department_id || 1;
  return options.departments?.find((d) => Number(d.id) === Number(deptId)) || userStore.department || null;
});

const selectedDepartmentName = computed(() => {
  return selectedDepartment.value?.name_kh || userStore.department?.name_kh || 'និយ័តករបរធនបាលកិច្ច';
});

const selectedDepartmentAbbr = computed(() => {
  return selectedDepartment.value?.abbreviation_kh || userStore.department?.abbreviation_kh || '';
});

const drafterPositionLevel = computed(() => {
  if (isEditing.value && currentEditingDoc.value?.drafted_by_user?.position?.level != null) {
    return Number(currentEditingDoc.value.drafted_by_user.position.level);
  }
  return userStore.position?.level != null ? Number(userStore.position.level) : 99;
});

const activeDocTab = ref('MAIN');
const activeViewTab = ref('ALL');

const activeEditorContent = computed({
  get() {
    if (activeDocTab.value.startsWith('ATTACHED_')) {
      const idx = Number(activeDocTab.value.replace('ATTACHED_', ''));
      return form.attached_letters?.[idx]?.content || '';
    }
    return form.content || '';
  },
  set(val) {
    if (activeDocTab.value.startsWith('ATTACHED_')) {
      const idx = Number(activeDocTab.value.replace('ATTACHED_', ''));
      if (form.attached_letters?.[idx]) {
        form.attached_letters[idx].content = val;
      }
    } else {
      form.content = val;
    }
  }
});

const activeEditorDocType = computed(() => {
  if (activeDocTab.value.startsWith('ATTACHED_')) {
    return 'LETTER';
  }
  return form.response_type;
});

const activeEditorApprovals = computed(() => {
  if (activeDocTab.value.startsWith('ATTACHED_')) {
    return [];
  }
  return currentEditingApprovals.value;
});

const canEditDocumentNumber = computed(() => {
  if (!isEditing.value) return true;
  if (currentEditingDoc.value?.can_edit_number !== undefined) {
    return !!currentEditingDoc.value.can_edit_number;
  }
  const myLevel = userStore.position?.level != null ? Number(userStore.position.level) : 99;
  const isAdmin = (userStore.level || '').toUpperCase() === 'ADMIN';
  if (isAdmin || myLevel <= 4) return true;
  const doc = currentEditingDoc.value;
  if (!doc) return true;
  const hasDirectorApproval = (doc.approvals || []).some(
    (app) => app.user?.position?.level != null && Number(app.user.position.level) <= 4
  );
  const stagePassed = ['LEADERSHIP', 'DG'].includes(doc.current_stage) || doc.status === 'APPROVED_BY_DG';
  return !(hasDirectorApproval || stagePassed);
});

const addAttachedLetter = () => {
  if (!form.attached_letters) form.attached_letters = [];
  const nextNum = form.attached_letters.length + 1;
  const initialHtml = buildTemplate('LETTER', {
    organizationName: form.header_organization || 'និយ័តករបរធនបាលកិច្ច',
    abbr: userStore.department?.abbreviation_kh || '',
    logoUrl: '/logo.png',
    variant: 'standard',
    dgName: 'សុខ ដារ៉ា',
  });
  form.attached_letters.push({
    id: null,
    title: `លិខិតភ្ជាប់ទី ${toKhmerNum(nextNum)}`,
    content: initialHtml,
    response_type: 'LETTER',
  });
  activeDocTab.value = `ATTACHED_${form.attached_letters.length - 1}`;
};

const removeAttachedLetter = async (idx) => {
  const att = form.attached_letters[idx];
  const result = await Swal.fire({
    title: 'លុបលិខិតភ្ជាប់នេះ?',
    text: `តើអ្នកពិតជាចង់លុប «${att?.title || 'លិខិតភ្ជាប់'}» នេះមែនទេ?`,
    icon: 'warning',
    showCancelButton: true,
    confirmButtonText: 'បាទ/ចាស លុប',
    cancelButtonText: 'បោះបង់',
  });
  if (!result.isConfirmed) return;
  form.attached_letters.splice(idx, 1);
  if (activeDocTab.value === `ATTACHED_${idx}` || !form.attached_letters[idx]) {
    activeDocTab.value = 'MAIN';
  }
};

// Review Modal
const showReviewModal = ref(false);
const showReviewSignatureModal = ref(false);
const currentReviewDoc = ref(null);
const submittingReview = ref(false);
const reviewStep = ref('form'); // 'form' | 'position'
const reviewWorkingHtml = ref('');
const reviewPositionPaperRef = ref(null);
let cleanupReviewDraggable = null;
const reviewForm = reactive({
  action: 'FORWARD', // FORWARD, RETURN, DG_APPROVE
  forwarded_to_id: '',
  return_to_user_id: '',
  response_number: '',
  comment: '',
  embed_into_document: true,
  placement: 'AUTO',
  sign_date: '',
});

const getLatestReturnApproval = (doc) => {
  const list = doc?.approvals || [];
  for (let i = list.length - 1; i >= 0; i--) {
    if (list[i]?.action === 'RETURN') return list[i];
  }
  return null;
};

const returnTargetCandidates = computed(() => {
  const doc = currentReviewDoc.value;
  if (!doc) return [];
  const myId = Number(userStore.id);
  const rawLevel = userStore.position?.level ?? userStore.user?.position?.level;
  const myLevel = rawLevel !== undefined && rawLevel !== null ? Number(rawLevel) : 99;
  const map = new Map();

  // 1. Original drafter is always the primary default candidate
  if (doc.drafted_by && Number(doc.drafted_by) !== myId) {
    const dUser = doc.drafted_by_user;
    map.set(Number(doc.drafted_by), {
      id: Number(doc.drafted_by),
      name: dUser?.name_kh || dUser?.name || 'អ្នករៀបចំដើម',
      roleLabel: `អ្នករៀបចំដើម${dUser?.position?.title_kh ? ' · ' + dUser.position.title_kh : ''}`,
    });
  }

  // 2. Prior lower-ranked leaders who participated in forwarding this document
  (doc.approvals || []).forEach((app) => {
    const candidates = [app.user, app.forwarded_to].filter(Boolean);
    candidates.forEach((u) => {
      const uid = Number(u.id);
      if (!uid || uid === myId || map.has(uid)) return;
      const uLevel = u.position?.level !== undefined && u.position?.level !== null ? Number(u.position.level) : 99;
      if (uLevel > myLevel) {
        map.set(uid, {
          id: uid,
          name: u.name_kh || u.name || `User #${uid}`,
          roleLabel: u.position?.title_kh || 'ថ្នាក់ដឹកនាំធ្លាប់ឆ្លង',
        });
      }
    });
  });

  return Array.from(map.values());
});

// View Modal
const showViewModal = ref(false);
const currentViewDoc = ref(null);
const viewTab = ref('doc'); // 'doc', 'timeline', 'revisions'
const diffMode = ref('inline'); // 'inline', 'split'
const selectedFromRevId = ref(null);
const selectedToRevId = ref(null);

const isDg = computed(() => {
  const rawLevel = userStore.position?.level ?? userStore.user?.position?.level;
  return rawLevel !== undefined && rawLevel !== null && Number(rawLevel) === 1;
});

// Searchable Multi-Select Inbound Document Picker state & helpers
const inboundSearchQuery = ref('');
const inboundSearchLoading = ref(false);
const inboundPickerOpen = ref(false);
const selectedInboundDocsMap = ref({});
const lastAutoReferenceNote = ref('');
let inboundSearchTimer = null;

const getLinkedInboundDocs = (doc) => {
  if (!doc) return [];
  if (Array.isArray(doc.linked_inbound_documents) && doc.linked_inbound_documents.length > 0) {
    return doc.linked_inbound_documents;
  }
  if (doc.inbound_document) {
    return [doc.inbound_document];
  }
  return [];
};

const cacheInboundDocs = (list = []) => {
  if (!Array.isArray(list)) return;
  const next = { ...selectedInboundDocsMap.value };
  for (const d of list) {
    if (d && d.id) {
      next[Number(d.id)] = d;
    }
  }
  selectedInboundDocsMap.value = next;
};

const selectedInboundDocs = computed(() => {
  const ids = Array.isArray(form.inbound_document_ids) ? form.inbound_document_ids : [];
  return ids
    .map((id) => {
      const numId = Number(id);
      return selectedInboundDocsMap.value[numId]
        || (options.inbound_documents || []).find((d) => Number(d.id) === numId)
        || { id: numId, general_inbound_number: `#${numId}`, title: `ឯកសារចូល #${numId}` };
    })
    .filter(Boolean);
});

const selectedInboundDoc = computed(() => {
  return selectedInboundDocs.value[0] || null;
});

const filteredInboundOptions = computed(() => {
  const list = options.inbound_documents || [];
  const q = (inboundSearchQuery.value || '').trim().toLowerCase();
  if (!q) return list;
  return list.filter((d) => {
    const num = String(d.general_inbound_number || '').toLowerCase();
    const dgNum = String(d.dg_inbound_number || '').toLowerCase();
    const title = String(d.title || '').toLowerCase();
    const sender = String(d.sender_organization || '').toLowerCase();
    return num.includes(q) || dgNum.includes(q) || title.includes(q) || sender.includes(q);
  });
});

const isInboundDocSelected = (id) => {
  return (form.inbound_document_ids || []).some((x) => Number(x) === Number(id));
};

const syncFormInboundAutoFields = () => {
  const docs = selectedInboundDocs.value;
  form.inbound_document_id = docs.length > 0 ? Number(docs[0].id) : null;

  if (!isEditing.value && docs.length > 0 && !form.title) {
    form.title = `របាយការណ៍ឆ្លើយតបលើ៖ ${docs[0].title}`;
  }

  const currentRef = (form.reference_note || '').trim();
  const canAutoUpdateRef = !currentRef || currentRef === lastAutoReferenceNote.value;
  if (canAutoUpdateRef) {
    if (docs.length === 0) {
      form.reference_note = '';
      lastAutoReferenceNote.value = '';
    } else {
      const parts = docs.map((doc) => {
        const formattedDate = doc.received_date ? formatDateShort(doc.received_date) : '';
        return `លេខ ${doc.general_inbound_number || ('#' + doc.id)}${formattedDate ? ' ចុះថ្ងៃទី ' + formattedDate : ''}`;
      });
      const built = `យោង៖ ឯកសារចូល ${parts.join(', ')}`;
      form.reference_note = built;
      lastAutoReferenceNote.value = built;
    }
  }
};

const toggleInboundDocSelection = (inDoc) => {
  if (!inDoc || !inDoc.id) return;
  const numId = Number(inDoc.id);
  cacheInboundDocs([inDoc]);
  const ids = Array.isArray(form.inbound_document_ids) ? [...form.inbound_document_ids] : [];
  const idx = ids.findIndex((x) => Number(x) === numId);
  if (idx >= 0) {
    ids.splice(idx, 1);
  } else {
    ids.push(numId);
  }
  form.inbound_document_ids = ids;
  syncFormInboundAutoFields();
};

const removeInboundDocSelection = (id) => {
  const numId = Number(id);
  form.inbound_document_ids = (form.inbound_document_ids || []).filter((x) => Number(x) !== numId);
  syncFormInboundAutoFields();
};

const clearSelectedInboundDocs = () => {
  form.inbound_document_ids = [];
  syncFormInboundAutoFields();
};

const searchInboundOptionsFromServer = async (query = '') => {
  inboundSearchLoading.value = true;
  try {
    const res = await apiSearchOutboundInboundOptions({ search: query, limit: 40 });
    const docs = res.data?.inbound_documents || [];
    options.inbound_documents = docs;
    cacheInboundDocs(docs);
  } catch (err) {
    console.error('Failed to search inbound options:', err);
  } finally {
    inboundSearchLoading.value = false;
  }
};

const toggleInboundPicker = () => {
  inboundPickerOpen.value = !inboundPickerOpen.value;
  if (inboundPickerOpen.value && (!options.inbound_documents || options.inbound_documents.length === 0)) {
    searchInboundOptionsFromServer(inboundSearchQuery.value);
  }
};

const onInboundSearchInput = () => {
  inboundPickerOpen.value = true;
  if (inboundSearchTimer) clearTimeout(inboundSearchTimer);
  inboundSearchTimer = setTimeout(() => {
    searchInboundOptionsFromServer((inboundSearchQuery.value || '').trim());
  }, 300);
};

const clearInboundSearch = () => {
  inboundSearchQuery.value = '';
  searchInboundOptionsFromServer('');
};

// Exclude current user and enforce strict upward rank (តែថ្នាក់ដឹកនាំថ្នាក់លើខ្លួនប៉ុណ្ណោះ)
const availableRecipients = computed(() => {
  const myId = Number(userStore.id);
  const rawLevel = userStore.position?.level ?? userStore.user?.position?.level;
  const myLevel = rawLevel !== undefined && rawLevel !== null ? Number(rawLevel) : 99;
  return (options.recipients || []).filter((r) => {
    if (Number(r.id) === myId) return false;
    if (myLevel <= 1) return true;
    const rLevel = r.position?.level !== undefined && r.position?.level !== null ? Number(r.position.level) : 99;
    return rLevel < myLevel;
  });
});

// Single avatar of the person currently holding the document (អ្នកដែលកំពុងកាន់ឯកសារក្នុងដៃ)
const getOutboundCurrentHolder = (doc) => {
  if (!doc) return null;

  if (doc.status === 'UNDER_REVIEW' && doc.current_approver) {
    const u = doc.current_approver;
    const name = u.name_kh || u.name || 'ថ្នាក់ដឹកនាំ';
    return {
      name,
      title: `កំពុងស្ថិតលើដៃ៖ ${name} (${u.position?.title_kh || 'ថ្នាក់ដឹកនាំកំពុងពិនិត្យ'})`,
      avatarUrl: u.profile_image ? getFullImageUrl(u.profile_image) : '',
      initial: name.charAt(0) || 'ថ',
      borderClass: 'border-warning',
      fallbackClass: 'workflow-avatar-reviewer',
    };
  }

  if (doc.status === 'APPROVED_BY_DG' && (doc.approved_by_user || doc.current_approver)) {
    const u = doc.approved_by_user || doc.current_approver;
    const name = u.name_kh || u.name || 'ឯ.ឧ អគ្គនាយក';
    return {
      name,
      title: `បានឯកភាពដោយ៖ ${name} (${u.position?.title_kh || 'ឯ.ឧ អគ្គនាយក'})`,
      avatarUrl: u.profile_image ? getFullImageUrl(u.profile_image) : '',
      initial: name.charAt(0) || 'អ',
      borderClass: 'border-success',
      fallbackClass: 'workflow-avatar-dg',
    };
  }

  // DRAFT or RETURNED
  const isReturned = doc.status === 'RETURNED';
  const u = isReturned ? (doc.current_approver || doc.drafted_by_user) : doc.drafted_by_user;
  if (u) {
    const name = u.name_kh || u.name || 'មន្ត្រីរៀបចំ';
    return {
      name,
      title: isReturned
        ? `បានបញ្ជូនត្រឡប់មក៖ ${name} (${u.position?.title_kh || 'មន្ត្រីរៀបចំ'})`
        : `កំពុងស្ថិតលើដៃ៖ ${name} (${u.position?.title_kh || 'មន្ត្រីរៀបចំ'})`,
      avatarUrl: u.profile_image ? getFullImageUrl(u.profile_image) : '',
      initial: name.charAt(0) || 'ម',
      borderClass: isReturned ? 'border-danger' : 'border-primary',
      fallbackClass: 'workflow-avatar-drafter',
    };
  }

  return null;
};

// Revisions Computations
const docRevisions = computed(() => {
  if (!currentViewDoc.value || !currentViewDoc.value.revisions) return [];
  return [...currentViewDoc.value.revisions].sort((a, b) => a.revision_number - b.revision_number);
});

const viewPdfRevisions = computed(() => getPdfRevisions(currentViewDoc.value));
const viewLatestReturnPdfRev = computed(() => getLatestReturnPdfRevision(currentViewDoc.value));

const currentReviewPdfRevisions = computed(() => getPdfRevisions(currentReviewDoc.value));
const currentReviewPreviousPdfRev = computed(() => {
  const doc = currentReviewDoc.value;
  if (!doc || !isPdfOutboundDoc(doc)) return null;
  const pdfRevs = currentReviewPdfRevisions.value;
  if (pdfRevs.length <= 1) return null;
  const latestReturnRev = getLatestReturnPdfRevision(doc);
  const currentActiveRev = pdfRevs[pdfRevs.length - 1];
  // Prefer showing the leader's RETURN_MARKUP PDF if it exists and is different from the current active file
  if (latestReturnRev && Number(latestReturnRev.id) !== Number(currentActiveRev?.id)) {
    return latestReturnRev;
  }
  return pdfRevs[pdfRevs.length - 2] || null;
});

const isReturnedDrafterResubmit = computed(() => {
  return Boolean(
    isEditing.value
    && currentEditingDoc.value?.status === 'RETURNED'
    && Number(currentEditingDoc.value?.drafted_by) === Number(userStore.id)
  );
});

const editFormRecipients = computed(() => {
  const all = availableRecipients.value || [];
  if (!isReturnedDrafterResubmit.value) {
    return all;
  }
  // ឆ្លងសារដើមឡើងវិញ (Option A): បើជុំទី ១ ចាប់ផ្ដើមពីថ្នាក់ OFFICE ឬ DEPARTMENT កម្រិតជ្រើសឱ្យស្របតាមដំណាក់កាលចាប់ផ្ដើមដូចជុំទី ១
  const firstSubmit = getInitialSubmitApproval(currentEditingDoc.value);
  const initialLevel = firstSubmit?.forwarded_to?.position?.level != null
    ? Number(firstSubmit.forwarded_to.position.level)
    : null;

  if (initialLevel !== null && initialLevel >= 6) {
    const officeSuperiors = all.filter((r) => r.position?.level != null && Number(r.position.level) >= 6);
    if (officeSuperiors.length > 0) return officeSuperiors;
  } else if (initialLevel !== null && initialLevel >= 3 && initialLevel <= 5) {
    const deptSuperiors = all.filter((r) => r.position?.level != null && Number(r.position.level) >= 3 && Number(r.position.level) <= 5);
    if (deptSuperiors.length > 0) return deptSuperiors;
  }

  return all;
});

const pickRestartInitialRecipientId = (doc) => {
  const candidates = editFormRecipients.value || [];
  if (!candidates.length) return '';
  const firstSubmit = getInitialSubmitApproval(doc);
  const firstTargetId = firstSubmit?.forwarded_to_id ? Number(firstSubmit.forwarded_to_id) : null;
  if (firstTargetId && candidates.some((r) => Number(r.id) === firstTargetId)) {
    return firstTargetId;
  }
  // Fallback: pick immediate superior (largest numeric position.level = lowest superior rank closest to drafter)
  const sortedByClosest = [...candidates].sort(
    (a, b) => Number(b.position?.level ?? 0) - Number(a.position?.level ?? 0)
  );
  return sortedByClosest[0]?.id || '';
};

const fromRevision = computed(() => {
  const list = isPdfOutboundDoc(currentViewDoc.value) ? viewPdfRevisions.value : docRevisions.value;
  if (!list.length) return null;
  if (selectedFromRevId.value) {
    const found = list.find(r => r.id === selectedFromRevId.value);
    if (found) return found;
  }
  if (list.length >= 2) {
    return list[list.length - 2];
  }
  return list[0];
});

const toRevision = computed(() => {
  const list = isPdfOutboundDoc(currentViewDoc.value) ? viewPdfRevisions.value : docRevisions.value;
  if (!list.length) return null;
  if (selectedToRevId.value) {
    const found = list.find(r => r.id === selectedToRevId.value);
    if (found) return found;
  }
  return list[list.length - 1];
});

const diffTitle = computed(() => {
  if (!fromRevision.value || !toRevision.value) return '';
  return renderDiffHtml(fromRevision.value.title || '', toRevision.value.title || '');
});

const diffReference = computed(() => {
  if (!fromRevision.value || !toRevision.value) return '';
  return renderDiffHtml(fromRevision.value.reference_note || '', toRevision.value.reference_note || '');
});

const diffContent = computed(() => {
  if (!fromRevision.value || !toRevision.value) return '';
  return renderDiffHtml(fromRevision.value.content || '', toRevision.value.content || '');
});

const selectRevisionForCompare = (rev) => {
  const list = isPdfOutboundDoc(currentViewDoc.value) ? viewPdfRevisions.value : docRevisions.value;
  selectedToRevId.value = rev.id;
  const idx = list.findIndex(r => r.id === rev.id);
  if (idx > 0) {
    selectedFromRevId.value = list[idx - 1].id;
  } else {
    selectedFromRevId.value = rev.id;
  }
};

watch([viewTab, selectedFromRevId, selectedToRevId, () => currentViewDoc.value?.id], () => {
  if (showViewModal.value && viewTab.value === 'revisions' && isPdfOutboundDoc(currentViewDoc.value)) {
    loadPdfCompareBlobs();
  }
});

const onInboundDocSelected = () => {
  syncFormInboundAutoFields();
};

const switchTab = (tab) => {
  activeTab.value = tab;
  pagination.current_page = 1;
  loadDocuments();
};

const loadDocuments = async () => {
  loading.value = true;
  try {
    const params = {
      tab: activeTab.value,
      page: pagination.current_page,
      per_page: pagination.per_page,
      search: filters.search || undefined,
      response_type: filters.response_type || undefined,
      from_date: filters.from_date || undefined,
    };
    const res = await apiGetOutboundDocuments(params);
    documents.value = res.data.data || [];
    pagination.current_page = res.data.current_page;
    pagination.last_page = res.data.last_page;
    pagination.total = res.data.total;
    if (res.data.stats) {
      stats.all = res.data.stats.all || 0;
      stats.doing = res.data.stats.doing || 0;
      stats.in_progress = res.data.stats.in_progress || 0;
      stats.complete = res.data.stats.complete || 0;
    }
  } catch (err) {
    console.error('Failed to load documents:', err);
  } finally {
    loading.value = false;
  }
};

const resetFilters = () => {
  filters.search = '';
  filters.response_type = '';
  filters.from_date = '';
  pagination.current_page = 1;
  loadDocuments();
};

const changePage = (page) => {
  if (page < 1 || page > pagination.last_page) return;
  pagination.current_page = page;
  loadDocuments();
};

const loadOptions = async () => {
  try {
    const res = await apiGetOutboundOptions();
    options.inbound_documents = res.data.inbound_documents || [];
    cacheInboundDocs(options.inbound_documents);
    options.recipients = res.data.recipients || [];
    options.departments = res.data.departments || [];
    options.next_numbers = res.data.next_numbers || {};
    options.next_numbers_by_dept = res.data.next_numbers_by_dept || {};
    options.latest_numbers = res.data.latest_numbers || {};
    options.latest_numbers_by_dept = res.data.latest_numbers_by_dept || {};
    myQuickPhrases.value = Array.isArray(res.data.my_quick_phrases) ? res.data.my_quick_phrases : [];
  } catch (err) {
    console.error('Failed to load options:', err);
  }
};

const updateDefaultDocNumber = (newType, oldType) => {
  if (isEditing.value) return;
  const deptId = form.department_id || userStore.department_id || 1;
  const type = newType || form.response_type || 'REPORT';
  const deptNumbers = options.next_numbers_by_dept?.[deptId];
  const targetDefault = deptNumbers?.[type] || options.next_numbers?.[type] || '';
  const prevDefault = oldType
    ? (options.next_numbers_by_dept?.[deptId]?.[oldType] || options.next_numbers?.[oldType])
    : null;

  if (!form.response_number || form.response_number === prevDefault || !oldType) {
    form.response_number = targetDefault;
  }
};

const openCreateModal = async () => {
  if (isDg.value) return;
  isEditing.value = false;
  editingDocId.value = null;
  currentEditingDoc.value = null;
  currentEditingApprovals.value = [];
  isApproverEditing.value = false;
  const initialLinkedId = route.query.link_inbound_id ? Number(route.query.link_inbound_id) : null;
  form.inbound_document_id = initialLinkedId;
  form.inbound_document_ids = initialLinkedId ? [initialLinkedId] : [];
  inboundSearchQuery.value = '';
  inboundPickerOpen.value = false;
  lastAutoReferenceNote.value = '';
  form.department_id = userStore.department_id || 1;
  form.response_type = 'REPORT';
  await loadOptions();
  updateDefaultDocNumber('REPORT');
  form.title = '';
  form.header_organization = 'និយ័តករបរធនបាលកិច្ច';
  form.reference_note = '';
  form.content = '';
  form.sign_title = userStore.position?.title_kh || 'អ្នកធ្វើរបាយការណ៍';
  form.sign_name = userStore.name_kh || userStore.name || '';
  form.forwarded_to_id = '';
  form.comment = '';
  form.change_summary = '';
  form.file_name = '';
  form.attached_letters = [];
  activeDocTab.value = 'MAIN';
  createMode.value = 'PDF_UPLOAD';
  selectedFile.value = null;
  selectedFileName.value = '';
  clearSelectedFilePreviewUrl();

  if (form.inbound_document_ids.length > 0) {
    syncFormInboundAutoFields();
  }

  showCreateModal.value = true;
};

watch(() => form.department_id, () => {
  updateDefaultDocNumber(form.response_type);
});

watch(() => form.response_type, (newType, oldType) => {
  updateDefaultDocNumber(newType, oldType);
});

const openEditModal = async (doc) => {
  if (!canEdit(doc)) {
    Swal.fire({ icon: 'warning', title: 'គ្មានសិទ្ធិ', text: 'លោកអ្នកអាចកែប្រែលិខិតនេះបាន លុះត្រាតែឯកសារត្រូវបានបញ្ជូនមកលោកអ្នកប៉ុណ្ណោះ!' });
    return;
  }
  isEditing.value = true;
  editingDocId.value = doc.id;
  currentEditingDoc.value = doc;
  currentEditingApprovals.value = doc.approvals || [];
  isApproverEditing.value = (doc.status === 'UNDER_REVIEW' && Number(doc.current_approver_id) === Number(userStore.id));

  const existingLinked = getLinkedInboundDocs(doc);
  cacheInboundDocs(existingLinked);
  form.inbound_document_ids = existingLinked.map((d) => Number(d.id));
  form.inbound_document_id = form.inbound_document_ids[0] || null;
  inboundSearchQuery.value = '';
  inboundPickerOpen.value = false;
  lastAutoReferenceNote.value = '';
  form.department_id = doc.department_id || doc.issuing_unit_id || userStore.department_id || 1;
  form.response_type = doc.response_type || 'REPORT';
  form.response_number = doc.response_number || '';
  form.title = doc.title || '';
  form.header_organization = doc.header_organization || 'និយ័តករបរធនបាលកិច្ច';
  form.reference_note = doc.reference_note || '';
  form.content = doc.content || '';
  form.sign_title = doc.sign_title || userStore.position?.title_kh || '';
  form.sign_name = doc.sign_name || userStore.name_kh || userStore.name || '';
  // Never pre-fill forwarded_to_id with own user ID when editing a RETURNED/DRAFT doc!
  if (isApproverEditing.value) {
    form.forwarded_to_id = '';
  } else if (doc.status === 'RETURNED') {
    // ឆ្លងសារដើមឡើងវិញ៖ ជ្រើសថ្នាក់ដឹកនាំដំបូងពីជុំទី ១ ជាលំនាំដើម (មិនមែនជ្រើសអ្នកបញ្ជូនត្រឡប់ថ្នាក់ខ្ពស់ទេ!)
    if (Number(doc.drafted_by) === Number(userStore.id)) {
      form.forwarded_to_id = pickRestartInitialRecipientId(doc);
    } else if (availableRecipients.value.length === 1) {
      form.forwarded_to_id = availableRecipients.value[0].id;
    } else {
      form.forwarded_to_id = '';
    }
  } else {
    const candidateId = doc.current_approver_id ? Number(doc.current_approver_id) : null;
    const isCandidateAllowed = candidateId && candidateId !== Number(userStore.id)
      && availableRecipients.value.some(r => Number(r.id) === candidateId);
    form.forwarded_to_id = isCandidateAllowed ? candidateId : '';
  }
  form.comment = '';
  form.change_summary = '';
  form.file_name = doc.file_name || '';
  form.attached_letters = (doc.attached_letters || []).map(att => ({
    id: att.id,
    title: att.title || '',
    content: att.content || '',
    response_type: 'LETTER',
  }));
  activeDocTab.value = 'MAIN';
  createMode.value = isPdfOutboundDoc(doc) ? 'PDF_UPLOAD' : 'EDITOR';
  selectedFile.value = null;
  selectedFileName.value = '';
  clearSelectedFilePreviewUrl();

  showCreateModal.value = true;

  try {
    const detailRes = await apiGetOutboundDocument(doc.id);
    if (detailRes.data?.data) {
      const fullDoc = detailRes.data.data;
      currentEditingDoc.value = fullDoc;
      currentEditingApprovals.value = fullDoc.approvals || [];
      if (fullDoc.response_number) {
        form.response_number = fullDoc.response_number;
      }
      if (fullDoc.status === 'RETURNED' && Number(fullDoc.drafted_by) === Number(userStore.id)) {
        const validIds = editFormRecipients.value.map((r) => Number(r.id));
        if (!form.forwarded_to_id || !validIds.includes(Number(form.forwarded_to_id))) {
          form.forwarded_to_id = pickRestartInitialRecipientId(fullDoc);
        }
      }
      const fullLinked = getLinkedInboundDocs(fullDoc);
      if (fullLinked.length > 0) {
        cacheInboundDocs(fullLinked);
        form.inbound_document_ids = fullLinked.map((d) => Number(d.id));
        form.inbound_document_id = form.inbound_document_ids[0] || null;
      }
    }
  } catch (e) {
    console.error('Failed to load doc detail:', e);
  }
};

const handleFileChange = (e) => {
  const file = e.target.files[0];
  if (file) {
    selectedFile.value = file;
    selectedFileName.value = file.name;
    clearSelectedFilePreviewUrl();
    if (file.type === 'application/pdf' || file.type.startsWith('image/')) {
      selectedFilePreviewUrl.value = URL.createObjectURL(file);
    }
  }
};

const submitForm = async (isDraft, willForward = true) => {
  if (document.activeElement && typeof document.activeElement.blur === 'function') {
    document.activeElement.blur();
  }
  if (!form.title) {
    Swal.fire({ icon: 'warning', title: 'សូមបំពេញ', text: 'សូមបញ្ចូលកម្មវត្ថុលិខិត!' });
    return;
  }
  if (createMode.value === 'PDF_UPLOAD' && !selectedFile.value && !form.file_name) {
    Swal.fire({ icon: 'warning', title: 'សូមបង្ហោះឯកសារ PDF', text: 'សូមជ្រើសរើសឯកសារ PDF (រៀបចំពី Word) ជាមុនសិន!' });
    return;
  }
  if (!isDraft && willForward && !form.forwarded_to_id) {
    Swal.fire({ icon: 'warning', title: 'សូមជ្រើសរើស', text: 'សូមជ្រើសរើសថ្នាក់ដឹកនាំដើម្បីឆ្លងបន្ត!' });
    return;
  }

  // Warn if drafter is resubmitting a RETURNED PDF document without selecting a newly revised PDF file
  if (
    isReturnedDrafterResubmit.value
    && createMode.value === 'PDF_UPLOAD'
    && !isDraft
    && willForward
    && !selectedFile.value
  ) {
    const confirmNoNewPdf = await Swal.fire({
      icon: 'question',
      title: 'មិនទាន់បានបង្ហោះ PDF កំណែថ្មី',
      text: 'លោកអ្នកមិនទាន់បានជ្រើសឯកសារ PDF កំណែថ្មីដែលបានកែសម្រួលជំនួសទេ។ តើលោកអ្នកចង់បន្តដាក់ស្នើឆ្លងសារដើមឡើងវិញដោយប្រើឯកសារ PDF បច្ចុប្បន្នមែនឬ?',
      showCancelButton: true,
      confirmButtonText: 'បាទ/ចាស បន្តដាក់ស្នើ',
      cancelButtonText: 'ត្រឡប់ទៅជ្រើស PDF ថ្មី',
      confirmButtonColor: '#007bff',
    });
    if (!confirmNoNewPdf.isConfirmed) {
      return;
    }
  }

  submitting.value = true;
  try {
    const fd = new FormData();
    const linkedIds = Array.isArray(form.inbound_document_ids)
      ? form.inbound_document_ids.map((id) => Number(id)).filter((id) => id > 0)
      : [];
    fd.append('inbound_document_ids', JSON.stringify(linkedIds));
    if (linkedIds.length > 0) {
      fd.append('inbound_document_id', linkedIds[0]);
    } else {
      fd.append('inbound_document_id', '');
    }
    if (form.department_id) fd.append('department_id', form.department_id);
    fd.append('response_type', form.response_type);
    fd.append('response_number', form.response_number ?? '');
    fd.append('title', form.title);
    if (createMode.value === 'PDF_UPLOAD') {
      fd.append('format_version', '3');
    }
    if (form.header_organization) fd.append('header_organization', form.header_organization);
    if (form.reference_note) fd.append('reference_note', form.reference_note);
    if (createMode.value !== 'PDF_UPLOAD' && form.content) fd.append('content', form.content);
    if (form.sign_title) fd.append('sign_title', form.sign_title);
    if (form.sign_name) fd.append('sign_name', form.sign_name);
    if (willForward && form.forwarded_to_id) fd.append('forwarded_to_id', form.forwarded_to_id);
    if (form.comment) fd.append('comment', form.comment);
    if (form.change_summary) fd.append('change_summary', form.change_summary);
    if (createMode.value !== 'PDF_UPLOAD' && form.attached_letters && form.attached_letters.length > 0) {
      fd.append('attached_letters', JSON.stringify(form.attached_letters));
    } else {
      fd.append('attached_letters', JSON.stringify([]));
    }
    fd.append('is_draft', isDraft ? '1' : '0');
    if (createMode.value === 'PDF_UPLOAD' && createPdfAnnotatorRef.value?.hasAnnotations?.()) {
      const signedPdfFile = await createPdfAnnotatorRef.value.exportAnnotatedPdfFile(
        selectedFileName.value || form.file_name || 'document.pdf'
      );
      fd.append('response_file', signedPdfFile);
    } else if (selectedFile.value) {
      fd.append('response_file', selectedFile.value);
    }

    if (isEditing.value && editingDocId.value) {
      await apiUpdateOutboundDocument(editingDocId.value, fd);
    } else {
      await apiCreateOutboundDocument(fd);
    }

    let successMsg = 'បានដាក់ស្នើឆ្លងលិខិតទៅកាន់ថ្នាក់ដឹកនាំដោយជោគជ័យ!';
    if (isApproverEditing.value) {
      successMsg = willForward ? 'បានរក្សាទុកការកែសម្រួល និងចារឆ្លងបន្តដោយជោគជ័យ!' : 'បានរក្សាទុកការកែសម្រួលជាកំណែថ្មីដោយជោគជ័យ!';
    } else if (isDraft) {
      successMsg = 'បានរក្សាទុកសេចក្តីព្រាងដោយជោគជ័យ!';
    }

    Swal.fire({
      icon: 'success',
      title: 'ជោគជ័យ!',
      text: successMsg,
      timer: 1800,
      showConfirmButton: false,
    });

    showCreateModal.value = false;
    loadOptions();
    loadDocuments();
  } catch (err) {
    const errorMsg = err.response?.data?.message || err.message || 'មិនអាចរក្សាទុកបានឡើយ!';
    Swal.fire({ icon: 'error', title: 'បរាជ័យ', text: errorMsg });
  } finally {
    submitting.value = false;
  }
};

const khmerDigits = ['០', '១', '២', '៣', '៤', '៥', '៦', '៧', '៨', '៩'];
const toKhmerNum = (num) => String(num).split('').map(d => khmerDigits[d] || d).join('');
const getCurrentKhmerDateString = () => {
  const d = new Date();
  const day = toKhmerNum(d.getDate());
  const monthNamesKh = ['មករា', 'កុម្ភៈ', 'មីនា', 'មេសា', 'ឧសភា', 'មិថុនា', 'កក្កដា', 'សីហា', 'កញ្ញា', 'តុលា', 'វិច្ឆិកា', 'ធ្នូ'];
  const month = monthNamesKh[d.getMonth()];
  const year = toKhmerNum(d.getFullYear());
  return `រាជធានីភ្នំពេញ ថ្ងៃទី${day} ខែ${month} ឆ្នាំ${year}`;
};

const reviewRecipientSearch = ref('');
const myQuickPhrases = ref([]);
const savingQuickPhrase = ref(false);

const filteredReviewRecipients = computed(() => {
  const list = availableRecipients.value || [];
  const q = (reviewRecipientSearch.value || '').trim().toLowerCase();
  if (!q) return list;
  return list.filter(r => {
    const name = (r.name_kh || r.name || '').toLowerCase();
    const pos = (r.position?.title_kh || '').toLowerCase();
    const unit = (r.office?.name_kh || r.department?.name_kh || '').toLowerCase();
    return name.includes(q) || pos.includes(q) || unit.includes(q);
  });
});

const reviewPriorRemarks = computed(() => {
  const apps = currentReviewDoc.value?.approvals || [];
  return apps.filter(a => a && ['SUBMIT', 'FORWARD', 'RETURN'].includes(a.action) && (a.comment || '').trim().length > 0);
});

const currentReviewQuickPhrases = computed(() => {
  if (reviewForm.action === 'DG_APPROVE') {
    return ['ឯកភាព', 'បានពិនិត្យ និងសម្រេចឯកភាព', 'ឯកភាពតាមសំណើ'];
  }
  if (reviewForm.action === 'RETURN') {
    return ['សូមពិនិត្យកែសម្រួលឡើងវិញ', 'សូមបំពេញព័ត៌មានបន្ថែម', 'សូមកែសម្រួលទម្រង់ និងខ្លឹមសារ'];
  }
  return ['សូមគោរពជូនឯកឧត្តមអគ្គនាយក\nមេត្តាពិនិត្យ និងសម្រេច', 'បានពិនិត្យ និងឯកភាព', 'មេត្តាពិនិត្យ និងផ្តល់យោបល់', 'សម្រាប់ជ្រាប'];
});

// Strictly select 1 leader — NEVER auto-insert leader name/title into comment box
const selectReviewRecipient = (recipient) => {
  if (!recipient) return;
  reviewForm.forwarded_to_id = recipient.id;
};

const applyOutboundQuickPhrase = (phrase) => {
  reviewForm.comment = phrase;
};

const saveCurrentQuickPhrase = async () => {
  let phrase = (reviewForm.comment || '').trim();
  if (!phrase) {
    const result = await Swal.fire({
      title: 'បង្កើតឃ្លាគំរូរហ័សផ្ទាល់ខ្លួន',
      input: 'textarea',
      inputPlaceholder: 'សូមវាយខ្លឹមសារមតិយោបល់ដែលលោកអ្នកចង់រក្សាទុកប្រើនៅលើកក្រោយ...',
      showCancelButton: true,
      confirmButtonText: 'រក្សាទុក',
      cancelButtonText: 'បោះបង់',
      inputValidator: (val) => (!val || !val.trim()) ? 'សូមបញ្ចូលខ្លឹមសារឃ្លាគំរូ!' : null,
    });
    if (!result.isConfirmed) return;
    phrase = String(result.value || '').trim();
  }
  if (!phrase) return;

  savingQuickPhrase.value = true;
  try {
    const res = await apiSaveMyQuickPhrase(phrase);
    myQuickPhrases.value = Array.isArray(res.data?.phrases) ? res.data.phrases : myQuickPhrases.value;
    Swal.fire({
      icon: 'success',
      title: 'បានរក្សាទុកឃ្លាគំរូ!',
      timer: 1300,
      showConfirmButton: false,
      toast: true,
      position: 'top-end',
    });
  } catch (err) {
    Swal.fire({ icon: 'error', title: 'បរាជ័យ', text: err.response?.data?.message || 'មិនអាចរក្សាទុកឃ្លាគំរូបានឡើយ!' });
  } finally {
    savingQuickPhrase.value = false;
  }
};

const deleteSavedQuickPhrase = async (idx) => {
  try {
    const res = await apiDeleteMyQuickPhrase(idx);
    myQuickPhrases.value = Array.isArray(res.data?.phrases) ? res.data.phrases : myQuickPhrases.value.filter((_, i) => i !== idx);
  } catch (err) {
    Swal.fire({ icon: 'error', title: 'បរាជ័យ', text: err.response?.data?.message || 'មិនអាចលុបឃ្លាគំរូបានឡើយ!' });
  }
};

const onReviewActionChange = (newAction) => {
  reviewForm.action = newAction;
  if (newAction === 'DG_APPROVE' && !reviewForm.comment) {
    reviewForm.comment = 'បានពិនិត្យ និងសម្រេចឯកភាព';
  } else if (newAction === 'FORWARD' && !reviewForm.forwarded_to_id && availableRecipients.value.length === 1) {
    selectReviewRecipient(availableRecipients.value[0]);
  } else if (newAction === 'RETURN' && !reviewForm.return_to_user_id && returnTargetCandidates.value.length > 0) {
    reviewForm.return_to_user_id = returnTargetCandidates.value[0].id;
  }
};

const openReviewActionModal = async (doc) => {
  if (!canReview(doc)) {
    Swal.fire({ icon: 'warning', title: 'គ្មានសិទ្ធិ', text: 'លោកអ្នកអាចចុះហត្ថលេខា និងផ្តល់យោបល់បាន លុះត្រាតែឯកសារត្រូវបានបញ្ជូនមកលោកអ្នកប៉ុណ្ណោះ!' });
    return;
  }
  currentReviewDoc.value = doc;
  reviewStep.value = 'form';
  reviewWorkingHtml.value = '';
  reviewRecipientSearch.value = '';
  if (cleanupReviewDraggable) {
    cleanupReviewDraggable();
    cleanupReviewDraggable = null;
  }
  reviewForm.action = isDg.value ? 'DG_APPROVE' : (doc.status === 'RETURNED' ? 'RETURN' : 'FORWARD');
  reviewForm.forwarded_to_id = (!isDg.value && availableRecipients.value.length === 1)
    ? availableRecipients.value[0].id
    : '';
  reviewForm.return_to_user_id = doc.drafted_by || '';
  reviewForm.response_number = doc.response_number || '';
  reviewForm.comment = '';
  reviewForm.embed_into_document = (doc.response_type !== 'LETTER');
  reviewForm.placement = 'AUTO';
  reviewForm.sign_date = getShortKhmerDateString(new Date());
  showReviewModal.value = true;

  // Fetch full detail (including latest revisions & approvals) so leader can view previous marked-up PDF revisions
  try {
    const res = await apiGetOutboundDocument(doc.id);
    if (res.data?.data && currentReviewDoc.value?.id === doc.id) {
      currentReviewDoc.value = res.data.data;
    }
  } catch (e) {
    console.error('Failed to refresh review doc detail:', e);
  }
};

const isReviewWorkingV2 = computed(() => (reviewWorkingHtml.value || '').includes('data-doc-v="2"'));

const reviewPositionPaperStyle = computed(() => {
  const content = reviewWorkingHtml.value || '';
  const match = content.match(/class=["'][^"']*page-break/g);
  const count = match ? match.length : 0;
  const pages = Math.max(1, count + 1);
  const minH = pages * 1123 + (pages - 1) * 60;
  if (isReviewWorkingV2.value) {
    return {
      width: '794px',
      minHeight: `${minH}px`,
      height: 'auto',
      padding: '38px 57px 56px 76px',
      boxSizing: 'border-box',
      position: 'relative',
      fontFamily: "'Khmer OS Siemreap', 'Siemreap', sans-serif",
      fontSize: '12pt',
      color: '#111',
      backgroundColor: '#ffffff',
    };
  }
  return {
    width: '210mm',
    minHeight: `${pages * 297}mm`,
    height: 'auto',
    padding: '25mm 20mm 20mm 25mm',
    boxSizing: 'border-box',
    position: 'relative',
    backgroundColor: '#ffffff',
  };
});

const setupReviewPositionDraggable = () => {
  if (cleanupReviewDraggable) {
    cleanupReviewDraggable();
    cleanupReviewDraggable = null;
  }
  if (!reviewPositionPaperRef.value) return;

  if (isReviewWorkingV2.value) {
    ensureLcDocCss();
    const numText = extractDocNumberPrefix(reviewForm.response_number || currentReviewDoc.value?.response_number) || '.......................';
    reviewPositionPaperRef.value.querySelectorAll('.opinion-boxes-row').forEach(row => {
      row.style.display = 'flex';
      row.style.flexDirection = 'row';
      row.style.flexWrap = 'nowrap';
      row.style.justifyContent = 'space-between';
      row.style.alignItems = 'flex-start';
      row.style.gap = '12px';
      row.style.width = '100%';
      row.style.boxSizing = 'border-box';
    });
    reviewPositionPaperRef.value.querySelectorAll('.opinion-boxes-row .draggable-opinion-box').forEach(b => {
      b.style.flex = '1 1 0';
      b.style.maxWidth = '100%';
      b.style.minWidth = '0';
      b.style.width = 'auto';
      b.style.position = 'relative';
      b.style.left = '0px';
      b.style.top = '0px';
    });
  }

  cleanupReviewDraggable = setupDraggableOpinionBoxes(
    reviewPositionPaperRef.value,
    () => {},
    { currentUserId: userStore.id, canEdit: true }
  );

  // Auto-select ONLY the current user's own opinion box
  nextTick(() => {
    if (!reviewPositionPaperRef.value) return;
    const boxes = reviewPositionPaperRef.value.querySelectorAll('.draggable-opinion-box');
    boxes.forEach(b => {
      const bOwnerId = b.getAttribute('data-owner-id');
      if (bOwnerId && Number(bOwnerId) === Number(userStore.id)) {
        b.classList.add('is-selected');
      }
    });
  });
};

const buildLeaderOpinionBoxWithSlot = () => {
  const isDgLeader = isDg.value || reviewForm.action === 'DG_APPROVE';
  const reviewerName = userStore.name_kh || userStore.name || '';
  const reviewerSig = userStore.signature_image || '';
  const shortDateKh = reviewForm.sign_date || getShortKhmerDateString(new Date());
  const comment = reviewForm.comment || (isDgLeader ? 'បានពិនិត្យ និងសម្រេចឯកភាព' : 'សូមគោរពជូនឯកឧត្តមអគ្គនាយក\nមេត្តាពិនិត្យ និងសម្រេច');

  const boxHtml = generateDraggableOpinionBoxHtml({
    comment,
    reviewerName,
    signatureUrl: reviewerSig,
    shortDateKh,
    ownerId: userStore.id,
  });
  const slotKey = getOpinionSlotKeyByLevel(userStore.position?.level, userStore.level);
  return { boxHtml, slotKey };
};

const goToReviewPositionStep = () => {
  if (reviewForm.action === 'FORWARD' && !reviewForm.forwarded_to_id) {
    Swal.fire({ icon: 'warning', title: 'សូមជ្រើសរើស', text: 'សូមជ្រើសរើសថ្នាក់ដឹកនាំដើម្បីចារឆ្លងបន្ត!' });
    return;
  }

  const { boxHtml, slotKey } = buildLeaderOpinionBoxWithSlot();
  const baseContent = currentReviewDoc.value?.content || '';
  reviewWorkingHtml.value = embedOpinionBoxIntoHtml(baseContent, boxHtml, reviewForm.placement, { slotKey });
  reviewStep.value = 'position';

  nextTick(() => {
    setupReviewPositionDraggable();
  });
};

const reviewBoxScaleRatio = ref(1.0);
const reviewBoxScaleMode = ref('normal');

const setReviewBoxScale = (ratio, mode = 'custom') => {
  reviewBoxScaleRatio.value = Math.max(0.65, Math.min(1.25, Number(ratio) || 1));
  reviewBoxScaleMode.value = mode;
  if (!reviewPositionPaperRef.value) return;
  const boxes = reviewPositionPaperRef.value.querySelectorAll('.draggable-opinion-box');
  boxes.forEach(box => {
    setBoxScaleRatio(box, reviewBoxScaleRatio.value);
  });
};

const adjustReviewBoxScale = (delta) => {
  setReviewBoxScale(reviewBoxScaleRatio.value + delta, 'custom');
};

const resetReviewPosition = () => {
  reviewBoxScaleRatio.value = 1.0;
  reviewBoxScaleMode.value = 'normal';
  const { boxHtml, slotKey } = buildLeaderOpinionBoxWithSlot();
  const baseContent = currentReviewDoc.value?.content || '';
  reviewWorkingHtml.value = embedOpinionBoxIntoHtml(baseContent, boxHtml, reviewForm.placement, { slotKey });

  nextTick(() => {
    if (reviewPositionPaperRef.value) {
      reviewPositionPaperRef.value.querySelectorAll('.draggable-opinion-box').forEach(b => {
        b.style.left = '0px';
        b.style.top = '0px';
        b.style.position = 'relative';
        b.removeAttribute('data-offset-x');
        b.removeAttribute('data-offset-y');
        setBoxScaleRatio(b, 1.0);
      });
      reviewPositionPaperRef.value.querySelectorAll('.opinion-boxes-row').forEach(row => {
        row.style.display = 'flex';
        row.style.flexDirection = 'row';
        row.style.flexWrap = 'nowrap';
        row.style.justifyContent = 'space-between';
        row.style.alignItems = 'flex-start';
        row.style.gap = '12px';
        row.style.width = '100%';
        row.style.boxSizing = 'border-box';
      });
      reviewPositionPaperRef.value.querySelectorAll('.opinion-boxes-row .draggable-opinion-box').forEach(b => {
        b.style.flex = '1 1 0';
        b.style.maxWidth = '100%';
        b.style.minWidth = '0';
        b.style.width = 'auto';
      });
    }
    setupReviewPositionDraggable();
  });
};

const submitReviewAction = async () => {
  if (document.activeElement && typeof document.activeElement.blur === 'function') {
    document.activeElement.blur();
  }
  if (reviewForm.action === 'FORWARD' && !reviewForm.forwarded_to_id) {
    Swal.fire({ icon: 'warning', title: 'សូមជ្រើសរើស', text: 'សូមជ្រើសរើសថ្នាក់ដឹកនាំដើម្បីចារឆ្លងបន្ត!' });
    return;
  }
  if (reviewForm.action === 'RETURN' && !reviewForm.comment?.trim()) {
    Swal.fire({ icon: 'warning', title: 'សូមបញ្ចូលមូលហេតុ', text: 'សូមបញ្ចូលមូលហេតុ ឬចំណុចដែលត្រូវកែសម្រួលមុនពេលបញ្ជូនត្រឡប់!' });
    return;
  }

  const pdfMode = isPdfOutboundDoc(currentReviewDoc.value);

  // If HTML editor mode in step 1 and embed is selected, transition to position step first
  if (!pdfMode && reviewStep.value === 'form' && reviewForm.embed_into_document && currentReviewDoc.value?.content && reviewForm.action !== 'RETURN') {
    goToReviewPositionStep();
    return;
  }

  submittingReview.value = true;
  try {
    if (pdfMode) {
      const fd = new FormData();
      fd.append('action', reviewForm.action);
      if (reviewForm.action === 'FORWARD' && reviewForm.forwarded_to_id) {
        fd.append('forwarded_to_id', reviewForm.forwarded_to_id);
      }
      if (reviewForm.action === 'RETURN' && reviewForm.return_to_user_id) {
        fd.append('return_to_user_id', reviewForm.return_to_user_id);
      }
      if (reviewForm.response_number) fd.append('response_number', reviewForm.response_number);
      if (reviewForm.comment) fd.append('comment', reviewForm.comment);

      // 2A: Export & upload annotated PDF on FORWARD, DG_APPROVE, AND RETURN (if leader marked up revision notes!)
      if (reviewPdfAnnotatorRef.value?.hasAnnotations?.()) {
        const safeNum = String(currentReviewDoc.value?.response_number || currentReviewDoc.value?.id || 'outbound').replace(/[^a-zA-Z0-9_-]/g, '_');
        const annotatedPdf = await reviewPdfAnnotatorRef.value.exportAnnotatedPdfFile(`outbound_${safeNum}.pdf`);
        if (annotatedPdf) {
          fd.append('annotated_file', annotatedPdf);
        }
      }
      await apiReviewOutboundAction(currentReviewDoc.value.id, fd);
    } else {
      let finalContent = undefined;
      if (reviewForm.embed_into_document && currentReviewDoc.value && currentReviewDoc.value.content && reviewForm.action !== 'RETURN') {
        if (reviewPositionPaperRef.value) {
          finalContent = serializeCleanOpinionHtml(reviewPositionPaperRef.value);
        } else {
          const { boxHtml, slotKey } = buildLeaderOpinionBoxWithSlot();
          finalContent = embedOpinionBoxIntoHtml(currentReviewDoc.value.content, boxHtml, reviewForm.placement, { slotKey });
        }
      }

      await apiReviewOutboundAction(currentReviewDoc.value.id, {
        action: reviewForm.action,
        forwarded_to_id: reviewForm.action === 'FORWARD' ? (reviewForm.forwarded_to_id || undefined) : undefined,
        return_to_user_id: reviewForm.action === 'RETURN' ? (reviewForm.return_to_user_id || undefined) : undefined,
        response_number: reviewForm.response_number || undefined,
        comment: reviewForm.comment || undefined,
        content: finalContent || undefined,
      });
    }

    Swal.fire({
      icon: 'success',
      title: 'ជោគជ័យ!',
      text: 'បានអនុវត្តសកម្មភាពពិនិត្យឆ្លងដោយជោគជ័យ!',
      timer: 1800,
      showConfirmButton: false,
    });

    if (cleanupReviewDraggable) {
      cleanupReviewDraggable();
      cleanupReviewDraggable = null;
    }
    showReviewModal.value = false;
    reviewStep.value = 'form';
    loadOptions();
    loadDocuments();
  } catch (err) {
    const errorMsg = err.response?.data?.message || 'មិនអាចអនុវត្តសកម្មភាពបានឡើយ!';
    Swal.fire({ icon: 'error', title: 'បរាជ័យ', text: errorMsg });
  } finally {
    submittingReview.value = false;
  }
};

const previewPaperRef = ref(null);
const hasMovedOpinionBox = ref(false);
const savingMovedPosition = ref(false);
const originalContentBackup = ref('');
let cleanupPreviewDraggable = null;

const previewPaperStyle = computed(() => {
  const content = currentViewDoc.value?.content || '';
  const match = content.match(/class=["'][^"']*page-break/g);
  const count = match ? match.length : 0;
  const pages = Math.max(1, count + 1);
  const minH = pages * 1123 + (pages - 1) * 60;
  return {
    width: isViewDocV2.value ? '794px' : '100%',
    maxWidth: '794px',
    minHeight: `${minH}px`,
    height: 'auto',
    padding: isViewDocV2.value ? '38px 57px 56px 76px' : '45px 55px',
    color: '#111',
    fontFamily: "'Khmer OS Siemreap', 'Siemreap', sans-serif",
    fontSize: '12pt',
    ...(isViewDocV2.value ? {} : { lineHeight: '2.1' }),
    boxSizing: 'border-box',
    ...(isViewDocV2.value ? {} : {
      textRendering: 'optimizeLegibility',
      WebkitFontSmoothing: 'antialiased',
    }),
    backgroundColor: '#ffffff'
  };
});

const editFromViewModal = (doc) => {
  const target = doc || currentViewDoc.value;
  if (!target) return;
  showViewModal.value = false;
  nextTick(() => {
    openEditModal(target);
  });
};

const reviewFromViewModal = () => {
  if (!currentViewDoc.value) return;
  const docToReview = currentViewDoc.value;
  showViewModal.value = false;
  nextTick(() => {
    openReviewActionModal(docToReview);
  });
};

const canEditPositionInDetail = computed(() => {
  if (!currentViewDoc.value) return false;
  const status = currentViewDoc.value.status;
  if (status === 'DRAFT' || status === 'RETURNED') {
    return Number(currentViewDoc.value.drafted_by) === Number(userStore.id);
  }
  if (status === 'UNDER_REVIEW') {
    return Number(currentViewDoc.value.current_approver_id) === Number(userStore.id);
  }
  return false;
});

const saveAndHoldReview = async () => {
  if (document.activeElement && typeof document.activeElement.blur === 'function') {
    document.activeElement.blur();
  }
  submittingReview.value = true;
  try {
    if (isPdfOutboundDoc(currentReviewDoc.value)) {
      const fd = new FormData();
      fd.append('action', 'HOLD');
      if (reviewForm.comment) fd.append('comment', reviewForm.comment);
      if (reviewPdfAnnotatorRef.value?.hasAnnotations?.()) {
        const safeNum = String(currentReviewDoc.value?.response_number || currentReviewDoc.value?.id || 'outbound').replace(/[^a-zA-Z0-9_-]/g, '_');
        const annotatedPdf = await reviewPdfAnnotatorRef.value.exportAnnotatedPdfFile(`outbound_${safeNum}.pdf`);
        if (annotatedPdf) {
          fd.append('annotated_file', annotatedPdf);
        }
      }
      await apiReviewOutboundAction(currentReviewDoc.value.id, fd);
    } else {
      let finalContent = undefined;
      if (reviewPositionPaperRef.value) {
        finalContent = serializeCleanOpinionHtml(reviewPositionPaperRef.value);
      } else if (reviewForm.embed_into_document && currentReviewDoc.value?.content) {
        const { boxHtml, slotKey } = buildLeaderOpinionBoxWithSlot();
        finalContent = embedOpinionBoxIntoHtml(currentReviewDoc.value.content, boxHtml, reviewForm.placement, { slotKey });
      }

      await apiReviewOutboundAction(currentReviewDoc.value.id, {
        action: 'HOLD',
        comment: reviewForm.comment || undefined,
        content: finalContent || undefined,
      });
    }

    Swal.fire({
      icon: 'success',
      title: 'ជោគជ័យ!',
      text: 'បានរក្សាទុកមតិយោបល់ និងខ្លឹមសារក្នុងដៃដោយជោគជ័យ! លោកអ្នកអាចចារឆ្លងទៅថ្នាក់លើនៅពេលក្រោយ។',
      timer: 2000,
      showConfirmButton: false,
    });

    if (cleanupReviewDraggable) {
      cleanupReviewDraggable();
      cleanupReviewDraggable = null;
    }
    showReviewModal.value = false;
    reviewStep.value = 'form';
    loadOptions();
    loadDocuments();
  } catch (err) {
    const errorMsg = err.response?.data?.message || 'មិនអាចរក្សាទុកក្នុងដៃបានឡើយ!';
    Swal.fire({ icon: 'error', title: 'បរាជ័យ', text: errorMsg });
  } finally {
    submittingReview.value = false;
  }
};

const previewAsPages = ref(false);
const viewDocGuides = ref([]);

const isViewDocV2 = computed(() => {
  return (activeDisplayDoc.value?.content || '').includes('data-doc-v="2"');
});

const viewDocPagesHtml = computed(() => {
  if (!currentViewDoc.value) return '';
  ensureLcDocCss();

  // If a specific document is chosen in activeViewTab and not 'ALL'
  if (activeViewTab.value && activeViewTab.value !== 'ALL') {
    const doc = activeDisplayDoc.value;
    if (!doc?.content) return '';
    return renderPagesHtml(doc.content, {
      documentNumber: doc.response_number || currentViewDoc.value?.response_number || '',
      footerHtml: defaultFooterHtml.value,
      scale: 1,
    }).html;
  }

  // DEFAULT ('ALL'): Render main document + all attached letters sequentially!
  let combinedHtml = '';

  // 1. Main Document Pages
  if (currentViewDoc.value.content) {
    const mainRender = renderPagesHtml(currentViewDoc.value.content, {
      documentNumber: currentViewDoc.value.response_number || '',
      footerHtml: defaultFooterHtml.value,
      scale: 1,
    });
    combinedHtml += mainRender.html;
  }

  // 2. Attached Letters (consecutive)
  const attached = currentViewDoc.value.attached_letters || [];
  attached.forEach((att, idx) => {
    if (!att.content) return;
    const titleKh = att.title || `លិខិតភ្ជាប់ទី ${toKhmerNum(idx + 1)}`;
    const attRender = renderPagesHtml(att.content, {
      documentNumber: att.response_number || currentViewDoc.value?.response_number || '',
      footerHtml: defaultFooterHtml.value,
      scale: 1,
    });

    combinedHtml += `
      <div class="lc-attached-header my-4 text-center d-print-none" style="position: relative; max-width: 794px; margin: 30px auto 15px auto;">
        <hr style="border-top: 2px dashed #17a2b8; opacity: 0.6; margin: 0 0 -14px 0;" />
        <span class="badge badge-info px-4 py-2 font-14 shadow-sm" style="border-radius: 20px; font-weight: 600;">
          <i class="fas fa-paperclip mr-2"></i> ${titleKh}
        </span>
      </div>
    `;
    combinedHtml += attRender.html;
  });

  return combinedHtml;
});

const togglePreviewAsPages = () => {
  if (!previewAsPages.value && previewPaperRef.value && hasMovedOpinionBox.value && currentViewDoc.value) {
    currentViewDoc.value.content = serializeCleanOpinionHtml(previewPaperRef.value);
  }
  previewAsPages.value = !previewAsPages.value;
  if (!previewAsPages.value) {
    nextTick(() => {
      initPreviewDraggable();
    });
  }
};

const ensureLcDocCss = () => {
  let s = document.getElementById('lc-doc-css');
  if (!s) {
    s = document.createElement('style');
    s.id = 'lc-doc-css';
    document.head.appendChild(s);
  }
  s.textContent = DOC_CSS;
};

const refreshViewGuides = () => {
  if (isViewDocV2.value && previewPaperRef.value) {
    viewDocGuides.value = computePageBreakTops(previewPaperRef.value);
  } else {
    viewDocGuides.value = [];
  }
};

const initPreviewDraggable = () => {
  if (cleanupPreviewDraggable) {
    cleanupPreviewDraggable();
    cleanupPreviewDraggable = null;
  }
  if (isViewDocV2.value) {
    ensureLcDocCss();
  }
  if (previewPaperRef.value) {
    if (isViewDocV2.value) {
      const numText = extractDocNumberPrefix(currentViewDoc.value?.response_number) || '.......................';
      previewPaperRef.value.querySelectorAll('[data-sys="doc-number"]').forEach((el) => {
        if (!el.textContent.trim() || el.textContent.includes('...')) {
          el.textContent = numText;
        } else if (currentViewDoc.value?.response_number) {
          el.textContent = numText;
        }
      });
    }
    const canMove = canEditPositionInDetail.value;
    cleanupPreviewDraggable = setupDraggableOpinionBoxes(
      previewPaperRef.value,
      () => {
        if (canMove) {
          hasMovedOpinionBox.value = true;
          nextTick(refreshViewGuides);
        }
      },
      {
        currentUserId: userStore.id,
        canMove,
        canEdit: canMove,
      }
    );
    nextTick(refreshViewGuides);
  }
};

const resetOpinionBoxPosition = () => {
  if (currentViewDoc.value && originalContentBackup.value) {
    currentViewDoc.value.content = originalContentBackup.value;
    hasMovedOpinionBox.value = false;
    nextTick(() => {
      initPreviewDraggable();
    });
  }
};

const saveNewOpinionBoxPosition = async () => {
  if (!currentViewDoc.value || !previewPaperRef.value) return;
  savingMovedPosition.value = true;
  try {
    const updatedHtml = serializeCleanOpinionHtml(previewPaperRef.value);
    await apiUpdateOutboundContent(currentViewDoc.value.id, updatedHtml);
    currentViewDoc.value.content = updatedHtml;
    originalContentBackup.value = updatedHtml;
    hasMovedOpinionBox.value = false;
    Swal.fire({
      icon: 'success',
      title: 'ជោគជ័យ!',
      text: 'បានរក្សាទុកទីតាំងថ្មីដោយជោគជ័យ!',
      timer: 1600,
      showConfirmButton: false,
    });
    loadDocuments();
  } catch (err) {
    Swal.fire({
      icon: 'error',
      title: 'បរាជ័យ',
      text: err.response?.data?.message || 'មិនអាចរក្សាទុកទីតាំងបានឡើយ!',
    });
  } finally {
    savingMovedPosition.value = false;
  }
};

const activeDisplayDoc = computed(() => {
  if (activeViewTab.value && activeViewTab.value.startsWith('ATTACHED_')) {
    const idx = Number(activeViewTab.value.replace('ATTACHED_', ''));
    return currentViewDoc.value?.attached_letters?.[idx] || currentViewDoc.value;
  }
  return currentViewDoc.value;
});

const openViewModal = async (doc) => {
  currentViewDoc.value = { ...doc };
  if (!currentViewDoc.value.response_number && (doc.document_number || doc.doc_number)) {
    currentViewDoc.value.response_number = doc.document_number || doc.doc_number;
  }
  activeViewTab.value = 'ALL';
  originalContentBackup.value = doc.content || '';
  hasMovedOpinionBox.value = false;
  previewAsPages.value = true;
  viewDocGuides.value = [];
  viewTab.value = 'doc';
  activeViewPdfRevId.value = null;
  clearViewPdfBlobUrl();
  clearPdfCompareBlobUrls();
  if (isPdfOutboundDoc(doc) && doc.file_path) {
    loadViewPdfBlob(doc.id, 'view', null);
  }
  showViewModal.value = true;

  try {
    const res = await apiGetOutboundDocument(doc.id);
    if (res.data?.data) {
      const full = res.data.data;
      if (!full.response_number && (doc.response_number || doc.document_number || doc.doc_number)) {
        full.response_number = doc.response_number || doc.document_number || doc.doc_number;
      }
      currentViewDoc.value = full;
      originalContentBackup.value = full.content || '';
      const isPdf = isPdfOutboundDoc(full);
      const revList = isPdf ? getPdfRevisions(full) : [...(full.revisions || [])].sort((a, b) => a.revision_number - b.revision_number);
      if (revList.length >= 2) {
        const latestRev = revList[revList.length - 1];
        const latestRetRev = isPdf ? getLatestReturnPdfRevision(full) : null;
        if (latestRetRev && Number(latestRetRev.id) !== Number(latestRev.id)) {
          selectedFromRevId.value = latestRetRev.id;
        } else {
          selectedFromRevId.value = revList[revList.length - 2].id;
        }
        selectedToRevId.value = latestRev.id;
      } else if (revList.length === 1) {
        selectedFromRevId.value = revList[0].id;
        selectedToRevId.value = revList[0].id;
      }
    }
  } catch (err) {
    console.error('Failed to load document details:', err);
  } finally {
    nextTick(() => {
      initPreviewDraggable();
    });
  }
};

const printCurrentViewDoc = () => {
  if (!currentViewDoc.value) return;
  ensureLcDocCss();

  // If a specific document is chosen in activeViewTab and not 'ALL'
  if (activeViewTab.value && activeViewTab.value !== 'ALL') {
    const targetDoc = activeDisplayDoc.value || currentViewDoc.value;
    const rawContent = targetDoc.content || '';
    const isV2 = rawContent.includes('data-doc-v="2"');
    if (isV2) {
      const liveHtml = (activeViewTab.value === 'MAIN' && previewPaperRef.value) ? serializeCleanOpinionHtml(previewPaperRef.value) : rawContent;
      const { html } = renderPagesHtml(liveHtml, {
        documentNumber: targetDoc.response_number || currentViewDoc.value?.response_number || '',
        footerHtml: defaultFooterHtml.value,
        scale: 1,
      });
      openPrintPagesWindow(html, targetDoc.title || 'ឯកសាររដ្ឋបាល');
      return;
    }
  }

  // Default: Print full consecutive document package (Main + Attached Letters)!
  let printHtml = '';
  if (currentViewDoc.value.content) {
    const liveHtml = previewPaperRef.value ? serializeCleanOpinionHtml(previewPaperRef.value) : currentViewDoc.value.content;
    const mainRender = renderPagesHtml(liveHtml, {
      documentNumber: currentViewDoc.value.response_number || '',
      footerHtml: defaultFooterHtml.value,
      scale: 1,
    });
    printHtml += mainRender.html;
  }

  const attached = currentViewDoc.value.attached_letters || [];
  attached.forEach((att) => {
    if (!att.content) return;
    const attRender = renderPagesHtml(att.content, {
      documentNumber: att.response_number || currentViewDoc.value?.response_number || '',
      footerHtml: defaultFooterHtml.value,
      scale: 1,
    });
    printHtml += attRender.html;
  });

  openPrintPagesWindow(printHtml, currentViewDoc.value.title || 'ឯកសាររដ្ឋបាល');
  return;

  let rawHtml = rawContent;

  const printWindow = window.open('', '_blank');
  if (!printWindow) return;

  // Clean up using DOM parser so NOTHING prints as visual lines or badges on paper
  const tempDoc = new DOMParser().parseFromString(rawHtml, 'text/html');
  tempDoc.querySelectorAll('.page-break').forEach(el => {
    el.className = 'page-break';
    el.removeAttribute('style');
    el.innerHTML = '';
  });
  tempDoc.querySelectorAll('.page-break-badge').forEach(el => el.remove());
  tempDoc.querySelectorAll('.page-number-header').forEach(el => el.remove());
  const content = tempDoc.body.innerHTML;

  printWindow.document.write(`
    <!DOCTYPE html>
    <html>
      <head>
        <title>${currentViewDoc.value.title || 'ឯកសាររដ្ឋបាល'}</title>
        <style>
          @import url('https://fonts.googleapis.com/css2?family=Moul&family=Siemreap&family=Battambang:wght@400;700&display=swap');
          @page {
            size: A4 portrait;
            margin: 20mm 20mm 20mm 25mm;
          }
          body {
            font-family: 'Khmer OS Siemreap', 'Siemreap', sans-serif;
            font-size: 12pt;
            line-height: 2.1 !important;
            color: #000;
            background: #fff;
            margin: 0;
            padding: 0;
            text-rendering: optimizeLegibility;
          }
          p, div { line-height: 2.1 !important; }
          table { width: 100%; border-collapse: collapse; line-height: 2.1 !important; }
          tr { page-break-inside: avoid !important; break-inside: avoid !important; }
          ${isV2 ? DOC_CSS : ''}
          .page-break {
            page-break-before: always !important;
            break-before: page !important;
            border: none !important;
            border-top: none !important;
            border-bottom: none !important;
            outline: none !important;
            box-shadow: none !important;
            height: 0 !important;
            margin: 0 !important;
            padding: 0 !important;
            background: transparent !important;
            display: block !important;
          }
          .page-break-badge, .page-number-header { display: none !important; }
          .page-number-footer {
            text-align: center !important;
            font-family: 'Khmer OS Siemreap', 'Siemreap', sans-serif !important;
            font-size: 10.5pt !important;
            color: #333 !important;
            margin-top: 35px !important;
            margin-bottom: 15px !important;
            page-break-after: avoid !important;
          }
          .closing-and-signature-block,
          .drafter-signature-table,
          .review-signatures-wrapper,
          .opinion-boxes-row {
            page-break-inside: avoid !important;
            break-inside: avoid !important;
          }
          .draggable-opinion-box {
            display: inline-block !important;
            vertical-align: top !important;
            box-sizing: border-box !important;
          }
          .opinion-boxes-row {
            display: flex !important;
            flex-wrap: wrap !important;
            justify-content: center !important;
            align-items: flex-start !important;
            gap: 8px 14px !important;
            width: 100% !important;
            margin-top: 8px !important;
            clear: both !important;
            box-sizing: border-box !important;
          }
        </style>
      </head>
      <body>
        ${isV2 ? `<div class="lc-doc">${content}</div>` : content}
        <script>
          window.onload = function() {
            window.print();
            window.onafterprint = function() { window.close(); };
          };
        <\/script>
      </body>
    </html>
  `);
  printWindow.document.close();
};

const recallAction = async (doc) => {
  const result = await Swal.fire({
    title: 'តើលោកអ្នកចង់ទាញយកមកវិញមែនទេ?',
    text: 'លិខិតនេះនឹងត្រឡប់ទៅជា «សេចក្តីព្រាង» វិញដើម្បីឱ្យលោកអ្នកអាចកែសម្រួលបាន!',
    icon: 'question',
    showCancelButton: true,
    confirmButtonText: 'ទាញយកមកវិញ',
    cancelButtonText: 'បោះបង់',
  });
  if (!result.isConfirmed) return;

  try {
    await apiRecallOutboundDocument(doc.id);
    Swal.fire({ icon: 'success', title: 'បានទាញយកមកវិញ!', timer: 1500, showConfirmButton: false });
    loadDocuments();
  } catch (err) {
    Swal.fire({ icon: 'error', title: 'បរាជ័យ', text: err.response?.data?.message || 'មិនអាចទាញយកមកវិញបានឡើយ!' });
  }
};

const deleteButtonLabel = (doc) => {
  if (!doc) return 'លុប';
  if (doc.status === 'DRAFT') return 'លុបសេចក្តីព្រាង';
  if (doc.status === 'RETURNED') return 'លុបឯកសារដែលបានបញ្ជូនត្រឡប់';
  return 'លុបឯកសារនេះ';
};

const deleteAction = async (doc) => {
  if (!doc) return;
  const isReturned = (doc.status === 'RETURNED');
  const isDraft = (doc.status === 'DRAFT');
  const docTypeLabel = isDraft
    ? 'សេចក្តីព្រាងនេះ'
    : (isReturned ? 'ឯកសារដែលថ្នាក់ដឹកនាំបានបញ្ជូនត្រឡប់មកវិញនេះ' : 'ឯកសារនេះ');
  const result = await Swal.fire({
    title: 'តើលោកអ្នកពិតជាចង់លុបមែនទេ?',
    text: `${docTypeLabel} នឹងត្រូវលុបចេញពីប្រព័ន្ធទាំងស្រុង!`,
    icon: 'warning',
    showCancelButton: true,
    confirmButtonColor: '#d33',
    confirmButtonText: 'យល់ព្រមលុប',
    cancelButtonText: 'បោះបង់',
  });
  if (!result.isConfirmed) return;

  try {
    await apiDeleteOutboundDocument(doc.id);
    Swal.fire({ icon: 'success', title: 'បានលុបជោគជ័យ!', timer: 1500, showConfirmButton: false });
    if (showViewModal.value && currentViewDoc.value?.id === doc.id) {
      showViewModal.value = false;
    }
    if (showCreateModal.value && editingDocId.value === doc.id) {
      showCreateModal.value = false;
    }
    loadOptions();
    loadDocuments();
  } catch (err) {
    Swal.fire({ icon: 'error', title: 'បរាជ័យ', text: err.response?.data?.message || 'មិនអាចលុបបានឡើយ!' });
  }
};

// Permission Helpers (Strict Current Custodian: only when document is currently with oneself)
const canReview = (doc) => {
  if (!doc) return false;
  const myId = Number(userStore.id);
  if (doc.status === 'UNDER_REVIEW') {
    return Number(doc.current_approver_id) === myId;
  }
  // Intermediate leader who received a RETURNED doc can forward back up OR return further down to drafter
  if (doc.status === 'RETURNED' && Number(doc.current_approver_id) === myId && Number(doc.drafted_by) !== myId) {
    return true;
  }
  return false;
};

const canEdit = (doc) => {
  if (!doc) return false;
  const myId = Number(userStore.id);
  if (doc.status === 'DRAFT') {
    return Number(doc.drafted_by) === myId;
  }
  if (doc.status === 'RETURNED') {
    return Number(doc.current_approver_id) === myId || (!doc.current_approver_id && Number(doc.drafted_by) === myId);
  }
  // Superior / Approver can edit ONLY when forwarded directly to them while UNDER_REVIEW
  if (doc.status === 'UNDER_REVIEW') {
    return Number(doc.current_approver_id) === myId;
  }
  return false;
};

const canRecall = (doc) => {
  // Requirement 5: When submitted to superiors (UNDER_REVIEW), drafter cannot recall or delete;
  // it must wait for leader review or return.
  return false;
};

const isDeptDirectorUser = computed(() => {
  const posLevel = userStore.position ? Number(userStore.position.level) : 99;
  const isAdmin = (userStore.level && userStore.level.toUpperCase() === 'ADMIN');
  return isAdmin || posLevel <= 4 || (userStore.level && userStore.level.toUpperCase() === 'DIRECTOR');
});

const isApprovedByDg = (doc) => {
  if (!doc) return false;
  return doc.status === 'APPROVED_BY_DG' || Boolean(doc.approved_at) || doc.current_stage === 'COMPLETED';
};

const canDelete = (doc) => {
  if (!doc) return false;
  if (isApprovedByDg(doc)) return false;
  if (doc.status === 'CANCELLED') return false;

  const isDrafter = (doc.drafted_by === userStore.id);
  const isAdmin = (userStore.level && userStore.level.toUpperCase() === 'ADMIN');
  const myLevel = userStore.position?.level != null ? Number(userStore.position.level) : 99;
  const isDirectorOrHigher = isAdmin || myLevel <= 4 || isDeptDirectorUser.value;

  // Requirement 5 & 6: Drafter can delete only when in DRAFT (or when RETURNED by leader).
  // Once submitted to superiors (UNDER_REVIEW), drafter cannot delete!
  if (doc.status === 'UNDER_REVIEW') {
    return isAdmin;
  }

  if (['DRAFT', 'RETURNED'].includes(doc.status)) {
    if (isDrafter || isAdmin) return true;
  }

  const myDeptId = userStore.department_id || userStore.department?.id;
  const isSameDept = Boolean(myDeptId) && (
    Number(doc.department_id) === Number(myDeptId) ||
    Number(doc.drafted_by_user?.department_id) === Number(myDeptId)
  );

  // Check if Department Director has signed
  const hasDirectorApproval = (doc.approvals || []).some(
    (app) => app.user?.position?.level != null && Number(app.user.position.level) <= 4
  );
  const stagePassed = ['LEADERSHIP', 'DG'].includes(doc.current_stage) || doc.status === 'APPROVED_BY_DG';
  const hasDirectorSigned = hasDirectorApproval || stagePassed;

  if (hasDirectorSigned) {
    return isDirectorOrHigher;
  }

  if (isAdmin) return true;
  if (isDirectorOrHigher && isSameDept) return true;

  return false;
};

const getFullImageUrl = (path) => {
  if (!path) return '';
  if (
    path.startsWith('http://') ||
    path.startsWith('https://') ||
    path.startsWith('blob:') ||
    path.startsWith('data:')
  ) {
    return path;
  }
  const backendBase = (import.meta.env.VITE_APP_API_URL || import.meta.env.VITE_API_URL || 'http://localhost:8000')
    .replace(/\/api\/?$/, '');

  let cleanPath = path.replace(/^\//, '');
  if (cleanPath.includes('users/profile-images/') && !cleanPath.includes('thumbnails/')) {
    cleanPath = cleanPath.replace('users/profile-images/', 'users/profile-images/thumbnails/');
  }
  if (!cleanPath.startsWith('storage/') && !cleanPath.startsWith('uploads/')) {
    cleanPath = `storage/${cleanPath}`;
  }
  return `${backendBase}/${cleanPath}`;
};

const formatDate = (val) => {
  if (!val) return '--';
  try {
    const d = new Date(val);
    if (isNaN(d.getTime())) return val;
    const day = String(d.getDate()).padStart(2, '0');
    const month = String(d.getMonth() + 1).padStart(2, '0');
    const year = d.getFullYear();
    const time = d.toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' });
    return `${day}/${month}/${year} ${time}`;
  } catch {
    return val;
  }
};

const formatDateShort = (val) => {
  if (!val) return '';
  try {
    const d = new Date(val);
    if (isNaN(d.getTime())) return val;
    const day = String(d.getDate()).padStart(2, '0');
    const month = String(d.getMonth() + 1).padStart(2, '0');
    const year = d.getFullYear();
    return `${day}/${month}/${year}`;
  } catch {
    return val;
  }
};

const formatReferenceText = (text) => {
  if (!text) return '';
  return text.replace(/(\d{4})-(\d{2})-(\d{2})T\d{2}:\d{2}:\d{2}(?:\.\d+)?Z?/g, (match, y, m, d) => {
    return `${d}/${m}/${y}`;
  });
};

const formatActionName = (action) => {
  switch (action) {
    case 'SUBMIT': return 'ដាក់ស្នើឆ្លង';
    case 'EDIT': return 'កែសម្រួលខ្លឹមសារ';
    case 'FORWARD': return 'ចារបញ្ជូនបន្ត';
    case 'RETURN': return 'បញ្ជូនត្រឡប់';
    case 'DG_APPROVE': return 'ឯកភាពស្ថាពរ';
    case 'RECALL': return 'ទាញយកមកវិញ';
    default: return action;
  }
};

const formatDateTime = (val) => formatDate(val);

const getApprovalActionBadgeClass = (action) => {
  switch (action) {
    case 'SUBMIT':
      return 'badge-primary';
    case 'EDIT':
      return 'badge-warning text-dark';
    case 'FORWARD':
      return 'badge-info';
    case 'RETURN':
      return 'badge-danger';
    case 'DG_APPROVE':
      return 'badge-success';
    case 'RECALL':
      return 'badge-secondary';
    default:
      return 'badge-light border';
  }
};

onMounted(() => {
  loadOptions();
  loadDocuments();
});

onUnmounted(() => {
  if (cleanupPreviewDraggable) {
    cleanupPreviewDraggable();
    cleanupPreviewDraggable = null;
  }
  clearSelectedFilePreviewUrl();
  clearViewPdfBlobUrl();
  clearRefPdfBlobUrl();
  clearPdfCompareBlobUrls();
});
</script>

<style scoped>
/* Draggable Leadership Opinion Box & Handles */
:deep(.draggable-opinion-box) {
  position: relative;
  display: inline-block !important;
  box-sizing: border-box !important;
  border: 1px dashed transparent !important;
  background: transparent !important;
  vertical-align: top !important;
  transition: box-shadow 0.15s ease;
}

:deep(.opinion-boxes-row) {
  display: flex !important;
  flex-wrap: wrap !important;
  justify-content: center !important;
  align-items: flex-start !important;
  gap: 8px 14px !important;
  width: 100% !important;
  margin-top: 8px !important;
  clear: both !important;
  box-sizing: border-box !important;
}

:deep(.draggable-opinion-box:hover),
:deep(.draggable-opinion-box.is-selected) {
  outline: 1.5px dashed #2563eb !important;
  outline-offset: 2px;
}

:deep(.draggable-opinion-box:hover .box-handle),
:deep(.draggable-opinion-box.is-selected .box-handle) {
  display: block !important;
}

:deep(.draggable-opinion-box.is-dragging) {
  opacity: 0.92;
  box-shadow: 0 8px 24px rgba(37, 99, 235, 0.25) !important;
  cursor: grabbing !important;
  z-index: 100 !important;
}

:deep(.draggable-opinion-box.is-resizing) {
  opacity: 0.95;
  outline: 1.5px dashed #2563eb !important;
  user-select: none !important;
  z-index: 100 !important;
}

:deep(.draggable-opinion-box.is-locked-box) {
  cursor: default !important;
  outline: none !important;
  border: 1px dashed transparent !important;
}
:deep(.draggable-opinion-box.is-locked-box:hover) {
  outline: none !important;
}
:deep(.draggable-opinion-box.is-locked-box .box-handle) {
  display: none !important;
}

:deep(.draggable-opinion-box.is-blocked) {
  outline: 2px dashed #dc2626 !important;
  background-color: rgba(254, 226, 226, 0.35) !important;
}

/* Ensure report signature table always aligns cells to the top row */
:deep(.drafter-signature-table) {
  width: 100% !important;
  border-collapse: collapse !important;
}
:deep(.drafter-signature-table tr) {
  vertical-align: top !important;
}
:deep(.drafter-signature-table td) {
  vertical-align: top !important;
}
:deep(.document-paper-preview:not(.lc-doc) .drafter-signature-table .opinion-left-col),
:deep(.review-position-paper:not(.lc-doc) .drafter-signature-table .opinion-left-col) {
  width: 50% !important;
  vertical-align: top !important;
  text-align: center !important;
}
:deep(.lc-doc .drafter-signature-table .opinion-left-col) {
  vertical-align: top !important;
  text-align: center !important;
}
:deep(.drafter-signature-table.drafter-signature-report td.opinion-left-col),
:deep(.lc-doc .drafter-signature-table.drafter-signature-report td.opinion-left-col) {
  width: 38% !important;
  max-width: 38% !important;
  text-align: center !important;
  vertical-align: top !important;
  padding-right: 10px !important;
  box-sizing: border-box !important;
}
:deep(.drafter-signature-table.drafter-signature-report td.report-drafter-col),
:deep(.lc-doc .drafter-signature-table.drafter-signature-report td.report-drafter-col) {
  width: 62% !important;
  max-width: 62% !important;
  text-align: center !important;
  vertical-align: top !important;
  padding-left: 10px !important;
  box-sizing: border-box !important;
}
:deep(.report-drafter-wrap) {
  display: inline-block !important;
  text-align: center !important;
  width: 100% !important;
  max-width: 100% !important;
}
:deep(.report-drafter-wrap [data-field="date-lunar"]),
:deep(.report-drafter-wrap [data-field="date-solar"]) {
  white-space: nowrap !important;
  font-size: 11.5pt !important;
  line-height: 1.5 !important;
}
.lc-pages-detail {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 18px;
}
.lc-guides-overlay {
  position: absolute;
  left: 0;
  top: 0;
  width: 794px;
  height: 0;
  pointer-events: none;
}
.lc-guide-line {
  position: absolute;
  left: 0;
  right: 0;
  border-top: 2px dashed #2457c5;
  opacity: 0.75;
}
.lc-guide-line span {
  position: absolute;
  right: 10px;
  top: -13px;
  background: #2457c5;
  color: #fff;
  font: 12px/1.6 'Khmer OS Siemreap', 'Siemreap', system-ui, sans-serif;
  padding: 1px 8px;
  border-radius: 999px;
}

:deep(.box-handle) {
  display: none;
  position: absolute;
  width: 8px;
  height: 8px;
  background-color: #2563eb;
  border: 1px solid #ffffff;
  box-sizing: border-box;
  z-index: 30;
  border-radius: 1px;
}
:deep(.box-handle.handle-tl) { top: -4.5px; left: -4.5px; cursor: nwse-resize; }
:deep(.box-handle.handle-tc) { top: -4.5px; left: calc(50% - 4px); cursor: ns-resize; }
:deep(.box-handle.handle-tr) { top: -4.5px; right: -4.5px; cursor: nesw-resize; }
:deep(.box-handle.handle-ml) { top: calc(50% - 4px); left: -4.5px; cursor: ew-resize; }
:deep(.box-handle.handle-mr) { top: calc(50% - 4px); right: -4.5px; cursor: ew-resize; }
:deep(.box-handle.handle-bl) { bottom: -4.5px; left: -4.5px; cursor: nesw-resize; }
:deep(.box-handle.handle-bc) { bottom: -4.5px; left: calc(50% - 4px); cursor: ns-resize; }
:deep(.box-handle.handle-br) { bottom: -4.5px; right: -4.5px; cursor: nwse-resize; }

:deep(.opinion-box-comment[contenteditable="true"]:hover),
:deep(.opinion-box-date[contenteditable="true"]:hover) {
  background-color: #f1f5f9;
  border-radius: 2px;
  cursor: text;
}

:deep(.opinion-box-comment[contenteditable="true"]:focus),
:deep(.opinion-box-date[contenteditable="true"]:focus) {
  outline: 1.5px dashed #2563eb !important;
  background-color: #ffffff !important;
  border-radius: 2px;
  padding: 1px 3px;
  cursor: text;
}

@media print {
  :deep(.box-handle),
  :deep(.draggable-opinion-box .box-handle) {
    display: none !important;
  }
  :deep(.draggable-opinion-box) {
    outline: none !important;
    box-shadow: none !important;
  }
}

.stat-card {
  transition: all 0.25s ease-in-out;
  cursor: pointer;
}
.stat-card:hover {
  transform: translateY(-2px);
}
.active-tab {
  border-width: 2px !important;
  background-color: #ffffff !important;
}
.custom-modal-backdrop {
  position: fixed;
  top: 0;
  left: 0;
  width: 100vw;
  height: 100vh;
  background: rgba(0, 0, 0, 0.65);
  z-index: 1055;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 1rem;
}
.document-paper-preview {
  font-family: 'Khmer OS Siemreap', 'Siemreap', sans-serif;
  font-size: 12pt;
  line-height: 2.1;
  color: #111;
}

:deep(.document-paper-preview .page-break) {
  page-break-before: always !important;
  break-before: page !important;
  display: block !important;
  margin: 45px -55px 30px -55px !important;
  height: 26px !important;
  padding: 0 !important;
  background-color: #525659 !important;
  border-top: 1px solid #3a3d40 !important;
  border-bottom: 1px solid #3a3d40 !important;
  box-shadow: inset 0 4px 8px rgba(0, 0, 0, 0.35) !important;
  position: relative !important;
  user-select: none !important;
  clear: both !important;
}

:deep(.document-paper-preview .page-break-badge) {
  user-select: none !important;
  position: absolute !important;
  top: 50% !important;
  left: 50% !important;
  transform: translate(-50%, -50%) !important;
  background: #1e40af !important;
  color: #ffffff !important;
  padding: 2px 18px !important;
  border-radius: 12px !important;
  font-size: 9pt !important;
  font-family: sans-serif !important;
  font-weight: bold !important;
  box-shadow: 0 2px 5px rgba(0, 0, 0, 0.3) !important;
  z-index: 10 !important;
}

:deep(.document-paper-preview .page-number-header) {
  display: none !important;
}

:deep(.document-paper-preview .page-number-footer) {
  text-align: center !important;
  font-family: 'Khmer OS Siemreap', 'Siemreap', sans-serif !important;
  font-size: 11pt !important;
  color: #444 !important;
  margin-top: 35px !important;
  margin-bottom: 15px !important;
  user-select: none !important;
  clear: both !important;
}

/* Workflow Avatars in Status Column */
.workflow-avatar-wrapper {
  position: relative;
  display: inline-flex;
}
.workflow-avatar {
  width: 34px;
  height: 34px;
  min-width: 34px;
  min-height: 34px;
  object-fit: cover;
  border-radius: 50%;
  border: 2px solid #ffffff;
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.18);
  transition: transform 0.2s ease, box-shadow 0.2s ease;
  cursor: pointer;
}
.workflow-avatar:hover {
  transform: scale(1.15);
  box-shadow: 0 4px 10px rgba(0, 0, 0, 0.25);
  z-index: 5;
}
.workflow-avatar-fallback {
  width: 34px;
  height: 34px;
  min-width: 34px;
  min-height: 34px;
  border-radius: 50%;
  border: 2px solid #ffffff;
  display: flex;
  align-items: center;
  justify-content: center;
  font-weight: bold;
  font-size: 13px;
  color: #ffffff;
  cursor: pointer;
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.18);
  transition: transform 0.2s ease;
}
.workflow-avatar-fallback:hover {
  transform: scale(1.15);
  z-index: 5;
}
.workflow-avatar-drafter {
  background: linear-gradient(135deg, #1e40af, #3b82f6);
}
.workflow-avatar-reviewer {
  background: linear-gradient(135deg, #b45309, #f59e0b);
}
.workflow-avatar-dg {
  background: linear-gradient(135deg, #15803d, #22c55e);
}
</style>
