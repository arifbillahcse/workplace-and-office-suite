<?php

namespace App\Dav;

use App\Models\Account;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creates an account with its DAV principal, a default calendar and a default address book.
 * Safe to call repeatedly: existing accounts and collections are left untouched.
 */
class Provisioner
{
    public function ensure(string $email, ?string $displayName = null): Account
    {
        $email = strtolower(trim($email));

        return DB::transaction(function () use ($email, $displayName): Account {
            $account = Account::firstOrCreate(
                ['email' => $email],
                ['display_name' => $displayName ?: $this->nameFromEmail($email)],
            );

            $uri = $account->principalUri();

            if (DB::table('principals')->where('uri', $uri)->exists()) {
                return $account;
            }

            DB::table('principals')->insert(['uri' => $uri, 'email' => $email, 'displayname' => $account->display_name]);

            $calendarId = DB::table('calendars')->insertGetId(['synctoken' => 1, 'components' => 'VEVENT,VTODO']);
            DB::table('calendarinstances')->insert([
                'calendarid' => $calendarId,
                'principaluri' => $uri,
                'access' => 1,
                'displayname' => 'Personal',
                'uri' => 'personal',
                'calendarorder' => 0,
                'calendarcolor' => '#2563eb',
                'timezone' => null,
                'transparent' => 0,
            ]);

            DB::table('addressbooks')->insert([
                'principaluri' => $uri,
                'displayname' => 'Contacts',
                'uri' => 'contacts',
                'synctoken' => 1,
            ]);

            return $account;
        });
    }

    /**
     * Turn "john.smith@company.com" into "John Smith".
     */
    private function nameFromEmail(string $email): string
    {
        return Str::of(Str::before($email, '@'))->replace(['.', '_', '-'], ' ')->title()->toString();
    }
}
