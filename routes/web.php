<?php

use App\Http\Controllers\Admin\TranslationsController;
use App\Http\Controllers\Admin\SiteContent\SiteContentController;
use App\Http\Controllers\Admin\SiteContent\StaticContentController;
use App\Http\Controllers\Admin\BaseLanguageController;
use App\Http\Controllers\Admin\Bcp47LanguageController;
use App\Http\Controllers\Admin\{ContentGenerationController,AiConfigurationController,AiPromptController,MailTemplateController,AdminBusinessController,AdminDashController,FeatureController, CategoriesController, SiteLanguagesController, FilterController, ArticleController, SitePagesController, AdminProductController, AdminSettingsController, ContributorBadgeController, DBrefreshController, ExpertGuideController, HomeContentController, ProductFetureController, ReviewController, UserManegementController, usinessController};
use App\Http\Controllers\Admin\QueryController;
use App\Http\Controllers\Admin\CategoryFeatureContentController;
use App\Http\Controllers\Admin\ContentTemplates\ContentTemplateController;
use App\Http\Controllers\Admin\MetaTags\MetaTagController;
use App\Http\Controllers\AdminDealController;
use App\Http\Controllers\Auth\AuthenticationController;
use App\Http\Controllers\CountryController;
use App\Http\Controllers\User\MetaPages\MetaPagesController;

use App\Http\Controllers\User\{ViewController, CategoryController, ProductController, UserController, TermAndConditionController};
use App\Http\Controllers\Vendor\HomeController;
use App\Http\Controllers\PostbackController;
use App\Http\Controllers\UserDashboard\{UserDashboardController};
use App\Http\Controllers\BusinessClaimController;
use App\Http\Controllers\BusinessManagementController;
use App\Http\Controllers\Admin\AdminBusinessClaimController;
use App\Models\ExpertGuides;
use App\Models\ProductFeature;
use App\Models\Rule;
use Illuminate\Support\Facades\Route;
// use Illuminate\Support\Facades\Redis;

// Route::get('tttttt',function(){

//     dd(getLanguages());
// });

Route::get('auth/google', [AuthenticationController::class, 'redirectToGoogle'])->name('google.login');
Route::get('login/google/callback', [AuthenticationController::class, 'handleGoogleCallback']);
Route::get('/category/{id}', [ViewController::class, 'categoryShow'])->name('category-show');

Route::get('login/facebook', [AuthenticationController::class, 'redirectToFacebook'])->name('login.facebook');
Route::get('login/facebook/callback', [AuthenticationController::class, 'handleFacebookCallback']);

// Switch Language Route
Route::get('/switch-language/{lang_code}', [ViewController::class, 'changeLanguage'])->name('switch-language');



Route::post('/logout', [AuthenticationController::class, 'logout'])
    ->middleware('auth:web')
    ->name('logout');
Route::post('loginprocc', [AuthenticationController::class, 'loginProcc'])->name('login_process');
Route::get('admin/verify-2fa', [AuthenticationController::class, 'showAdmin2faForm'])->name('admin.2fa.show');
Route::post('admin/verify-2fa', [AuthenticationController::class, 'verifyAdmin2fa'])->name('admin.2fa.verify');
Route::post('admin/resend-2fa', [AuthenticationController::class, 'resendAdmin2fa'])->name('admin.2fa.resend');

