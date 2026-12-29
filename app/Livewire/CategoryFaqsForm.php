<?php

namespace App\Livewire;

use App\Models\CategoryTranslation;
use App\Models\Language;
use App\Services\CategoryFaqImport;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;

class CategoryFaqsForm extends Component
{
    #[Locked]
    public $categoryId;
    #[Locked]
    public $lang_id;
    
    #[Locked]
    public $faqVersion;

    // JSON Upload
    public $json_data;
    
    // Category Management
    public $newCategoryName;
    #[Locked]
    public $faqCategories = [];
    
    // FAQ Management
    public $faqCategoryId;
    public $faqQuestion;
    public $faqAnswer;
    public $editingFAQIndex = null;
    #[Locked]
    public $faqs = [];

    public function mount($categoryId)
    {
        $this->categoryId = $categoryId;
        $this->lang_id = Language::where('lang_code', getCurrentLocale())->value('id');
        $this->loadData();
    }

    public function loadData()
    {
        $translation = $this->translationQuery()->first();
        try {
            [$this->faqs, $this->faqCategories] = $this->storedLists($translation);
            $this->faqVersion = $this->version($this->faqs, $this->faqCategories);
        } catch (DomainException $e) {
            $this->faqs = $this->faqCategories = [];
            $this->faqVersion = null;
            session()->flash('error', $e->getMessage());
        }
    }

    private function translationQuery(): Builder
    {
        // Keep the slug available for the existing targeted purge observer.
        return CategoryTranslation::select(['id', 'category_id', 'lang_id', 'slug', 'faqs', 'faq_categories'])
            ->where('category_id', $this->categoryId)
            ->where('lang_id', $this->lang_id);
    }

    private function storedLists(?CategoryTranslation $translation): array
    {
        $error = 'Existing FAQ data is invalid. Nothing was changed. Please review this translation.';
        $lists = [];
        foreach (['faqs', 'faq_categories'] as $field) {
            $raw = $translation?->{$field};
            $list = $raw === null || $raw === '' ? [] : json_decode($raw);
            if (!is_array($list)) {
                throw new DomainException($error);
            }
            foreach ($list as $index => $entry) {
                if ($field === 'faqs') {
                    if (!is_object($entry) || !is_string($entry->question ?? null)
                        || !is_string($entry->answer ?? null) || !is_string($entry->category ?? 'General')) {
                        throw new DomainException($error);
                    }
                    $list[$index] = (array) $entry;
                } elseif (!is_string($entry)) {
                    throw new DomainException($error);
                }
            }
            $lists[] = $list;
        }
        return $lists;
    }

    private function version(array $faqs, array $groups): string
    {
        return hash('sha256', json_encode([$faqs, $groups], JSON_THROW_ON_ERROR));
    }

    public function addFaqCategory()
    {
        $this->validate([
            'newCategoryName' => 'required|string|max:100',
        ]);

        $name = trim($this->newCategoryName);
        
        if (!in_array($name, $this->faqCategories)) {
            $this->faqCategories[] = $name;
            if (!$this->saveData()) {
                return;
            }
            session()->flash('message', 'FAQ Category added successfully!');
        } else {
            session()->flash('error', 'Category already exists.');
        }

        $this->newCategoryName = '';
    }

    public function deleteFaqCategory($index)
    {
        if (isset($this->faqCategories[$index])) {
            $catName = $this->faqCategories[$index];
            
            // Remove category assignment from FAQs
            foreach ($this->faqs as &$faq) {
                if (isset($faq['category']) && $faq['category'] === $catName) {
                    $faq['category'] = 'General';
                }
            }
            
            unset($this->faqCategories[$index]);
            $this->faqCategories = array_values($this->faqCategories);
            if (!$this->saveData()) {
                return;
            }
            session()->flash('message', 'FAQ Category deleted successfully!');
        }
    }

    public function resetFAQForm()
    {
        $this->faqCategoryId = '';
        $this->faqQuestion = '';
        $this->faqAnswer = '';
        $this->editingFAQIndex = null;
        // Tell frontend to reset CKEditor if applicable
        $this->dispatch('reset-ckeditor');
    }

