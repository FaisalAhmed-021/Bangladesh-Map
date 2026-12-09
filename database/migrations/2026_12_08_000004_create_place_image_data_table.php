<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('place_image_data', function (Blueprint $table) {
            $table->foreignId('place_image_id')->primary()->constrained('place_images')->cascadeOnDelete();
            $table->string('mime', 50);
            $table->longText('data');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('place_image_data');
    }
};