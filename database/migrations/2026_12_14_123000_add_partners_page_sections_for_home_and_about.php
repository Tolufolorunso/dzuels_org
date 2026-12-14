<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $now = now();

        $sections = [
            [
                'page_key' => 'home',
                'section_key' => 'partners',
                'headline' => 'Collaborating for greater impact',
                'subheadline' => 'Our Valued Partners',
                'body_text' => null,
                'image_path' => null,
                'button_text' => null,
                'button_url' => null,
                'sort_order' => 75,
                'is_active' => true,
            ],
            [
                'page_key' => 'about',
                'section_key' => 'partners',
                'headline' => 'Partners in Progress',
                'subheadline' => 'Allies & Funders',
                'body_text' => 'Collaborating with trusted foundations, legal practices, and international development organizations to scale our impact.',
                'image_path' => null,
                'button_text' => null,
                'button_url' => null,
                'sort_order' => 75,
                'is_active' => true,
            ],
        ];

        foreach ($sections as $section) {
            $exists = DB::table('page_sections')
                ->where('page_key', $section['page_key'])
                ->where('section_key', $section['section_key'])
                ->exists();

            if (! $exists) {
                DB::table('page_sections')->insert([
                    ...$section,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('page_sections')
            ->whereIn('page_key', ['home', 'about'])
            ->where('section_key', 'partners')
            ->delete();
    }
};
