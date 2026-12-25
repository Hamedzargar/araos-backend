<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $used = array_flip(DB::table('inquiries')->pluck('request_code')->all());

            $ids = DB::table('inquiries')
                ->whereRaw("request_code !~ '^p-[0-9]{5}$'")
                ->pluck('id');

            foreach ($ids as $id) {
                do {
                    $code = 'p-'.str_pad((string) random_int(0, 99999), 5, '0', STR_PAD_LEFT);
                } while (isset($used[$code]));

                $used[$code] = true;

                DB::table('inquiries')->where('id', $id)->update(['request_code' => $code]);
            }
        });
    }

    public function down(): void
    {
        // Irreversible: old INQ-... codes are not recoverable.
    }
};