    public function addFAQ()
    {
        $this->validate([
            'faqQuestion' => 'required|string|max:500',
            'faqAnswer' => 'required|string|max:5000',
        ]);

        $this->faqs[] = [
            'category' => !empty($this->faqCategoryId) ? $this->faqCategoryId : 'General',
            'question' => $this->faqQuestion,
            'answer' => $this->faqAnswer
        ];

        if (!$this->saveData()) {
            return;
        }
        $this->resetFAQForm();
        session()->flash('message', 'FAQ added successfully!');
    }

    public function editFAQ($index)
    {
        if (isset($this->faqs[$index])) {
            $this->editingFAQIndex = $index;
            $this->faqCategoryId = $this->faqs[$index]['category'] ?? 'General';
            $this->faqQuestion = $this->faqs[$index]['question'] ?? '';
            $this->faqAnswer = $this->faqs[$index]['answer'] ?? '';
            $this->dispatch('set-ckeditor', ['data' => $this->faqAnswer]);
        }
    }

    public function updateFAQ()
    {
        $this->validate([
            'faqQuestion' => 'required|string|max:500',
            'faqAnswer' => 'required|string|max:5000',
        ]);

        if ($this->editingFAQIndex !== null && isset($this->faqs[$this->editingFAQIndex])) {
            $this->faqs[$this->editingFAQIndex] = [
                'category' => !empty($this->faqCategoryId) ? $this->faqCategoryId : 'General',
                'question' => $this->faqQuestion,
                'answer' => $this->faqAnswer
            ];

            if (!$this->saveData()) {
                return;
            }
            $this->resetFAQForm();
            session()->flash('message', 'FAQ updated successfully!');
        }
    }

    public function deleteFAQ($index)
    {
        if (isset($this->faqs[$index])) {
            unset($this->faqs[$index]);
            $this->faqs = array_values($this->faqs); // reindex
            if (!$this->saveData()) {
                return;
            }
            session()->flash('message', 'FAQ deleted successfully!');
        }
    }

    public function uploadJsonFaqs()
    {
        abort_unless(auth()->user()?->user_type === 'admin'
            && (!config('auth.admin_2fa_enabled') || session('admin_2fa_verified')), 403);

        if ($this->editingFAQIndex !== null) {
            session()->flash('error', 'Finish or cancel the current FAQ edit before importing.');
            return;
        }

        try {
            $items = CategoryFaqImport::parse($this->json_data);
        } catch (DomainException $e) {
            session()->flash('error', $e->getMessage());
            return;
        }

        $added = $this->saveData($items);
        if ($added !== null) {
            $this->json_data = '';
            $skipped = count($items) - $added;
            session()->flash('message', "Added $added FAQs. Skipped $skipped duplicate questions. Existing answers were kept.");
        }
    }

    private function saveData(?array $items = null): ?int
    {
        try {
            [$faqs, $groups, $added] = DB::transaction(function () use ($items) {
                $translation = $this->translationQuery()->lockForUpdate()->first();
                if ($items !== null && !$translation) {
                    throw new DomainException('Create this category translation before importing FAQs.');
                }
                [$faqs, $groups] = $this->storedLists($translation);
                if ($items !== null) {
                    [$faqs, $groups, $added] = CategoryFaqImport::merge($faqs, $groups, $items);
                    if (!$added) {
                        return [$faqs, $groups, 0];
                    }
                } else {
                    // A manual save from an older tab must not erase an intervening import.
                    if ($this->faqVersion !== $this->version($faqs, $groups)) {
                        throw new DomainException('FAQs changed in another tab. Reload the page before editing.');
                    }
                    $faqs = $this->faqs;
                    $groups = $this->faqCategories;
                }

                $translation ??= new CategoryTranslation(['category_id' => $this->categoryId, 'lang_id' => $this->lang_id]);
                $translation->faq_categories = $groups ? json_encode($groups, JSON_THROW_ON_ERROR) : null;
                $translation->faqs = $faqs ? json_encode($faqs, JSON_THROW_ON_ERROR) : null;
                $translation->save();

                return [$faqs, $groups, $added ?? 1];
            });
        } catch (DomainException $e) {
            $this->loadData();
            $this->resetFAQForm();
            session()->flash('error', $e->getMessage());
            return null;
        }

        $this->faqs = $faqs;
        $this->faqCategories = $groups;
        $this->faqVersion = $this->version($faqs, $groups);

        return $added;
    }

    public function render()
    {
        return view('livewire.category-faqs-form');
    }
}
