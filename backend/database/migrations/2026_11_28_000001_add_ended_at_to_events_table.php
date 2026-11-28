<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('events', 'ended_at')) {
            Schema::table('events', function (Blueprint $table) {
                $table->timestamp('ended_at')->nullable()->after('invitation_status');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('events', 'ended_at')) {
            Schema::table('events', function (Blueprint $table) {
                $table->dropColumn('ended_at');
            });
        }
    }
};