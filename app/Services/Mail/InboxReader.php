<?php

namespace App\Services\Mail;

use Carbon\CarbonImmutable;
use RuntimeException;

/**
 * Reads a user's INBOX over IMAP for the portal's "Recent mail" page.
 *
 * SAFETY: read-only by construction. The mailbox is opened with EXAMINE (the
 * IMAP read-only open), bodies are fetched with BODY.PEEK (which does not set
 * \Seen), and send() refuses any command outside a fixed allowlist, so this
 * class cannot delete, move, flag or mark mail as read.
 */
class InboxReader
{
    /** Commands this class may send. Anything else is refused before it reaches the server. */
    private const AllowedCommands = ['CAPABILITY', 'STARTTLS', 'LOGIN', 'EXAMINE', 'STATUS', 'FETCH', 'UID', 'LOGOUT'];

    private const MaxLiteralBytes = 26_214_400; // 25 MB

    /** @var resource|null */
    private $stream = null;

    private int $tag = 0;

    public function __construct(
        private string $host,
        private int $port = 993,
        private string $encryption = 'ssl',
        private bool $verifyPeer = true,
        private int $timeout = 10,
    ) {}

    public static function fromConfig(): self
    {
        $c = config('groupware.imap');

        return new self($c['host'], (int) $c['port'], $c['encryption'], (bool) $c['verify_peer'], (int) $c['timeout']);
    }

    /**
     * The newest messages in the inbox, newest first.
     *
     * @return list<array{uid: int, seen: bool, size: int, subject: string, from_name: string, from_email: string, date: ?CarbonImmutable, preview: string, has_attachments: bool}>
     *
     * @throws MailboxLoginFailed|RuntimeException
     */
    public function recent(string $email, string $password, int $limit = 30): array
    {
        return $this->session($email, $password, function () use ($limit): array {
            $exists = $this->examineInbox();

            if ($exists === 0) {
                return [];
            }

            $first = max(1, $exists - $limit + 1);
            $responses = $this->send("FETCH {$first}:{$exists} (UID FLAGS RFC822.SIZE BODY.PEEK[HEADER.FIELDS (FROM SUBJECT DATE CONTENT-TYPE CONTENT-TRANSFER-ENCODING)] BODY.PEEK[TEXT]<0.8192>)");
            $messages = [];

            foreach ($responses as $response) {
                $data = $this->fetchData($response);
                if ($data === null || ! isset($data['UID'])) {
                    continue;
                }

                $parsed = MimeMessage::parse(rtrim($this->stringItem($data, 'BODY[HEADER.FIELDS')).str_repeat("\r\n", 2).$this->stringItem($data, 'BODY[TEXT]'));
                $messages[] = [
                    'uid' => (int) $data['UID'],
                    'seen' => in_array('\\Seen', (array) ($data['FLAGS'] ?? []), true),
                    'size' => (int) ($data['RFC822.SIZE'] ?? 0),
                    'subject' => $parsed->subject,
                    'from_name' => $parsed->fromName,
                    'from_email' => $parsed->fromEmail,
                    'date' => $parsed->date,
                    'preview' => $parsed->preview(),
                    'has_attachments' => str_contains(strtolower($this->stringItem($data, 'BODY[HEADER.FIELDS')), 'multipart/mixed'),
                ];
            }

            usort($messages, fn (array $a, array $b) => $b['uid'] <=> $a['uid']);

            return $messages;
        });
    }

    /**
     * One message, or null when it no longer exists or is larger than $maxBytes.
     *
     * @return array{uid: int, seen: bool, size: int, too_large: bool, message: ?MimeMessage}|null
     *
     * @throws MailboxLoginFailed|RuntimeException
     */
    public function message(string $email, string $password, int $uid, int $maxBytes): ?array
    {
        return $this->session($email, $password, function () use ($uid, $maxBytes): ?array {
            $this->examineInbox();
            $meta = $this->firstFetch($this->send("UID FETCH {$uid} (UID FLAGS RFC822.SIZE)"));

            if ($meta === null) {
                return null;
            }

            $size = (int) ($meta['RFC822.SIZE'] ?? 0);
            $result = ['uid' => $uid, 'seen' => in_array('\\Seen', (array) ($meta['FLAGS'] ?? []), true), 'size' => $size, 'too_large' => $size > $maxBytes, 'message' => null];

            if (! $result['too_large']) {
                $body = $this->firstFetch($this->send("UID FETCH {$uid} (BODY.PEEK[])"));
                $result['message'] = MimeMessage::parse($this->stringItem($body ?? [], 'BODY[]'));
            }

            return $result;
        });
    }

