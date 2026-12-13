<?php

namespace Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('media_items', function (Blueprint $table) {
            $table->index('taken_at', 'idx_media_taken_at');
            $table->index('created_at', 'idx_media_created_at');
            $table->index('filename', 'idx_media_filename');
            $table->index('file_size', 'idx_media_file_size');
            $table->index(['is_public', 'source_type', 'year'], 'idx_media_pub_src_year');
        });

        Schema::table('gallery_albums', function (Blueprint $table) {
            $table->index(['is_active', 'is_public', 'sort_order'], 'idx_albums_active_public_sort');
            $table->dropIndex(['is_active', 'sort_order']);
        });

        Schema::table('gallery_photos', function (Blueprint $table) {
            $table->index(['gallery_album_id', 'is_public', 'sort_order'], 'idx_photos_album_pub_sort');
            $table->index('year', 'idx_photos_year');
            $table->dropIndex(['gallery_album_id', 'sort_order']);
        });

        Schema::table('posts', function (Blueprint $table) {
            $table->index(['status', 'published_at'], 'idx_posts_status_pub');
        });

        Schema::table('programmes', function (Blueprint $table) {
            $table->index(['is_active', 'sort_order'], 'idx_programmes_active_sort');
        });

        Schema::table('partners', function (Blueprint $table) {
            $table->index(['is_active', 'sort_order'], 'idx_partners_active_sort');
        });

        Schema::table('team_members', function (Blueprint $table) {
            $table->index(['is_active', 'group', 'sort_order'], 'idx_team_active_group_sort');
        });

        Schema::table('volunteer_applications', function (Blueprint $table) {
            $table->index(['status', 'created_at'], 'idx_volunteers_status_created');
        });

        Schema::table('partner_enquiries', function (Blueprint $table) {
            $table->index(['status', 'created_at'], 'idx_partner_enq_status_created');
        });

        Schema::table('contact_messages', function (Blueprint $table) {
            $table->index(['status', 'created_at'], 'idx_contact_status_created');
        });

        Schema::table('newsletter_subscribers', function (Blueprint $table) {
            $table->index('unsubscribed_at', 'idx_subscribers_unsub');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('newsletter_subscribers', function (Blueprint $table) {
            $table->dropIndex('idx_subscribers_unsub');
        });

        Schema::table('contact_messages', function (Blueprint $table) {
            $table->dropIndex('idx_contact_status_created');
        });

        Schema::table('partner_enquiries', function (Blueprint $table) {
            $table->dropIndex('idx_partner_enq_status_created');
        });

        Schema::table('volunteer_applications', function (Blueprint $table) {
            $table->dropIndex('idx_volunteers_status_created');
        });

        Schema::table('team_members', function (Blueprint $table) {
            $table->dropIndex('idx_team_active_group_sort');
        });

        Schema::table('partners', function (Blueprint $table) {
            $table->dropIndex('idx_partners_active_sort');
        });

        Schema::table('programmes', function (Blueprint $table) {
            $table->dropIndex('idx_programmes_active_sort');
        });

        Schema::table('posts', function (Blueprint $table) {
            $table->dropIndex('idx_posts_status_pub');
        });

        Schema::table('gallery_photos', function (Blueprint $table) {
            $table->index(['gallery_album_id', 'sort_order']);
            $table->dropIndex('idx_photos_album_pub_sort');
            $table->dropIndex('idx_photos_year');
        });

        Schema::table('gallery_albums', function (Blueprint $table) {
            $table->index(['is_active', 'sort_order']);
            $table->dropIndex('idx_albums_active_public_sort');
        });

        Schema::table('media_items', function (Blueprint $table) {
            $table->dropIndex('idx_media_taken_at');
            $table->dropIndex('idx_media_created_at');
            $table->dropIndex('idx_media_filename');
            $table->dropIndex('idx_media_file_size');
            $table->dropIndex('idx_media_pub_src_year');
        });
    }
};
