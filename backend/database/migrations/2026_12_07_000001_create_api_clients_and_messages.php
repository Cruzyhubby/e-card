<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('api_clients')) {
            Schema::create('api_clients', function (Blueprint $table) {
                $table->id();
                $table->string('name', 100);
                $table->string('key_hash', 64)->unique();
                $table->string('key_prefix', 24);
                $table->boolean('active')->default(true)->index();
                $table->timestamp('last_used_at')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('api_whatsapp_messages')) {
            Schema::create('api_whatsapp_messages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('api_client_id')->constrained('api_clients')->cascadeOnDelete();
                $table->string('idempotency_key', 100)->nullable();
                $table->string('recipient', 32);
                $table->string('message_type', 16);
                $table->string('template_name', 120)->nullable();
                $table->string('status', 16)->default('queued');
                $table->string('provider_message_id', 120)->nullable();
                $table->text('error')->nullable();
                $table->integer('api_code')->nullable();
                $table->timestamps();

                $table->unique(['api_client_id', 'idempotency_key'], 'api_messages_client_idempotency_unique');
                $table->index(['api_client_id', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('api_whatsapp_messages');
        Schema::dropIfExists('api_clients');
    }
};
