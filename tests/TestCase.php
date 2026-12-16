<?php

namespace Tests;

use App\Services\Mail\InboxReader;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Fakes\FakeInboxReader;

abstract class TestCase extends BaseTestCase
{
    protected FakeInboxReader $inbox;

    protected function setUp(): void
    {
        parent::setUp();

        // Never reach a real mail server from the test suite.
        $this->inbox = new FakeInboxReader;
        $this->app->instance(InboxReader::class, $this->inbox);
    }
}
