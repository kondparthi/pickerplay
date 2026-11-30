<?php

use App\Services\SiteSettings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * SEO audit (30 Nov 2026): use a proper 1200×630 share image instead of the logo, and a shorter
 * keyword-first home title. Only replaces the old default values – custom choices are kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }
        $all = SiteSettings::all();
        $set = [];
        if (in_array($all['og_image'] ?? '', ['', '/brand/logo.webp'], true)) {
            $set['og_image'] = '/brand/og-image.jpg';
        }
        if (in_array($all['meta_title'] ?? '', [
            '', 'PickerPlay – Random Name Picker Wheel & Spinner', 'PickerPlay – Random Name Picker Wheel and Team Picker Spinner',
        ], true)) {
            $set['meta_title'] = 'Spin the Wheel – Random Name Picker Wheel | PickerPlay';
        }
        if ($set) {
            SiteSettings::set($set);
        }
    }

    public function down(): void
    {
    }
};
