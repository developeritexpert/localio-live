<div class="nk-block nk-block-lg">
    <div class="nk-block-head nk-block-head-sm">
        <div class="nk-block-between">
            <div class="nk-block-head-content">
                <h3 class="nk-block-title page-title">Business</h3>
            </div>

            {{-- 👇 Naya center block - Country/Region switcher --}}
            <div class="nk-block-head-content">
                <div class="form-group position-relative mb-0" style="min-width: 220px;">
                    <div class="position-relative">
                        <select
                            class="form-control @error('languages_supported') is-invalid @enderror pe-5"
                            wire:model.live="languages_supported">
                            <option value="">Select Region</option>
                            @foreach ($languages as $language)
                            <option value="{{ $language->id }}">{{ $language->name }}</option>
                            @endforeach
                        </select>
                        <i class="fa fa-chevron-down position-absolute"
                            style="right: 15px; top: 50%; transform: translateY(-50%); pointer-events: none;"></i>
                    </div>
                    @error('languages_supported')
                    <div class="text-danger small">{{ $message }}</div>
                    @enderror
                </div>
            </div>
            {{-- 👆 Naya block yahan tak --}}

            <!-- <div class="nk-block-head-content">
                <div class="toggle-wrap nk-block-tools-toggle">
                    ...
                </div>
            </div> -->
        </div>
    </div>
    {{-- @if ($businessId) --}}
    <form wire:submit.prevent="{{ $businessId ? 'updateBusiness' : 'storeBusiness' }}" method="POST"
        enctype="multipart/form-data"
        x-data="{
                isAffiliate: @entangle('is_affiliate').live,
                editing: false,
                originalUrl: @entangle('affiliate_link').live,
                tempUrl: @entangle('affiliate_link').live,
                validationError: '',
                startEdit() {
                    this.editing = true;
                    this.originalUrl = this.tempUrl;
                    this.validationError = '';
                    this.$nextTick(() => this.$refs.urlInput && this.$refs.urlInput.focus());
                },
                saveEdit() {
                    this.validationError = '';
                    const urlPattern = /^(https?:\/\/)?(localhost(:\d+)?|[\da-z\.-]+\.[a-z\.]{2,6})(:[0-9]+)?(\/[\/\w \.-]*)*\/?(\?[;&a-z\d%_\.~+=-]*)?(#[a-z\d_-]*)?$/i;

                    if (this.tempUrl && this.tempUrl.trim() !== '' && !urlPattern.test(this.tempUrl)) {
                        this.validationError = 'Please enter a valid URL';
                        return;
                    }

                    this.editing = false;
                },
                cancelEdit() {
                    this.tempUrl = this.originalUrl;
                    this.validationError = '';
                    this.editing = false;
                }
            }">
        @if($is_affiliate == 0)
        <div x-show="!isAffiliate" x-cloak class="alert alert-warning py-2 px-3 mb-3 d-flex align-items-center"
            role="alert"
            style="font-size: 0.875rem; border-left: 4px solid #ffc107; background-color: #fffbeb;">
            <em class="icon ni ni-alert-circle me-2 fs-5 text-warning"></em>
            <span class="fw-bold text-dark">NO AFFILIATE URL ADDED</span>
        </div>
        @endif
        @if (session()->has('error'))
        <div class="alert alert-danger alert-icon alert-dismissible mb-3" role="alert">
            <em class="icon ni ni-cross-circle"></em>
            <strong>Error:</strong> {{ session('error') }}
            <button class="close" data-bs-dismiss="alert"></button>
        </div>
        @endif

        @if (session()->has('success'))
        <div class="alert alert-success alert-icon alert-dismissible mb-3" role="alert">
            <em class="icon ni ni-check-circle"></em>
            <strong>Success:</strong> {{ session('success') }}
            <button class="close" data-bs-dismiss="alert"></button>
        </div>
        @endif

        @if ($errors->any())
        <div class="alert alert-danger mb-3" role="alert">
            <h6 class="alert-heading fw-bold mb-1"><em class="icon ni ni-alert-circle me-1"></em> Please fix the following errors:</h6>
            <ul class="mb-0 ps-3">
                @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
        @endif

        <div class="row">
            <div class="col-md-8">
                {{-- =====================================================
                         AI OUTPUT UPLOAD PANEL
                         Paste full AI-generated text to auto-fill all fields
                    ====================================================== --}}
                <div class="card card-bordered mb-3 border-primary"
                    x-data="{
                             open: false,
                             copyTemplate() {
                                 const t = '[name]\nBusiness Name Here\n\n[short_description]\nA short summary.\n\n[description_title]\nWhat is Business Name?\n\n[business_description]\n<p>Full HTML description...</p>\n\n[long_preview_description]\n<p>Extended preview description...</p>\n\n[offerings_top_text]\n<p>Services introduction text...</p>\n\n[after_image_description]\n[headline]Feature Capability 1[/headline]\n<p>Description of capability 1...</p>\n\n[headline]Feature Capability 2[/headline]\n<p>Description of capability 2...</p>\n\n[features]\nFeature Name 1\nFeature Name 2\nFeature Name 3\n\n[usps]\nFree domain & SSL certificate\n24/7 customer support\n99.9% uptime guarantee\nOne-click install\nFree CDN included';
                                 navigator.clipboard.writeText(t).then(function() {
                                     alert('Format template copied to clipboard! Paste it in your AI chat and ask it to fill in the content, then paste the result back here.');
                                 }).catch(function() {
                                     prompt('Copy this format template:', t);
                                 });
                             }
                         }">
                    {{-- Card Header / Toggle --}}
                    <div class="card-header d-flex align-items-center justify-content-between py-2 px-3"
                        style="cursor:pointer; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); border-radius: 4px 4px 0 0;"
                        @click="open = !open">
                        <div class="d-flex align-items-center gap-2">
                            <span style="font-size:1.1rem;">&#129302;</span>
                            <span class="fw-semibold text-white" style="font-size:0.95rem; letter-spacing:0.01em;">
                                AI Output Upload
                            </span>
                            <span class="badge bg-white text-primary ms-1" style="font-size:0.72rem;">
                                Auto-fill all fields
                            </span>
                        </div>
                        <em class="icon ni text-white" :class="open ? 'ni-chevron-up' : 'ni-chevron-down'"></em>
                    </div>

                    {{-- Collapsible Body --}}
                    <div x-show="open" x-cloak
                        x-transition:enter="transition ease-out duration-200"
                        x-transition:enter-start="opacity-0"
                        x-transition:enter-end="opacity-100">
                        <div class="card-inner">
                            {{-- Instructions --}}
                            <div class="alert alert-info py-2 px-3 mb-3 d-flex align-items-start " style="font-size:0.82rem;">
                                <em class="icon ni ni-info me-1 mt-1 flex-shrink-0"></em>
                                <div>
                                    <strong>How to use:</strong>
                                    Click <em>Copy Format Template</em>, paste it into your AI chat, and ask it to fill in the content for this business.
                                    Then paste the AI response below and click <strong>Apply Content</strong> &mdash; all fields will be auto-filled.
                                </div>
                            </div>

                            {{-- Copy Format Button --}}
                            <div class="mb-3">
                                <button type="button" class="btn btn-sm btn-outline-secondary" @click="copyTemplate()">
                                    <em class="icon ni ni-copy me-1"></em> Copy Format Template
                                </button>
                                <span class="text-muted ms-2" style="font-size:0.78rem;">
                                    Copies the required AI output format to your clipboard
                                </span>
                            </div>

                            {{-- Textarea --}}
                            <div class="form-group mb-3">
                                <label class="form-label fw-semibold mb-1">
                                    Paste AI-generated content below:
                                </label>
                                <textarea
                                    wire:model="aiOutputText"
                                    class="form-control font-monospace"
                                    rows="18"
                                    placeholder="[name]&#10;Business Name Here&#10;&#10;[short_description]&#10;A short description...&#10;&#10;[business_description]&#10;<p>Full description HTML...</p>&#10;&#10;[usps]&#10;USP line 1&#10;USP line 2&#10;&#10;... etc"
                                    style="resize:vertical; font-size:0.82rem; line-height:1.5; border: 2px solid #dee2e6; border-radius:6px;"></textarea>
                            </div>

                            {{-- Status Feedback --}}
                            @if($aiApplyStatus === 'success')
                            <div class="alert alert-success py-2 px-3 mb-3 d-flex align-items-center gap-2" style="font-size:0.84rem;">
                                <em class="icon ni ni-check-circle-fill text-success"></em>
                                {{ $aiApplyMessage }}
                            </div>
                            @elseif($aiApplyStatus === 'error')
                            <div class="alert alert-danger py-2 px-3 mb-3 d-flex align-items-center gap-2" style="font-size:0.84rem;">
                                <em class="icon ni ni-alert-circle text-danger"></em>
                                {{ $aiApplyMessage }}
                            </div>
                            @endif

                            {{-- Action Buttons --}}
                            <div class="d-flex gap-2 align-items-center">
                                <button
                                    type="button"
                                    wire:click="parseAndApplyAiOutput"
                                    wire:loading.attr="disabled"
                                    class="btn btn-primary"
                                    style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); border: none;">
                                    <span wire:loading.remove wire:target="parseAndApplyAiOutput">
                                        <em class="icon ni ni-spark me-1"></em> Apply Content
                                    </span>
                                    <span wire:loading wire:target="parseAndApplyAiOutput">
                                        <span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>
                                        Applying...
                                    </span>
                                </button>
                                <button type="button" class="btn btn-outline-secondary btn-sm"
                                    wire:click="$set('aiOutputText', '')"
                                    wire:click.prevent
                                    title="Clear the textarea">
                                    <em class="icon ni ni-trash"></em> Clear
                                </button>
                                <span class="text-muted ms-auto" style="font-size:0.76rem;">
                                    Only filled sections will overwrite existing field values.
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
                {{-- END AI Output Upload Panel --}}

                <!-- Business Name Section -->

                <div class="card card-bordered mb-3">
                    <div class="card-inner">
                        <div class="form-group d-flex justify-content-between align-items-center">
                            <label class="form-label">Business Name</label>

                        </div>
                        <div class="form-group">
                            <input type="text" class="form-control @error('name') is-invalid @enderror"
                                wire:model.live="name" />
                            @error('name')
                            <div class="text-danger">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                </div>

                {{-- Basic Business Information ("At a glance") --}}
                <div class="card card-bordered mb-3">
                    <div class="card-inner">
                        <div class="form-group mb-2">
                            <label class="form-label fw-bold" style="font-size: 1rem; color: #1e3050;">Basic Business Information ("At a glance")</label>
                            <span class="text-muted d-block" style="font-size:0.8rem;">Values displayed in the "At a glance" card on the business profile page.</span>
                        </div>
                        <div class="row g-3">
                            <div class="col-md-6 col-12">
                                <div class="form-group">
                                    <label class="form-label" for="main_offering">{{ static_text('main_offering') ?: 'Main offering' }}</label>
                                    <input type="text" class="form-control @error('main_offering') is-invalid @enderror"
                                        id="main_offering"
                                        placeholder="e.g. Web hosting and domain services"
                                        wire:model.live="main_offering" />
                                    @error('main_offering')
                                    <div class="text-danger mt-1" style="font-size:0.82rem;">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>
                            <div class="col-md-6 col-12">
                                <div class="form-group">
                                    <label class="form-label" for="suitable_for">{{ static_text('suitable_for') ?: 'Suitable for' }}</label>
                                    <input type="text" class="form-control @error('suitable_for') is-invalid @enderror"
                                        id="suitable_for"
                                        placeholder="e.g. Website owners, bloggers, small businesses, and online stores"
                                        wire:model.live="suitable_for" />
                                    @error('suitable_for')
                                    <div class="text-danger mt-1" style="font-size:0.82rem;">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>
                            @if(!empty($glanceOption3Label))
                            <div class="col-md-6 col-12">
                                <div class="form-group">
                                    <label class="form-label" for="glance_option_3">{{ $glanceOption3Label }}</label>
                                    <input type="text" class="form-control @error('glance_option_3') is-invalid @enderror"
                                        id="glance_option_3"
                                        placeholder="Value for {{ $glanceOption3Label }}"
                                        wire:model.live="glance_option_3" />
                                    @error('glance_option_3')
                                    <div class="text-danger mt-1" style="font-size:0.82rem;">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>
                            @endif
                            @if(!empty($glanceOption4Label))
                            <div class="col-md-6 col-12">
                                <div class="form-group">
                                    <label class="form-label" for="glance_option_4">{{ $glanceOption4Label }}</label>
                                    <input type="text" class="form-control @error('glance_option_4') is-invalid @enderror"
                                        id="glance_option_4"
                                        placeholder="Value for {{ $glanceOption4Label }}"
                                        wire:model.live="glance_option_4" />
                                    @error('glance_option_4')
                                    <div class="text-danger mt-1" style="font-size:0.82rem;">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>
                            @endif
                        </div>
                    </div>
                </div>

                {{-- Preview Description (short_description) --}}
                <div class="card card-bordered mb-3">
                    <div class="card-inner">
                        <div class="form-group d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label mb-0">Preview Description</label>
                            <span class="text-muted" style="font-size:0.78rem;">Shown on category, top-rated &amp; most-popular pages</span>
                        </div>
                        <div class="form-group">
                            <textarea
                                class="form-control @error('short_description') is-invalid @enderror"
                                wire:model.live="short_description"
                                rows="3"
                                placeholder="A short summary shown in business listing cards..."
                                style="resize:vertical;"></textarea>
                            @error('short_description')
                            <div class="text-danger mt-1" style="font-size:0.82rem;">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                </div>
                
                                <div class="card card-bordered mb-3">
                    <div class="card-inner">
                        <label class="form-label mt-3">Long Preview Description (Top Affiliated Businesses Section)</label>
                        <div wire:ignore x-data="{
                                editor: null,
                                init() {
                                    this.$nextTick(() => {
                                        if (this.editor) return;
                                        if (!this.$refs.lpeditor) return;
                                        if (typeof ClassicEditor !== 'undefined') {
                                            ClassicEditor
                                                .create(this.$refs.lpeditor)
                                                .then(editor => {
                                                    this.editor = editor;
                                                    if (this.$wire.long_preview_description && !editor.getData()) {
                                                        editor.setData(this.$wire.long_preview_description);
                                                    }
                                                    editor.model.document.on('change:data', () => {
                                                        const data = editor.getData();
                                                        this.$wire.long_preview_description = data;
                                                        this.$wire.set('long_preview_description', data);
                                                    });
                                                    window.addEventListener('ai-content-applied', function(e) {
                                                        if (e.detail && e.detail.fields && e.detail.fields.long_preview_description !== undefined) {
                                                            editor.setData(e.detail.fields.long_preview_description);
                                                        }
                                                    });
                                                    window.addEventListener('languageSwitched', () => {
                                                        editor.setData(this.$wire.long_preview_description || '');
                                                    });
                                                })
                                                .catch(error => {
                                                    console.error('CKEditor error on long_preview_description:', error);
                                                });
                                        }
                                    });
                                }
                            }">
                            <div class="form-group">
                                <textarea
                                    x-ref="lpeditor"
                                    class="form-control @error('long_preview_description') is-invalid @enderror"
                                    wire:model.live="long_preview_description"
                                    rows="5">{!! $long_preview_description !!}</textarea>
                                @error('long_preview_description')
                                <div class="text-danger">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>
                    </div>

                </div>

                {{-- USP / Key Selling Points Section --}}
                <div class="card card-bordered mb-3">
                    <div class="card-inner">
                        <div class="form-group d-flex justify-content-between align-items-center mb-3">
                            <div>
                                <label class="form-label mb-0"><strong>Key Selling Points (USPs)</strong></label>
                                <p class="text-muted small mb-0">Up to 6 short bullet points shown with ✓ on the product page.</p>
                            </div>
                        </div>

                        @foreach ($businessUsps as $index => $usp)
                        <div class="d-flex align-items-center mb-2 gap-2">
                            <span class="text-success fw-bold me-1" style="font-size:18px;">✓</span>
                            <input
                                type="text"
                                class="form-control"
                                wire:model.live="businessUsps.{{ $index }}.text"
                                placeholder="e.g. Free domain & SSL certificate"
                                maxlength="255" />
                            <button type="button" class="btn btn-sm btn-danger ms-1" wire:click="removeUsp({{ $index }})" title="Remove">
                                <em class="icon ni ni-trash"></em>
                            </button>
                        </div>
                        @endforeach

                        @if (count($businessUsps) < 6)
                            <button type="button" class="btn btn-sm btn-outline-primary mt-2" wire:click="addUsp">
                            <em class="icon ni ni-plus"></em> Add USP
                            </button>
                            @else
                            <p class="text-muted small mt-2 mb-0">Maximum of 6 USPs reached.</p>
                            @endif
                    </div>
                </div>

                <!-- Business Description Section -->
                <div class="card card-bordered mb-3">
                    <div class="card-inner">

                        <div class="form-group d-flex justify-content-between align-items-center">
                            <label class="form-label">Business description</label>
                            {{-- <button type="button" class="btn btn-sm btn-secondary"
                                wire:click="setFieldIdAndOpenModal('description', 1000, {{ $businessId ?? 'null' }})">
                            AI Autofill
                            </button> --}}
                        </div>

                        <!-- Business Description CKEditor -->
                        <div wire:ignore x-data="{
                                editor: null,
                                init() {
                                    this.$nextTick(() => {
                                        if (this.editor) return;
                                        if (!this.$refs.editor_business_desc) return;
                                        if (typeof ClassicEditor !== 'undefined') {
                                            ClassicEditor
                                                .create(this.$refs.editor_business_desc)
                                                .then(editor => {
                                                    this.editor = editor;
                                                    if (this.$wire.business_description && !editor.getData()) {
                                                        editor.setData(this.$wire.business_description);
                                                    }
                                                    editor.model.document.on('change:data', () => {
                                                        const data = editor.getData();
                                                        this.$wire.business_description = data;
                                                        this.$wire.set('business_description', data);
                                                    });
                                                    // AI Output Upload listener
                                                    window.addEventListener('ai-content-applied', function(e) {
                                                        if (e.detail && e.detail.fields && e.detail.fields.business_description !== undefined) {
                                                            editor.setData(e.detail.fields.business_description);
                                                        }
                                                    });
                                                    window.addEventListener('languageSwitched', () => {
                                                        editor.setData(this.$wire.business_description || '');
                                                    });
                                                })
                                                .catch(error => {
                                                    console.error('CKEditor error on business_description:', error);
                                                });
                                        }
                                    });
                                }
                            }">
                            <div class="form-group">
                                <textarea
                                    x-ref="editor_business_desc"
                                    class="form-control b_description @error('business_description') is-invalid @enderror"
                                    wire:model.live="business_description"
                                    rows="5">{!! $business_description !!}</textarea>
                                @error('business_description')
                                <div class="text-danger">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Short business description (Reviews page) Section -->
                <div class="card card-bordered mb-3">
                    <div class="card-inner">
                        <div class="form-group d-flex justify-content-between align-items-center">
                            <label class="form-label">Short business description (Reviews page)</label>
                        </div>

                        <!-- Short business description (Reviews page) CKEditor -->
                        <div wire:ignore x-data="{
                                editor: null,
                                init() {
                                    this.$nextTick(() => {
                                        if (this.editor) return;
                                        if (!this.$refs.editor_reviews_desc) return;
                                        if (typeof ClassicEditor !== 'undefined') {
                                            ClassicEditor
                                                .create(this.$refs.editor_reviews_desc)
                                                .then(editor => {
                                                    this.editor = editor;
                                                    if (this.$wire.reviews_description && !editor.getData()) {
                                                        editor.setData(this.$wire.reviews_description);
                                                    }
                                                    editor.model.document.on('change:data', () => {
                                                        const data = editor.getData();
                                                        this.$wire.reviews_description = data;
                                                        this.$wire.set('reviews_description', data);
                                                    });
                                                    // AI Output Upload listener
                                                    window.addEventListener('ai-content-applied', function(e) {
                                                        if (e.detail && e.detail.fields && e.detail.fields.reviews_description !== undefined) {
                                                            editor.setData(e.detail.fields.reviews_description);
                                                        }
                                                    });
                                                    window.addEventListener('languageSwitched', () => {
                                                        editor.setData(this.$wire.reviews_description || '');
                                                    });
                                                })
                                                .catch(error => {
                                                    console.error('CKEditor error on reviews_description:', error);
                                                });
                                        }
                                    });
                                }
                            }">
                            <div class="form-group">
                                <textarea
                                    x-ref="editor_reviews_desc"
                                    class="form-control r_description @error('reviews_description') is-invalid @enderror"
                                    wire:model.live="reviews_description"
                                    rows="5">{!! $reviews_description !!}</textarea>
                                @error('reviews_description')
                                <div class="text-danger">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Pros & Cons Section --}}
                <div class="card card-bordered mb-3">
                    <div class="card-inner">
                        <div class="d-flex justify-content-between align-items-start mb-3">
                            <div>
                                <label class="form-label mb-0"><strong>Pros & Cons</strong></label>
                                <p class="text-muted small mb-0">Add Pros (green +) and Cons (red -) for this business. As long as less than 10 reviews exist, they are ordered by weight (importance: 10 most important first).</p>
                            </div>
                            <div>
                                <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modalProsConsJson">
                                    <em class="icon ni ni-code me-1"></em>Upload / Paste JSON
                                </button>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <h6 class="title mb-0">Pros (Pre-defined Category Options)</h6>
                                    @if(empty($availableCategoryPros))
                                        <a href="{{ route('admin.category-pro-cons') }}" target="_blank" class="small text-primary"><em class="icon ni ni-external me-1"></em>Add in Manager</a>
                                    @endif
                                </div>
                                @if(empty($availableCategoryPros))
                                    <div class="alert alert-warning py-1 px-2 small mb-2">
                                        No active pros found for this category. Please add them in <a href="{{ route('admin.category-pro-cons') }}" target="_blank" class="alert-link">Category Pros &amp; Cons</a> first.
                                    </div>
                                @endif
                                @foreach ($businessPros as $index => $pro)
                                    <div class="card card-bordered p-2 mb-2 bg-light" wire:key="pro-item-{{ $index }}">
                                        <div class="d-flex align-items-center gap-2 mb-1">
                                            <span class="text-success fw-bold" style="font-size:18px;">+</span>
                                            <div class="flex-grow-1">
                                                <select class="form-select form-select-sm" wire:model.live="businessPros.{{ $index }}.category_pro_con_id" wire:change="onProSelected({{ $index }})">
                                                    <option value="">-- Select an Existing Pro --</option>
                                                    @if(!empty($pro['text']) && (empty($pro['category_pro_con_id']) || !collect($availableCategoryPros)->firstWhere('id', (int)$pro['category_pro_con_id'])))
                                                        <option value="{{ $pro['category_pro_con_id'] ?? '' }}" selected disabled>Current (Custom): {{ $pro['text'] }}</option>
                                                    @endif
                                                    @php
                                                        $groupedPros = collect($availableCategoryPros)->groupBy('category_name');
                                                    @endphp
                                                    @foreach($groupedPros as $catName => $opts)
                                                        @if($groupedPros->count() > 1)
                                                            <optgroup label="{{ $catName }}">
                                                        @endif
                                                        @foreach($opts as $opt)
                                                            <option value="{{ $opt['id'] }}">{{ $opt['text'] }}@if($groupedPros->count() <= 1 && !empty($opt['category_name'])) ({{ $opt['category_name'] }})@endif</option>
                                                        @endforeach
                                                        @if($groupedPros->count() > 1)
                                                            </optgroup>
                                                        @endif
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="input-group input-group-sm" style="width: 110px;" title="Importance Weight: 10 (most important) to 1 (less important)">
                                                <span class="input-group-text py-0 px-1 text-muted" style="font-size: 11px;">Wt</span>
                                                <input type="number" min="1" max="10" class="form-control form-control-sm text-center px-1" wire:model.live="businessPros.{{ $index }}.weight" placeholder="1-10">
                                            </div>
                                            <button type="button" class="btn btn-sm btn-danger" wire:click="removePro({{ $index }})" title="Remove">
                                                <em class="icon ni ni-trash"></em>
                                            </button>
                                        </div>
                                        <div class="d-flex align-items-center gap-2 ps-3">
                                            <span class="text-muted small" style="font-size: 11px; min-width: 65px;"><em class="icon ni ni-info me-1"></em>Explain:</span>
                                            <input type="text" class="form-control form-control-sm py-0" style="font-size: 12px;" wire:model.live="businessPros.{{ $index }}.description" placeholder="Explanation text (shown when hovering/clicking info icon)...">
                                        </div>
                                    </div>
                                @endforeach
                                <button type="button" class="btn btn-sm btn-outline-primary mt-2" wire:click="addPro" @if(empty($availableCategoryPros)) disabled @endif>
                                    <em class="icon ni ni-plus"></em> Add Pro
                                </button>
                            </div>
                            <div class="col-md-6">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <h6 class="title mb-0">Cons (Pre-defined Category Options)</h6>
                                    @if(empty($availableCategoryCons))
                                        <a href="{{ route('admin.category-pro-cons') }}" target="_blank" class="small text-primary"><em class="icon ni ni-external me-1"></em>Add in Manager</a>
                                    @endif
                                </div>
                                @if(empty($availableCategoryCons))
                                    <div class="alert alert-warning py-1 px-2 small mb-2">
                                        No active cons found for this category. Please add them in <a href="{{ route('admin.category-pro-cons') }}" target="_blank" class="alert-link">Category Pros &amp; Cons</a> first.
                                    </div>
                                @endif
                                @foreach ($businessCons as $index => $con)
                                    <div class="card card-bordered p-2 mb-2 bg-light" wire:key="con-item-{{ $index }}">
                                        <div class="d-flex align-items-center gap-2 mb-1">
                                            <span class="text-danger fw-bold" style="font-size:18px;">-</span>
                                            <div class="flex-grow-1">
                                                <select class="form-select form-select-sm" wire:model.live="businessCons.{{ $index }}.category_pro_con_id" wire:change="onConSelected({{ $index }})">
                                                    <option value="">-- Select an Existing Con --</option>
                                                    @if(!empty($con['text']) && (empty($con['category_pro_con_id']) || !collect($availableCategoryCons)->firstWhere('id', (int)$con['category_pro_con_id'])))
                                                        <option value="{{ $con['category_pro_con_id'] ?? '' }}" selected disabled>Current (Custom): {{ $con['text'] }}</option>
                                                    @endif
                                                    @php
                                                        $groupedCons = collect($availableCategoryCons)->groupBy('category_name');
                                                    @endphp
                                                    @foreach($groupedCons as $catName => $opts)
                                                        @if($groupedCons->count() > 1)
                                                            <optgroup label="{{ $catName }}">
                                                        @endif
                                                        @foreach($opts as $opt)
                                                            <option value="{{ $opt['id'] }}">{{ $opt['text'] }}@if($groupedCons->count() <= 1 && !empty($opt['category_name'])) ({{ $opt['category_name'] }})@endif</option>
                                                        @endforeach
                                                        @if($groupedCons->count() > 1)
                                                            </optgroup>
                                                        @endif
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="input-group input-group-sm" style="width: 110px;" title="Importance Weight: 10 (most important) to 1 (less important)">
                                                <span class="input-group-text py-0 px-1 text-muted" style="font-size: 11px;">Wt</span>
                                                <input type="number" min="1" max="10" class="form-control form-control-sm text-center px-1" wire:model.live="businessCons.{{ $index }}.weight" placeholder="1-10">
                                            </div>
                                            <button type="button" class="btn btn-sm btn-danger" wire:click="removeCon({{ $index }})" title="Remove">
                                                <em class="icon ni ni-trash"></em>
                                            </button>
                                        </div>
                                        <div class="d-flex align-items-center gap-2 ps-3">
                                            <span class="text-muted small" style="font-size: 11px; min-width: 65px;"><em class="icon ni ni-info me-1"></em>Explain:</span>
                                            <input type="text" class="form-control form-control-sm py-0" style="font-size: 12px;" wire:model.live="businessCons.{{ $index }}.description" placeholder="Explanation text (shown when hovering/clicking info icon)...">
                                        </div>
                                    </div>
                                @endforeach
                                <button type="button" class="btn btn-sm btn-outline-primary mt-2" wire:click="addCon" @if(empty($availableCategoryCons)) disabled @endif>
                                    <em class="icon ni ni-plus"></em> Add Con
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Modal for JSON import for Pros & Cons --}}
                <div class="modal fade" id="modalProsConsJson" tabindex="-1" wire:ignore.self>
                    <div class="modal-dialog modal-lg" role="document">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title">Paste / Upload Pros &amp; Cons JSON</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body">
                                <p class="text-muted small mb-2">
                                    Paste JSON containing pros and cons with explanation (<code>description</code>) and importance weight (<code>weight</code>: 10 = most important, 1 = least important). Items will be ordered by importance automatically.
                                </p>

                                @if(!empty($prosConsJsonError))
                                    <div class="alert alert-danger py-2 small mb-2">{{ $prosConsJsonError }}</div>
                                @endif
                                @if(!empty($prosConsJsonSuccess))
                                    <div class="alert alert-success py-2 small mb-2">{{ $prosConsJsonSuccess }}</div>
                                @endif

                                <div class="form-group mb-3">
                                    <label class="form-label small fw-bold">JSON Payload</label>
                                    <textarea class="form-control font-monospace small" rows="10" wire:model="prosConsJsonInput" placeholder='[
  {
    "type": "pro",
    "text": "Customer support",
    "description": "Helpful assistance with hosting questions and problems.",
    "weight": 10,
    "aliases": ["helpful support", "good customer service"]
  },
  {
    "type": "con",
    "text": "Customer support",
    "description": "Unhelpful or unclear assistance with hosting questions.",
    "weight": 8,
    "aliases": ["unhelpful support", "poor customer service"]
  }
]'></textarea>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                <button type="button" class="btn btn-primary" wire:click="importProsConsJson">Apply JSON to Business</button>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Description of Products / Services (2 Service Text Areas with CKEditor) --}}
                <div class="card card-bordered mb-3">
                    <div class="card-inner">
                        <div class="d-flex justify-content-between align-items-start mb-3">
                            <div>
                                <label class="form-label mb-0"><strong>Description of Products / Services</strong></label>
                                <p class="text-muted small mb-0">Summarize offered products / services with a headline, screenshot introduction text, and concluding details.</p>
                            </div>
                        </div>

                        <div class="border p-3 mb-3 rounded bg-white">


                            <div class="form-group mb-3">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <label class="form-label fw-semibold mb-0">Products / Services Introduction</label>
                                    <span class="text-muted" style="font-size:0.78rem;">Shown above screenshots on product detail page</span>
                                </div>
                                <div wire:ignore x-data="{
                                        editor: null,
                                        init() {
                                            this.$nextTick(() => {
                                                if (this.editor) return;
                                                if (!this.$refs.editor_offerings_top) return;
                                                if (typeof ClassicEditor !== 'undefined') {
                                                    ClassicEditor
                                                        .create(this.$refs.editor_offerings_top)
                                                        .then(editor => {
                                                            this.editor = editor;
                                                            if (this.$wire.businessOfferings && this.$wire.businessOfferings[0] && this.$wire.businessOfferings[0].top_text && !editor.getData()) {
                                                                editor.setData(this.$wire.businessOfferings[0].top_text);
                                                            }
                                                            editor.model.document.on('change:data', () => {
                                                                const data = editor.getData();
                                                                this.$wire.set('businessOfferings.0.top_text', data);
                                                            });
                                                            window.addEventListener('ai-content-applied', function(e) {
                                                                if (e.detail && e.detail.fields && e.detail.fields.offerings_top_text !== undefined) {
                                                                    editor.setData(e.detail.fields.offerings_top_text);
                                                                }
                                                            });
                                                            window.addEventListener('languageSwitched', () => {
                                                                const val = (this.$wire.businessOfferings && this.$wire.businessOfferings[0]) ? (this.$wire.businessOfferings[0].top_text || '') : '';
                                                                editor.setData(val);
                                                            });
                                                        })
                                                        .catch(error => {
                                                            console.error('CKEditor error on offerings_top_text:', error);
                                                        });
                                                }
                                            });
                                        }
                                    }">
                                    <div class="form-group">
                                        <textarea
                                            x-ref="editor_offerings_top"
                                            class="form-control"
                                            wire:model.live="businessOfferings.0.top_text"
                                            rows="5">{!! $businessOfferings[0]['top_text'] ?? '' !!}</textarea>
                                    </div>
                                </div>
                            </div>

                            <div class="form-group mb-3">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <label class="form-label fw-semibold mb-0">Service Guide ("Which service fits your needs?")</label>
                                    <span class="text-muted" style="font-size:0.78rem;">Shown in a structured box above screenshots. Use H3 / headings for each option.</span>
                                </div>
                                <div wire:ignore x-data="{
                                        editor: null,
                                        init() {
                                            this.$nextTick(() => {
                                                if (this.editor) return;
                                                if (!this.$refs.editor_service_guide) return;
                                                if (typeof ClassicEditor !== 'undefined') {
                                                    ClassicEditor
                                                        .create(this.$refs.editor_service_guide)
                                                        .then(editor => {
                                                            this.editor = editor;
                                                            if (this.$wire.service_guide_html && !editor.getData()) {
                                                                editor.setData(this.$wire.service_guide_html);
                                                            }
                                                            editor.model.document.on('change:data', () => {
                                                                const data = editor.getData();
                                                                this.$wire.service_guide_html = data;
                                                                this.$wire.set('service_guide_html', data);
                                                            });
                                                            window.addEventListener('ai-content-applied', function(e) {
                                                                if (e.detail && e.detail.fields && e.detail.fields.service_guide_html !== undefined) {
                                                                    editor.setData(e.detail.fields.service_guide_html);
                                                                }
                                                            });
                                                            window.addEventListener('languageSwitched', () => {
                                                                editor.setData(this.$wire.service_guide_html || '');
                                                            });
                                                        })
                                                        .catch(error => {
                                                            console.error('CKEditor error on service_guide_html:', error);
                                                        });
                                                }
                                            });
                                        }
                                    }">
                                    <div class="form-group">
                                        <textarea
                                            x-ref="editor_service_guide"
                                            class="form-control @error('service_guide_html') is-invalid @enderror"
                                            wire:model.live="service_guide_html"
                                            rows="5">{!! $service_guide_html !!}</textarea>
                                        @error('service_guide_html')
                                        <div class="text-danger">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>

                            <div class="form-group mb-3">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <label class="form-label fw-semibold mb-0">Comparison Fit Summary</label>
                                    <span class="text-muted" style="font-size:0.78rem;">Used on X vs Y comparison pages</span>
                                </div>
                                <textarea
                                    class="form-control @error('comparison_fit_summary') is-invalid @enderror"
                                    wire:model.live="comparison_fit_summary"
                                    rows="2"
                                    placeholder="e.g. Suitable for website owners, agencies, and developers seeking managed cloud hosting..."></textarea>
                                @error('comparison_fit_summary')
                                <div class="text-danger mt-1">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="form-group mb-2">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <label class="form-label fw-semibold mb-0">Products / Services Ending Text (After Screenshots / Images)</label>
                                    <span class="text-muted" style="font-size:0.78rem;">Shown below screenshots on product detail page</span>
                                </div>
                                <div wire:ignore x-data="{
                                        editor: null,
                                        init() {
                                            this.$nextTick(() => {
                                                if (this.editor) return;
                                                if (!this.$refs.editor_after_image) return;
                                                if (typeof ClassicEditor !== 'undefined') {
                                                    ClassicEditor
                                                        .create(this.$refs.editor_after_image)
                                                        .then(editor => {
                                                            this.editor = editor;
                                                            if (this.$wire.after_image_description && !editor.getData()) {
                                                                editor.setData(this.$wire.after_image_description);
                                                            }
                                                            editor.model.document.on('change:data', () => {
                                                                const data = editor.getData();
                                                                this.$wire.after_image_description = data;
                                                                this.$wire.set('after_image_description', data);
                                                                this.$wire.set('businessOfferings.0.bottom_text', data);
                                                            });
                                                            window.addEventListener('ai-content-applied', function(e) {
                                                                if (e.detail && e.detail.fields && e.detail.fields.after_image_description !== undefined) {
                                                                    editor.setData(e.detail.fields.after_image_description);
                                                                }
                                                            });
                                                            window.addEventListener('languageSwitched', () => {
                                                                editor.setData(this.$wire.after_image_description || '');
                                                            });
                                                        })
                                                        .catch(error => {
                                                            console.error('CKEditor error on after_image_description:', error);
                                                        });
                                                }
                                            });
                                        }
                                    }">
                                    <div class="form-group">
                                        <textarea
                                            x-ref="editor_after_image"
                                            class="form-control @error('after_image_description') is-invalid @enderror"
                                            wire:model.live="after_image_description"
                                            rows="5">{!! $after_image_description !!}</textarea>
                                        @error('after_image_description')
                                        <div class="text-danger">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>


            </div>

            <div class="col-md-4">
                <div class="card card-bordered mb-3">
                    <div class="card-inner">
                        <div class="row g-3">
                            <div class="col-md-12">
                                <div class="d-flex justify-content-between mb-3">
                                    @php
                                    $viewPageSlug = !empty($slug) ? $slug : $businessId;
                                    $viewPageUrl = $viewPageSlug ? route('user.product_detail', ['locale' => app()->getLocale() ?: 'en-us', 'id' => $viewPageSlug]) : '#';
                                    @endphp
                                    @if($viewPageSlug)
                                    <a href="{{ $viewPageUrl }}" target="_blank" rel="noopener noreferrer" class="btn btn-link text-center"><span><b>View Page</b></span></a>
                                    @else
                                    <a href="#" class="btn btn-link text-center disabled" style="opacity: 0.5; pointer-events: none;" onclick="return false;"><span><b>View Page</b></span></a>
                                    @endif
                                    <button type="submit" class="btn btn-primary btn-localio" wire:loading.attr="disabled">
                                        <span wire:loading.remove>{{ $businessId ? 'Update' : 'Save' }}</span>
                                        <span wire:loading><span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Saving...</span>
                                    </button>
                                </div>
                                <div class="form-group">
                                    <label class="form-label d-block text-left">Published</label>
                                    <div class="d-flex align-items-center justify-content-left">
                                        <div class="custom-control custom-switch">
                                            <input type="checkbox" class="custom-control-input"
                                                id="businessStatusSwitch" name="status" wire:model="status"
                                                value="1" {{ $status == 1 ? 'checked' : '' }}>
                                            <label class="custom-control-label"
                                                for="businessStatusSwitch"></label>
                                        </div>
                                    </div>
                                </div>

                                @php
                                $langId = session('lang_id', 1);

                                $allPrimaryCategories = \App\Models\Category::with([
                                'parent.translations' => fn($q) => $q->where('lang_id', $langId),
                                'translations' => fn($q) => $q->where('lang_id', $langId)
                                ])
                                ->whereHas('translations', function ($query) use ($langId) {
                                $query->where('lang_id', $langId);
                                })
                                ->get()
                                ->sortBy(function($cat) {
                                $parentName = $cat->parent ? ($cat->parent->translations->name ?? '') : ($cat->translations->name ?? '');
                                $isSub = $cat->parent_id ? 1 : 0;
                                return $parentName . '_' . $isSub . '_' . ($cat->translations->name ?? '');
                                });

                                $selectedCategoryModel = $selected_category ? \App\Models\Category::with([
                                'parent.translations' => fn($q) => $q->where('lang_id', $langId),
                                'translations' => fn($q) => $q->where('lang_id', $langId)
                                ])->find($selected_category) : null;
                                $selectedMainCategoryId = $selectedCategoryModel ? ($selectedCategoryModel->parent_id ?: $selectedCategoryModel->id) : null;

                                $subCategories = $allPrimaryCategories->filter(fn($cat) => !empty($cat->parent_id))->values();
