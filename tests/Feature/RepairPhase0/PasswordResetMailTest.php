<?php

namespace Tests\Feature\RepairPhase0;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Repair Phase 0 — DEP-06: password-reset mail is delivered through the configured
 * mailer (array transport in tests — nothing is sent) and links stay under the
 * /schoolfinder sub-path.
 */
class PasswordResetMailTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_reset_mail_is_sent_through_the_mailer_with_a_sub_path_link(): void
    {
        // Production configuration (the mail layout links to APP_URL).
        config(['app.url' => 'https://syntrix-eg.com/schoolfinder']);
        $user = User::where('email', 'admin@example.test')->firstOrFail();

        // Emulate Apache serving public/index.php under /schoolfinder.
        $this->withServerVariables([
            'SCRIPT_NAME' => '/schoolfinder/index.php',
            'SCRIPT_FILENAME' => public_path('index.php'),
            'HTTPS' => 'on',
        ])->post('https://syntrix-eg.com/schoolfinder/forgot-password', ['email' => $user->email])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $messages = app('mailer')->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);
        $email = $messages[0]->getOriginalMessage();
        $this->assertSame($user->email, $email->getTo()[0]->getAddress());

        $body = (string) $email->getHtmlBody().(string) $email->getTextBody();
        $this->assertStringContainsString('https://syntrix-eg.com/schoolfinder/reset-password/', $body);
        $this->assertStringNotContainsString('127.0.0.1', $body);
        $this->assertStringNotContainsString('localhost', $body);
    }
}
