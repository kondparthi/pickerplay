<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SEO audit (8 Dec 2026): tool pages had a low word count (70–300 words).
 * Appends a guide section (seeders/content/tool_guides.php) below each tool's existing text.
 * Runs once per tool – a hidden marker stops it being added twice; existing text is kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tool_presets')) {
            return;
        }
        $guides = require database_path('seeders/content/tool_guides.php');
        foreach ($guides as $slug => $html) {
            $row = DB::table('tool_presets')->where('slug', $slug)->first(['id', 'content']);
            if (! $row || str_contains((string) $row->content, '<!-- pp-guide-v2 -->')) {
                continue;
            }
            DB::table('tool_presets')->where('id', $row->id)->update([
                'content' => rtrim((string) $row->content)."\n\n<!-- pp-guide-v2 -->\n".$html,
            ]);
        }
        Cache::forget('pickerplay.sitemap');
        if (class_exists(\App\Services\SiteSettings::class)) {
            \App\Services\SiteSettings::flush();
        }
    }

    public function down(): void
    {
    }
};
