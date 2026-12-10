<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('progress_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('taken_on');
            $table->string('pose', 16)->default('front');
            $table->string('path', 255);
            $table->string('mime_type', 64);
            $table->unsignedInteger('size_bytes')->default(0);
            $table->timestamps();

            $table->index(['user_id', 'taken_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('progress_photos');
    }
};
