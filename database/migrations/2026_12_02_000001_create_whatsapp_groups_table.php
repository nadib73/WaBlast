<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('whatsapp_device_id')->constrained('whatsapp_devices')->cascadeOnDelete();
            $table->string('jid');
            $table->string('name');
            $table->unsignedInteger('participants_count')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['whatsapp_device_id', 'jid']);
            $table->index('is_active');
        });

        Schema::table('whatsapp_devices', function (Blueprint $table) {
            $table->timestamp('last_synced_at')->nullable()->after('last_used_at');
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_devices', function (Blueprint $table) {
            $table->dropColumn('last_synced_at');
        });

        Schema::dropIfExists('whatsapp_groups');
    }
};
