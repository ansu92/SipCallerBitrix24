<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_the_dashboard_requires_opening_the_app_from_bitrix24(): void
    {
        $this->get('/')
            ->assertForbidden()
            ->assertSee(__('app.bitrix_context_title'));
    }

    public function test_the_health_check_is_public(): void
    {
        $this->get('/up')->assertOk();
    }
}
