<?php

namespace App\Services\Imap;

use RuntimeException;

/**
 * Verifies mailbox credentials against the cPanel (Dovecot) IMAP server.
 *
 * SAFETY: this class only ever sends CAPABILITY, LOGIN and LOGOUT.
 * It never SELECTs a mailbox, so it cannot read, move or delete mail.
 * No PHP imap extension is needed: it speaks the protocol over a TLS socket.
 */
class ImapAuthenticator
{
    public function __construct(
        private string $host,
        private int $port = 993,
        private string $encryption = 'ssl', // ssl (993) or tls (STARTTLS on 143)
        private bool $verifyPeer = true,
        private int $timeout = 10,
    ) {}

    public static function fromConfig(): self
    {
        $c = config('groupware.imap');

        return new self($c['host'], (int) $c['port'], $c['encryption'], (bool) $c['verify_peer'], (int) $c['timeout']);
    }

    /**
     * @return bool true if the server accepted the credentials
     *
     * @throws RuntimeException on connection/protocol failure (not on bad password)
     */
    public function check(string $username, string $password): bool
    {
        // Reject control characters to prevent IMAP command injection.
        if ($username === '' || $password === '' || preg_match('/[\x00-\x1F\x7F]/', $username.$password)) {
            return false;
        }

        $stream = $this->connect();

        try {
            $this->expectGreeting($stream);

            if ($this->encryption === 'tls') {
                $this->command($stream, 'A0', 'STARTTLS');
                if (! stream_socket_enable_crypto($stream, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                    throw new RuntimeException('STARTTLS negotiation failed');
                }
            }

            [$ok] = $this->command($stream, 'A1', 'LOGIN '.$this->quote($username).' '.$this->quote($password));

            if ($ok) {
                $this->command($stream, 'A2', 'LOGOUT');
            }

            return $ok;
        } finally {
            fclose($stream);
        }
    }

    /** @return resource */
    private function connect()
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

    private function expectGreeting($stream): void
    {
        $line = fgets($stream);
        if ($line === false || ! str_starts_with($line, '* OK')) {
            throw new RuntimeException('Unexpected IMAP greeting');
        }
    }

    /** @return array{0: bool, 1: string} */
    private function command($stream, string $tag, string $cmd): array
    {
        fwrite($stream, "{$tag} {$cmd}\r\n");

        while (($line = fgets($stream)) !== false) {
            if (str_starts_with($line, $tag.' ')) {
                return [str_starts_with($line, "{$tag} OK"), trim($line)];
            }
        }

        throw new RuntimeException('IMAP connection closed or timed out');
    }

    private function quote(string $value): string
    {
        return '"'.addcslashes($value, '"\\').'"';
    }
}
