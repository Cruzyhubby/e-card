<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // 32 unambiguous characters (no I, L, O, U): 8 chars ≈ 1.1 × 10^12 codes.
    private const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    private const INDEX = 'guests_ticket_code_unique';

    public function up(): void
    {
        if (! Schema::hasColumn('guests', 'ticket_code')) {
            Schema::table('guests', function (Blueprint $table): void {
                $table->string('ticket_code', 8)->nullable()->after('qr_token');
            });
        }

        DB::table('guests')
            ->whereNull('ticket_code')
            ->orderBy('id')
            ->chunkById(200, function ($rows): void {
                foreach ($rows as $row) {
                    DB::table('guests')->where('id', $row->id)->update([
                        'ticket_code' => $this->generateCode(),
                    ]);
                }
            });

        if (! Schema::hasIndex('guests', self::INDEX)) {
            Schema::table('guests', function (Blueprint $table): void {
                $table->unique('ticket_code', self::INDEX);
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('guests', 'ticket_code')) {
            return;
        }

        $hasIndex = Schema::hasIndex('guests', self::INDEX);

        Schema::table('guests', function (Blueprint $table) use ($hasIndex): void {
            if ($hasIndex) {
                $table->dropUnique(self::INDEX);
            }

            $table->dropColumn('ticket_code');
        });
    }

    private function generateCode(): string
    {
        do {
            $code = '';

            for ($i = 0; $i < 8; $i++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
        } while (DB::table('guests')->where('ticket_code', $code)->exists());

        return $code;
    }
};
