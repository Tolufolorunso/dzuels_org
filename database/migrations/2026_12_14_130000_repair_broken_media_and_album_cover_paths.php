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

        DB::table('gallery_albums')
            ->where('slug', 'itd-2025')
            ->where('cover_image', 'front/images/gallery/optimized/itd-2025-05.webp')
            ->update([
                'cover_image' => 'uploads/media/techday/2025/1793278500_XUSj1fYPJy42.webp',
                'updated_at' => $now,
            ]);

        DB::table('gallery_albums')
            ->where('slug', 'itd-2024')
            ->where('cover_image', 'front/images/gallery/optimized/itd-2024-01.webp')
            ->update([
                'cover_image' => 'uploads/media/techday/2024/1793278498_UanlkjhT6Q8M.webp',
                'updated_at' => $now,
            ]);

        DB::table('programmes')
            ->where('slug', 'innovation-and-tech-day')
            ->where('cover_image', 'front/images/gallery/optimized/itd-2025-05.webp')
            ->update([
                'cover_image' => 'uploads/media/techday/2025/1793278500_XUSj1fYPJy42.webp',
                'updated_at' => $now,
            ]);

        DB::table('page_sections')
            ->where('page_key', 'programmes')
            ->where('section_key', 'hero')
            ->where('image_path', 'front/images/gallery/optimized/itd-2025-05.webp')
            ->update([
                'image_path' => 'front/images/dzuelsCollage.webp',
                'updated_at' => $now,
            ]);

        DB::table('gallery_photos')
            ->whereIn('image_path', [
                'uploads/media/gallery/1793275663_UJeTeHzcn48q.webp',
                'uploads/media/gallery/1793275667_m1zRBiuYK9A0.webp',
                'uploads/media/gallery/1793275668_ZMW1dx8NswlT.webp',
                'uploads/media/gallery/1793275669_raLsD0RJ1JJ2.webp',
                'uploads/media/gallery/1793275670_vvnHr1JbzTGW.webp',
                'uploads/media/gallery/1793275697_2n3i169r5Dn6.webp',
                'uploads/media/gallery/1793275701_gC5SUYr9tWk7.webp',
                'uploads/media/gallery/1793275702_lXTSWWvgqDpy.webp',
                'uploads/media/gallery/1793275703_KWXS9c06zsYe.webp',
                'uploads/media/gallery/1793275704_EMOgrmq8cKB7.webp',
                'uploads/media/gallery/1793282109_GoJGI1mWoUWW.webp',
                'uploads/media/gallery/1793282134_mdMwFvtFuCGr.webp',
                'uploads/media/gallery/1793282136_MGZ4Tve8tVcj.webp',
                'uploads/media/gallery/1793282151_HXW4mMuNzMbZ.webp',
                'uploads/media/gallery/1793282160_VXb7JbSpvotd.webp',
            ])
            ->delete();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $now = now();

        DB::table('gallery_albums')
            ->where('slug', 'itd-2025')
            ->where('cover_image', 'uploads/media/techday/2025/1793278500_XUSj1fYPJy42.webp')
            ->update([
                'cover_image' => 'front/images/gallery/optimized/itd-2025-05.webp',
                'updated_at' => $now,
            ]);

        DB::table('gallery_albums')
            ->where('slug', 'itd-2024')
            ->where('cover_image', 'uploads/media/techday/2024/1793278498_UanlkjhT6Q8M.webp')
            ->update([
                'cover_image' => 'front/images/gallery/optimized/itd-2024-01.webp',
                'updated_at' => $now,
            ]);

        DB::table('programmes')
            ->where('slug', 'innovation-and-tech-day')
            ->where('cover_image', 'uploads/media/techday/2025/1793278500_XUSj1fYPJy42.webp')
            ->update([
                'cover_image' => 'front/images/gallery/optimized/itd-2025-05.webp',
                'updated_at' => $now,
            ]);

        DB::table('page_sections')
            ->where('page_key', 'programmes')
            ->where('section_key', 'hero')
            ->where('image_path', 'front/images/dzuelsCollage.webp')
            ->update([
                'image_path' => 'front/images/gallery/optimized/itd-2025-05.webp',
                'updated_at' => $now,
            ]);
    }
};
