<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The Civil Aviation number moves from its own setting, `civilAviationNo` (always printed), to `licences` beside the IATA
 * number, each with a switch (docs/licence-numbers.md). Switched on when there is a number, so every invoice, brochure
 * and the website print it as before; IATA starts empty and off. A `licences` setting already saved is left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        $old = DB::table('site_settings')->where('key', 'civilAviationNo')->first();
        // A new database has nothing to move: the content seed writes `licences` itself.
        if ($old === null) {
            return;
        }
        $number = json_decode((string) $old->value, true);
        $number = is_string($number) && trim($number) !== '' ? trim($number) : null;

        if (! DB::table('site_settings')->where('key', 'licences')->exists()) {
            DB::table('site_settings')->insert([
                'key' => 'licences',
                'value' => json_encode([
                    'civilAviation' => ['number' => $number, 'enabled' => $number !== null],
                    'iata' => ['number' => null, 'enabled' => false],
                ]),
                'updated_by_staff_id' => $old->updated_by_staff_id ?? null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        DB::table('site_settings')->where('key', 'civilAviationNo')->delete();
    }

    public function down(): void
    {
        $licences = DB::table('site_settings')->where('key', 'licences')->first();
        $value = $licences === null ? null : json_decode((string) $licences->value, true);
        $number = $value['civilAviation']['number'] ?? null;

        if ($number !== null && ! DB::table('site_settings')->where('key', 'civilAviationNo')->exists()) {
            DB::table('site_settings')->insert([
                'key' => 'civilAviationNo',
                'value' => json_encode($number),
                'updated_by_staff_id' => $licences->updated_by_staff_id ?? null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        DB::table('site_settings')->where('key', 'licences')->delete();
    }
};
