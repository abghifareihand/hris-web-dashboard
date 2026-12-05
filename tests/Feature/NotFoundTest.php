<?php

namespace Tests\Feature;

use Tests\TestCase;

class NotFoundTest extends TestCase
{
    public function test_404_page_rendered_for_unknown_url(): void
    {
        $response = $this->get('/halaman-yang-pasti-tidak-ada-12345');

        $response->assertStatus(404);
        $response->assertInertia(fn ($page) => $page->component('Errors/404'));
    }

    public function test_404_page_rendered_for_unknown_owner_url(): void
    {
        $response = $this->get('/owner/random-wrong-path');

        $response->assertStatus(404);
        $response->assertInertia(fn ($page) => $page->component('Errors/404'));
    }
}
