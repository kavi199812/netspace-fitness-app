<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('weight_unit', 8)->default('kg')->after('unit_system');
            $table->string('height_unit', 8)->default('cm')->after('weight_unit');
            $table->string('length_unit', 8)->default('cm')->after('height_unit');
        });

        // Carry over anyone who already picked Imperial.
        DB::table('users')
            ->where('unit_system', 'imperial')
            ->update([
                'weight_unit' => 'lb',
                'height_unit' => 'ft_in',
                'length_unit' => 'in',
            ]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['weight_unit', 'height_unit', 'length_unit']);
        });
    }
};
