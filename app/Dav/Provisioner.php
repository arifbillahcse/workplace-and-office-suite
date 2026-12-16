<?php

namespace App\Dav;

use Illuminate\Support\Facades\DB;

/**
 * On first successful login, create the user's principal,
 * a default calendar and a default address book.
 */
class Provisioner
{
    public function ensure(string $email): void
    {
        $uri = 'principals/'.$email;

        if (DB::table('principals')->where('uri', $uri)->exists()) {
            return;
        }

        DB::transaction(function () use ($uri, $email) {
            DB::table('principals')->insert(['uri' => $uri, 'email' => $email, 'displayname' => $email]);

            $calendarId = DB::table('calendars')->insertGetId(['synctoken' => 1, 'components' => 'VEVENT,VTODO']);
            DB::table('calendarinstances')->insert([
                'calendarid' => $calendarId,
                'principaluri' => $uri,
                'access' => 1, // owner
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
        });
    }
}
