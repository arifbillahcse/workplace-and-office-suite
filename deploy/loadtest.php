<?php

/**
 * Load test: simulates phones and desktop apps doing their normal sync cycle.
 *
 * Each "sync" is what iOS / DAVx5 / Thunderbird do on every poll:
 *   1. PROPFIND the calendar home (list calendars + change tags)
 *   2. sync-collection REPORT on the personal calendar
 *   3. PROPFIND the address book home
 *   4. sync-collection REPORT on the company directory
 *
 * Usage (run from any machine with PHP + curl, NOT the server itself if you can avoid it):
 *   php loadtest.php --url=https://groupware.company.com --users=users.txt --concurrency=20 --syncs=2000
 *
 * users.txt: one "email:password" per line (use a few real pilot accounts; logins are cached).
 * Rough sizing: 250 staff x 3 devices polling every 15 min is ~1 sync/second.
 */
$options = getopt('', ['url:', 'users:', 'concurrency::', 'syncs::', 'insecure']) + ['concurrency' => 20, 'syncs' => 1000];

if (empty($options['url']) || empty($options['users']) || ! is_readable($options['users'])) {
    fwrite(STDERR, "Usage: php loadtest.php --url=https://host --users=users.txt [--concurrency=20] [--syncs=1000] [--insecure]\n");
    exit(1);
}

$base = rtrim($options['url'], '/');
$users = array_values(array_filter(array_map(function (string $line) {
    $line = trim($line);

    return $line === '' || ! str_contains($line, ':') ? null : explode(':', $line, 2);
}, file($options['users']))));

$concurrency = max(1, (int) $options['concurrency']);
$totalSyncs = max(1, (int) $options['syncs']);

$steps = [
    ['home-calendars', 'PROPFIND', '/dav/calendars/{email}/', '1', '<?xml version="1.0"?><d:propfind xmlns:d="DAV:" xmlns:cs="http://calendarserver.org/ns/"><d:prop><d:displayname/><cs:getctag/><d:sync-token/><d:resourcetype/></d:prop></d:propfind>'],
    ['sync-calendar', 'REPORT', '/dav/calendars/{email}/personal/', '1', '<?xml version="1.0"?><d:sync-collection xmlns:d="DAV:"><d:sync-token/><d:sync-level>1</d:sync-level><d:prop><d:getetag/></d:prop></d:sync-collection>'],
    ['home-contacts', 'PROPFIND', '/dav/addressbooks/{email}/', '1', '<?xml version="1.0"?><d:propfind xmlns:d="DAV:" xmlns:cs="http://calendarserver.org/ns/"><d:prop><d:displayname/><cs:getctag/><d:sync-token/><d:resourcetype/></d:prop></d:propfind>'],
    ['sync-directory', 'REPORT', '/dav/addressbooks/{email}/directory/', '1', '<?xml version="1.0"?><d:sync-collection xmlns:d="DAV:"><d:sync-token/><d:sync-level>1</d:sync-level><d:prop><d:getetag/></d:prop></d:sync-collection>'],
];

$makeHandle = function (array $user, array $step) use ($base, $options) {
    [$email, $password] = $user;
    [, $method, $path, $depth, $body] = $step;

    $handle = curl_init($base.str_replace('{email}', rawurlencode($email), $path));
    curl_setopt_array($handle, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_USERPWD => $email.':'.$password,
        CURLOPT_HTTPHEADER => ['Depth: '.$depth, 'Content-Type: application/xml; charset=utf-8'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 60,
        CURLOPT_SSL_VERIFYPEER => ! isset($options['insecure']),
        CURLOPT_SSL_VERIFYHOST => isset($options['insecure']) ? 0 : 2,
    ]);

    return $handle;
};

$timings = [];
$errors = [];
$multi = curl_multi_init();
$running = [];
$started = 0;
$completedSyncs = 0;
$wallStart = microtime(true);

$launch = function (int $syncNumber, int $stepIndex) use (&$running, $multi, $users, $steps, $makeHandle) {
    $user = $users[$syncNumber % count($users)];
    $handle = $makeHandle($user, $steps[$stepIndex]);
    curl_multi_add_handle($multi, $handle);
    $running[(int) $handle] = ['sync' => $syncNumber, 'step' => $stepIndex, 'start' => microtime(true), 'handle' => $handle];
};

while ($started < min($concurrency, $totalSyncs)) {
    $launch($started++, 0);
}

do {
    curl_multi_exec($multi, $active);
    curl_multi_select($multi, 0.05);

    while ($info = curl_multi_info_read($multi)) {
        $handle = $info['handle'];
        $job = $running[(int) $handle];
        unset($running[(int) $handle]);

        $name = $steps[$job['step']][0];
        $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $timings[$name][] = (microtime(true) - $job['start']) * 1000;

        if ($status !== 207) {
            $errors[$name.' HTTP '.$status] = ($errors[$name.' HTTP '.$status] ?? 0) + 1;
        }

        curl_multi_remove_handle($multi, $handle);
        curl_close($handle);

        if (count($steps) > $job['step'] + 1) {
            $launch($job['sync'], $job['step'] + 1);
        } else {
            $completedSyncs++;

            if ($started < $totalSyncs) {
                $launch($started++, 0);
            }
        }
    }
} while ($running);

curl_multi_close($multi);
$elapsed = microtime(true) - $wallStart;

$percentile = function (array $values, float $p): float {
    sort($values);

    return $values[(int) min(count($values) - 1, floor($p * count($values)))];
};

printf("\n%d syncs (%d requests) by %d simulated devices in %.1fs\n", $completedSyncs, $completedSyncs * count($steps), $concurrency, $elapsed);
printf("Throughput: %.1f syncs/s, %.1f requests/s\n\n", $completedSyncs / $elapsed, $completedSyncs * count($steps) / $elapsed);
printf("%-16s %8s %8s %8s %8s\n", 'Request', 'p50 ms', 'p95 ms', 'p99 ms', 'max ms');

foreach ($timings as $name => $values) {
    printf("%-16s %8.0f %8.0f %8.0f %8.0f\n", $name, $percentile($values, .5), $percentile($values, .95), $percentile($values, .99), max($values));
}

echo $errors ? "\nErrors:\n".implode("\n", array_map(fn ($k, $v) => "  {$k}: {$v}", array_keys($errors), $errors))."\n" : "\nErrors: none\n";
exit($errors ? 1 : 0);
