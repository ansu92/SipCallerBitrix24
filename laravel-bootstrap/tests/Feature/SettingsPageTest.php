<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

class SettingsPageTest extends TestCase
{
    public function test_the_sipcaller_settings_page_is_available(): void
    {
        $response = $this->get('/settings/sipcaller');

        $response
            ->assertOk()
            ->assertSee('SipCaller');
    }
}