@endphp
                                <hr class="my-3">
                                <div class="form-group mt-3">
                                    <label class="form-label" for="admin_rating">Review Rating (Admin)</label>
                                    <input type="number" step="0.1" min="1" max="5" id="admin_rating" wire:model.defer="admin_rating" class="form-control" placeholder="e.g. 4.5">
                                    <small class="form-text text-muted">Set initial overall review rating for this business (1.0 to 5.0 stars). Used until the business gets approved user reviews.</small>
                                    @error('admin_rating')
                                    <div class="text-danger">{{ $message }}</div>
                                    @enderror
                                </div>
                                <div class="form-group mt-3" x-data="{
                                        search: '',
                                        selectCategory(id) {
                                            $wire.set('selected_category', id);
                                        }
                                    }">
                                    <label class="form-label">Primary Category / Sub-category</label>

                                    <!-- Search input for primary category / sub-category -->
                                    <div class="mb-2">
                                        <input type="text" x-model="search" class="form-control" placeholder="Search primary category or sub-category...">
                                    </div>

                                    <!-- Scrollable list of radio options -->
                                    <div class="border rounded p-2" style="max-height: 250px; overflow-y: auto;">
                                        <div class="form-check py-1 border-bottom">
                                            <input type="radio" id="primary_cat_none" name="primary_category" class="form-check-input"
                                                value="" :checked="!$wire.selected_category" @change="selectCategory('')">
                                            <label class="form-check-label w-100 text-muted" for="primary_cat_none">-- Select Category --</label>
                                        </div>
                                        @foreach ($allPrimaryCategories as $category)
                                        @php
                                        $catName = $category->translations->name ?? $category->categoryTranslations->first()->name ?? 'Category #' . $category->id;
                                        $isSub = !empty($category->parent_id);
                                        $parentName = $isSub && $category->parent ? ($category->parent->translations->name ?? $category->parent->categoryTranslations->first()->name ?? '') : '';
                                        $searchString = strtolower($catName . ' ' . $parentName . ($isSub ? ' subcategory sub category' : ' main category'));
                                        @endphp
                                        <div class="form-check py-1 border-bottom d-flex align-items-center"
                                            x-show="'{{ addslashes($searchString) }}'.includes(search.toLowerCase())">
                                            <input type="radio"
                                                id="primary_cat_{{ $category->id }}"
                                                name="primary_category"
                                                class="form-check-input me-2 mt-0"
                                                value="{{ $category->id }}"
                                                :checked="$wire.selected_category == {{ $category->id }}"
                                                @change="selectCategory({{ $category->id }})">
                                            <label class="form-check-label w-100 mb-0" for="primary_cat_{{ $category->id }}" style="cursor: pointer;">
                                                @if($isSub)
                                                <span class="text-muted">{{ $parentName }} &rsaquo;</span> <strong>{{ $catName }}</strong>
                                                <span class="badge bg-light text-secondary ms-1 border" style="font-size: 11px;">Sub-category</span>
                                                @else
                                                <strong class="text-primary">{{ $catName }}</strong>
                                                <span class="badge bg-primary-soft text-primary ms-1 border" style="font-size: 11px;">Main Category</span>
                                                @endif
                                            </label>
                                        </div>
                                        @endforeach
                                    </div>

                                    @error('selected_category')
                                    <div class="text-danger">{{ $message }}</div>
                                    @enderror
                                </div>

                                {{-- Secondary sub-categories --}}
                                <div class="form-group mt-3" x-data="{
                                        search: '',
                                        toggleCategory(id) {
                                            let selected = [...$wire.selected_sub_categories];
                                            let index = selected.indexOf(id);
                                            if (index > -1) {
                                                selected.splice(index, 1);
                                            } else {
                                                selected.push(id);
                                            }
                                            $wire.set('selected_sub_categories', selected);
                                        },
                                        selectAll(ids) {
                                            $wire.set('selected_sub_categories', ids);
                                        },
                                        clearAll() {
                                            $wire.set('selected_sub_categories', []);
                                        }
                                    }">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <label class="form-label mb-0">Secondary sub-categories</label>
                                        @if($selectedCategoryModel)
                                        @php
                                        $mainCatModel = $selectedCategoryModel->parent ?: $selectedCategoryModel;
                                        $mainCatName = $mainCatModel->translations->name ?? $mainCatModel->categoryTranslations->first()->name ?? 'Category';
                                        @endphp
                                        <span class="badge bg-light text-primary border" style="font-size: 11px;">
                                            Under: {{ $mainCatName }}
                                        </span>
                                        @endif
                                    </div>

                                    @php
                                    $allSubCatIds = $subCategories->pluck('id')->toArray();
                                    $subCatMap = [];
                                    foreach ($subCategories as $cat) {
                                            $catName = $cat->translations->name ?? $cat->categoryTranslations->first()->name ?? 'Category #' . $cat->id;
                                            if ($cat->parent) {
                                                $parentName = $cat->parent->translations->name ?? $cat->parent->categoryTranslations->first()->name ?? '';
                                                if ($parentName) {
                                                    $catName = $parentName . ' -> ' . $catName;
                                                }
                                            }
                                            $subCatMap[$cat->id] = $catName;
                                        }
                                    @endphp

                                    @if(false)