// --------------- ADMIN ROUTES ----------------------
Route::group(['middleware' => ['auth', 'admin']], function () {
    Route::get('/admin-dashboard', [AdminDashController::class, 'index'])->name('admin_dashboard');
    Route::get('admin-dashboard/setting', [AdminDashController::class, 'profile']);
    Route::post('admin-dashboard/update-profile-procc', [AdminDashController::class, 'ProfileUpdateProcc']);
    Route::post('admin-dashboard/change-password-procc', [AdminDashController::class, 'updatePasswordProcc']);
    Route::get('admin-dashboard/who-we-are', [AdminDashController::class, 'whoWeAreContent'])->name('who_we_are_content');
    Route::post('admin-dashboard/who-we-are', [AdminDashController::class, 'updateWhoWeAre'])->name('admin.who_we_are.update');
    Route::get('admin/page-tile-translation/{id}', [AdminDashController::class, 'deletePageTileTranslation'])->name('admin.page_tile_translation.delete');
    Route::post('/admin/page-tile-translation/update', [AdminDashController::class, 'MPSsectionUpdate'])->name('admin.page_tile_translation.update');
    Route::post('/admin/page-tile-specialist-translation/update', [AdminDashController::class, 'SpecialistUpdate'])->name('admin.page_tile_specialist_translation.update');

    // Admin Queries Route
    Route::get('/queries', [QueryController::class, 'index'])
        ->name('admin.queries.index');

    Route::get('/queries/{id}', [QueryController::class, 'show'])
        ->name('admin.queries.show');

    Route::get('/queries/delete/{id}', [QueryController::class, 'delete'])
        ->name('admin.queries.delete');

    Route::post('/queries/reply/{id}', [QueryController::class, 'reply'])
        ->name('admin.queries.reply');
   
    // Exclusive Deals Routes
    Route::get('/exclusive-deals',[AdminDealController::class,'index'])->name('exclusive-deals.index');
    Route::get('/admin-dashboard/exclusive-deals/create',[AdminDealController::class,'create'])->name('exclusive-deals.create');
    Route::get('/admin-dashboard/exclusive-deals/{id}/edit',[AdminDealController::class,'edit'])->name('exclusive-deals.edit');

    Route::get('/admin/page-expert-guide/update', [AdminDashController::class, 'ExpertGuide'])->name('admin.page-expert-guide.update');
    Route::post('/admin/expert-guide/update', [AdminDashController::class, 'ExperGuideUpdate'])->name('expertGuide.update');
    Route::post('/admin/page-education-translation/update', [AdminDashController::class, 'ESsectionUpdate'])->name('admin.page_education_translation.update');
    Route::post('/admin/page-right-tool-translation/update', [AdminDashController::class, 'RTsectionUpdate'])->name('admin.page_Right_tool_translation.update');
    Route::get('/admin/page-contact/update', [AdminDashController::class, 'Contact'])->name('admin.page-contact.update');
    Route::post('/admin/page-contact-content/update', [AdminDashController::class, 'ContactUpdate'])->name('admin.page-contact-content.update');
    Route::post('/admin/page-right-tool/update', [AdminDashController::class, 'RightToolItemUpdate'])->name('admin.page_Right_tool.update');

    Route::get('admin-dashboard/get-listed-page', [AdminDashController::class, 'getListedContent'])->name('admin-get-listed-content');
    Route::post('admin-dashboard/get-listed', [AdminDashController::class, 'updateGetListed'])->name('admin.get-listed-update');
    Route::post('/admin/page-get-listed-translation/update', [AdminDashController::class, 'ESsectionUpdate'])->name('admin.page_get_listed_translation.update');
    //  CategoriesController  categories
    Route::get('/admin-dashboard/categories', [CategoriesController::class, 'index'])->name('categories');
    Route::get('/admin-dashboard/category-pro-cons', function() { return view('Admin.category_pro_cons.index'); })->name('admin.category-pro-cons');
    Route::get('/admin-dashboard/categories/add/{id?}', [CategoriesController::class, 'add'])->name('add-category');
    Route::post('/admin-dashboard/categories/add-process', [CategoriesController::class, 'add_process'])->name('add-category-process');
    Route::get('/admin-dashboard/remove-category/{id}', [CategoriesController::class, 'remove'])->name('admin-remove-categories');


    Route::get('/admin-dashboard/categories/add/topic/{id?}', [CategoriesController::class, 'addTopic'])->name('add-topic-category');
    Route::post('/admin-dashboard/categories/add-category-topic-process', [CategoriesController::class, 'storeTopic'])->name('store-topic-category');
    Route::post('/admin-dashboard/categories/topics/update', [CategoriesController::class, 'updateTopic'])->name('update-topic-category');
    Route::get('/admin-dashboard/categories/topics/delete', [CategoriesController::class, 'deleteTopic'])->name('delete-topic-category');
    Route::get('/admin-dashboard/categories/{id}/faqs', [CategoriesController::class, 'faqs'])->name('admin-category-faqs');
    Route::get('/admin-dashboard/categories/set-category-language/{lang_id}', [CategoriesController::class, 'setLanguage'])
    ->name('set-category-language');
    Route::post('/admin-dashboard/categories/toggle-status', [CategoriesController::class, 'toggleStatus'])->name('admin.toggle-category-status');



    // Business Controller
    // old
    // Route::get('admin-dashboard/businesses', [AdminBusinessController::class, 'business'])->name('business');

    Route::get('admin-dashboard/businesses/listing', [AdminBusinessController::class, 'BusinessListingLivewire'])->name('business.listing.livewire');
    Route::get('admin-dashboard/businesses/affiliated', [AdminBusinessController::class, 'AffiliatedBusinessesLivewire'])->name('business.affiliated.livewire');
    Route::get('admin-dashboard/businesses/images', [AdminBusinessController::class, 'BusinessImagesLivewire'])->name('business.images.livewire');

    Route::get('admin-dashboard/businesses/edit/{id?}', [AdminBusinessController::class, 'EditBusiness'])->name('edit.business');

    Route::delete('admin-dashboard/businesses/delete/{id}', [AdminBusinessController::class, 'DeleteBusiness'])->whereNumber('id')->name('delete.business');

    // Business Intergration Route
    Route::get('admin-dashboard/businesses/integration/{business}', [AdminBusinessController::class, 'editIntegration'])
    ->name('admin.integration.edit');
    Route::post('/admin/integration/update/{businessId}', [AdminBusinessController::class, 'updateIntegration'])
    ->name('admin.integration.save');


    // Route::get('admin-dashboard/businesses/edit/{business}', function ($businessId) {
    //     return view('Admin.business.index', [
    //         'businessId' => $businessId,
    //         'pageMode' => 'edit'
    //     ]);
    // })->name('admin.business.edit');


    // Show FAQ section for a business
        Route::get('admin-dashboard/businesses/faq/{business}', function ($businessId) {
            return view('Admin.business.index', [
                'faqBusinessId' => $businessId,
                'pageMode' => 'faq'
            ]);
        })->name('admin.business.faq');




        // Products & Prices Category for Admin
    Route::prefix('admin-dashboard/products-prices')->name('admin.products-prices.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\ProductPriceAdminController::class, 'index'])->name('index');
        Route::get('/manage/{businessId}', [\App\Http\Controllers\Admin\ProductPriceAdminController::class, 'manage'])->name('manage');
        Route::post('/store/{businessId}', [\App\Http\Controllers\Admin\ProductPriceAdminController::class, 'storeProduct'])->name('store');
        Route::delete('/delete/{businessId}/{productId}', [\App\Http\Controllers\Admin\ProductPriceAdminController::class, 'deleteProduct'])->name('delete');
        Route::post('/batch-import', [\App\Http\Controllers\Admin\ProductPriceAdminController::class, 'batchImport'])->name('batch-import');
        Route::post('/add-faq/{businessId}', [\App\Http\Controllers\Admin\ProductPriceAdminController::class, 'addPriceFaq'])->name('add-faq');
    });

    Route::get('admin-dashboard/businesses/pricing-options', [AdminBusinessController::class, 'priceoptions'])->name('priceoptions');
    Route::get('admin-dashboard/businesses/pricing-options/add/{id?}', [AdminBusinessController::class, 'priceoptionsAdd'])->name('priceoptionsAdd');
    Route::post('admin-dashboard/businesses/pricing-options/addprocess', [AdminBusinessController::class, 'priceoptionsAddprocess'])->name('priceoptionsAddprocess');
    Route::get('admin-dashboard/businesses/pricing-options/remove/{id}', [AdminBusinessController::class, 'priceoptionsremove'])->name('priceoptionsremove');
    // Offer Option translation route
    Route::post('admin-dashboard/businesses/pricing-options/translate', [AdminBusinessController::class, 'saveOfferTranslation'])->name('admin.save-offer-translation');
    Route::get('admin-dashboard/businesses/pricing-options/get-translations/{id}', [AdminBusinessController::class, 'getOfferTranslations'])->name('admin.get-offer-translations');

    // SiteLanguagesController

    Route::get('/admin-dashboard/site-languages', [SiteLanguagesController::class, 'index'])->name('site-languages');
    Route::get('/admin-dashboard/site-languages/add', [SiteLanguagesController::class, 'add'])->name('site-languages-add');
    Route::post('/admin-dashboard/site-languages/addProcc', [SiteLanguagesController::class, 'addProcc'])->name('site-languages-addProcc');
    Route::get('/admin-dashboard/site-language/update/{id}', [SiteLanguagesController::class, 'update'])->name('site-language-update');
    Route::post('/admin-dashboard/site-language/updateProcc', [SiteLanguagesController::class, 'updateProcc'])->name('site-language-updateProcc');
    Route::get('/admin-dashboard/remove-site-language/{id}', [SiteLanguagesController::class, 'remove'])->name('site-language-remove');
    Route::get('/admin-dashboard/remove-site-language/{id}', [SiteLanguagesController::class, 'toggleStatus'])->name('site-language-toggle-status');

    // Countrycontroller

    Route::get('/admin-dashboard/country', [CountryController::class, 'index'])->name('country.index');
    Route::get('/admin-dashboard/country/update/{id}', [CountryController::class, 'update'])->name('country.update');
    Route::post('/admin-dashboard/country/updateProcc', [CountryController::class, 'updateProcc'])->name('country.updateProcc');
    Route::get('/admin-dashboard/country/add', [CountryController::class, 'add'])->name('country.add');
    Route::post('/admin-dashboard/country/addProcc', [CountryController::class, 'addProcc'])->name('country.addProcc');
    Route::get('/admin-dashboard/country/delete/{id}', [CountryController::class, 'delete'])->name('country.delete');

    // Base Languages
    Route::get('/admin-dashboard/base-languages', [BaseLanguageController::class, 'index'])->name('base-languages.index');
    Route::get('/admin-dashboard/base-languages/add', [BaseLanguageController::class, 'add'])->name('base-languages.add');
    Route::post('/admin-dashboard/base-languages/addProcc', [BaseLanguageController::class, 'addProcc'])->name('base-languages.addProcc');
    Route::get('/admin-dashboard/base-languages/update/{id}', [BaseLanguageController::class, 'update'])->name('base-languages.update');
    Route::post('/admin-dashboard/base-languages/updateProcc/{id}', [BaseLanguageController::class, 'updateProcc'])->name('base-languages.updateProcc');
    Route::get('/admin-dashboard/base-languages/delete/{id}', [BaseLanguageController::class, 'delete'])->name('base-languages.delete');
    Route::get('/admin-dashboard/base-languages/toggle-status/{id}', [BaseLanguageController::class, 'toggleStatus'])->name('base-languages.toggle-status');

    // BCP 47 Languages Management
    Route::get('/admin-dashboard/bcp47-languages', [Bcp47LanguageController::class, 'index'])->name('bcp47-languages.index');
    Route::get('/admin-dashboard/bcp47-languages/add', [Bcp47LanguageController::class, 'add'])->name('bcp47-languages.add');
    Route::post('/admin-dashboard/bcp47-languages/addProcc', [Bcp47LanguageController::class, 'addProcc'])->name('bcp47-languages.addProcc');
    Route::get('/admin-dashboard/bcp47-languages/update/{id}', [Bcp47LanguageController::class, 'update'])->name('bcp47-languages.update');
    Route::post('/admin-dashboard/bcp47-languages/updateProcc/{id}', [Bcp47LanguageController::class, 'updateProcc'])->name('bcp47-languages.updateProcc');
    Route::get('/admin-dashboard/bcp47-languages/delete/{id}', [Bcp47LanguageController::class, 'delete'])->name('bcp47-languages.delete');
    Route::get('/admin-dashboard/bcp47-languages/toggle-status/{id}', [Bcp47LanguageController::class, 'toggleStatus'])->name('bcp47-languages.toggle-status');



    // Email Section
    Route::get('/admin-dashboard/mail-templates', [MailTemplateController::class, 'index'])
        ->name('mail-templates.index');

    Route::get('/admin-dashboard/mail-templates/create', [MailTemplateController::class, 'create'])
        ->name('mail-templates.create');

    Route::post('/admin-dashboard/mail-templates/store', [MailTemplateController::class, 'store'])
        ->name('mail-templates.store');

    Route::get('/admin-dashboard/mail-templates/show/{mailTemplate}', [MailTemplateController::class, 'show'])
        ->name('mail-templates.show');

    Route::get('/admin-dashboard/mail-templates/{mailTemplate}/edit', [MailTemplateController::class, 'edit'])
        ->name('mail-templates.edit');

    Route::put('/admin-dashboard/mail-templates/update/{mailTemplate}', [MailTemplateController::class, 'update'])
        ->name('mail-templates.update');

    Route::patch('/admin-dashboard/mail-templates/{mailTemplate}', [MailTemplateController::class, 'update'])
        ->name('mail-templates.patch');

    Route::get('/admin-dashboard/mail-templates/delete/{mailTemplate}', [MailTemplateController::class, 'destroy'])
        ->name('mail-templates.destroy');

    // AI Module
    Route::resource('/admin-dashboard/ai-prompts', AiPromptController::class);
    Route::get('/admin-dashboard/ai-prompt/type/business-prompts',[AiPromptController::class ,'businessPrompt'])->name('ai-prompt.business-prompt');

    //AI Configuration
    Route::get('/admin-dashboard/ai-configurations', [AiConfigurationController::class, 'index'])->name('ai-configurations.index');
    Route::get('/admin-dashboard/ai-configurations/create', [AiConfigurationController::class, 'create'])->name('ai-configurations.create');
    Route::post('/admin-dashboard/ai-configurations', [AiConfigurationController::class, 'store'])->name('ai-configurations.store');
    Route::delete('/admin-dashboard/ai-configurations/{aiConfiguration}', [AiConfigurationController::class, 'destroy'])->name('ai-configurations.destroy');

    // ===== AI Configuration - Provider-specific save =====
    Route::post('/admin-dashboard/ai-configurations/openai', [AiConfigurationController::class, 'saveOpenAI'])->name('ai-config.save-openai');
    Route::post('/admin-dashboard/ai-configurations/anthropic', [AiConfigurationController::class, 'saveAnthropic'])->name('ai-config.save-anthropic');

    // ===== Content Generation =====
    Route::get('/admin-dashboard/content-generation/businesses', [ContentGenerationController::class, 'businesses'])->name('content-gen.businesses');
    Route::get('/admin-dashboard/content-generation/logos', [ContentGenerationController::class, 'logos'])->name('content-gen.logos');
    Route::post('/admin-dashboard/content-generation/logos/submit-batch', [ContentGenerationController::class, 'submitLogoBatch'])->name('content-gen.logos.submit-batch');
    Route::get('/admin-dashboard/content-generation/logos/batch-jobs', [ContentGenerationController::class, 'logoBatchJobs'])->name('content-gen.logos.batch-jobs');
    Route::get('/admin-dashboard/content-generation/logos/batch-jobs/{job}/download', [ContentGenerationController::class, 'downloadLogoBatchJson'])->name('content-gen.logos.batch-jobs.download');
    Route::post('/admin-dashboard/content-generation/logos/batch-jobs/upload-svg', [ContentGenerationController::class, 'uploadBulkSvgLogos'])->name('content-gen.logos.batch-jobs.upload-svg');
    Route::post('/admin-dashboard/content-generation/logos/batch-jobs/{job}/upload-svg', [ContentGenerationController::class, 'uploadBulkSvgLogos'])->name('content-gen.logos.batch-jobs.upload-job-svg');
    Route::delete('/admin-dashboard/content-generation/logos/batch-jobs/{job}', [ContentGenerationController::class, 'deleteLogoBatchJob'])->name('content-gen.logos.batch-jobs.delete');
    Route::post('/admin-dashboard/content-generation/import-json', [ContentGenerationController::class, 'importJson'])->name('content-gen.import-json');
    Route::get('/admin-dashboard/content-generation/features', [ContentGenerationController::class, 'features'])->name('content-gen.features');
    Route::post('/admin-dashboard/content-generation/features/submit-batch', [ContentGenerationController::class, 'submitFeaturesBatch'])->name('content-gen.features.submit-batch');
    Route::post('/admin-dashboard/content-generation/features/apply-all', [ContentGenerationController::class, 'applyAllFeatureCompleted'])->name('content-gen.features.apply-all');
    Route::post('/admin-dashboard/content-generation/features/retry-field', [ContentGenerationController::class, 'retryFeatureField'])->name('content-gen.features.retry-field');
    Route::post('/admin-dashboard/content-generation/submit-batch', [ContentGenerationController::class, 'submitBatch'])->name('content-gen.submit-batch');
    Route::post('/admin-dashboard/content-generation/retry-failed', [ContentGenerationController::class, 'retryFailed'])->name('content-gen.retry-failed');
    Route::get('/admin-dashboard/content-generation/batch-jobs', [ContentGenerationController::class, 'batchJobs'])->name('content-gen.batch-jobs');
    Route::post('/admin-dashboard/content-generation/batch-jobs/download-bulk', [ContentGenerationController::class, 'downloadBulkBatchJson'])->name('content-gen.batch-jobs.download-bulk');
    Route::post('/admin-dashboard/content-generation/batch-jobs/work/{task}/{action}', [ContentGenerationController::class, 'batchWorkAction'])
        ->where(['task' => '[a-f0-9]{32}', 'action' => 'cancel|retry|download|delete'])->name('content-gen.batch-jobs.work');
    Route::get('/admin-dashboard/content-generation/batch-jobs/work', [ContentGenerationController::class, 'batchWorkHistory'])->name('content-gen.batch-jobs.history');
    Route::post('/admin-dashboard/content-generation/batch-jobs/bulk-payloads', [ContentGenerationController::class, 'getBulkBatchPayloads'])->name('content-gen.batch-jobs.bulk-payloads');
    Route::post('/admin-dashboard/content-generation/batch-jobs/bulk-delete', [ContentGenerationController::class, 'bulkDeleteBatchJobs'])->name('content-gen.batch-jobs.bulk-delete');
    Route::get('/admin-dashboard/content-generation/poll-batches', [ContentGenerationController::class, 'pollBatches'])->name('content-gen.poll-batches');
    Route::get('/admin-dashboard/content-generation/result/{item}', [ContentGenerationController::class, 'viewResult'])->name('content-gen.view-result');
    Route::post('/admin-dashboard/content-generation/result/{item}/apply', [ContentGenerationController::class, 'applyResult'])->name('content-gen.apply-result');
    Route::post('/admin-dashboard/content-generation/apply-all', [ContentGenerationController::class, 'applyAllCompleted'])->name('content-gen.apply-all');
    Route::get('/admin-dashboard/content-generation/batch-jobs/{job}/items', [ContentGenerationController::class, 'batchJobItems'])->name('content-gen.batch-job-items');
    Route::get('/admin-dashboard/content-generation/poll-now', [ContentGenerationController::class, 'pollNow'])->name('content-gen.poll-now');
    Route::post('/admin-dashboard/content-generation/upload-logo', [ContentGenerationController::class, 'uploadLogo'])->name('content-gen.upload-logo');
    Route::post('/admin-dashboard/content-generation/batch-setting', [ContentGenerationController::class, 'updateBatchSetting'])->name('content-gen.batch-setting');
    Route::get('/admin-dashboard/content-generation/batch-jobs/{job}/download', [ContentGenerationController::class, 'downloadBatchJson'])->name('content-gen.batch-jobs.download');
    Route::get('/admin-dashboard/content-generation/batch-jobs/{job}/json', [ContentGenerationController::class, 'getBatchJson'])->name('content-gen.batch-jobs.json');
    Route::get('/admin-dashboard/content-generation/download-categories', [ContentGenerationController::class, 'downloadCategories'])->name('content-gen.download-categories');
    Route::get('/admin-dashboard/content-generation/download-countries', [ContentGenerationController::class, 'downloadCountries'])->name('content-gen.download-countries');
    Route::get('/admin-dashboard/content-generation/download-pros-cons', [ContentGenerationController::class, 'downloadProsCons'])->name('content-gen.download-pros-cons');
    Route::get('/admin-dashboard/content-generation/download-features', [ContentGenerationController::class, 'downloadFeatures'])->name('content-gen.download-features');
    Route::post('/admin-dashboard/content-generation/batch-jobs/upload-result', [ContentGenerationController::class, 'uploadBatchResult'])->name('content-gen.batch-jobs.upload-global-result');
    Route::post('/admin-dashboard/content-generation/batch-jobs/upload-zip-chunk', [ContentGenerationController::class, 'uploadBatchZipChunk'])->name('content-gen.batch-jobs.upload-zip-chunk');
    Route::post('/admin-dashboard/content-generation/batch-jobs/start-zip-import', [ContentGenerationController::class, 'startBatchZipImport'])->name('content-gen.batch-jobs.start-zip-import');
    Route::get('/admin-dashboard/content-generation/batch-jobs/zip-import/{importId}/status', [ContentGenerationController::class, 'getBatchZipImportStatus'])->name('content-gen.batch-jobs.zip-import-status');
    Route::post('/admin-dashboard/content-generation/batch-jobs/{job}/upload-result', [ContentGenerationController::class, 'uploadBatchResult'])->name('content-gen.batch-jobs.upload-result');
    Route::delete('/admin-dashboard/content-generation/batch-jobs/{job}', [ContentGenerationController::class, 'deleteBatchJob'])->name('content-gen.batch-jobs.delete');

    // ===== Translations =====
    Route::get('/admin-dashboard/translations/businesses', [TranslationsController::class, 'businesses'])->name('translations.businesses');
    Route::post('/admin-dashboard/translations/businesses/submit-batch', [TranslationsController::class, 'submitBusinessBatch'])->name('translations.businesses.submit-batch');
    Route::get('/admin-dashboard/translations/reviews', [TranslationsController::class, 'reviews'])->name('translations.reviews');
    Route::post('/admin-dashboard/translations/reviews/dispatch-batch', [TranslationsController::class, 'dispatchReviewBatch'])->name('translations.reviews.dispatch-batch');
    Route::post('/admin-dashboard/translations/reviews/retry', [TranslationsController::class, 'retryReviewTranslation'])->name('translations.reviews.retry');
    Route::get('/admin-dashboard/translations/website', [TranslationsController::class, 'website'])->name('translations.website');
    Route::get('/admin-dashboard/translations/website/export-json', [TranslationsController::class, 'exportWebsiteJson'])->name('translations.website.export-json');
    Route::post('/admin-dashboard/translations/website/import-json', [TranslationsController::class, 'importWebsiteJson'])->name('translations.website.import-json');
    Route::get('/admin-dashboard/translations/templates', [TranslationsController::class, 'templates'])->name('translations.templates');
    Route::get('/admin-dashboard/translations/get-section-translation', [TranslationsController::class, 'getSectionTranslation'])->name('translations.get-section-translation');
    Route::post('/admin-dashboard/translations/save-section-translation', [TranslationsController::class, 'saveSectionTranslation'])->name('translations.save-section-translation');
    Route::post('/admin-dashboard/translations/templates/prepare-category', [TranslationsController::class, 'prepareCategory'])->name('translations.templates.prepare-category');
    Route::post('/admin-dashboard/translations/templates/submit-category', [TranslationsController::class, 'submitCategoryBatch'])->name('translations.templates.submit-category');
    Route::get('/admin-dashboard/translations/templates/export-json', [TranslationsController::class, 'exportTemplatesJson'])->name('translations.templates.export-json');
    Route::post('/admin-dashboard/translations/templates/import-json', [TranslationsController::class, 'importTemplatesJson'])->name('translations.templates.import-json');
    Route::get('/admin-dashboard/translations/batch-jobs', [TranslationsController::class, 'batchJobs'])->name('translations.batch-jobs');
    Route::post('/admin-dashboard/translations/batch-jobs/download-bulk', [TranslationsController::class, 'bulkDownload'])->name('translations.batch-jobs.bulk-download');
    Route::post('/admin-dashboard/translations/batch-jobs/upload-bulk', [TranslationsController::class, 'bulkUpload'])->name('translations.batch-jobs.bulk-upload');
    Route::get('/admin-dashboard/translations/batch-jobs/{batch}/download', [TranslationsController::class, 'downloadBatchJson'])->name('translations.batch-jobs.download');
    Route::post('/admin-dashboard/translations/batch-jobs/upload-result', [TranslationsController::class, 'uploadBatchResult'])->name('translations.batch-jobs.upload-result');
    Route::get('/admin-dashboard/translations/poll-status', [TranslationsController::class, 'pollStatusNow'])->name('translations.poll-status');
    Route::delete('/admin-dashboard/translations/batch-jobs/{batch}', [TranslationsController::class, 'deleteBatchJob'])->name('translations.batch-jobs.delete');




    // Additional custom routes
    Route::get('/admin-dashboard/mail-templates/{mailTemplate}/translation', [MailTemplateController::class, 'getTranslation'])
        ->name('mail-templates.translation');

    Route::post('/admin-dashboard/mail-templates/{mailTemplate}/preview', [MailTemplateController::class, 'preview'])
        ->name('mail-templates.preview');

    Route::post('/admin-dashboard/mail-templates/{mailTemplate}/send-test', [MailTemplateController::class, 'sendTestEmail'])
        ->name('mail-templates.send-test');

    // DB-Refresh
    Route::get('/admin-dashboard/db-refresh', [AdminSettingsController::class, 'index'])->name('dbrefresh.index');
    Route::post('/admin-dashboard/db-refresh', [AdminSettingsController::class, 'refersh_database'])->name('dbrefresh.refresh');

    // FilterController :
    Route::get('/admin-dashboard/filters', [FilterController::class, 'index'])->name('filters');
    Route::get('/admin-dashboard/filter/add/{id}', [FilterController::class, 'add'])->name('filter-add');
    Route::post('/admin-dashboard/filter/addProcc', [FilterController::class, 'addProcc'])->name('filter-addProcc');
    Route::get('/admin-dashboard/filters/{id}', [FilterController::class, 'categoryfilters'])->name('categoryfilters');
    Route::get('/admin-dashboard/update-filter/{filterId}', [FilterController::class, 'updateFilter'])->name('update-filter');
    Route::post('/admin-dashboard/update-filter/updateProcc', [FilterController::class, 'updateProcc'])->name('update-filter-updateProcc');
    Route::get('/admin-dashboard/remove-filter/{id}', [FilterController::class, 'remove']);
    Route::get('admin-dashboard/filter/fetch-filters/{id}', [FilterController::class, 'getFilters'])->name('filter.getFilters');
    Route::post('admin-dashboard/filter/preview', [FilterController::class, 'preview'])->name('filter.preview');
    Route::post('admin-dashboard/filter/fetch-filters', [FilterController::class, 'fetchFilters'])->name('filter.fetch');
    Route::post('/admin-dashboard/update-filter-order', [FilterController::class, 'updateFilterOrder'])->name('update-filter-order');

    // Contributor Badges
    Route::get('/admin-dashboard/contributor-badges', [ContributorBadgeController::class, 'index'])->name('admin.contributor.badges');
    Route::get('/admin-dashboard/contributor-badges/create', [ContributorBadgeController::class, 'create'])->name('admin.contributor.badges.create');
    Route::post('/admin-dashboard/contributor-badges/store', [ContributorBadgeController::class, 'store'])->name('admin.contributor.badges.store');
    Route::get('/admin-dashboard/contributor-badges/edit/{id}', [ContributorBadgeController::class, 'edit'])->name('admin.contributor.badges.edit');
    Route::post('/admin-dashboard/contributor-badges/update/{id}', [ContributorBadgeController::class, 'update'])->name('admin.contributor.badges.update');
    Route::get('/admin-dashboard/contributor-badges/delete/{id}', [ContributorBadgeController::class, 'destroy'])->name('admin.contributor.badges.delete');

    // Features Controller :
    Route::get('/admin-dashboard/features', [FeatureController::class, 'index'])->name('features');
    Route::get('/features/add', [FeatureController::class, 'create'])->name('features.create');
    Route::post('/features/store', [FeatureController::class, 'store'])->name('features.store');
    Route::post('/features/json-upload', [FeatureController::class, 'jsonUpload'])->name('features.json_upload');
    Route::post('/features/zip-upload', [FeatureController::class, 'zipUpload'])->name('features.zip_upload');
    Route::post('/features/cleanup-orphans', [FeatureController::class, 'cleanupOrphans'])->name('features.cleanup_orphans');

    Route::get('/features/edit/{id}', [FeatureController::class, 'edit'])->name('features.edit');
    Route::post('/features/update/{id}', [FeatureController::class, 'update'])->name('features.update');

    Route::get('/features/delete/{id}', [FeatureController::class, 'destroy'])->name('features.delete');
    Route::match(['get', 'post'], '/features/delete-all', [FeatureController::class, 'deleteAll'])->name('features.delete_all');

    // Category Feature Content Controller :
    Route::get('/admin-dashboard/category-feature-content', [CategoryFeatureContentController::class, 'index'])->name('admin.category-feature-content.index');
    Route::get('/admin-dashboard/category-feature-content/create', [CategoryFeatureContentController::class, 'create'])->name('admin.category-feature-content.create');
    Route::post('/admin-dashboard/category-feature-content/store', [CategoryFeatureContentController::class, 'store'])->name('admin.category-feature-content.store');
    Route::get('/admin-dashboard/category-feature-content/edit/{id}', [CategoryFeatureContentController::class, 'edit'])->name('admin.category-feature-content.edit');
    Route::post('/admin-dashboard/category-feature-content/update/{id}', [CategoryFeatureContentController::class, 'update'])->name('admin.category-feature-content.update');
    Route::delete('/admin-dashboard/category-feature-content/delete/{id}', [CategoryFeatureContentController::class, 'destroy'])->name('admin.category-feature-content.destroy');
    Route::get('/admin-dashboard/category-feature-content/json-import', [CategoryFeatureContentController::class, 'jsonImportView'])->name('admin.category-feature-content.json-import-view');
    Route::post('/admin-dashboard/category-feature-content/json-import', [CategoryFeatureContentController::class, 'jsonImportProcess'])->name('admin.category-feature-content.json-import-process');
    Route::get('/admin-dashboard/category-feature-content/export', [CategoryFeatureContentController::class, 'exportJson'])->name('admin.category-feature-content.export');



    // ArticleController
    Route::get('/admin-dashboard/article', [ArticleController::class, 'index'])->name('article');
    Route::get('/admin-dashboard/article/add', [ArticleController::class, 'add'])->name('article-add');
    Route::post('/admin-dashboard/article/addProcc', [ArticleController::class, 'addProcc'])->name('article-addProcc');
    Route::get('/admin-dashboard/article-edit/{id}', [ArticleController::class, 'articleEdit'])->name('article-edit');
    Route::post('/admin-dashboard/article/update', [ArticleController::class, 'articleUpdateProcc'])->name('article-update');
    Route::get('/admin-dashboard/article-remove/{id?}', [ArticleController::class, 'articleRemove'])->name('article-remove');

    // Article Category Route

    Route::get('/admin-dashboard/article-category', [ArticleController::class, 'articleCategory'])->name('article-category');

    Route::get('/admin-dashboard/article/category/add', [ArticleController::class, 'articleCategoryAdd'])->name('article-category-add');

    Route::post('/admin-dashboard/article/category/addProcc', [ArticleController::class, 'articleCategoryAddProcc'])->name('article-category-addProcc');
    Route::get('/admin-dashboard/edit-article-category/{id}', [ArticleController::class, 'articleCategoryEdit'])->name('article-category-edit');
    Route::post('/admin-dashboard/article/category/update', [ArticleController::class, 'articleCategoryUpdate'])->name('article-category-update');

    Route::get('/admin-dashboard/remove-article-category/{id?}', [ArticleController::class, 'articleCategoryRemove'])->name('article-category-remove');

    // Legal Documents Admin Routes
    Route::get('/admin-dashboard/legal-documents', [SitePagesController::class, 'legalDocumentsList'])->name('admin.legal_documents');
    Route::get('/admin-dashboard/legal-documents/edit/{slug}', [SitePagesController::class, 'legalDocumentEdit'])->name('admin.legal_documents.edit');
    Route::post('/admin-dashboard/legal-documents/update/{slug}', [SitePagesController::class, 'legalDocumentUpdate'])->name('admin.legal_documents.update');

    // policies Route
    Route::get('/admin-dashboard/policies', [SitePagesController::class, 'policies'])->name('admin.policies');
    Route::get('admin-dashboard/policy/add/{id?}', [SitePagesController::class, 'policiesAddShow'])->name('policies_add_show');
    Route::post('/admin-dashboard/policy/add-process', [SitePagesController::class, 'policiesadd'])->name('policy-add');
    Route::get('/admin-dashboard/policy-remove/{id?}', [SitePagesController::class, 'pulicyRemove'])->name('policy-remove');

    // terms Route
    Route::get('/admin-dashboard/terms', [SitePagesController::class, 'terms_show'])->name('terms');
    Route::get('admin-dashboard/terms/add/{id?}', [SitePagesController::class, 'termsAdd_show'])->name('terms_add_show');
    Route::post('/admin-dashboard/terms/add-process', [SitePagesController::class, 'terms_add_process'])->name('terms_add_process');
    Route::get('/admin-dashboard/terms-remove/{id?}', [SitePagesController::class, 'terms_remove'])->name('terms-remove');


    // vendor list page
    Route::get('/admin-dashboard/vendor-listed', [SitePagesController::class, 'vendorListed'])->name('admin.vendor-listed');
    Route::post('/admin-dashboard/vendor-listed-update', [SitePagesController::class, 'vendorListedUpdate'])->name('admin.vendor-listed.update');


    Route::get('/admin-dashboard/vendor-how-it-work', [SitePagesController::class, 'vendorWork'])->name('admin.vendor-how-it-work');
    Route::post('/admin-dashboard/vendor-how-it-work-update', [SitePagesController::class, 'vendorWorkUpdate'])->name('admin.how-it-works.update');


    // Rules Route
    Route::get('/admin-dashboard/rules', [SitePagesController::class, 'rules'])->name('rules');
    Route::get('/admin-dashboard/rule/add', [SitePagesController::class, 'ruleAdd'])->name('rule-add');
    Route::post('/admin-dashboard/rule-add-procc', [SitePagesController::class, 'ruleAddProcc'])->name('rule-add-procc');
    Route::get('/admin-dashboard/rule-edit/{id}', [SitePagesController::class, 'ruleEdit'])->name('rule-edit');
    Route::get('/admin-dashboard/rule-remove/{id}', [SitePagesController::class, 'ruleRemove'])->name('rule-remove');

    // FAQ's Route
    Route::get('/admin-dashboard/faqs', [SitePagesController::class, 'faqs'])->name('faqs');
    Route::post('/admin/faqs/reorder', [SitePagesController::class, 'reorderFaqs'])->name('faqs.reorder');

    Route::get('/admin-dashboard/faqs/ratings', [\App\Http\Controllers\FaqRatingController::class, 'index'])->name('admin.faq.ratings');

    //Faqs Update
    Route::post('/faqs/update-line', [SitePagesController::class, 'updateLine'])->name('faqs.line.update');



    Route::get('/admin-dashboard/faq-add', [SitePagesController::class, 'faqAdd'])->name('faq-add');
    Route::post('/admin-dashboard/faq-add-procc', [SitePagesController::class, 'faqAddProcc'])->name('faq-add-procc');
    Route::get('/admin-dashboard/faq-edit/{id}', [SitePagesController::class, 'faqEdit'])->name('faq-edit');
    Route::get('/admin-dashboard/faq-remove/{id}', [SitePagesController::class, 'faqRemove'])->name('remove-faq');

    Route::get('/admin-dashboard/faqs-categories',[SitePagesController::class,'category'])->name('faqs-category');
    Route::get('/admin-dashboard/faq-category-add', [SitePagesController::class, 'categoryAdd'])->name('category-add');
    Route::post('/admin-dashboard/faq-category-add-procc', [SitePagesController::class,'categoryaddprocc'])->name('category-add-procc');
    Route::get('/admin-dashboard/faq-category-edit/{id}',[SitePagesController::class,'faqcategoryEdit'])->name('faqcategoryEdit');
    Route::get('/admin-dashboard/faq-category-remove/{id}', [SitePagesController::class, 'faqcategoryRemove'])->name('faqcategoryRemove');

    //  Products Route
    Route::get('/admin-dashboard/products', [AdminProductController::class, 'products'])->name('products');
    Route::get('/admin-dashboard/product/add', [AdminProductController::class, 'productAdd'])->name('product-add');
    Route::post('/admin-dashboard/product-add-procc', [AdminProductController::class, 'productAddProccess'])->name('product-add-procc');
    Route::get('/admin-dashboard/product-edit/{id}', [AdminProductController::class, 'productEdit'])->name('product-edit');
    Route::post('/admin-dashboard/product-update-procc/{id}', [AdminProductController::class, 'productUpdateProccess'])->name('product-update-procc');
    Route::get('/admin-dashboard/remove-product/{id}', [AdminProductController::class, 'removeProduct'])->name('product-remove');
    Route::post('/delete-price/{id}', [AdminProductController::class, 'deletePrice']);
    Route::get('/get-business-category', [AdminProductController::class, 'getBusinessCategory'])->name('get.business.category');
    Route::get('/get-category-name', [AdminProductController::class, 'getCategoryName'])->name('get.category.name');
    Route::get('/fetch-filters', [AdminProductController::class, 'fetchFilters'])->name('fetch-filters');

    // product feture Route
    Route::get('/admin-dashboard/product-feature', [ProductFetureController::class, 'index'])->name('productfeature.index');
    Route::get('/admin-dashboard/product-feture-add', [ProductFetureController::class, 'add'])->name('productfeature.add');
    Route::post('/admin-dashboard/product-feture-add-process', [ProductFetureController::class, 'add_process'])->name('productfeature.add-process');
    Route::get('/admin-dashboard/product-feture-update-process/{id}', [ProductFetureController::class, 'update'])->name('productfeature.update');
    Route::post('/admin-dashboard/product-feture-update-process', [ProductFetureController::class, 'update_process'])->name('productfeature.update-process');
    Route::get('/admin-dashboard/product-feture-remove-process/{id}', [ProductFetureController::class, 'remove'])->name('productfeature.remove-process');



    // SiteContent Route
    //Find Content with Language
    Route::post('/admin-dashboard/content-with-language', [SiteContentController::class, 'contentByLanguage'])->name('admin.getContentByLanguage');


    // Home Page Route
    Route::get('/admin-dashboard/home-page', [SiteContentController::class, 'homeContent'])->name('home-content');
    Route::post('/admin-dashboard/home-page-update', [SiteContentController::class, 'homeContentUpdate'])->name('home-content-update');
    Route::post('/admin-dashboard/update-lang-file', [SiteContentController::class, 'updateLangFile'])->name('update-lang-file');

    // Help center page
    Route::get('/admin-dashboard/help-center', [AdminDashController::class, 'helpCenter'])->name('admin.page-help-center');
    Route::post('/admin-dashboard/help-center/update', [AdminDashController::class, 'HelpCenterUpdate'])->name('admin.home_page_category.update');
    Route::get('admin/help-center/category/delete/{id}', [AdminDashController::class, 'deleteHomeCenterCategory'])->name('admin.help_center.category.delete');
    Route::post('/admin/help-center/category/update', [AdminDashController::class, 'updateHelpCenterCategory'])->name('admin.help_center.category.update');
    // Header Page Route
    Route::get('/admin-dashboard/header-page', [SiteContentController::class, 'headerPage'])->name('header-page');
    Route::post('/admin-dashboard/header-page-update', [SiteContentController::class, 'headerContentUpdate'])->name('header-content-update');

    // Footer Page Route
    Route::get('/admin-dashboard/footer-page', [SiteContentController::class, 'footerPage'])->name('footer-page');
    Route::post('/admin-dashboard/footer-page-update', [SiteContentController::class, 'footerPageUpdate'])->name('footer-page-update');

    // site page Route
    Route::get('/admin-dashboard/site-content-page', [StaticContentController::class, 'index'])->name('site-page');
    Route::get('/admin-dashboard/untranslated-content-page', [StaticContentController::class, 'untranslatedIndex'])->name('untranslated-site-page');
    Route::post('/text-content-update', [StaticContentController::class, 'update'])->name('admin.text-content.update');

    // learn more modal Route
    Route::get('/admin-dashboard/learn-more-modal', [StaticContentController::class, 'modalindex'])->name('learn-modal');
    Route::get('/admin-dashboard/learn-more-modal/create', [StaticContentController::class, 'modalcreate'])->name('learn-modal-create');
    Route::get('/admin-dashboard/learn-more-modal/edit/{id}', [StaticContentController::class, 'edit'])->name('edit');
    Route::post('/admin-dashboard/learn-more-modal/store-update', [StaticContentController::class, 'modalstoreOrUpdate'])->name('modalstoreOrUpdate');
    Route::get('/admin-dashboard/learn-more-modal/delete/{id}', [StaticContentController::class, 'modaldestroy'])->name('modaldestroy');

    // Content Templates Management Routes
    Route::prefix('admin-dashboard/content-templates')->group(function () {
        Route::get('/categories', [ContentTemplateController::class, 'categories'])->name('admin.content-templates.categories');
        Route::get('/categories/{parentId}/subcategories', [ContentTemplateController::class, 'categorySubcategories'])->whereNumber('parentId')->name('admin.content-templates.categories.subcategories');
        Route::get('/categories-faqs', [ContentTemplateController::class, 'categoriesFaqs'])->name('admin.content-templates.categories-faqs');
        Route::get('/features', [ContentTemplateController::class, 'features'])->name('admin.content-templates.features');

        Route::get('/category-discussions', [ContentTemplateController::class, 'categoryDiscussions'])->name('admin.content-templates.category-discussions');
        Route::get('/business-profile', [ContentTemplateController::class, 'businessProfile'])->name('admin.content-templates.business-profile');
        Route::get('/business-alternatives', [ContentTemplateController::class, 'businessAlternatives'])->name('admin.content-templates.business-alternatives');
        Route::get('/business-faqs', [ContentTemplateController::class, 'businessFaqs'])->name('admin.content-templates.business-faqs');
        Route::get('/business-compare', [ContentTemplateController::class, 'businessCompare'])->name('admin.content-templates.business-compare');
        Route::get('/comparison', [ContentTemplateController::class, 'comparison'])->name('admin.content-templates.comparison');
        Route::get('/a-vs-b-comparisons', [ContentTemplateController::class, 'comparison'])->name('admin.content-templates.a-vs-b-comparisons');
        Route::get('/business-reviews', [ContentTemplateController::class, 'businessReviews'])->name('admin.content-templates.business-reviews');
        Route::get('/business-pricing', [ContentTemplateController::class, 'businessPricing'])->name('admin.content-templates.business-pricing');
        Route::get('/business-discussions', [ContentTemplateController::class, 'businessDiscussions'])->name('admin.content-templates.business-discussions');
        Route::get('/claim-business', [ContentTemplateController::class, 'claimBusiness'])->name('admin.content-templates.claim-business');
        Route::get('/criteria-ratings', [ContentTemplateController::class, 'criteriaRatings'])->name('admin.content-templates.criteria-ratings');
        Route::post('/criteria-ratings/copy', [ContentTemplateController::class, 'copyCriteriaTemplates'])->name('admin.content-templates.criteria-ratings.copy');


        Route::post('/templates/store', [ContentTemplateController::class, 'storeTemplate'])->name('admin.content-templates.store');
        Route::post('/templates/update', [ContentTemplateController::class, 'updateTemplate'])->name('admin.content-templates.update');
        Route::delete('/templates/{id}', [ContentTemplateController::class, 'deleteTemplate'])->name('admin.content-templates.delete');

        Route::post('/assign-missing', [ContentTemplateController::class, 'assignMissing'])->name('admin.content-templates.assign-missing');
        Route::post('/assign-single', [ContentTemplateController::class, 'assignSingle'])->name('admin.content-templates.assign-single');
        Route::post('/reset-entity', [ContentTemplateController::class, 'resetEntity'])->name('admin.content-templates.reset-entity');
    });

        // Meta Tags Management Routes
    Route::prefix('admin-dashboard/meta-tags')->group(function () {
        Route::post('/rules/update', [MetaTagController::class, 'updateRules'])->name('admin.meta-tags.rules.update');

        // Categories
        Route::get('/categories', [MetaTagController::class, 'categories'])->name('admin.meta-tags.categories');
        Route::get('/categories/{parentId}/subcategories', [MetaTagController::class, 'categorySubcategories'])->whereNumber('parentId')->name('admin.meta-tags.categories.subcategories');
        Route::post('/categories/update-single', [MetaTagController::class, 'updateSingleCategoryMeta'])->name('admin.meta-tags.categories.update-single');
        Route::post('/categories/reset-single', [MetaTagController::class, 'resetCategoryMeta'])->name('admin.meta-tags.categories.reset-single');
        Route::post('/categories/update-bulk', [MetaTagController::class, 'updateBulkCategoriesMeta'])->name('admin.meta-tags.categories.update-bulk');

        // Businesses (Business profile)
        Route::get('/businesses', [MetaTagController::class, 'businesses'])->name('admin.meta-tags.businesses');
        Route::post('/businesses/update-single', [MetaTagController::class, 'updateSingleBusinessMeta'])->name('admin.meta-tags.businesses.update-single');
        Route::post('/businesses/reset-single', [MetaTagController::class, 'resetBusinessMeta'])->name('admin.meta-tags.businesses.reset-single');
        Route::post('/businesses/update-bulk', [MetaTagController::class, 'updateBulkBusinessesMeta'])->name('admin.meta-tags.businesses.update-bulk');

        // Business Alternatives
        Route::get('/business-alternatives', [MetaTagController::class, 'businessAlternatives'])->name('admin.meta-tags.business-alternatives');
        Route::post('/business-alternatives/update-single', [MetaTagController::class, 'updateSingleBusinessAlternativesMeta'])->name('admin.meta-tags.business-alternatives.update-single');
        Route::post('/business-alternatives/reset-single', [MetaTagController::class, 'resetBusinessAlternativesMeta'])->name('admin.meta-tags.business-alternatives.reset-single');
        Route::post('/business-alternatives/update-bulk', [MetaTagController::class, 'updateBulkBusinessAlternativesMeta'])->name('admin.meta-tags.business-alternatives.update-bulk');

        // Business FAQs
        Route::get('/business-faqs', [MetaTagController::class, 'businessFaqs'])->name('admin.meta-tags.business-faqs');
        Route::post('/business-faqs/update-single', [MetaTagController::class, 'updateSingleBusinessFaqsMeta'])->name('admin.meta-tags.business-faqs.update-single');
        Route::post('/business-faqs/reset-single', [MetaTagController::class, 'resetBusinessFaqsMeta'])->name('admin.meta-tags.business-faqs.reset-single');
        Route::post('/business-faqs/update-bulk', [MetaTagController::class, 'updateBulkBusinessFaqsMeta'])->name('admin.meta-tags.business-faqs.update-bulk');

        // Business Compare
        Route::get('/business-compare', [MetaTagController::class, 'businessCompare'])->name('admin.meta-tags.business-compare');
        Route::post('/business-compare/update-single', [MetaTagController::class, 'updateSingleBusinessCompareMeta'])->name('admin.meta-tags.business-compare.update-single');
        Route::post('/business-compare/reset-single', [MetaTagController::class, 'resetBusinessCompareMeta'])->name('admin.meta-tags.business-compare.reset-single');
        Route::post('/business-compare/update-bulk', [MetaTagController::class, 'updateBulkBusinessCompareMeta'])->name('admin.meta-tags.business-compare.update-bulk');

        // Business Reviews
        Route::get('/business-reviews', [MetaTagController::class, 'businessReviews'])->name('admin.meta-tags.business-reviews');
        Route::post('/business-reviews/update-single', [MetaTagController::class, 'updateSingleBusinessReviewsMeta'])->name('admin.meta-tags.business-reviews.update-single');
        Route::post('/business-reviews/reset-single', [MetaTagController::class, 'resetBusinessReviewsMeta'])->name('admin.meta-tags.business-reviews.reset-single');
        Route::post('/business-reviews/update-bulk', [MetaTagController::class, 'updateBulkBusinessReviewsMeta'])->name('admin.meta-tags.business-reviews.update-bulk');

        // Business Discussions
        Route::get('/business-discussions', [MetaTagController::class, 'businessDiscussions'])->name('admin.meta-tags.business-discussions');
        Route::post('/business-discussions/update-single', [MetaTagController::class, 'updateSingleBusinessDiscussionsMeta'])->name('admin.meta-tags.business-discussions.update-single');
        Route::post('/business-discussions/reset-single', [MetaTagController::class, 'resetBusinessDiscussionsMeta'])->name('admin.meta-tags.business-discussions.reset-single');
        Route::post('/business-discussions/update-bulk', [MetaTagController::class, 'updateBulkBusinessDiscussionsMeta'])->name('admin.meta-tags.business-discussions.update-bulk');

        // Categories FAQs
        Route::get('/categories-faqs', [MetaTagController::class, 'categoriesFaqs'])->name('admin.meta-tags.categories-faqs');
        Route::post('/categories-faqs/update-single', [MetaTagController::class, 'updateSingleCategoryFaqMeta'])->name('admin.meta-tags.categories-faqs.update-single');
        Route::post('/categories-faqs/reset-single', [MetaTagController::class, 'resetCategoryFaqMeta'])->name('admin.meta-tags.categories-faqs.reset-single');
        Route::post('/categories-faqs/update-bulk', [MetaTagController::class, 'updateBulkCategoriesFaqsMeta'])->name('admin.meta-tags.categories-faqs.update-bulk');

        // Category Discussions
        Route::get('/category-discussions', [MetaTagController::class, 'categoryDiscussions'])->name('admin.meta-tags.category-discussions');
        Route::post('/category-discussions/update-single', [MetaTagController::class, 'updateSingleCategoryDiscussionsMeta'])->name('admin.meta-tags.category-discussions.update-single');
        Route::post('/category-discussions/reset-single', [MetaTagController::class, 'resetCategoryDiscussionsMeta'])->name('admin.meta-tags.category-discussions.reset-single');
        Route::post('/category-discussions/update-bulk', [MetaTagController::class, 'updateBulkCategoryDiscussionsMeta'])->name('admin.meta-tags.category-discussions.update-bulk');

        // Features
        Route::get('/features', [MetaTagController::class, 'features'])->name('admin.meta-tags.features');
        Route::post('/features/update-single', [MetaTagController::class, 'updateSingleFeatureMeta'])->name('admin.meta-tags.features.update-single');
        Route::post('/features/reset-single', [MetaTagController::class, 'resetFeatureMeta'])->name('admin.meta-tags.features.reset-single');
        Route::post('/features/update-bulk', [MetaTagController::class, 'updateBulkFeaturesMeta'])->name('admin.meta-tags.features.update-bulk');

        // Claim Business Page
        Route::get('/claim-business', [MetaTagController::class, 'claimBusiness'])->name('admin.meta-tags.claim-business');
    });

    // All Categories Page Content Route
    Route::get('/admin-dashboard/categories-page', [SiteContentController::class, 'categoriesPage'])->name('admin.categories-page');
    Route::post('/admin-dashboard/category-page-update', [SiteContentController::class, 'categoryPageContentUpdate'])->name('category-page-update');
    Route::post('/admin-dashboard/category-all-categories-desc-update', [SiteContentController::class, 'updateSingleCategoryAllDesc'])->name('admin.category-all-desc.update');

    // Top Product Page Content Route
    Route::get('/admin-dashboard/top-product-page', [SiteContentController::class, 'topProductPageContent'])->name('top-product-page-content');
    Route::post('/admin-dashboard/product-page-update', [SiteContentController::class, 'topProductPageUpdate'])->name('product-page-update');

    // --- 3-Layer Review Moderation Routes ------------------------------------------
    Route::get('/admin-dashboard/reviews', [ReviewController::class, 'reviews'])->name('reviews');
    Route::get('/admin-dashboard/reviews/pending', [ReviewController::class, 'pending'])->name('admin.reviews.pending');
    Route::get('/admin-dashboard/reviews/reported', [ReviewController::class, 'reported'])->name('admin.reviews.reported');
    Route::get('/admin-dashboard/reviews/removed', [ReviewController::class, 'removed'])->name('admin.reviews.removed');
    Route::get('/admin-dashboard/reviews/appeals', [ReviewController::class, 'appeals'])->name('admin.reviews.appeals');
    Route::get('/admin-dashboard/reviews/cases', [ReviewController::class, 'cases'])->name('admin.reviews.cases');
    Route::get('/admin-dashboard/reviews/settings', [ReviewController::class, 'settings'])->name('admin.reviews.settings');
    Route::post('/admin-dashboard/reviews/settings', [ReviewController::class, 'updateSettings'])->name('admin.reviews.settings.update');

    // Review Batch Management (Layer 3 GPT-5.6-Luna)
    Route::get('/admin-dashboard/reviews/batches', [ReviewController::class, 'batches'])->name('admin.reviews.batches');
    Route::post('/admin-dashboard/reviews/batches/dispatch-now', [ReviewController::class, 'dispatchBatchNow'])->name('admin.reviews.batches.dispatch-now');
    Route::get('/admin-dashboard/reviews/batches/poll-now', [ReviewController::class, 'pollBatchNow'])->name('admin.reviews.batches.poll-now');
    Route::get('/admin-dashboard/reviews/batches/{job}/download', [ReviewController::class, 'downloadBatchJson'])->name('admin.reviews.batches.download');
    Route::get('/admin-dashboard/reviews/batches/{job}/items', [ReviewController::class, 'batchItems'])->name('admin.reviews.batches.items');
    Route::post('/admin-dashboard/reviews/batches/upload-result', [ReviewController::class, 'uploadBatchResult'])->name('admin.reviews.batches.upload-global-result');
    Route::post('/admin-dashboard/reviews/batches/{job}/upload-result', [ReviewController::class, 'uploadBatchResult'])->name('admin.reviews.batches.upload-result');
    Route::delete('/admin-dashboard/reviews/batches/{job}', [ReviewController::class, 'deleteBatchJob'])->name('admin.reviews.batches.delete');

    // Moderator Action Endpoints
    Route::post('/admin-dashboard/reviews/{id}/approve', [ReviewController::class, 'approve'])->name('admin.reviews.approve');
    Route::post('/admin-dashboard/reviews/{id}/reject', [ReviewController::class, 'reject'])->name('admin.reviews.reject');
    Route::post('/admin-dashboard/reviews/{id}/remove', [ReviewController::class, 'remove'])->name('admin.reviews.remove');
    Route::post('/admin-dashboard/reviews/{id}/assign-locale', [ReviewController::class, 'assignLocale'])->name('admin.reviews.assign-locale');
    Route::post('/admin-dashboard/reviews/appeals/{id}/action', [ReviewController::class, 'handleAppeal'])->name('admin.reviews.appeals.action');

    Route::get('/admin-dashboard/Unpublished/reviews', [ReviewController::class, 'unpublishedReviews'])->name('admin.unpublished.reviews');
    Route::get('/admin-dashboard/review/add', [ReviewController::class, 'reviewAdd'])->name('review-add');
    Route::post('/admin-dashboard/review-add-procc', [ReviewController::class, 'reviewAddProc'])->name('review-add-procc');
    Route::get('/admin-dashboard/review-status-update/{id}', [ReviewController::class, 'reviewStatusUpdate'])->name('review-status-update');
    Route::get('/admin-dashboard/review-status-edit/{id}', [ReviewController::class, 'reviewEdit'])->name('review-edit');
    Route::post('/admin-dashboard/review-status-update/{id}', [ReviewController::class, 'reviewUpdate'])->name('review-update');
    Route::get('/admin-dashboard/review-delete/{id}', [ReviewController::class, 'reviewDelete'])->name('review-delete');
    Route::get('/admin-dashboard/configration/update', [AdminSettingsController::class, 'edit'])->name('admin-Default-edit');

    Route::post('/admin-dashboard/default/update', [AdminSettingsController::class, 'addWebSetting'])
        ->name('admin-setting-config-update');

    // User Management Route
    Route::get('/admin-dashboard/all-users', [UserManegementController::class, 'allUser'])->name('admin-all-user');
    Route::get('/admin-dashboard/user-status-update/{id}', [UserManegementController::class, 'statusupdate'])->name('admin-user-status-update');
    Route::get('/admin-dashboard/edit-users/{id?}', [UserManegementController::class, 'editUser'])->name('admin-edit-user');
    Route::get('/admin-dashboard/add-user', [UserManegementController::class, 'editUser'])->name('admin-add-user');
    Route::post('/admin-dashboard/update-user', [UserManegementController::class, 'updateUser'])->name('admin-update-user');
    Route::get('/admin-dashboard/delete-user/{id}', [UserManegementController::class, 'deleteUser'])->name('admin-delete-user');

    // Vendor registration request list Route
    Route::get('/admin-dashboard/vendor-registration-requests', [UserManegementController::class, 'allVendorRegisterRequest'])
    ->name('allVendorRegisterRequest');
    Route::get('/admin-dashboard/vendor-registration/{id}/{action}', [UserManegementController::class, 'handleRegisterRequest'])
    ->name('admin-vendor-registration.handle')
    ->where('action', 'approve|reject');


    Route::get('/admin-dashboard/all-vendors', [UserManegementController::class, 'allvendor'])->name('admin-all-vendors');
    Route::get('/admin-dashboard/edit-vendors/{id?}', [UserManegementController::class, 'editVendor'])->name('admin-edit-vendors');
    Route::get('/admin-dashboard/add-vendors', [UserManegementController::class, 'editVendor'])->name('admin-add-vendors');
    Route::post('/admin-dashboard/update-vendors', [UserManegementController::class, 'updateVendor'])->name('admin-update-vendors');
    Route::get('/admin-dashboard/delete-vendors/{id}', [UserManegementController::class, 'deleteVendor'])->name('admin-delete-vendors');


    // Expert Guide Category & Article
    Route::get('/admin-dashboard/expert-guide/category',[ExpertGuideController::class,'allCategory'])->name('admin-expert-guide-category');
    Route::get('/admin-dashboard/expert-guide/add-category/{id?}',[ExpertGuideController::class,'addCategory'])->name('admin-expert-guide-add-category');
    Route::post('/admin-dashboard/expert-guide/add-category/{id?}',[ExpertGuideController::class,'storeCategory'])->name('admin-expert-guide-store-category');
    // Route::post('/admin-dashboard/expert-guide/update-category/{id}',[ExpertGuideController::class,'updateCategory'])->name('admin-expert-guide-update-category');
    Route::get('/admin-dashboard/expert-guide/delete-category/{id}', [ExpertGuideController::class, 'deleteCategory'])->name('admin-expert-guide-delete-category');

    Route::get('/admin-dashboard/expert-guide/article',[ExpertGuideController::class,'allArticle'])->name('admin-expert-guide-article');
    Route::get('/admin-dashboard/expert-guide/add-article/{id?}',[ExpertGuideController::class,'addArticle'])->name('admin-expert-guide-add-article');
    Route::post('/admin-dashboard/expert-guide/add-article/{id?}',[ExpertGuideController::class,'storeArticle'])->name('admin-expert-guide-store-article');
    Route::get('/admin-dashboard/expert-guide/delete-article/{id}', [ExpertGuideController::class, 'deleteArticle'])->name('admin-expert-guide-delete-article');


    // Business category Translation Route
    Route::post('/admin/category/translation/save', [CategoryController::class, 'BusinessCategoryTranslationStore'])
    ->name('admin.save-category-translation');



    // ad tracking

    Route::get('/admin-dashboard/ad-tracking', [AdminSettingsController::class, 'trackingStats'])->name('admin-ad-tracking-status');


    // vendor Change Request
    Route::get('/admin-dashboard/vendor-change-requests',[AdminBusinessController::class,'allVendorRequest'])->name('admin-vendor-change-request');
    Route::get('admin-dashboard//vendor-change/{id}/{action}', [AdminBusinessController::class, 'handleRequest'])->name('admin-vendor-change.handle')->where('action', 'approve|reject');

    Route::get('/admin-dashboard/vendor-product-change-requests',[AdminBusinessController::class,'allVendorProductRequest'])->name('admin-vendor-product-change-request');
    Route::get('admin-dashboard//product-change/{id}/{action}', [AdminBusinessController::class, 'handleProductRequest'])->name('admin-product-change.handle')->where('action', 'approve|reject');


    Route::get('/admin-dashboard/vendor-review-feedback',[AdminBusinessController::class,'allUserReviewFeedback'])->name('admin-vendor-review-feedback');
    // routes/web.php
    Route::get('/admin-dashboard//feedback/handle/{id}/{action}', [AdminBusinessController::class, 'handleReviewFeedback'])->name('admin.review.feedback.handle');

    // Business Claims & Profile Corrections Management
    Route::get('/admin-dashboard/business-claims', [AdminBusinessClaimController::class, 'index'])->name('admin.claims.index');
    Route::post('/admin-dashboard/business-claims/{id}/approve', [AdminBusinessClaimController::class, 'approve'])->name('admin.claims.approve');
    Route::post('/admin-dashboard/business-claims/{id}/reject', [AdminBusinessClaimController::class, 'reject'])->name('admin.claims.reject');
    Route::get('/admin-dashboard/business-corrections', [AdminBusinessClaimController::class, 'corrections'])->name('admin.claims.corrections');
    Route::post('/admin-dashboard/business-corrections/{id}/update', [AdminBusinessClaimController::class, 'updateCorrectionStatus'])->name('admin.claims.update_correction');

});

