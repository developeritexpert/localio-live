<?php

use App\Models\StaticContentKey;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $keys = [
            'no_recurring_pros' => 'No recurring pros.',
            'no_recurring_cons' => 'No recurring cons.',
        ];

        foreach ($keys as $key => $defaultValue) {
            $existing = StaticContentKey::where('key', $key)->first();
            if (!$existing) {
                StaticContentKey::create([
                    'key'           => $key,
                    'name'          => ucwords(str_replace('_', ' ', $key)),
                    'default_value' => $defaultValue,
                    'field_type'    => 'text',
                ]);
            } elseif (empty(trim($existing->default_value ?? ''))) {
                $existing->update([
                    'default_value' => $defaultValue,
                ]);
            }
        }

        Cache::forget('static_texts_all');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Additive static content keys preserved on rollback
    }
};