@elseif($subCategories->isEmpty())
                                    <div class="border rounded p-3 text-center bg-light text-muted small">
                                        <em class="icon ni ni-alert-circle me-1"></em> No sub-categories exist under {{ $mainCatName ?? 'this category' }}.
                                    </div>
                                    @else
                                    <!-- Search & Bulk Control Buttons -->
                                    <div class="row mb-2">
                                        <div class="col-md-12">
                                            <div class="input-group">
                                                <input type="text" x-model="search" class="form-control" placeholder="Search sub-categories...">
                                                <div class="input-group-append">
                                                    <button class="btn btn-outline-primary btn-sm d-none" @click="selectAll({{ json_encode($allSubCatIds) }})" type="button">
                                                        Select All
                                                    </button>
                                                    <button class="btn btn-outline-danger btn-sm d-none" @click="clearAll()" type="button">
                                                        Clear All
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Scrollable List of Checkboxes -->
                                    <div class="border rounded p-2" style="max-height: 200px; overflow-y: auto; ">
                                        @foreach($subCategories as $category)
                                        @php
                                        $catName = $category->translations->name ?? $category->categoryTranslations->first()->name ?? 'Category #' . $category->id;
                                        $isCurrentPrimary = ($selected_category == $category->id);
                                        @endphp
                                        <div class="form-check py-1 border-bottom d-flex align-items-center"
                                            x-show="'{{ strtolower(addslashes($catName)) }}'.includes(search.toLowerCase())">
                                            <input type="checkbox"
                                                id="subcat_{{ $category->id }}"
                                                class="form-check-input me-2 mt-0"
                                                :checked="$wire.selected_sub_categories.includes({{ $category->id }})"
                                                @change="toggleCategory({{ $category->id }})">
                                            <label class="form-check-label w-100 mb-0" for="subcat_{{ $category->id }}" style="cursor: pointer;">
                                                {{ $catName }}
                                                @if($isCurrentPrimary)
                                                <span class="badge bg-primary-soft text-primary ms-1 border" style="font-size: 10px;">Primary</span>
                                                @endif
                                            </label>
                                        </div>
                                        @endforeach
                                    </div>

                                    <!-- Selected Sub-Categories Display Badges -->
                                    <div class="mt-2">
                                        <label class="form-label">Selected Sub-categories:
                                            <span class="badge bg-primary" x-text="$wire.selected_sub_categories.length"></span>
                                        </label>
                                        <div class="border rounded p-2" style="max-height: 150px; overflow-y: auto; min-height: 50px;">
                                            <template x-if="$wire.selected_sub_categories && $wire.selected_sub_categories.length > 0">
                                                <div class="d-flex flex-wrap gap-2">
                                                    @php
                                                    $subCatJsMap = json_encode($subCatMap);
                                                    @endphp
                                                    <template x-for="catId in $wire.selected_sub_categories" :key="catId">
                                                        <span class="badge bg-primary position-relative m-1" style="padding: 5px 20px 5px 8px; font-size: 0.75rem;">
                                                            <span x-text="({{ $subCatJsMap }})[catId] || ('Category #' + catId)"></span>
                                                            <button type="button"
                                                                @click="toggleCategory(catId)"
                                                                class="btn-close btn-close-white position-absolute"
                                                                style="top: 50%; right: 4px; transform: translateY(-50%); font-size: 0.5rem;"
                                                                aria-label="Remove"></button>
                                                        </span>
                                                    </template>
                                                </div>
                                            </template>
                                            <template x-if="!$wire.selected_sub_categories || $wire.selected_sub_categories.length === 0">
                                                <p class="text-center text-muted my-1 mb-0 small">No sub-categories selected</p>
                                            </template>
                                        </div>
                                    </div>
                                    @endif
                                </div>
                                <hr class="my-3">
                                <div class="form-group mt-3" x-data="{ isEditing: false }">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <label class="form-label fw-semibold mb-0" for="business-slug">
                                            Permanent Link
                                        </label>
                                        <button type="button"
                                            class="btn btn-sm btn-icon btn-trigger"
                                            @click="isEditing = !isEditing; if(isEditing) { $nextTick(() => $refs.slugInput.focus()); }"
                                            :title="isEditing ? 'Close edit' : 'Edit permanent link'">
                                            <em class="icon ni" :class="isEditing ? 'ni-cross' : 'ni-edit-alt text-primary'"></em>
                                        </button>
                                    </div>

                                    {{-- Display Mode (Read-only styled box like image) --}}
                                    <div x-show="!isEditing"
                                        @click="isEditing = true; $nextTick(() => $refs.slugInput.focus());"
                                        class="mb-4 border rounded-2 p-2 px-3 bg-light d-flex align-items-center justify-content-between"
                                        style="cursor: pointer; min-height: 38px; border-color: #dee2e6 !important;">
                                        <span class="font-monospace text-dark" style="font-size: 0.88rem;">
                                            localio.com/<span class="text-primary fw-medium" x-text="$wire.slug || 'your-business-slug'"></span>
                                        </span>
                                        <em class=" ni ni-edit-alt text-muted fs-6"></em>
                                    </div>

                                    {{-- Edit Mode --}}
                                    <div x-show="isEditing" x-cloak style="display: none;">
                                        <div class="input-group @error('slug') has-error @enderror" style="border-radius:8px; overflow:hidden; border:1.5px solid #667eea; background:#fff;">
                                            <span class="input-group-text" style="background:#f0f3f7; border:none; border-right:1.5px solid #dee2e6; color:#6c757d; font-size:0.85rem; padding:0 12px; white-space:nowrap; font-weight:500;">localio.com/</span>
                                            <input
                                                type="text"
                                                id="business-slug"
                                                x-ref="slugInput"
                                                wire:model.live="slug"
                                                class="form-control"
                                                style="border:none; background:#fff; font-size:0.9rem; box-shadow:none; padding:8px 12px;"
                                                placeholder="your-business-name"
                                                autocomplete="off"
                                                spellcheck="false"
                                                @keydown.enter.prevent="isEditing = false"
                                                @keydown.escape="isEditing = false">
                                            <button type="button" class="btn btn-primary btn-sm px-3" @click="isEditing = false" title="Done editing">
                                                <em class="icon ni ni-check"></em>
                                            </button>
                                        </div>
                                    </div>

                                    @error('slug')
                                    <div class="text-danger mt-1" style="font-size:0.82rem;"><em class="icon ni ni-alert-circle me-1"></em>{{ $message }}</div>
                                    @enderror
                                    <div class="text-muted mt-1" style="font-size:0.75rem;">Auto-generates from Business Name. Click the pencil icon to customize manually.</div>
                                </div>
                                <hr class="my-3">
                                <div class="form-group mt-3">
                                    <label class="form-label">Active Countries/Regions</label>
                                    <div class="d-flex mb-2">
                                        <div class="form-check me-3">
                                            <input class="form-check-input" type="radio" id="all_countries"
                                                value="1" wire:model="active_all_countries"
                                                wire:change.live="toggleAllCountries">
                                            <label class="form-check-label" for="all_countries">All</label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio"
                                                id="specific_countries" value="0"
                                                wire:model="active_all_countries"
                                                wire:change.live="toggleAllCountries">
                                            <label class="form-check-label" for="specific_countries">Specific
                                                Countries/Regions</label>
                                        </div>
                                    </div>
                                    @if ($active_all_countries == 0)
                                    <!-- Country Selection Controls -->
                                    <div class="row mb-2">
                                        <div class="col-md-12">
                                            <div class="input-group">
                                                <input type="text" wire:model.live="countrySearch"
                                                    class="form-control" placeholder="Search countries...">
                                                <div class="input-group-append">
                                                    <button class="btn btn-outline-primary btn-sm"
                                                        wire:click="selectAllCountries" type="button">
                                                        Select All
                                                    </button>
                                                    <button class="btn btn-outline-danger btn-sm"
                                                        wire:click="clearAllCountries" type="button">
                                                        Clear All
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <!-- Countries Selection Area -->
                                    <div class="border rounded p-2"
                                        style="max-height: 200px; overflow-y: auto;">
                                        @if (empty($countries))
                                        <p class="text-center text-muted my-2">No countries found</p>
                                        @else
                                        @foreach ($countries as $country)
                                        @php
                                        $rawName = $country->name;
                                        // Normalize dashes (hyphen, en-dash, em-dash) and split
                                        $normalized = preg_replace('/[\x{2013}\x{2014}-]+/u', '|', $rawName);
                                        $parts = array_unique(array_filter(array_map('trim', explode('|', $normalized))));
                                        $cleanCountryName = !empty($parts) ? reset($parts) : $rawName;
                                        $langName = $country->language ? $country->language->name : '';
                                        $displayName = $cleanCountryName . ($langName ? ' - ' . $langName : '');
                                        @endphp
                                        <div class="form-check py-1 border-bottom">
                                            <input type="checkbox"
                                                wire:click="toggleCountrySelection({{ $country->id }})"
                                                id="country_{{ $country->id }}"
                                                class="form-check-input"
                                                {{ in_array($country->id, $selectedCountries) ? 'checked' : '' }}>
                                            <label class="form-check-label w-100"
                                                for="country_{{ $country->id }}">
                                                <!-- {{ $displayName }} -->
                                                {{ $langName ?? $cleanCountryName ?? '' }}
                                            </label>
                                        </div>
                                        @endforeach
                                        @endif
                                    </div>
                                    <!-- Selected Countries Display -->
                                    <div class="mt-2">
                                        <label class="form-label">Selected Countries:
                                            <span
                                                class="badge bg-primary">{{ count($selectedCountries) }}</span>
                                        </label>
                                        <div class="border rounded p-2"
                                            style="max-height:150px; overflow-y: auto;">
                                            @if (!empty($selectedCountries) && count($selectedCountries) > 0)
                                            <div class="d-flex flex-wrap gap-2" style="height:150px;">
                                                @foreach ($selectedCountries as $countryId)
                                                @php
                                                $selectedCountry = collect($countries)->firstWhere(
                                                'id',
                                                $countryId,
                                                );
                                                $selectedDisplayName = '';
                                                if ($selectedCountry) {
                                                $rawName = $selectedCountry->name;
                                                $normalized = preg_replace('/[\x{2013}\x{2014}-]+/u', '|', $rawName);
                                                $parts = array_unique(array_filter(array_map('trim', explode('|', $normalized))));
                                                $cleanCountryName = !empty($parts) ? reset($parts) : $rawName;
                                                $langName = $selectedCountry->language ? $selectedCountry->language->name : '';
                                                $selectedDisplayName = $cleanCountryName . ($langName ? ' - ' . $langName : '');
                                                }
                                                @endphp
                                                @if ($selectedCountry)
                                                <span
                                                    class="badge bg-primary position-relative m-1"
                                                    style="padding: 5px 20px 5px 8px; font-size: 0.75rem;">
                                                    <!-- {{ $selectedDisplayName }} -->
                                                    {{ $langName ?? $cleanCountryName ?? '' }}
                                                    <button type="button"
                                                        wire:click="toggleCountrySelection({{ $countryId }})"
                                                        class="btn-close btn-close-white position-absolute"
                                                        style="top: 50%; right: 4px; transform: translateY(-50%); font-size: 0.5rem;"
                                                        title="Remove {{ $langName ?? $cleanCountryName ?? '' }}">
                                                    </button>
                                                </span>
                                                @endif
                                                @endforeach
                                            </div>
                                            @else
                                            <p class="text-center text-muted my-2">No countries selected
                                            </p>
                                            @endif
                                        </div>
                                    </div>
                                    @error('selectedCountries')
                                    <div class="text-danger mt-2">{{ $message }}</div>
                                    @enderror
                                    @endif
                                </div>

                            </div>
                        </div>
                    </div>
                </div>




                <div class="card card-bordered mb-3">
                    <div class="card-inner">
                        <!-- Headline & Add URL Button -->
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <label class="form-label m-0 fs-6 fw-bold">Redirect URL</label>
                            <div x-show="isAffiliate">
                                <button type="button" class="btn btn-sm text-white"
                                    wire:click="showAddUrlForm" style="background-color: #F9633B; border-color: #F9633B;">
                                    <em class="icon ni ni-plus me-1"></em>Add URL
                                </button>
                            </div>
                        </div>

                        <!-- Affiliate Toggle directly below headline -->
                        <div class="p-2 px-3 mb-3 bg-light rounded-2 border d-flex align-items-center justify-content-between">
                            <div class="d-flex align-items-center gap-3">
                                <span class="fw-bold text-dark">Affiliate</span>
                                <div class="form-check form-switch m-0">
                                    <input class="form-check-input" type="checkbox" role="switch"
                                        x-model="isAffiliate"
                                        @change="$wire.set('is_affiliate', isAffiliate ? 1 : 0); $wire.set('is_affiliate_partner', isAffiliate ? 1 : 0)"
                                        id="affiliateToggleMain" style="cursor: pointer; width: 2.75rem; height: 1.35rem;">
                                </div>
                            </div>
                            <div>
                                <template x-if="isAffiliate">
                                    <span class="badge badge-dim bg-outline-success d-inline-flex align-items-center px-2 py-1">
                                        <em class="icon ni ni-check-circle me-1 fs-6"></em> Active
                                    </span>
                                </template>
                                <template x-if="!isAffiliate">
                                    <span class="badge badge-dim bg-outline-warning d-inline-flex align-items-center px-2 py-1">
                                        <em class="icon ni ni-alert-circle me-1 fs-6"></em> Disabled
                                    </span>
                                </template>
                            </div>
                        </div>

                        <!-- Default Redirect URL Box (Visible ONLY when Affiliate is ON) -->
                        <div x-show="isAffiliate" class="mb-3">
                            <h6 class="mb-2 fs-6 text-muted fw-bold">Default</h6>
                            <div class="form-control-wrap">
                                <input type="url" class="form-control" wire:model.live="affiliate_link"
                                    placeholder="https://example.com/redirect-link">
                            </div>
                            @error('affiliate_link')
                            <div class="text-danger small mt-1">{{ $message }}</div>
                            @enderror
                        </div>

                        <!-- Add Country URL Form (Visible ONLY when Affiliate is ON) -->
                        @if ($showUrlForm)
                        <div x-show="isAffiliate" class="border rounded-2 p-3 mb-3" style="background-color: #f8f9fa;">
                            <h6 class="mb-3 fs-6 fw-bold">Add Country / Region Setting</h6>
                            <div class="row">
                                <div class="col-lg-12">
                                    <div class="form-group mb-3">
                                        <label class="form-label">Select Country / Region</label>
                                        @php
                                        $footerLangs = \App\Models\Language::where('status', 1)
                                        ->whereNotNull('country_id')
                                        ->get()
                                        ->sortBy('name', SORT_NATURAL|SORT_FLAG_CASE);
                                        @endphp
                                        <select class="form-control" wire:model.live="selectedCountryForUrl">
                                            <option value="">Choose a country / region</option>
                                            @foreach ($footerLangs as $fLang)
                                            <option value="{{ $fLang->country_id }}">{{ $fLang->name }}</option>
                                            @endforeach
                                        </select>
                                        @error('selectedCountryForUrl')
                                        <small class="text-danger">{{ $message }}</small>
                                        @enderror
                                    </div>
                                </div>

                                <!-- Affiliate Option for Country -->
                                <div class="col-lg-12 mb-3">
                                    <div class="p-2 px-3 bg-white rounded-2 border d-flex align-items-center justify-content-between">
                                        <div class="d-flex align-items-center gap-3">
                                            <span class="fw-bold text-dark">Affiliate:</span>
                                            <div class="form-check form-switch m-0">
                                                <input class="form-check-input" type="checkbox" id="countryAffiliateToggle"
                                                    wire:model.live="countryIsAffiliate" style="width: 2.5rem; height: 1.25rem; cursor: pointer;">
                                            </div>
                                        </div>
                                        <div>
                                            @if($countryIsAffiliate)
                                            <span class="badge badge-dim bg-outline-success px-2 py-1">Affiliated (URL Required)</span>
                                            @else
                                            <span class="badge badge-dim bg-outline-danger px-2 py-1">Non-Affiliated (No URL / Hidden Buttons)</span>
                                            @endif
                                        </div>
                                    </div>
                                </div>

                                <!-- Website URL Input (VISIBLE ONLY WHEN AFFILIATE IS ENABLED) -->
                                @if($countryIsAffiliate)
                                <div class="col-lg-12">
                                    <div class="form-group mb-3">
                                        <label class="form-label">Country Affiliate URL</label>
                                        <input type="url" class="form-control" wire:model="newWebsiteUrl"
                                            placeholder="https://example.com/country-affiliate-link" />
                                        @error('newWebsiteUrl')
                                        <small class="text-danger">{{ $message }}</small>
                                        @enderror
                                    </div>
                                </div>
                                @endif
                            </div>

                            <div class="d-flex justify-content-end gap-2 mt-2">
                                <button type="button" class="btn btn-secondary btn-sm" wire:click="cancelAddUrl">
                                    Cancel
                                </button>
                                <button type="button" class="btn btn-success btn-sm" wire:click="addCountryWebsiteUrl"
                                    wire:loading.attr="disabled" wire:target="addCountryWebsiteUrl">
                                    <span wire:loading.remove wire:target="addCountryWebsiteUrl">
                                        Save Country Setting
                                    </span>
                                    <span wire:loading wire:target="addCountryWebsiteUrl">
                                        <em class="icon ni ni-spinner spin me-1"></em>Saving...
                                    </span>
                                </button>
                            </div>
                        </div>
                        @endif

                        <!-- Existing Country Settings List (Visible ONLY when Affiliate is ON) -->
                        @if (!empty($countryWebsiteUrls))
                        <div x-show="isAffiliate" class="country-urls-list mt-3">
                            @foreach ($countryWebsiteUrls as $countryId => $urlData)
                            @php
                            $setting = (isset($urlData[0]) && is_array($urlData[0])) ? $urlData[0] : (is_array($urlData) ? $urlData : ['url' => $urlData, 'is_affiliate' => (!empty($urlData))]);
                            $isAff = isset($setting['is_affiliate']) ? !empty($setting['is_affiliate']) : (!empty($setting['url']) || (is_string($urlData) && !empty($urlData)));
                            $uVal = $setting['url'] ?? (is_string($urlData) ? $urlData : null);

                            $country = collect($countries)->firstWhere('id', $countryId) ?? \App\Models\Country::find($countryId);
                            $countryDisplayName = $country ? $country->name : ('Country #' . $countryId);
                            @endphp
                            @if ($country)
                            <div class="country-url-group mb-3" wire:key="country-group-{{ $countryId }}">
                                <h6 class="mb-2 fs-6 text-muted fw-bold">{{ $countryDisplayName }}</h6>

                                <div class="url-item border rounded-2 p-3 mb-2 bg-white shadow-sm">
                                    @if ($editingUrl == (string)$countryId)
                                    <!-- Edit Mode -->
                                    <div class="row g-2 align-items-center">
                                        <div class="col-md-9">
                                            <div class="d-flex align-items-center gap-3 mb-2">
                                                <span class="small fw-bold text-muted">Affiliate:</span>
                                                <div class="form-check form-switch m-0">
                                                    <input class="form-check-input" type="checkbox"
                                                        wire:model.live="editIsAffiliate"
                                                        style="width: 2.2rem; height: 1.1rem; cursor: pointer;">
                                                </div>
                                                <span class="small fw-bold {{ $editIsAffiliate ? 'text-success' : 'text-danger' }}">
                                                    {{ $editIsAffiliate ? 'Affiliated (URL Required)' : 'Non-Affiliated (No URL / Disabled)' }}
                                                </span>
                                            </div>

                                            @if ($editIsAffiliate)
                                            <div class="form-group mb-2">
                                                <label class="form-label mb-1 small text-muted">Country Affiliate URL</label>
                                                <input type="url" class="form-control"
                                                    wire:model="editUrlValue"
                                                    placeholder="https://example.com/country-affiliate-link">
                                                @error('editUrlValue')
                                                <div class="text-danger small mt-1">{{ $message }}</div>
                                                @enderror
                                            </div>
                                            @endif
                                        </div>

                                        <div class="col-md-3 text-end">
                                            <button type="button" class="btn btn-success btn-sm me-1"
                                                wire:click="saveUrlEdit({{ $countryId }})"
                                                wire:loading.attr="disabled"
                                                wire:target="saveUrlEdit({{ $countryId }})">
                                                <em class="icon ni ni-check"></em> Save
                                            </button>
                                            <button type="button" class="btn btn-secondary btn-sm"
                                                wire:click="cancelUrlEdit">
                                                <em class="icon ni ni-cross"></em>
                                            </button>
                                        </div>
                                    </div>
                                    @else
                                    <!-- Display Mode -->
                                    <div class="row align-items-center">
                                        <div class="col-md-8">
                                            <div class="d-flex align-items-center gap-2">
                                                @if ($isAff)
                                                <span class="badge badge-dim bg-outline-success">Affiliated</span>
                                                @if ($uVal)
                                                <em class="icon ni ni-link text-muted me-1 fs-5"></em>
                                                <a href="{{ $uVal }}" target="_blank" class="text-primary text-decoration-none text-truncate">
                                                    {{ $uVal }}
                                                </a>
                                                @endif
                                                @else
                                                <span class="badge badge-dim bg-outline-danger">Non-Affiliated (Disabled)</span>
                                                <span class="text-muted small fst-italic ms-1">No URL (Website buttons hidden for this country)</span>
                                                @endif
                                            </div>
                                        </div>
                                        <div class="col-md-4 d-flex justify-content-end">
                                            <button type="button" class="btn btn-light btn-icon btn-sm text-primary"
                                                wire:click="editUrl({{ $countryId }})"
                                                title="Edit Setting" style="margin-right: 10px;">
                                                <em class="icon ni ni-edit"></em>
                                            </button>
                                            <button type="button" class="btn btn-light btn-icon btn-sm text-danger"
                                                wire:loading.attr="disabled"
                                                wire:target="removeCountryWebsiteUrl({{ $countryId }})"
                                                title="Remove Setting"
                                                wire:click="removeCountryWebsiteUrl({{ $countryId }})">
                                                <em class="icon ni ni-trash"></em>
                                            </button>
                                        </div>
                                    </div>
                                    @endif
                                </div>
                            </div>
                            @endif
                            @endforeach
                        </div>
                        @endif
                    </div>
                </div>
                <!-- Media Upload Section -->

                <div class="card card-bordered mb-3">
                    <div class="card-inner">
                        <div class="form-group">
                            <label class="form-label">Business Icon (SVG)</label>
                            <input type="file"
                                class="form-control @error('icon_file') is-invalid @enderror"
                                wire:model.live="icon_file" accept=".svg,.png" />

                            @if ($iconError)
                            <div class="text-danger">{{ $iconError }}</div>
                            @elseif ($icon_file)
                            <div class="text-success">Icon selected:
                                {{ $icon_file->getClientOriginalName() }}
                            </div>
                            <img src="{{ $icon_file->temporaryUrl() }}"
                                class="img-thumbnail mt-2" width="100"
                                alt="New Icon Preview">
                            @elseif($editMode && $icon_id)
                            <img src="{{ asset($icon_id) }}" class="img-thumbnail mt-2"
                                width="100" alt="Existing Icon Preview">
                            @endif
                        </div>
                    </div>
                </div>

                <div class="card card-bordered mb-3">
                    <div class="card-inner">
                        <div class="row g-3">
                            <div class="col-md-12">
                                <div class="form-group d-flex justify-content-between align-items-center">
                                    <label class="form-label">SEO Optimization</label>
                                    {{-- <button type="button" class="btn btn-sm btn-secondary"

                                            wire:click="setFieldIdAndOpenModal('meta', 1002, {{ $businessId ?? 'null' }})"
                                    >
                                    AI Autofill
                                    </button> --}}



                                </div>
                                <div class="alert alert-primary bg-primary-dim border-0 d-flex align-items-center justify-content-between p-3 mt-3">
                                    <div>
                                        <strong class="d-block text-primary"><em class="icon ni ni-building me-1"></em>Main Business SEO Meta Tags</strong>
                                        <span class="small text-muted">Business profile meta titles, descriptions, and dynamic 3-tier cascade fallbacks are now centrally managed in <strong>Meta Tags &gt; Businesses</strong>.</span>
                                    </div>
                                    <a href="{{ route('admin.meta-tags.businesses') }}" target="_blank" class="btn btn-sm btn-primary ms-3 text-nowrap">
                                        <em class="icon ni ni-external me-1"></em> Manage Meta Tags
                                    </a>
                                </div>

                                <!-- SEO Keywords Section -->
                                <div class="form-group mt-3 d-none">
                                    <label class="form-label">Primary Keywords <span class="text-muted">(1-2
                                            keywords)</span></label>
                                    <textarea class="form-control @error('primary_keywords') is-invalid @enderror" wire:model.live="primary_keywords"
                                        rows="2" placeholder="Enter 1-2 main keywords separated by commas"></textarea>
                                    @error('primary_keywords')
                                    <div class="text-danger">{{ $message }}</div>
                                    @enderror
                                </div>

                                <div class="form-group mt-3  d-none">
                                    <label class="form-label">Secondary Keywords <span class="text-muted">(5-10
                                            keywords)</span></label>
                                    <textarea class="form-control @error('secondary_keywords') is-invalid @enderror" wire:model.live="secondary_keywords"
                                        rows="3" placeholder="Enter 5-10 secondary keywords separated by commas"></textarea>
                                    @error('secondary_keywords')
                                    <div class="text-danger">{{ $message }}</div>
                                    @enderror
                                </div>

                                {{-- <div class="form-group mt-3">
                                        <label class="form-label">Long-Tail Keywords <span class="text-muted">(5-10
                                                keywords)</span></label>
                                        <textarea class="form-control @error('long_tail_keywords') is-invalid @enderror" wire:model.live="long_tail_keywords"
                                            rows="3" placeholder="Enter 5-10 long-tail keywords separated by commas"></textarea>
                                        @error('long_tail_keywords')
                                            <div class="text-danger">{{ $message }}
                            </div>
                            @enderror
                        </div>

                        <div class="form-group mt-3">
                            <label class="form-label">High-Intent Keywords <span class="text-muted">(5-10
                                    keywords)</span></label>
                            <textarea class="form-control @error('high_intent_keywords') is-invalid @enderror"
                                wire:model.live="high_intent_keywords" rows="3"
                                placeholder="Enter 5-10 high-intent keywords separated by commas"></textarea>
                            @error('high_intent_keywords')
                            <div class="text-danger">{{ $message }}</div>
                            @enderror
                        </div> --}}

                        <hr class="my-3">
                    </div>
                </div>
            </div>
            </div>
            <!-- Screenshot Category -->
            <div class="card card-bordered mb-4 mt-4">

                <div class="card-inner">

                    <div class="d-flex align-items-center justify-content-between mb-3">

                        <div>
                            <h5 class="title">
                                Screenshot Category
                            </h5>

                            <p class="text-soft small mb-0">
                                Select which screenshot category should be used for this business.
                            </p>
                        </div>

                    </div>

                    <div class="form-group">

                        <label class="form-label" for="screenshotCategory">
                            Screenshot Category
                        </label>

                        <div class="form-control-wrap">

                            <select
                                id="screenshotCategory"
                                class="form-select"
                                wire:model="selectedScreenshotCategory">

                                <option value="">
                                    Default (No Category)
                                </option>

                                @foreach ($screenshotCategories as $category)

                                <option value="{{ $category['name'] }}">
                                    {{ $category['name'] }}
                                </option>

                                @endforeach

                            </select>

                        </div>

                        <div class="form-note">
                            Choose <strong>Default</strong> to use the default screenshots,
                            or select a specific category for this business.
                        </div>

                    </div>

                </div>

            </div>

            <!-- Business URL (Internal Only) -->
            <div class="card card-bordered mb-4">
                <div class="card-inner">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <div>
                            <h5 class="title">
                                Business URL
                            </h5>
                            <p class="text-soft small mb-0">
                                This URL is optional and won’t be published.
                            </p>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="adminBusinessUrl">
                            Business URL
                        </label>
                        <div class="form-control-wrap">
                            <input
                                type="url"
                                id="adminBusinessUrl"
                                class="form-control @error('admin_business_url') is-invalid @enderror"
                                wire:model="admin_business_url"
                                placeholder="https://example.com">
                        </div>
                        @error('admin_business_url')
                            <div class="text-danger small mt-1">{{ $message }}</div>
                        @enderror
                        <div class="form-note">
                            This URL is optional and won’t be published.
                        </div>
                    </div>
                </div>
            </div>

        </div>
