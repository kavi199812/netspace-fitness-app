<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What the assistant asks before the first chat, so its advice fits the person.
        Schema::create('assistant_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('sex', 8); // male | female
            $table->unsignedTinyInteger('age');
            $table->decimal('height_cm', 5, 1);
            $table->decimal('weight_kg', 5, 1);
            $table->string('goal', 12); // lose | muscle | fit
            $table->string('level', 12); // beginner | intermediate | advanced
            $table->string('health_notes', 300)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assistant_profiles');
    }
};
