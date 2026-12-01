<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            $table->foreignId('whatsapp_device_id')
                ->nullable()
                ->after('message_template_id')
                ->constrained('whatsapp_devices')
                ->nullOnDelete();
        });

        Schema::table('campaign_recipients', function (Blueprint $table) {
            $table->foreignId('whatsapp_device_id')
                ->nullable()
                ->after('contact_id')
                ->constrained('whatsapp_devices')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('campaign_recipients', function (Blueprint $table) {
            $table->dropConstrainedForeignId('whatsapp_device_id');
        });

        Schema::table('campaigns', function (Blueprint $table) {
            $table->dropConstrainedForeignId('whatsapp_device_id');
        });
    }
};