</div>


<livewire:admin.business-ai-modal />
</form>
{{-- @else
        <div>Add business form here</div>

    @endif --}}


</div>



<script>
    document.addEventListener('livewire:init', function() {
        // Main initialization with sufficient delay for DOM to be ready
        setTimeout(initAllSelect2, 50);
        setTimeout(initFeaturesSelect2, 100);
        document.addEventListener("livewire:load", () => {
            initAllSelect2();
        });

        Livewire.hook('message.processed', (message, component) => {
            initAllSelect2();
        });
        Livewire.on('categoryChanged', (categoryFeatures) => {
            initAllSelect2();
            setTimeout(() => {
                updateFeaturesDropdown(categoryFeatures);
                // console.log('running initFeaturesSelect2');
                initFeaturesSelect2();
            }, 200);
        });

        Livewire.on('featuresLoaded', () => {
            console.log('Features loaded event received');
            // Small delay to ensure DOM is updated
            setTimeout(() => {
                initFeaturesSelect2();
            }, 300);
        });

        // Handle form showing and editing events
        Livewire.on('showForm', () => setTimeout(initAllSelect2, 300));
        Livewire.on('businessLoaded', () => setTimeout(initAllSelect2, 300));
        Livewire.hook('morph.updated', (el) => {
            if (!(el instanceof Element)) return;
            if (el.querySelector('.features') || el.classList.contains('features')) {
                console.log('Livewire updated .features, reinitializing Select2');
                setTimeout(() => {
                    initFeaturesSelect2();
                }, 50);
            }
        });
        // Handle validation errors specifically
        Livewire.hook('message.processed', (message, component) => {
            if (message.response && message.response.serverMemo && message.response.serverMemo.errors) {
                const hasErrors = Object.keys(message.response.serverMemo.errors).length > 0;
                if (hasErrors) {
                    console.log('Validation errors detected, reinitializing...');
                    setTimeout(initAllSelect2, 200);
                }
            }
        });

        // Clean up on page navigation
        document.addEventListener('livewire:navigating', destroyAllSelect2);
    });
    /**
     * Initialize all Select2 elements on the page
     */
    function initAllSelect2() {

        $('.lang-supported').select2();

        $('.lang-supported').on('change', function() {
            let data = $(this).val();
            Livewire.find(document.querySelector('[wire\\:id]').getAttribute('wire:id')).set('lang_supported',
                data);
        });
    }

    function initFeaturesSelect2() {

        const $el = $('.features');

        console.log($el);

        // issue here
        // if ($el.hasClass('select2-hidden-accessible')) return;

        if ($el.hasClass('select2-hidden-accessible')) {

            $el.select2('destroy');
        }

        $el.off('change').on('change', function() {
            const selected = $(this).val();

            console.log('selected value');
            console.log(selected);

            @this.set('selectedFeatures', selected);
            //   $el.val(selected).trigger('change');

        });

        $el.select2({
            placeholder: 'Select feature(s)',
            allowClear: true,
            width: '100%',
        });

        $el.val(@this.get('selectedFeatures')).trigger('change');

    }


    function updateFeaturesDropdown(features) {
        const $featuresSelect = $('.features');
        if (!$featuresSelect.length) return;

        // Clear previous options
        $featuresSelect.empty();

        // Check if features are available and populate them
        if (features && features[0] && features[0].length > 0) {
            features[0].forEach((feature) => {
                // Make sure translations exist
                if (feature.translations && feature.translations.length > 0) {
                    const translation = feature.translations[0].name;
                    $featuresSelect.append(new Option(translation, feature.id));
                } else {
                    // If translations are missing, append "Unnamed Feature"
                    $featuresSelect.append(new Option('Unnamed Feature', feature.id));
                }
            });
        } else {
            // If no features are available, add a placeholder
            $featuresSelect.append(new Option('No features available', '', true, false));
        }

        // Reinitialize Select2 with the new options
        $featuresSelect.select2({
            placeholder: 'Select feature(s)',
            allowClear: true,
            width: '100%',
        });

        // Re-apply the selected values (preserve selections)
        const currentValues = $featuresSelect.val() || [];
        $featuresSelect.val(currentValues).trigger('change');
    }

    /**
     * Helper to get initial values from various sources
     */
    function getInitialValues(component, element, wireModelName) {
        // Try multiple sources for the initial value

        // 1. Check for wire:model attribute value
        const wireModel = element.getAttribute('wire:model') ||
            element.getAttribute('wire:model.live');

        if (wireModel && component.$wire.get(wireModel)) {
            return component.$wire.get(wireModel);
        }

        // 2. Check component property with provided wireModelName
        if (wireModelName && component.$wire.get(wireModelName)) {
            return component.$wire.get(wireModelName);
        }

        // 3. Check for selected options in the select element
        const selectedOptions = Array.from(element.selectedOptions || [])
            .map(option => option.value);

        if (selectedOptions.length > 0) {
            return selectedOptions;
        }

        // 4. Check hidden input with same name
        const hiddenInput = document.getElementById(wireModelName + 'Input');
        if (hiddenInput && hiddenInput.value) {
            try {
                return JSON.parse(hiddenInput.value);
            } catch (e) {
                console.error('Error parsing hidden input value:', e);
            }
        }

        return [];
    }

    /**
     * Helper to get the Livewire component from an element
     */
    function getLivewireComponent(element) {
        const closestEl = element.closest('[wire\\:id]');
        if (!closestEl) {
            console.warn('Could not find parent Livewire component');
            return null;
        }

        const componentId = closestEl.getAttribute('wire:id');
        return Livewire.find(componentId);
    }

    /**
     * Destroy a specific Select2 instance
     */
    function destroySelect2(selector) {
        try {
            const elements = document.querySelectorAll(selector);
            elements.forEach(element => {
                if ($(element).hasClass('select2-hidden-accessible')) {
                    $(element).select2('destroy');
                    console.log(`Destroyed Select2 for ${selector}`);
                }
            });
        } catch (e) {
            console.error(`Error destroying Select2 for ${selector}:`, e);
        }
    }
    /**
     * Destroy all Select2 instances
     */
    function destroyAllSelect2() {
        try {
            $('select.select2-hidden-accessible').each(function() {
                $(this).select2('destroy');
            });
            console.log('All Select2 instances destroyed');
        } catch (e) {
            console.error('Error destroying Select2 instances:', e);
        }
    }
