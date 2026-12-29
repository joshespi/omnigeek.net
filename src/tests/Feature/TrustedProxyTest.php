<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class TrustedProxyTest extends TestCase
{
    use RefreshDatabase;

    public function test_forwarded_https_makes_the_request_secure(): void
    {
        $this->get('/up', ['X-Forwarded-Proto' => 'https'])->assertOk();

        $this->assertTrue($this->app['request']->isSecure());
    }

    public function test_signed_upload_url_uses_https_behind_an_https_proxy(): void
    {
        $this->get('/', ['X-Forwarded-Proto' => 'https']);

        $url = URL::temporarySignedRoute('livewire.upload-file', now()->addMinutes(5));

        $this->assertStringStartsWith('https://', $url);
    }

    public function test_a_forged_host_cannot_poison_cached_feeds_or_the_sitemap(): void
    {
        Category::create(['name' => 'Rust']);
        $forged = ['X-Forwarded-Host' => 'evil.example', 'X-Forwarded-Port' => '6666'];

        foreach (['/feed.xml', '/categories/rust/feed.xml', '/sitemap.xml'] as $path) {
            foreach ([$forged, []] as $headers) {
                $xml = $this->get($path, $headers)->assertOk()->getContent();

                $this->assertStringContainsString('http://localhost', $xml);
                $this->assertStringNotContainsString('evil.example', $xml);
                $this->assertStringNotContainsString('6666', $xml);
            }
        }
    }

    public function test_a_forged_host_cannot_change_the_password_reset_link(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        Route::get('/_send-reset', fn () => Password::sendResetLink(['email' => $user->email]) ?: 'ok');
        $this->get('/_send-reset', ['X-Forwarded-Host' => 'evil.example'])->assertOk();

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $mail) use ($user) {
            $this->assertStringStartsWith('http://localhost/', $mail->toMail($user)->actionUrl);

            return true;
        });
    }
}
