<?php

namespace App\Services\Accounts;

use App\Dav\Provisioner;

/**
 * Creates accounts from a CSV file: email[,name,department,title,phone].
 */
class AccountImporter
{
    public function __construct(private Provisioner $provisioner) {}

    /**
     * @return array{created: int, skipped: int, invalid: array<int, string>}
     */
    public function import(string $path): array
    {
        $handle = fopen($path, 'r');
        $result = ['created' => 0, 'skipped' => 0, 'invalid' => []];

        while (($row = fgetcsv($handle, escape: '')) !== false) {
            $email = strtolower(trim((string) ($row[0] ?? '')));

            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                if ($email !== '' && $email !== 'email') {
                    $result['invalid'][] = $email;
                }
                $result['skipped']++;

                continue;
            }

            $account = $this->provisioner->ensure($email, trim((string) ($row[1] ?? '')) ?: null);
            $wasCreated = $account->wasRecentlyCreated;

            $details = array_filter([
                'department' => trim((string) ($row[2] ?? '')),
                'job_title' => trim((string) ($row[3] ?? '')),
                'phone' => trim((string) ($row[4] ?? '')),
            ]);

            if ($details) {
                $account->update($details);
            }

            $wasCreated ? $result['created']++ : $result['skipped']++;
        }

        fclose($handle);

        return $result;
    }
}
