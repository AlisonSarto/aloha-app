<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_visibility', function (Blueprint $table) {
            $table->string('product_id')->primary();
            $table->boolean('is_visible')->default(true);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_visibility');
    }
};
