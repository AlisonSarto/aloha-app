<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('delivery_configs', function (Blueprint $table) {
            $table->boolean('pickup_only_during_pause')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('delivery_configs', function (Blueprint $table) {
            $table->dropColumn('pickup_only_during_pause');
        });
    }
};