Route::post('/user-register-process', [AuthenticationController::class, 'registerProcc'])->middleware('guest')->name('user-register-process');
Route::post('/vendor-register-process', [AuthenticationController::class, 'vendorRegisterProcess'])->name('vendor-register-process')->middleware('guest');

Route::post('/user/review-add-procc', [ReviewController::class, 'reviewAddProc'])->name('review.store')->middleware('auth');
Route::get('/user/review-delete/{id}', [ReviewController::class, 'destroy'])->name('review.delete')->middleware('auth');

// Direct non-locale routes for Claim Business endpoints
Route::get('/claim-business-search', [BusinessClaimController::class, 'search']);
Route::post('/claim-business/start', [BusinessClaimController::class, 'startClaim']);
Route::post('/claim-business/verify-code', [BusinessClaimController::class, 'verifyCode']);
Route::get('/claim-business/verify-link/{token}', [BusinessClaimController::class, 'verifyLink']);
Route::post('/claim-business/resend-code', [BusinessClaimController::class, 'resendCode']);
Route::get('/claim-business/{slug?}', [BusinessClaimController::class, 'index']);

// Central and Sub-Sitemap Routes
Route::get('/sitemap.xml', function () {
    $path = public_path('sitemap.xml');
    if (!file_exists($path)) {
        app(\App\Services\SitemapService::class)->generateAll();
    }
    return response(file_get_contents($path), 200, ['Content-Type' => 'application/xml']);
});

