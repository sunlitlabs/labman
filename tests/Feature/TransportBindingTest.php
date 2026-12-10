<?php

namespace Tests\Feature;

use App\Scripts\SshTransport;
use App\Scripts\Transport;
use Tests\TestCase;

class TransportBindingTest extends TestCase
{
    public function test_the_real_app_resolves_ssh_as_the_transport(): void
    {
        $this->assertInstanceOf(SshTransport::class, app(Transport::class));
    }
}
