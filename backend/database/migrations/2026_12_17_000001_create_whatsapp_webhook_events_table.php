<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('whatsapp_webhook_events')) {
            Schema::create('whatsapp_webhook_events', function (Blueprint $table) {
                $table->id();
                $table->string('event_type', 32);
                $table->string('wamid', 191)->nullable()->index();
                $table->string('status', 32)->nullable();
                $table->string('recipient', 32)->nullable();
                $table->integer('error_code')->nullable();
                $table->string('error_title', 191)->nullable();
                $table->text('error_message')->nullable();
                $table->json('payload')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_webhook_events');
    }
};