Route::get('/sitemap-{any}.xml', function ($any) {
    $filename = 'sitemap-' . $any . '.xml';
    $path = public_path($filename);
    if (file_exists($path)) {
        return response(file_get_contents($path), 200, ['Content-Type' => 'application/xml']);
    }
    abort(404);
})->where('any', '.*');

// --------------- USER ROUTES ----------------------
// Match before the optional locale homepage, which otherwise redirects this request.
$refreshCsrf = static function () {
    return response()->json(['token' => csrf_token()])
        ->header('Cache-Control', 'private, no-store, no-cache, must-revalidate, max-age=0');
};
Route::get('/refresh-csrf', $refreshCsrf);

Route::group(['prefix' => '{locale?}', 'middleware' => ['AddLocaleAutomatically','CaptureAdClickId']], function () use ($refreshCsrf) {

    Route::get('/', [ViewController::class, 'home'])->name('home');
    Route::get('/write-review', [ViewController::class, 'writeReviewPage'])->name('write-review');

    // Auth routes for guests only
    Route::group(['middleware' => ['guest']], function () {
        Route::get('/sign-in', [AuthenticationController::class, 'index'])->name('sign-in');
        Route::get('/login', [AuthenticationController::class, 'index'])->name('login');
        Route::get('/register', [AuthenticationController::class, 'index'])->name('register');
        Route::get('/sign-in/details', [AuthenticationController::class, 'registerDetailsForm'])->name('register.details');
        Route::get('/recover-password', [AuthenticationController::class, 'forgotPassword'])->name('recover-password');
        Route::get('/otp-confirm', [AuthenticationController::class, 'otpConfirm'])->name('get-otp');
        Route::get('/new-password', [AuthenticationController::class, 'newPassword'])->name('new-passwod');
    });

    Route::post('/sign-in/details', [AuthenticationController::class, 'registerDetailsStore'])->name('register.details.store');
    Route::post('/clear-registration-session', [AuthenticationController::class, 'clearRegistrationSession'])->name('clear.registration.session');

    Route::post('/password-procc', [AuthenticationController::class, 'forgotProcc'])->name('password-procc');
    Route::post('/opt-procc', [AuthenticationController::class, 'optProcc'])->name('opt-procc');
    Route::post('/new-password-procc', [AuthenticationController::class, 'newPasswordProcc'])->name('new-password-procc');

    // 301 Redirects for Legacy Category URLs
    Route::get('/categories/{slug}/{page}', function ($locale, $slug, $page) {
        return CategoryController::redirectListing('/' . $locale . '/' . $slug, $page);
    })->where('page', '[0-9]+');

    Route::get('/categories/{category_slug}/{subcategory_slug}/{feature_slug}', function ($locale, $category_slug, $subcategory_slug, $feature_slug) {
        if ($category_slug === $subcategory_slug) {
            return CategoryController::redirectListing('/' . $locale . '/' . $category_slug . '/' . $feature_slug);
        }
        return CategoryController::redirectListing('/' . $locale . '/' . $category_slug . '/' . $subcategory_slug . '/' . $feature_slug);
    });

    Route::get('/categories/{slug}', function ($locale, $slug) {
        return CategoryController::redirectListing('/' . $locale . '/' . $slug);
    });

    Route::get("/site-search", \App\Http\Controllers\SiteSearchController::class)->name("site.search");

    // All Categories page
    Route::get('/categories', [CategoryController::class, 'index'])->name('category');

    // User Profile Routes (Must be above 3-segment generic routes)
    Route::get('/user/{id}/{slug?}', [UserController::class, 'profile'])->name('user.profile');
    Route::get('/reviewer/{id}', [UserController::class, 'legacyProfileRedirect'])->name('user.profile.legacy');

    // Business Alternatives numeric pagination route (must precede generic /{slug}/{feature_slug}/{page})
    Route::get('/{business_slug}/{alternatives_slug}/{page}', [ViewController::class, 'businessAlternatives'])
        ->where(['alternatives_slug' => 'alternatives', 'page' => '[0-9]+'])
        ->name('business.alternatives.page');

    Route::get('/{slug}/{feature_slug}/{page}', [CategoryController::class, 'categoryFeaturePage'])
        ->where('page', '[0-9]+')
        ->name('category.feature.page');

    // 3-Segment Subcategory Feature Detail Route (+ pagination)
    Route::get('/{category_slug}/{subcategory_slug}/{feature_slug}/{page}', [CategoryController::class, 'subCategoryFeatureDetail'])
        ->where('page', '[0-9]+')
        ->name('category.subcategory.feature.page');
    Route::get('/{category_slug}/{subcategory_slug}/{feature_slug}', [CategoryController::class, 'subCategoryFeatureDetail'])->name('category.subcategory.feature');
    


    // Product Controller
    // Top-Rated FAQs
    Route::get('/top-rated/faq', [ProductController::class, 'topRatedFaq'])->name('top-rated.faq');
    Route::get('/top-rated/faqs', [ProductController::class, 'topRatedFaq'])->name('top-rated.faqs');
    // Top-Rated Discussions
    Route::get('/top-rated/discussion', [ProductController::class, 'topRatedDiscussions'])->name('top-rated.discussion');
    Route::get('/top-rated/discussions', [ProductController::class, 'topRatedDiscussions'])->name('top-rated.discussions');
    Route::get('/top-rated/{page}', [ProductController::class, 'topRatedProduct'])->where('page', '[0-9]+')->name('top-rated-product.page-only');
    Route::get('/top-rated/{category}/{page}', [ProductController::class, 'topRatedProduct'])->where('page', '[0-9]+')->name('top-rated-product.category-page');
    Route::get('/top-rated/{category?}', [ProductController::class, 'topRatedProduct'])->name('top-rated-product');

    // 301 Redirect for legacy /top-rated-products
    Route::get('/top-rated-products/{any?}', function ($locale, $any = null) {
        return redirect()->to('/' . $locale . '/top-rated' . ($any ? '/' . $any : ''), 301);
    })->where('any', '.*');
    Route::get('/Exclusive-Businesses-Deals/{page}', [ProductController::class, 'ExclusiveBusinessDeals'])->where('page', '[0-9]+')->name('exclusive-business-deals.page');
    Route::get('/Exclusive-Businesses-Deals', [ProductController::class, 'ExclusiveBusinessDeals'])->name('exclusive-business-deals');
    Route::get('/product-comparison', [ProductController::class, 'productComparison'])->name('product-comparison');
    Route::get('/{business_slug}/comparisons', [ProductController::class, 'allBusinessComparisons'])->name('business.all_comparisons');
    Route::post('/add-to-comparison/{productId?}', [ProductController::class, 'addToComparison'])->name('add-to-comparison');
      Route::post('/remove-from-comparison/{productId?}', [ProductController::class, 'removeFromComparison'])->name('remove-from-comparison');
    Route::post('/clear-comparison', [ProductController::class, 'clearComparison'])->name('clear-comparison');

    // 301 Redirects for Legacy Product URLs
    Route::get('/products/{slug}', function ($locale, $slug) {
        return redirect()->to('/' . $locale . '/' . $slug, 301);
    });
    Route::get('/software/{slug}', function ($locale, $slug) {
        return redirect()->to('/' . $locale . '/' . $slug, 301);
    });

    // Key Feature review Route
    Route::post('/feature/review/store', [ProductController::class, 'storeFeatureReview'])
    ->name('business.feature.review.store');


    //TermAndConditionController
    Route::get('/Terms-of-service', [TermAndConditionController::class, 'termsCondtion'])->name('terms-condition');
    Route::get('/privacy-policy', [TermAndConditionController::class, 'privacyPolicy'])->name('privacy-policy');
    Route::get('/cookie-policy', [TermAndConditionController::class, 'cookiePolicy'])->name('cookie-policy');
    Route::get('/community-guidelines', [TermAndConditionController::class, 'communityGuidelines'])->name('community-guidelines');
    Route::get('/affiliate-disclosure', [TermAndConditionController::class, 'affiliateDisclosure'])->name('affiliate-disclosure');
    Route::get('/copyright-dmca-policy', [TermAndConditionController::class, 'copyrightDmcaPolicy'])->name('copyright-dmca-policy');
    Route::get('/legal-notice', [TermAndConditionController::class, 'legalNotice'])->name('legal-notice');

    // SiteMetaPages Controller
    Route::get('/expert-guides', [MetaPagesController::class, 'expertGuide'])->name('expert-guide');
    Route::get('/expert-guides/{slug}', [MetaPagesController::class, 'expertGuideCategory'])->name('expert-guide-category');
    Route::get('/expert-guides/{cat_slug}/{art_slug}', [MetaPagesController::class, 'expertGuideArticle'])->name('expert-guide-article');


    Route::get('/help-center', [MetaPagesController::class, 'helpCenter'])->name('help-center');
    Route::get('/about-localio', [MetaPagesController::class, 'whoWeAre'])->name('who-we-are');
    Route::get('/contact', [MetaPagesController::class, 'contact'])->name('contact');
    Route::post('/contact-form-submit', [MetaPagesController::class, 'contactFormSubmit'])->name('contact.submit');
    Route::post('/query-form-submit', [MetaPagesController::class, 'queryFormSubmit'])->name('query.submit');


    // Route::get('/privacy-policy', [MetaPagesController::class, 'showPrivacyPolicy'])->name('privacy-policy');

    Route::get('/blog', [MetaPagesController::class, 'blog'])->name('blog');

    Route::get('/vendor-get-listed', [HomeController::class, 'vendorGetListed'])->name('vendor-get-listed');
    Route::get('/vendor-how-it-works', [HomeController::class, 'vendorHowItWork'])->name('vendor-how-it-work');

    Route::get('/vendor-help', [HomeController::class, 'vendorHelp'])->name('vendor-help');

    // Create Vendor RegisterList Page
    Route::get('/vendor-register', [HomeController::class, 'vendorRegisterList'])->name('vendor-register');

    // Handle form submission
    Route::post('/vendor-register', [HomeController::class, 'vendorRegisterListStore'])->name('vendor-register.store');

    //Vendor Request Page Route
    Route::get('/vendor/request', [HomeController::class, 'showVendorRequest'])->name('vendor.request');

    //End Vendor Register Route


    Route::post('fetch-product', [ProductController::class, 'fetchProduct'])->name('fetch.product');

    Route::post('wishlist', [ProductController::class, 'addToWishlist'])->name('wishlist');
    Route::delete('/wishlist/{id}', [ProductController::class, 'destroyWishlist'])->name('wishlist.destroy');
    // Clean FAQ route with optional slug
    Route::get('/questions-answers/{slug?}', [ViewController::class, 'Faqs'])->name('FaqsShow');

    //Review Transalation route
    // Route::get('/review/transalation',[ViewController::class, 'ReviewTranslation'])->name('review.translation');
    Route::post('/review/translation', [ViewController::class, 'ReviewTranslation'])
        ->name('review.translation');

    // User Dashboard Routes
    Route::group(['middleware' => ['User']], function () {
        Route::get('/user-dashboard', [UserDashboardController::class, 'userAccount'])->name('user-dashboard');
        Route::get('/user-dashboard/product', [UserDashboardController::class, 'userProduct'])->name('user-product');
        Route::get('/user-dashboard/profile', [UserDashboardController::class, 'userProfile'])->name('user-profile');
        Route::get('/user-dashboard/review', [UserDashboardController::class, 'userReview'])->name('user-review');
        Route::get('/user-dashboard/reward', [UserDashboardController::class, 'userReward'])->name('user-reward');
        Route::get('/user-dashboard/deals', [UserDashboardController::class, 'userDeal'])->name('user-deal');
        Route::get('/user-dashboard/support', [UserDashboardController::class, 'userSupport'])->name('user-support');
        Route::get('/user-dashboard/support/{id}',[UserDashboardController::class,'supportView'])->name('user-support-view');

        Route::get('/user-dashboard/change-password', [UserDashboardController::class, 'userChangePassword'])->name('user-change-password');
        Route::post('/user-dashboard-configuration-update', [UserDashboardController::class, 'updatePassword'])->name('user-updatePassword');
        
        Route::get('/user-dashboard/email-preferences', [UserDashboardController::class, 'userEmailPreferences'])->name('user-email-preferences');
        Route::post('/user-dashboard-configuration-email-prefernce-update', [UserDashboardController::class, 'updateEmailPreferences'])
            ->name('user.email-preferences.update');

        // Business Management Portal
        Route::get('/user-dashboard/business/{business_id}/reviews', [BusinessManagementController::class, 'reviews'])->name('user.business.reviews');
        Route::post('/user-dashboard/business/{business_id}/reviews/{review_id}/reply', [BusinessManagementController::class, 'storeReply'])->name('user.business.store_reply');
        Route::get('/user-dashboard/business/{business_id}/get-reviews', [BusinessManagementController::class, 'getReviews'])->name('user.business.get_reviews');
        Route::post('/user-dashboard/business/{business_id}/send-invitations', [BusinessManagementController::class, 'sendInvitations'])->name('user.business.send_invitations');
        Route::get('/user-dashboard/business/{business_id}/ratings-feedback', [BusinessManagementController::class, 'ratingsFeedback'])->name('user.business.ratings_feedback');
        Route::get('/user-dashboard/business/{business_id}/team', [BusinessManagementController::class, 'team'])->name('user.business.team');
        Route::post('/user-dashboard/business/{business_id}/invite-member', [BusinessManagementController::class, 'inviteTeamMember'])->name('user.business.invite_member');
        Route::put('/user-dashboard/business/{business_id}/members/{member_id}', [BusinessManagementController::class, 'updateMember'])->name('user.business.update_member');
        Route::delete('/user-dashboard/business/{business_id}/members/{member_id}', [BusinessManagementController::class, 'removeMember'])->name('user.business.remove_member');
        Route::post('/user-dashboard/business/{business_id}/leave', [BusinessManagementController::class, 'leaveBusiness'])->name('user.business.leave');
        Route::get('/user-dashboard/business/{business_id}/profile-issues', [BusinessManagementController::class, 'profileIssues'])->name('user.business.profile_issues');
        Route::post('/user-dashboard/business/{business_id}/profile-issues', [BusinessManagementController::class, 'storeCorrection'])->name('user.business.store_correction');
    });

    // Vendor Dashboard Routes
    Route::group(['middleware' => ['vendor']], function () {
        Route::get('/vendor-overview', [HomeController::class, 'dash'])->name('vendor-overview');
        Route::get('/vendor-product-offers', [HomeController::class, 'productOffer'])->name('vendor-product-offer');
        Route::get('/vendor-add-new-list', [HomeController::class, 'addList'])->name('vendor-add-new-list');
        Route::get('/vendor-advertising', [HomeController::class, 'advertising'])->name('vendor-advertising');
        Route::get('/vendor-analytics-reports', [HomeController::class, 'analytic'])->name('vendor-analytics');
        Route::get('/vendor-campaign', [HomeController::class, 'compaign'])->name('vendor-campaign');
        Route::get('/vendor-my-listing', [HomeController::class, 'myListing'])->name('vendor-my-listing');
        Route::get('/vendor-managing-campaign', [HomeController::class, 'm_Campaign'])->name('vendor-managing-campaign');
        Route::get('/vendor-review', [HomeController::class, 'review'])->name('vendor-review');
        Route::get('/vendor-review-managment', [HomeController::class, 'reviewManagment'])->name('vendor-review-managment');
        Route::get('/vendor-edit-list', [HomeController::class, 'editList'])->name('vendor-edit-list');
        Route::get('/vendor-profile', [HomeController::class, 'vendorProfile'])->name('vendor-profile');
        Route::get('/vendor-total-product-listing', [HomeController::class, 'allProduct'])->name('vendor-total-product');
        Route::get('/vendor-add-product/{product_id?}', [HomeController::class, 'addProduct'])->name('vendor-add-product');
        Route::get('/vendor-profile-view', [HomeController::class, 'businessView'])->name('vendor-business-view');
        Route::get('/vendor-dashboard/configuration', [HomeController::class, 'vendorConfiguration'])->name('vendor-configuration');
        Route::post('/vendor-dashboard-configuration-update', [HomeController::class, 'updatePassword'])->name('vendor-updatePassword');
    });

    // Internal /go/{slug} 301 redirect route for external business websites
    Route::get('/go/{slug}', [ViewController::class, 'goBusiness'])->name('business.go');

    // Numeric Category Pagination Route (must be before wildcard second_segment)
    Route::get('/{slug}/{page}', [CategoryController::class, 'categoryDetail'])
        ->where('page', '[0-9]+')
        ->name('category.detail.page');

    // Public Claiming Routes (Fixed routes, must be BEFORE dynamic 2-segment wildcards)
    Route::get('/claim-business-search', [BusinessClaimController::class, 'search'])->name('claim.search');
    Route::post('/claim-business/start', [BusinessClaimController::class, 'startClaim'])->name('claim.start');
    Route::post('/claim-business/verify-code', [BusinessClaimController::class, 'verifyCode'])->name('claim.verify_code');
    Route::get('/claim-business/verify-link/{token}', [BusinessClaimController::class, 'verifyLink'])->name('claim.verify_link');
    Route::post('/claim-business/resend-code', [BusinessClaimController::class, 'resendCode'])->name('claim.resend_code');
    Route::get('/claim-business/{slug?}', [BusinessClaimController::class, 'index'])->name('claim.index');
    Route::get('/refresh-csrf', $refreshCsrf);


    // Dynamic 2-Segment Wildcard Routes (Must be AFTER fixed 2-segment routes)
    Route::get('/{comparison_slug}/{comparison_businesses}', [ProductController::class, 'productComparisonSeo'])
        ->where('comparison_businesses', '.*-.*-.*')
        ->name('product-comparison.seo');

    Route::get('/{business_slug}/pricing', [ViewController::class, 'businessPricing'])->name('business.pricing');
    Route::get('/{business_slug}/plans-pricing', [ViewController::class, 'businessPricing'])->name('business.plans_pricing');
    Route::get('/{business_slug}/{second_segment}', [ViewController::class, 'handleBusinessSubPage']);
    Route::get('/{business_slug}/{faq_slug}', [ViewController::class, 'businessFaqs'])->name('business.all_faqs');
    Route::get('/{business_slug}/{alternatives_slug}', [ViewController::class, 'businessAlternatives'])->name('business.alternatives');
    Route::get('/{slug}/{reviews_slug}', [ViewController::class, 'allReview'])->name('ReviewShow');
    Route::get('/{business_slug}/discussions', [ViewController::class, 'businessDiscussions'])->name('business.discussions');
    Route::get('/{business_slug}/{discussions_slug}', [ViewController::class, 'businessDiscussions'])->name('business.discussions_slug');
    Route::get('/{business_slug}/comparisons', [ProductController::class, 'allBusinessComparisons'])->name('business.all_comparisons');

    // Dynamic 1-Segment Catch-all Routes (Categories, Subcategories, and Businesses)
    Route::get('/{slug}', [ViewController::class, 'resolveSlug'])->name('category.detail');
    Route::get('/{id}', [ViewController::class, 'resolveSlug'])->name('user.product_detail');
});



