<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 'photo' = analysed from a picture; 'text' = calculated from foods the customer typed in.
        Schema::table('food_scans', function (Blueprint $table) {
            $table->string('kind', 8)->default('photo')->after('user_id');
        });
    }

    public function down(): void
    {
        Schema::table('food_scans', function (Blueprint $table) {
            $table->dropColumn('kind');
        });
    }
};