    /**
     * @throws MailboxLoginFailed|RuntimeException
     */
    public function unseenCount(string $email, string $password): int
    {
        return $this->session($email, $password, function (): int {
            foreach ($this->send('STATUS INBOX (UNSEEN)') as $response) {
                if (preg_match('/^STATUS .*\(.*UNSEEN (\d+)/i', $response['line'], $match)) {
                    return (int) $match[1];
                }
            }

            return 0;
        });
    }

    /**
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    private function session(string $email, string $password, callable $work): mixed
    {
        if ($email === '' || $password === '' || preg_match('/[\x00-\x1F\x7F]/', $email.$password)) {
            throw new MailboxLoginFailed('Invalid credentials');
        }

        $this->stream = $this->openStream();
        $this->tag = 0;

        try {
            $greeting = fgets($this->stream);
            if ($greeting === false || ! str_starts_with($greeting, '* OK')) {
                throw new RuntimeException('Unexpected IMAP greeting');
            }

            if ($this->encryption === 'tls') {
                $this->send('STARTTLS');
                if (! stream_socket_enable_crypto($this->stream, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                    throw new RuntimeException('STARTTLS negotiation failed');
                }
            }

            try {
                $this->send('LOGIN '.$this->quote($email).' '.$this->quote($password));
            } catch (ImapCommandFailed) {
                throw new MailboxLoginFailed('The mail server rejected the password');
            }

            $result = $work();

            try {
                $this->send('LOGOUT');
            } catch (RuntimeException) {
                // The work is done; a failed goodbye does not matter.
            }

            return $result;
        } finally {
            if (is_resource($this->stream)) {
                fclose($this->stream);
            }
            $this->stream = null;
        }
    }

    /**
     * Opens INBOX read-only and returns the number of messages in it.
     */
    private function examineInbox(): int
    {
        foreach ($this->send('EXAMINE INBOX') as $response) {
            if (preg_match('/^(\d+) EXISTS/i', $response['line'], $match)) {
                return (int) $match[1];
            }
        }

        return 0;
    }

    /**
     * Sends one command and returns its untagged responses.
     *
     * @return list<array{line: string, literals: list<string>}>
     */
    private function send(string $command): array
    {
        $verb = strtoupper(strtok($command, ' '));
        if (! in_array($verb, self::AllowedCommands, true) || ($verb === 'UID' && ! preg_match('/^UID FETCH /i', $command))) {
            throw new RuntimeException("Refusing to send IMAP command {$verb}");
        }
        if (preg_match('/^(UID )?FETCH /i', $command) && preg_match('/BODY\[|RFC822(?!\.SIZE)/i', $command)) {
            throw new RuntimeException('Bodies may only be fetched with BODY.PEEK');
        }

        $tag = 'R'.(++$this->tag);
        fwrite($this->stream, "{$tag} {$command}\r\n");
        $responses = [];

        while (true) {
            $response = $this->readResponse();

            if (str_starts_with($response['line'], $tag.' ')) {
                if (! preg_match('/^'.$tag.' OK/i', $response['line'])) {
                    throw new ImapCommandFailed(trim($response['line']));
                }

                return $responses;
            }

            if (str_starts_with($response['line'], '* ')) {
                $responses[] = ['line' => substr($response['line'], 2), 'literals' => $response['literals']];
            }
        }
    }

    /**
     * Reads one response line, pulling in any {n} literals it announces.
     * Each literal is replaced in the line by a \0<index>\0 marker.
     *
     * @return array{line: string, literals: list<string>}
     */
    private function readResponse(): array
    {
        $line = '';
        $literals = [];

        while (true) {
            $chunk = fgets($this->stream);
            if ($chunk === false) {
                throw new RuntimeException('IMAP connection closed or timed out');
            }

            if (preg_match('/\{(\d+)\}\r?\n$/', $chunk, $match)) {
                $length = (int) $match[1];
                if ($length > self::MaxLiteralBytes) {
                    throw new RuntimeException('IMAP literal too large');
                }

                $data = '';
                while (strlen($data) < $length) {
                    $piece = fread($this->stream, $length - strlen($data));
                    if ($piece === false || $piece === '') {
                        throw new RuntimeException('IMAP connection closed while reading a literal');
                    }
                    $data .= $piece;
                }

                $line .= substr($chunk, 0, -strlen($match[0]))."\0".count($literals)."\0";
                $literals[] = $data;

                continue;
            }

            return ['line' => $line.rtrim($chunk, "\r\n"), 'literals' => $literals];
        }
    }

