<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * users.password_set_at: when the person chose a password themselves.
 *
 * Google and phone sign-ups get a random password nobody knows, so they had
 * no way to add one in the app ("change password" needs the current one).
 * Null now means "no password of your own yet", which is what the app's
 * Set password screen checks.
 *
 * Existing accounts: chosen, unless the account was created by Google or
 * phone sign-in (its first sign-in link is no later than a minute after the
 * account itself).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('password_set_at')->nullable()->after('password');
        });

        DB::table('users')->update(['password_set_at' => DB::raw('created_at')]);

        $socialOnly = DB::table('users')
            ->join('social_accounts', 'social_accounts.user_id', '=', 'users.id')
            ->select('users.id', 'users.created_at', DB::raw('MIN(social_accounts.created_at) as first_link'))
            ->groupBy('users.id', 'users.created_at')
            ->get()
            ->filter(fn ($u) => strtotime((string) $u->first_link) <= strtotime((string) $u->created_at) + 60)
            ->pluck('id');

        DB::table('users')->whereIn('id', $socialOnly)->update(['password_set_at' => null]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('password_set_at');
        });
    }
};
