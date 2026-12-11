<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Recompute from_md5 for redirects saved with a hash of the untrimmed "from".
     */
    public function up(): void
    {
        DB::table('redirects')->orderBy('id')->each(function ($redirect) {
            $fromMd5 = md5($redirect->from);

            if ($redirect->from_md5 === $fromMd5) {
                return;
            }

            // A working redirect for the same "from" already exists, so the broken one is redundant
            if (DB::table('redirects')->where('from_md5', $fromMd5)->exists()) {
                DB::table('redirects')->where('id', $redirect->id)->delete();

                return;
            }

            DB::table('redirects')->where('id', $redirect->id)->update(['from_md5' => $fromMd5]);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        //
    }
};
