<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Corrects the brand in stored, customer-facing content without changing
     * lowercase domains, e-mail addresses, routes, or integration identifiers.
     */
    public function up(): void
    {
        $columns = [
            'settings' => ['value'],
            'pages' => ['title', 'hero_title', 'content', 'sections', 'seo_title', 'seo_description'],
            'categories' => ['name', 'description'],
            'products' => ['name', 'summary', 'description'],
            'downloads' => ['title', 'category'],
            'media' => ['name', 'alt_text'],
            'translations' => ['value'],
        ];

        foreach ($columns as $table => $fields) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            foreach ($fields as $field) {
                if (! Schema::hasColumn($table, $field)) {
                    continue;
                }

                DB::table($table)
                    ->where(function ($query) use ($field) {
                        $query->where($field, 'like', '%Fitinox%')
                            ->orWhere($field, 'like', '%Fittinox%');
                    })
                    ->update([$field => DB::raw("REPLACE(REPLACE(`{$field}`, 'Fittinox', 'FITTINOX'), 'Fitinox', 'FITTINOX')")]);
            }
        }
    }

    public function down(): void
    {
        // Intentionally irreversible: this fixes the canonical spelling in content.
    }
};
