<div class="boxshadow_border bg-white p-4 mb-4 what-to-discuss-card"
     style="border-radius: 16px; border: 1px solid #eef2f6; text-align: left;">
    <div class="business-glance-header pb-1 mb-1" style="border-bottom: 1px solid #f0f0f0;">
        <h3 class="size16 big-bld m-0" style="font-size: 16px !important;" >
            {{ static_text('what_to_discuss_heading') ?: 'What to discuss' }}
        </h3>
    </div>

    <ul class="list-unstyled m-0 d-flex flex-column pt-1 mt-2" style="gap: 15px;">
        <li class="d-flex align-items-center" style="gap: 12px; color: #002347; font-size: 14.5px; font-weight: 400; line-height: 1.4;">
            <span class="more-about-link-icon" style="width: 20px; height: 20px; color: #007BFF;" aria-hidden="true">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="9.5"></circle>
                    <path d="M9.5 9.25a2.5 2.5 0 0 1 4.9.8c0 1.65-2.4 2.2-2.4 3.45"></path>
                    <circle cx="12" cy="17" r="0.6" fill="currentColor" stroke="none"></circle>
                </svg>
            </span>
            <span class="more-about-link-text">{{ static_text('what_to_discuss_item_1') ?: 'Ask a question' }}</span>
        </li>

        <li class="d-flex align-items-center" style="gap: 12px; color: #002347; font-size: 14.5px; font-weight: 400; line-height: 1.4;">
            <span class="more-about-link-icon" style="width: 20px; height: 20px; color: #007BFF;" aria-hidden="true">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"></path>
                </svg>
            </span>
            <span class="more-about-link-text">{{ static_text('what_to_discuss_item_2') ?: 'Share your experience' }}</span>
        </li>

        <li class="d-flex align-items-center" style="gap: 12px; color: #002347; font-size: 14.5px; font-weight: 400; line-height: 1.4;">
            <span class="more-about-link-icon" style="width: 20px; height: 20px; color: #007BFF;" aria-hidden="true">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M9 18h6"></path>
                    <path d="M10 21h4"></path>
                    <path d="M15.09 14c.18-.98.65-1.74 1.41-2.5A4.65 4.65 0 0 0 18 8 6 6 0 0 0 6 8c0 1 .23 2.23 1.5 3.5A4.61 4.61 0 0 1 8.91 14"></path>
                </svg>
            </span>
            <span class="more-about-link-text">{{ static_text('what_to_discuss_item_3') ?: 'Share useful tips' }}</span>
        </li>

        <li class="d-flex align-items-center" style="gap: 12px; color: #002347; font-size: 14.5px; font-weight: 400; line-height: 1.4;">
            <span class="more-about-link-icon" style="width: 20px; height: 20px; color: #007BFF;" aria-hidden="true">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M14 9a2 2 0 0 1-2 2H6l-4 4V4c0-1.1.9-2 2-2h8a2 2 0 0 1 2 2v5Z"></path>
                    <path d="M18 9h2a2 2 0 0 1 2 2v11l-4-4h-6a2 2 0 0 1-2-2v-1"></path>
                </svg>
            </span>
            <span class="more-about-link-text">{{ static_text('what_to_discuss_item_4') ?: 'Ask for advice' }}</span>
        </li>
    </ul>
</div>
