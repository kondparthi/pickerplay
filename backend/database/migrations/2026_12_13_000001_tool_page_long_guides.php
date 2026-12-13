<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Client request (13 Dec 2026): every game page 800–1,000 words.
 * Appends the long-form guides (seeders/content/tool_guides_v3a/b/c.php) below each tool's
 * existing text. Runs once per tool (marker pp-guide-v3); existing text is kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tool_presets')) {
            return;
        }
        $dir = database_path('seeders/content/');
        $main = array_merge(require $dir.'tool_guides_v3a.php', require $dir.'tool_guides_v3b.php');
        $more = require $dir.'tool_guides_v3c.php';

        foreach ($main as $slug => $html) {
            $row = DB::table('tool_presets')->where('slug', $slug)->first(['id', 'content']);
            if (! $row || str_contains((string) $row->content, '<!-- pp-guide-v3 -->')) {
                continue;
            }
            DB::table('tool_presets')->where('id', $row->id)->update([
                'content' => rtrim((string) $row->content)."\n\n<!-- pp-guide-v3 -->\n".$html.(isset($more[$slug]) ? "\n".$more[$slug] : ''),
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