</script>
@push('scripts')
<script>
    document.addEventListener('livewire:init', () => {
        class BusinessFAQReorderManager {
            constructor() {
                this.draggedElement = null;
                this.draggedOver = null;

                // Bind all handlers as arrow functions to preserve `this`
                this.handleDragStart = (e) => {
                    this.draggedElement = e.target.closest('.faq-row');
                    this.draggedElement.classList.add('dragging');
                    e.dataTransfer.effectAllowed = 'move';
                    e.dataTransfer.setData('text/html', this.draggedElement.outerHTML);
                };

                this.handleDragEnd = () => {
                    if (this.draggedElement) {
                        this.draggedElement.classList.remove('dragging');
                    }

                    document.querySelectorAll('.faq-row').forEach(row => {
                        row.classList.remove('drag-over', 'drag-over-bottom');
                    });

                    this.draggedElement = null;
                    this.draggedOver = null;
                };

                this.handleDragOver = (e) => {
                    e.preventDefault();
                    e.dataTransfer.dropEffect = 'move';
                };

                this.handleDragEnter = (e) => {
                    e.preventDefault();
                    const targetRow = e.target.closest('.faq-row');

                    if (targetRow && targetRow !== this.draggedElement) {
                        this.draggedOver = targetRow;

                        document.querySelectorAll('.faq-row').forEach(row => {
                            row.classList.remove('drag-over', 'drag-over-bottom');
                        });

                        const rect = targetRow.getBoundingClientRect();
                        const mouseY = e.clientY;
                        const middle = rect.top + rect.height / 2;

                        if (mouseY < middle) {
                            targetRow.classList.add('drag-over');
                        } else {
                            targetRow.classList.add('drag-over-bottom');
                        }
                    }
                };

                this.handleDragLeave = (e) => {
                    const targetRow = e.target.closest('.faq-row');
                    if (targetRow) {
                        targetRow.classList.remove('drag-over', 'drag-over-bottom');
                    }
                };

                this.handleDrop = (e) => {
                    e.preventDefault();

                    if (!this.draggedElement || !this.draggedOver) return;

                    const targetRow = this.draggedOver;
                    const tbody = targetRow.closest('tbody');

                    const rect = targetRow.getBoundingClientRect();
                    const mouseY = e.clientY;
                    const middle = rect.top + rect.height / 2;

                    if (mouseY < middle) {
                        tbody.insertBefore(this.draggedElement, targetRow);
                    } else {
                        tbody.insertBefore(this.draggedElement, targetRow.nextSibling);
                    }

                    this.updatePositions(tbody);
                    this.saveOrder(tbody);

                    document.querySelectorAll('.faq-row').forEach(row => {
                        row.classList.remove('drag-over', 'drag-over-bottom', 'dragging');
                    });
                };

                this.init();
            }

            init() {
                this.setupEventListeners();
            }

            setupEventListeners() {
                Livewire.hook('morph.updated', () => {
                    this.initializeDragAndDrop();
                });

                this.initializeDragAndDrop();
            }

            initializeDragAndDrop() {
                document.querySelectorAll('.faq-row').forEach(row => {
                    row.removeEventListener('dragstart', this.handleDragStart);
                    row.removeEventListener('dragend', this.handleDragEnd);
                    row.removeEventListener('dragover', this.handleDragOver);
                    row.removeEventListener('dragenter', this.handleDragEnter);
                    row.removeEventListener('dragleave', this.handleDragLeave);
                    row.removeEventListener('drop', this.handleDrop);

                    row.addEventListener('dragstart', this.handleDragStart);
                    row.addEventListener('dragend', this.handleDragEnd);
                    row.addEventListener('dragover', this.handleDragOver);
                    row.addEventListener('dragenter', this.handleDragEnter);
                    row.addEventListener('dragleave', this.handleDragLeave);
                    row.addEventListener('drop', this.handleDrop);
                });
            }

            updatePositions(tbody) {
                const rows = tbody.querySelectorAll('.faq-row');
                const orderedIds = [];

                rows.forEach((row, index) => {
                    const position = index + 1;
                    row.setAttribute('data-position', position);

                    const badge = row.querySelector('.position-badge');
                    if (badge) {
                        badge.textContent = `#${position}`;
                    }

                    orderedIds.push(row.getAttribute('data-faq-id'));
                });

                return orderedIds;
            }

            saveOrder(tbody) {
                const orderedIds = this.updatePositions(tbody);
                @this.call('reorderFAQs', orderedIds);
            }
        }

        // Initialize if FAQ rows exist
        if (document.querySelector('.faq-row')) {
            window.businessFAQManager = new BusinessFAQReorderManager();
        }
    });
