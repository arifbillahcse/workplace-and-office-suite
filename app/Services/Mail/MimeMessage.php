<?php

namespace App\Services\Mail;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * A small, tolerant MIME parser for displaying messages: decoded headers,
 * the plain-text and HTML bodies, and attachment names. It also copes with
 * messages cut short (the inbox list only fetches the first few kilobytes).
 */
class MimeMessage
{
    public string $subject = '';

    public string $fromName = '';

    public string $fromEmail = '';

    public string $to = '';

    public ?CarbonImmutable $date = null;

    public ?string $text = null;

    public ?string $html = null;

    /** @var list<string> */
    public array $attachments = [];

    private const MaxDepth = 10;

    public static function parse(string $raw): self
    {
        $message = new self;
        [$headers, $body] = self::split($raw);

        $message->subject = self::header($headers, 'subject');
        $message->to = self::header($headers, 'to');
        [$message->fromName, $message->fromEmail] = self::address(self::header($headers, 'from'));

        try {
            $date = self::header($headers, 'date');
            $message->date = $date !== '' ? CarbonImmutable::parse(preg_replace('/\s*\([^)]*\)\s*$/', '', $date)) : null;
        } catch (Throwable) {
            $message->date = null;
        }

        $message->walk($headers, $body, 0);

        return $message;
    }

    /**
     * A one-line plain-text excerpt for the inbox list.
     */
    public function preview(int $length = 140): string
    {
        $source = $this->text ?? ($this->html !== null ? html_entity_decode(strip_tags(preg_replace('#<(style|script|head)\b[^>]*>.*?</\1>#is', ' ', $this->html)), ENT_QUOTES | ENT_HTML5, 'UTF-8') : '');
        $source = preg_replace('/^>.*$/m', '', $source);

        return mb_strimwidth(trim(preg_replace('/\s+/u', ' ', $source)), 0, $length, '…', 'UTF-8');
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function walk(array $headers, string $body, int $depth): void
    {
        [$type, $params] = self::contentType($headers['content-type'] ?? 'text/plain');
        $disposition = strtolower(trim(explode(';', $headers['content-disposition'] ?? '')[0]));

        if (str_starts_with($type, 'multipart/') && isset($params['boundary']) && $depth < self::MaxDepth) {
            foreach (self::parts($body, $params['boundary']) as $part) {
                [$partHeaders, $partBody] = self::split($part);
                $this->walk($partHeaders, $partBody, $depth + 1);
            }

            return;
        }

        $filename = self::filename($headers);

        if ($disposition === 'attachment' || ($filename !== null && ! in_array($type, ['text/plain', 'text/html'], true))) {
            $this->attachments[] = $filename ?? 'attachment';

            return;
        }

        if ($type === 'text/plain' && $this->text === null) {
            $this->text = self::decodeBody($body, $headers['content-transfer-encoding'] ?? '', $params['charset'] ?? 'utf-8');
        } elseif ($type === 'text/html' && $this->html === null) {
            $this->html = self::decodeBody($body, $headers['content-transfer-encoding'] ?? '', $params['charset'] ?? 'utf-8');
        } elseif ($type === 'message/rfc822' && $depth < self::MaxDepth) {
            $this->attachments[] = $filename ?? 'forwarded message';
        }
    }

    /**
     * @return array{0: array<string, string>, 1: string}
     */
    private static function split(string $raw): array
    {
        $raw = ltrim($raw, "\r\n");
        $parts = preg_split('/\r?\n\r?\n/', $raw, 2);
        $headerBlock = preg_replace('/\r?\n[ \t]+/', ' ', $parts[0]);
        $headers = [];

        foreach (preg_split('/\r?\n/', $headerBlock) as $line) {
            $colon = strpos($line, ':');
            if ($colon === false) {
                continue;
            }
            $name = strtolower(trim(substr($line, 0, $colon)));
            $headers[$name] ??= trim(substr($line, $colon + 1));
        }

        return [$headers, $parts[1] ?? ''];
    }

    /**
     * @param  array<string, string>  $headers
     */
    private static function header(array $headers, string $name): string
    {
        return self::decodeHeader($headers[$name] ?? '');
    }

    private static function decodeHeader(string $value): string
    {
        if (! str_contains($value, '=?')) {
            return self::toUtf8($value, 'utf-8');
        }

        // Adjacent encoded words are joined without the whitespace between them (RFC 2047).
        $value = preg_replace('/(\?=)\s+(=\?)/', '$1$2', $value);
        $decoded = @iconv_mime_decode($value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');

        return $decoded === false ? self::toUtf8($value, 'utf-8') : $decoded;
    }

    /**
     * @return array{0: string, 1: string} name, email
     */
    private static function address(string $value): array
    {
        if (preg_match('/^(.*)<([^>]+)>/', $value, $match)) {
            return [trim($match[1], " \t\""), trim($match[2])];
        }

        return ['', trim($value)];
    }

    /**
     * @return array{0: string, 1: array<string, string>}
     */
    private static function contentType(string $value): array
    {
        $pieces = explode(';', $value);
        $type = strtolower(trim(array_shift($pieces)));
        $params = [];

        foreach ($pieces as $piece) {
            if (str_contains($piece, '=')) {
                [$key, $val] = explode('=', $piece, 2);
                $params[strtolower(trim($key))] = trim(trim($val), '"');
            }
        }

        return [$type ?: 'text/plain', $params];
    }

    /**
     * @param  array<string, string>  $headers
     */
    private static function filename(array $headers): ?string
    {
        foreach (['content-disposition' => 'filename', 'content-type' => 'name'] as $header => $param) {
            if (isset($headers[$header]) && preg_match('/'.$param.'\*?=("?)([^";]+)\1/i', $headers[$header], $match)) {
                $name = $match[2];
                if (preg_match("/^([\w-]+)''(.+)$/", $name, $extended)) {
                    $name = self::toUtf8(rawurldecode($extended[2]), $extended[1]);
                }

                return self::decodeHeader($name);
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private static function parts(string $body, string $boundary): array
    {
        $chunks = preg_split('/^--'.preg_quote($boundary, '/').'(?:--)?[ \t]*\r?$\n?/m', $body);
        array_shift($chunks); // preamble

        return array_values(array_filter($chunks, fn (string $chunk) => trim($chunk) !== ''));
    }

    private static function decodeBody(string $body, string $encoding, string $charset): string
    {
        $decoded = match (strtolower(trim($encoding))) {
            'base64' => self::decodeBase64($body),
            'quoted-printable' => quoted_printable_decode($body),
            default => $body,
        };

        return self::toUtf8($decoded, $charset);
    }

    /**
     * Decodes base64, ignoring line breaks and a trailing partial group (truncated fetches).
     */
    private static function decodeBase64(string $body): string
    {
        $clean = preg_replace('/[^A-Za-z0-9+\/=]/', '', $body);

        return base64_decode(substr($clean, 0, intdiv(strlen($clean), 4) * 4)) ?: '';
    }

    private static function toUtf8(string $value, string $charset): string
    {
        $charset = strtolower(trim($charset)) ?: 'utf-8';

        if (! in_array($charset, ['utf-8', 'utf8', 'us-ascii'], true)) {
            try {
                $value = mb_convert_encoding($value, 'UTF-8', $charset);
            } catch (Throwable) {
                // Unknown charset: fall through and scrub as UTF-8.
            }
        }

        return mb_scrub($value, 'UTF-8');
    }
}
