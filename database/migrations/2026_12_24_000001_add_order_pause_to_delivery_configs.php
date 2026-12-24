<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('delivery_configs', function (Blueprint $table) {
            $table->boolean('manual_pause')->default(false);
            $table->timestamp('manual_pause_until')->nullable();
            $table->timestamp('scheduled_pause_starts_at')->nullable();
            $table->timestamp('scheduled_pause_ends_at')->nullable();
            $table->string('pause_message', 500)->default('No momento não estamos recebendo pedidos. Voltaremos em breve!');
        });
    }

    public function down(): void
    {
        Schema::table('delivery_configs', function (Blueprint $table) {
            $table->dropColumn([
                'manual_pause', 'manual_pause_until', 'scheduled_pause_starts_at',
                'scheduled_pause_ends_at', 'pause_message',
            ]);
        });
    }
};
