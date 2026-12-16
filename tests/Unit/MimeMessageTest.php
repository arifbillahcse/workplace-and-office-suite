<?php

namespace Tests\Unit;

use App\Services\Mail\MimeMessage;
use PHPUnit\Framework\TestCase;

class MimeMessageTest extends TestCase
{
    public function test_multipart_message_with_encoded_headers_and_attachment(): void
    {
        $raw = implode("\r\n", [
            'From: =?UTF-8?B?QXNtYSBBa3Rlcg==?= <asma@company.test>',
            'To: team@company.test',
            'Subject: =?UTF-8?Q?Caf=C3=A9_menu?=',
            '  =?UTF-8?Q?_for_Friday?=',
            'Date: Wed, 16 Dec 2026 09:30:00 +0600 (BDT)',
            'Content-Type: multipart/mixed; boundary="outer"',
            '',
            'preamble',
            '--outer',
            'Content-Type: multipart/alternative; boundary=inner',
            '',
            '--inner',
            'Content-Type: text/plain; charset=ISO-8859-1',
            'Content-Transfer-Encoding: quoted-printable',
            '',
            'Caf=E9 opens at 9.=',
            ' See you there.',
            '--inner',
            'Content-Type: text/html; charset=utf-8',
            'Content-Transfer-Encoding: base64',
            '',
            base64_encode('<p>Café opens at 9.</p>'),
            '--inner--',
            '--outer',
            'Content-Type: application/pdf; name="menu.pdf"',
            'Content-Disposition: attachment; filename="menu.pdf"',
            'Content-Transfer-Encoding: base64',
            '',
            'JVBERi0=',
            '--outer--',
        ]);

        $message = MimeMessage::parse($raw);

        $this->assertSame('Café menu for Friday', $message->subject);
        $this->assertSame(['Asma Akter', 'asma@company.test'], [$message->fromName, $message->fromEmail]);
        $this->assertSame('2026-12-16 03:30', $message->date->utc()->format('Y-m-d H:i'));
        $this->assertSame('Café opens at 9. See you there.', trim($message->text));
        $this->assertSame('<p>Café opens at 9.</p>', $message->html);
        $this->assertSame(['menu.pdf'], $message->attachments);
        $this->assertSame('Café opens at 9. See you there.', $message->preview());
    }

    public function test_truncated_html_only_message_still_gives_a_preview(): void
    {
        $raw = "From: news@shop.test\r\nSubject: Sale\r\nContent-Type: text/html; charset=utf-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            .substr(chunk_split(base64_encode('<style>p{color:red}</style><p>Everything &amp; more is 50% off this week only</p>')), 0, 70);

        $message = MimeMessage::parse($raw);

        $this->assertSame('news@shop.test', $message->fromEmail);
        $this->assertStringStartsWith('Everything & more', $message->preview());
        $this->assertStringNotContainsString('color', $message->preview());
    }
}