Route::get('/set-site-active-language/{lang_id}', [SiteLanguagesController::class, 'setActiveSiteLanguage'])->name('set-site-languages');
Route::get('/set-admin-active-language/{lang_id}', [SiteLanguagesController::class, 'setActiveAdminLanguage'])->name('set-admin-languages');
// Business FAQ Vote and Report routes
Route::middleware('auth:web')->controller(\App\Http\Controllers\FaqRatingController::class)->group(function () {
    Route::post('/business-faq/vote', 'vote')->name('business.faq.vote');
    Route::post('/business-faq/ratings', 'states')->name('faq.ratings.states');
});
Route::post('/business-faq/report', [ViewController::class, 'reportBusinessFaq'])->name('business.faq.report');
Route::post('/review/report', [ViewController::class, 'reportReview'])->name('review.report');
// Business Discussion Action routes
Route::post('/business-discussion/store', [ViewController::class, 'storeDiscussion'])->name('business.discussion.store');
Route::post('/business-discussion/comment', [ViewController::class, 'storeDiscussionComment'])->name('business.discussion.comment');
Route::post('/business-discussion/vote', [ViewController::class, 'voteDiscussion'])->name('business.discussion.vote');
Route::post('/business-discussion/pin', [ViewController::class, 'pinDiscussionOrComment'])->name('business.discussion.pin');
Route::delete('/business-discussion/{id}', [ViewController::class, 'destroyDiscussion'])->name('business.discussion.destroy');
Route::delete('/business-discussion/comment/{id}', [ViewController::class, 'destroyDiscussionComment'])->name('business.discussion.comment.destroy');


// Ad tracking handling
Route::post('/postback', [PostbackController::class, 'handle']);

Route::post('/clear-register-session', function () {
    session()->forget(['register_profile_needed', 'register_email', 'register_first_name', 'register_last_name']);
    return response()->json(['success' => true]);
})->name('clear.register.session');




