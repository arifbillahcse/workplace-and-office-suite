<?php

namespace Tests\Unit;

use App\Services\Mail\InboxReader;
use App\Services\Mail\MailboxLoginFailed;
use PHPUnit\Framework\TestCase;

class InboxReaderTest extends TestCase
{
    /**
     * A reader wired to a socket pair: the "server" side is pre-loaded with a scripted conversation.
     *
     * @return array{0: InboxReader, 1: resource}
     */
    private function reader(string $script): array
    {
        [$client, $server] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        fwrite($server, $script);

        $reader = new class('fake', $client) extends InboxReader
        {
            public function __construct(string $host, private mixed $client)
            {
                parent::__construct($host);
            }

            protected function openStream()
            {
                return $this->client;
            }
        };

        return [$reader, $server];
    }

    private function sentCommands($server): string
    {
        stream_set_blocking($server, false);

        return (string) stream_get_contents($server);
    }

    public function test_recent_reads_read_only_and_parses_literals(): void
    {
        $header1 = "From: Bob <bob@company.test>\r\nSubject: First\r\nDate: Tue, 15 Dec 2026 08:00:00 +0000\r\n\r\n";
        $header2 = "From: \"Asma (HR)\" <asma@company.test>\r\nSubject: Second\r\nContent-Type: multipart/mixed; boundary=b\r\n\r\n";
        $text2 = "--b\r\nContent-Type: text/plain\r\n\r\nPolicy attached\r\n--b\r\nContent-Disposition: attachment; filename=a.pdf\r\n\r\nx\r\n--b--\r\n";

        [$reader, $server] = $this->reader(
            "* OK Dovecot ready\r\n"
            ."R1 OK Logged in\r\n"
            ."* 2 EXISTS\r\n* OK [READ-ONLY]\r\nR2 OK [READ-ONLY] Examine completed\r\n"
            .'* 1 FETCH (UID 41 FLAGS (\Seen) RFC822.SIZE 900 BODY[HEADER.FIELDS (FROM SUBJECT DATE CONTENT-TYPE CONTENT-TRANSFER-ENCODING)] {'.strlen($header1)."}\r\n{$header1} BODY[TEXT]<0> \"Hello there\")\r\n"
            .'* 2 FETCH (UID 42 FLAGS () RFC822.SIZE 1200 BODY[HEADER.FIELDS (FROM SUBJECT DATE CONTENT-TYPE CONTENT-TRANSFER-ENCODING)] {'.strlen($header2)."}\r\n{$header2} BODY[TEXT]<0> {".strlen($text2)."}\r\n{$text2})\r\n"
            ."R3 OK Fetch completed\r\n"
            ."* BYE\r\nR4 OK Logout completed\r\n"
        );

        $messages = $reader->recent('alice@company.test', 'p"w\\', 30);
        $sent = $this->sentCommands($server);

        $this->assertSame([42, 41], array_column($messages, 'uid'));
        $this->assertSame(['Second', 'Asma (HR)', 'asma@company.test', false, true], [$messages[0]['subject'], $messages[0]['from_name'], $messages[0]['from_email'], $messages[0]['seen'], $messages[0]['has_attachments']]);
        $this->assertSame('Policy attached', $messages[0]['preview']);
        $this->assertSame(['First', true, 'Hello there'], [$messages[1]['subject'], $messages[1]['seen'], $messages[1]['preview']]);

        $this->assertStringContainsString("R1 LOGIN \"alice@company.test\" \"p\\\"w\\\\\"\r\n", $sent);
        $this->assertStringContainsString("R2 EXAMINE INBOX\r\n", $sent);
        $this->assertStringContainsString('R3 FETCH 1:2 (UID FLAGS RFC822.SIZE BODY.PEEK[', $sent);
        $this->assertStringNotContainsString('SELECT', $sent);
        $this->assertStringNotContainsString('STORE', $sent);
    }

    public function test_rejected_password_raises_login_failed(): void
    {
        [$reader, $server] = $this->reader("* OK ready\r\nR1 NO [AUTHENTICATIONFAILED] Authentication failed.\r\n");

        $this->expectException(MailboxLoginFailed::class);
        $reader->unseenCount('alice@company.test', 'wrong');
    }

    public function test_large_message_is_not_downloaded(): void
    {
        [$reader, $server] = $this->reader("* OK ready\r\nR1 OK\r\n* 1 EXISTS\r\nR2 OK\r\n* 1 FETCH (UID 9 FLAGS (\Seen) RFC822.SIZE 50000000)\r\nR3 OK\r\nR4 OK\r\n");

        $result = $reader->message('alice@company.test', 'pw', 9, 10 * 1024 * 1024);

        $this->assertTrue($result['too_large']);
        $this->assertNull($result['message']);
        $this->assertStringNotContainsString('BODY.PEEK[]', $this->sentCommands($server));
    }

    public function test_unread_count_uses_status_without_opening_the_mailbox(): void
    {
        [$reader, $server] = $this->reader("* OK ready\r\nR1 OK\r\n* STATUS \"INBOX\" (UNSEEN 5)\r\nR2 OK\r\nR3 OK\r\n");

        $this->assertSame(5, $reader->unseenCount('alice@company.test', 'pw'));
        $this->assertStringContainsString("R2 STATUS INBOX (UNSEEN)\r\n", $this->sentCommands($server));
    }
}
