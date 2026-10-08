<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    /** أول من يشغّل migrate:fresh داخل العملية هو من يزرع القاعدة المشتركة. */
    protected $seed = true;

    /**
     * "/" هو موقع EduHub العام الآن؛ لوحة التحكم تبقى على /dashboard.
     */
    public function test_the_application_serves_the_eduhub_landing(): void
    {
        $this->get('/')->assertOk();

        $this->get('/dashboard')->assertRedirect('/login');
    }
}
