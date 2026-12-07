<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_guest_at_root_is_redirected_to_login_and_login_renders(): void
    {
        $this->get('/')->assertRedirect(route('login'));

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Portal Manajemen Ujian')
            ->assertSee('/exam/cbt-sso?next=/admin');
    }
}
