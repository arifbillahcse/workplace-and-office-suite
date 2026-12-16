<?php

namespace Tests\Feature;

use App\Dav\Provisioner;
use App\Models\Account;
use App\Services\Imap\ImapAuthenticator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesDavRequests;
use Tests\Fakes\FakeImapAuthenticator;
use Tests\TestCase;

class CompanyDirectoryTest extends TestCase
{
    use MakesDavRequests, RefreshDatabase;

    private const DIRECTORY = '/dav/addressbooks/alice@company.test/directory/';

    private Account $bob;

    protected function setUp(): void
    {
        parent::setUp();

        config(['groupware.company_name' => 'Acme']);
        $this->app->instance(ImapAuthenticator::class, new FakeImapAuthenticator(['alice@company.test' => 'pw']));

        app(Provisioner::class)->ensure('alice@company.test', 'Alice Jones');
        $this->bob = app(Provisioner::class)->ensure('bob@company.test', 'Bob Smith');
        $this->bob->update(['department' => 'Sales', 'job_title' => 'Manager', 'phone' => '+1 555 0100']);
    }

    private function directoryListing(): string
    {
        return $this->dav('PROPFIND', self::DIRECTORY, 'alice@company.test', 'pw', headers: ['Depth' => '1'])->assertStatus(207)->getContent();
    }

    private function ctag(): string
    {
        $xml = $this->dav('PROPFIND', self::DIRECTORY, 'alice@company.test', 'pw',
            '<?xml version="1.0"?><d:propfind xmlns:d="DAV:" xmlns:cs="http://calendarserver.org/ns/"><d:prop><cs:getctag/></d:prop></d:propfind>',
            ['Depth' => '0', 'Content-Type' => 'application/xml'])->getContent();

        preg_match('#<cs:getctag>(.*?)</cs:getctag>#', $xml, $match);

        return $match[1];
    }

    public function test_every_user_sees_colleagues_in_the_company_directory(): void
    {
        $home = $this->dav('PROPFIND', '/dav/addressbooks/alice@company.test/', 'alice@company.test', 'pw', headers: ['Depth' => '1'])->getContent();
        $this->assertStringContainsString(self::DIRECTORY, $home);

        $card = $this->dav('GET', self::DIRECTORY.'account-'.$this->bob->id.'.vcf', 'alice@company.test', 'pw')->assertOk()->getContent();

        $this->assertStringContainsString('FN:Bob Smith', $card);
        $this->assertStringContainsString('ORG:Acme;Sales', $card);
        $this->assertStringContainsString('TITLE:Manager', $card);
        $this->assertStringContainsString('bob@company.test', $card);
        $this->assertStringContainsString('VERSION:3.0', $card);
    }

    public function test_users_cannot_modify_the_directory(): void
    {
        $vcf = "BEGIN:VCARD\r\nVERSION:3.0\r\nUID:x\r\nFN:Fake\r\nEND:VCARD\r\n";
        $card = self::DIRECTORY.'account-'.$this->bob->id.'.vcf';

        $this->dav('PUT', self::DIRECTORY.'fake.vcf', 'alice@company.test', 'pw', $vcf, ['Content-Type' => 'text/vcard'])->assertStatus(403);
        $this->dav('PUT', $card, 'alice@company.test', 'pw', $vcf, ['Content-Type' => 'text/vcard'])->assertStatus(403);
        $this->dav('DELETE', $card, 'alice@company.test', 'pw')->assertStatus(403);
    }

    public function test_changes_update_the_directory_and_its_sync_tag(): void
    {
        $before = $this->ctag();

        $this->artisan('groupware:accounts:update', ['email' => 'bob@company.test', '--title' => 'Director'])->assertSuccessful();

        $this->assertNotSame($before, $this->ctag());
        $this->assertStringContainsString('TITLE:Director', $this->dav('GET', self::DIRECTORY.'account-'.$this->bob->id.'.vcf', 'alice@company.test', 'pw')->getContent());
    }

    public function test_disabled_and_hidden_accounts_leave_the_directory(): void
    {
        $this->bob->disable();
        $this->assertStringNotContainsString('account-'.$this->bob->id.'.vcf', $this->directoryListing());

        $this->bob->enable();
        $this->assertStringContainsString('account-'.$this->bob->id.'.vcf', $this->directoryListing());

        $this->artisan('groupware:accounts:update', ['email' => 'bob@company.test', '--hide' => true])->assertSuccessful();
        $this->assertStringNotContainsString('account-'.$this->bob->id.'.vcf', $this->directoryListing());
    }

    public function test_sync_command_removes_cards_of_deleted_accounts(): void
    {
        $id = $this->bob->id;
        Account::withoutEvents(fn () => $this->bob->delete());
        $this->assertStringContainsString('account-'.$id.'.vcf', $this->directoryListing());

        $this->artisan('groupware:directory:sync')->expectsOutputToContain('1 stale card(s) removed')->assertSuccessful();

        $this->assertStringNotContainsString('account-'.$id.'.vcf', $this->directoryListing());
    }

    public function test_clients_receive_only_changes_through_incremental_sync(): void
    {
        $report = fn (string $token) => $this->dav('REPORT', self::DIRECTORY, 'alice@company.test', 'pw',
            '<?xml version="1.0"?><d:sync-collection xmlns:d="DAV:"><d:sync-token>'.$token.'</d:sync-token><d:sync-level>1</d:sync-level><d:prop><d:getetag/></d:prop></d:sync-collection>',
            ['Content-Type' => 'application/xml'])->assertStatus(207)->getContent();

        $initial = $report('');
        $this->assertStringContainsString('account-'.$this->bob->id.'.vcf', $initial);
        preg_match('#<d:sync-token>(.*?)</d:sync-token>#', $initial, $token);

        $carol = app(Provisioner::class)->ensure('carol@company.test');
        $changes = $report($token[1]);

        $this->assertStringContainsString('account-'.$carol->id.'.vcf', $changes);
        $this->assertStringNotContainsString('account-'.$this->bob->id.'.vcf', $changes);
    }
}
