<?php

namespace Tests\Feature;

use App\Dav\Provisioner;
use App\Models\Account;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WebSharingAndDirectoryTest extends TestCase
{
    use RefreshDatabase;

    private Account $alice;

    private Account $bob;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alice = app(Provisioner::class)->ensure('alice@company.test', 'Alice Jones');
        $this->bob = app(Provisioner::class)->ensure('bob@company.test', 'Bob Smith');
    }

    public function test_user_shares_and_unshares_their_calendar(): void
    {
        $this->actingAs($this->alice)->post(route('sharing.store'), ['calendar' => 'personal', 'email' => 'bob@company.test', 'access' => 'readwrite'])
            ->assertSessionHas('status', 'Shared with Bob Smith.');

        $this->actingAs($this->bob)->get(route('sharing.index'))->assertSee('Alice Jones')->assertSee('can edit');
        $this->actingAs($this->alice)->get(route('sharing.index'))->assertSee('bob@company.test')->assertSee('Can edit');

        $this->actingAs($this->alice)->delete(route('sharing.destroy'), ['calendar' => 'personal', 'email' => 'bob@company.test'])->assertSessionHas('status');
        $this->assertDatabaseMissing('calendarinstances', ['principaluri' => $this->bob->principalUri(), 'access' => 3]);
    }

    public function test_user_cannot_share_someone_elses_calendar_or_with_themselves(): void
    {
        $this->actingAs($this->alice)->post(route('sharing.store'), ['calendar' => 'missing', 'email' => 'bob@company.test', 'access' => 'read'])->assertNotFound();
        $this->actingAs($this->alice)->post(route('sharing.store'), ['calendar' => 'personal', 'email' => 'alice@company.test', 'access' => 'read'])->assertSessionHasErrors('email');
        $this->actingAs($this->alice)->post(route('sharing.store'), ['calendar' => 'personal', 'email' => 'ghost@company.test', 'access' => 'read'])->assertSessionHasErrors('email');
    }

    public function test_directory_search_and_hidden_accounts(): void
    {
        $this->bob->update(['department' => 'Sales', 'job_title' => 'Manager']);
        Account::factory()->create(['display_name' => 'Hidden Person', 'in_directory' => false]);

        $this->actingAs($this->alice)->get(route('directory'))->assertSee('Bob Smith')->assertDontSee('Hidden Person');
        $this->assertSame(['Bob Smith'], $this->actingAs($this->alice)->get(route('directory', ['q' => 'manager']))->viewData('people')->pluck('display_name')->all());
        $this->assertSame(['Bob Smith'], $this->actingAs($this->alice)->get(route('directory', ['department' => 'Sales']))->viewData('people')->pluck('display_name')->all());
    }

    public function test_profile_update_reaches_directory_but_not_protected_fields(): void
    {
        $this->actingAs($this->alice)->put(route('profile.update'), ['job_title' => 'Accountant', 'phone' => '+880 1700', 'department' => 'Hacked', 'is_admin' => 1])
            ->assertSessionHas('status');

        $this->alice->refresh();
        $this->assertSame('Accountant', $this->alice->job_title);
        $this->assertNull($this->alice->department);
        $this->assertFalse($this->alice->is_admin);
        $this->assertStringContainsString('TITLE:Accountant', DB::table('cards')->where('uri', 'account-'.$this->alice->id.'.vcf')->value('carddata'));
    }
}
