@props(['promptPlaceholder' => 'Ask a question or share something...'])

@once
<style>
    .discussion-empty-card .discussion-empty-icon {
        width: 52px;
        height: 52px;
        margin: 0 auto 16px;
        border-radius: 50%;
        background: #eef4fc;
        color: #1e3a6d;
        display: flex;
        align-items: center;
        justify-content: center;
    }
    @media (max-width: 767.98px) {
        .discussion-empty-card {
            text-align: left !important;
            padding: 20px !important;
        }
        .discussion-empty-card .discussion-empty-icon {
            width: 44px;
            height: 44px;
            margin: 0 0 12px 0;
        }
        .discussion-empty-card h3 {
            font-size: 17px !important;
            line-height: 1.35 !important;
            text-align: left !important;
        }
        .discussion-empty-card p {
            font-size: 14px !important;
            margin-bottom: 14px !important;
            text-align: left !important;
        }
        .discussion-empty-card .discussion-empty-actions {
            flex-direction: column !important;
            align-items: flex-start !important;
        }
        .discussion-empty-card .discussion-empty-actions .discussion-prompt-input {
            width: 100%;
            font-size: 13px !important;
            padding-left: 12px !important;
        }
        .discussion-empty-card .discussion-empty-actions .btn {
            align-self: flex-start;
        }
    }
</style>
@endonce

<div class="card p-4 p-md-5 text-start text-md-center discussion-empty-card" style="border-radius: 16px; border: 1px solid #e2e8f0; background: #ffffff; box-shadow: 0 4px 14px rgba(0,0,0,0.03);">
    <div class="discussion-empty-icon">
        <img src="{{ asset('front/img/discussions.svg') }}" alt="Discussions" style="width: 24px; height: 24px;">
    </div>
    <h3 class="m-0 mb-2" style="font-size: 18px; font-weight: 700; color: #002347; line-height: 1.35;">
        {{ static_text('be_first_discussion_title') ?: 'Be the first to start a discussion!' }}
    </h3>
    <p class="mb-4" style="font-size: 14.5px; color: #64748b; line-height: 1.5;">
        {{ static_text('be_first_discussion_subtitle') ?: 'Your questions and experiences could help other users.' }}
    </p>
    <div class="discussion-empty-actions d-flex align-items-center gap-2 w-100">
        <input type="text"
            class="form-control discussion-prompt-input"
            placeholder="{{ $promptPlaceholder }}"
            readonly
            @if(auth()->check()) data-bs-toggle="modal" data-bs-target="#newDiscussionModal" @else onclick="openLoginModal()" @endif
            style="background: #ffffff; cursor: pointer; border-color: #cbd5e1; border-radius: 8px; font-size: 13.5px; padding-left: 16px; height: 42px;">
        <button type="button"
            class="blue-btn btn btn-primary px-4 text-nowrap d-inline-flex align-items-center gap-2"
            @if(auth()->check()) data-bs-toggle="modal" data-bs-target="#newDiscussionModal" @else onclick="openLoginModal()" @endif
            style="border-radius: 8px; font-size: 13.5px; font-weight: 600; height: 42px; background: #1e4b8f; border-color: #1e4b8f; transition: none;">
            <i class="fas fa-pen" style="font-size: 12px;"></i> Post
        </button>
    </div>
</div>