    /**
     * @param  list<array{line: string, literals: list<string>}>  $responses
     * @return array<string, mixed>|null
     */
    private function firstFetch(array $responses): ?array
    {
        foreach ($responses as $response) {
            if (($data = $this->fetchData($response)) !== null) {
                return $data;
            }
        }

        return null;
    }

    /**
     * Turns "<n> FETCH (KEY value KEY value ...)" into [KEY => value].
     *
     * @param  array{line: string, literals: list<string>}  $response
     * @return array<string, mixed>|null
     */
    private function fetchData(array $response): ?array
    {
        if (! preg_match('/^\d+ FETCH \(/i', $response['line'], $match)) {
            return null;
        }

        $position = strlen($match[0]) - 1;
        $list = $this->parseValue($response['line'], $position, $response['literals']);
        $data = [];

        for ($i = 0; $i + 1 < count($list); $i += 2) {
            $data[strtoupper((string) $list[$i])] = $list[$i + 1];
        }

        return $data;
    }

    /**
     * @param  list<string>  $literals
     */
    private function parseValue(string $line, int &$position, array $literals): mixed
    {
        while (($line[$position] ?? '') === ' ') {
            $position++;
        }

        $char = $line[$position] ?? '';

        if ($char === '(') {
            $position++;
            $items = [];
            while ($position < strlen($line) && $line[$position] !== ')') {
                $items[] = $this->parseValue($line, $position, $literals);
                while (($line[$position] ?? '') === ' ') {
                    $position++;
                }
            }
            $position++;

            return $items;
        }

        if ($char === "\0") {
            $end = strpos($line, "\0", $position + 1);
            $index = (int) substr($line, $position + 1, $end - $position - 1);
            $position = $end + 1;

            return $literals[$index] ?? '';
        }

        if ($char === '"') {
            $value = '';
            $position++;
            while ($position < strlen($line) && $line[$position] !== '"') {
                if ($line[$position] === '\\') {
                    $position++;
                }
                $value .= $line[$position++] ?? '';
            }
            $position++;

            return $value;
        }

        // Atom, which may contain a [section] with spaces and parentheses, e.g. BODY[HEADER.FIELDS (FROM)]<0>.
        $value = '';
        $depth = 0;
        while ($position < strlen($line)) {
            $c = $line[$position];
            if ($depth === 0 && ($c === ' ' || $c === ')' || $c === '(')) {
                break;
            }
            $depth += $c === '[' ? 1 : ($c === ']' ? -1 : 0);
            $value .= $c;
            $position++;
        }

        return strtoupper($value) === 'NIL' ? null : $value;
    }

    /**
     * The string value of the first item whose name starts with $prefix (BODY[TEXT]<0> etc.).
     *
     * @param  array<string, mixed>  $data
     */
    private function stringItem(array $data, string $prefix): string
    {
        foreach ($data as $key => $value) {
            if (str_starts_with($key, strtoupper($prefix)) && is_string($value)) {
                return $value;
            }
        }

        return '';
    }

    /**
     * @return resource
     */
    protected function openStream()
    {
        $scheme = $this->encryption === 'ssl' ? 'ssl' : 'tcp';
        $context = stream_context_create(['ssl' => [
            'verify_peer' => $this->verifyPeer,
            'verify_peer_name' => $this->verifyPeer,
            'SNI_enabled' => true,
            'peer_name' => $this->host,
        ]]);

        $stream = @stream_socket_client("{$scheme}://{$this->host}:{$this->port}", $errno, $errstr, $this->timeout, STREAM_CLIENT_CONNECT, $context);

        if (! $stream) {
            throw new RuntimeException("IMAP connect failed: {$errstr} ({$errno})");
        }
        stream_set_timeout($stream, $this->timeout);

        return $stream;
    }

    private function quote(string $value): string
    {
        return '"'.addcslashes($value, '"\\').'"';
    }
}