</script>
<script>
    function initCkEditor() {
        const el = document.querySelector('#editor');
        if (!el) return;

        if (el.classList.contains('ck-loaded')) return;
        el.classList.add('ck-loaded');

        ClassicEditor
            .create(el)
            .then(editor => {
                // Store editor instance for cleanup
                window.ckEditorInstance = editor;

                editor.model.document.on('change:data', () => {
                    @this.set('content', editor.getData());
                });
            })
            .catch(error => {
                console.error('CKEditor init error:', error);
            });
    }

    // Cleanup function
    function cleanupCkEditor() {
        if (window.ckEditorInstance) {
            window.ckEditorInstance.destroy();
            window.ckEditorInstance = null;
        }
        const el = document.querySelector('#editor');
        if (el) {
            el.classList.remove('ck-loaded');
        }
    }

    document.addEventListener('livewire:load', initCkEditor);
    document.addEventListener('livewire:update', () => {
        console.log('livewire update running');
        cleanupCkEditor();
        initCkEditor();
    });
</script>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        const translateModalEl = document.getElementById('translateModal');
        const translateModal = new bootstrap.Modal(translateModalEl);

        // Show modal via Livewire
        Livewire.on('show-translate-modal', () => {
            translateModal.show();
        });

        // Hide modal via Livewire
        Livewire.on('hide-translate-modal', () => {
            translateModal.hide();
        });

        // Handle translation completion
        Livewire.on('translation-completed', () => {
            // Auto-hide modal after successful translation
            setTimeout(() => {
                translateModal.hide();
            }, 1500);
        });

        // Handle toast notifications using your existing system
        window.addEventListener('show-toast', event => {
            const type = event.detail[0].type || 'info';
            const message = event.detail[0].message || 'No message provided';

            toastr.clear();
            NioApp.Toast(message, type, {
                position: 'top-right'
            });
        });
    });
</script>



@endpush