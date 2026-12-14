<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * «Esqueci minha senha» acha a conta com o e-mail digitado em outra grafia (maiúsculas, espaços), como o login; e
 * continua achando contas antigas gravadas com maiúsculas.
 */
class PasswordResetEmailCaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_link_is_sent_when_the_email_is_typed_with_uppercase_and_spaces(): void
    {
        Notification::fake();
        $user = User::factory()->superAdmin()->create(['email' => 'carla@x.com']);

        $this->post(route('password.email'), ['email' => ' Carla@X.com '])->assertSessionHasNoErrors();

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_old_account_saved_with_uppercase_still_gets_the_link(): void
    {
        Notification::fake();
        $user = User::factory()->superAdmin()->create(['email' => 'Davi@X.com']);

        $this->post(route('password.email'), ['email' => 'Davi@X.com'])->assertSessionHasNoErrors();

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_unknown_email_is_still_refused(): void
    {
        Notification::fake();
        User::factory()->superAdmin()->create(['email' => 'carla@x.com']);

        $this->post(route('password.email'), ['email' => 'outra@x.com'])->assertSessionHasErrors('email');

        Notification::assertNothingSent();
    }
}
