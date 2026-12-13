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

        DB::table('team_members')
            ->where('group', 'management')
            ->where('name', 'Mrs. Fadekemi Humphries')
            ->update([
                'name' => 'Fadekemi Humphries',
                'updated_at' => $now,
            ]);

        DB::table('team_members')
            ->where('group', 'management')
            ->where('name', 'Ms. Michelle Sarumi')
            ->update([
                'name' => 'Michelle Sarumi',
                'updated_at' => $now,
            ]);

        DB::table('team_members')
            ->where('group', 'advisor')
            ->where('name', 'Mrs. Fola Oloyede')
            ->update([
                'name' => 'ASCEND Education Foundation',
                'field' => 'Education Services',
                'bio' => 'Curriculum Devt. & Teacher Training',
                'updated_at' => $now,
            ]);

        DB::table('team_members')
            ->where('group', 'advisor')
            ->where('name', 'Mrs. Toyin Idowu')
            ->update([
                'name' => 'Mrs. Kehinde Oluwarotimi',
                'field' => 'Education Services',
                'bio' => 'Education Administrator',
                'updated_at' => $now,
            ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $now = now();

        DB::table('team_members')
            ->where('group', 'management')
            ->where('name', 'Fadekemi Humphries')
            ->update([
                'name' => 'Mrs. Fadekemi Humphries',
                'updated_at' => $now,
            ]);

        DB::table('team_members')
            ->where('group', 'management')
            ->where('name', 'Michelle Sarumi')
            ->update([
                'name' => 'Ms. Michelle Sarumi',
                'updated_at' => $now,
            ]);

        DB::table('team_members')
            ->where('group', 'advisor')
            ->where('name', 'ASCEND Education Foundation')
            ->update([
                'name' => 'Mrs. Fola Oloyede',
                'field' => 'Education Services',
                'bio' => 'Education Consultant | Founder, Just4Teachers Organization',
                'updated_at' => $now,
            ]);

        DB::table('team_members')
            ->where('group', 'advisor')
            ->where('name', 'Mrs. Kehinde Oluwarotimi')
            ->update([
                'name' => 'Mrs. Toyin Idowu',
                'field' => 'Education Services',
                'bio' => 'Education Administrator',
                'updated_at' => $now,
            ]);
    }
};
