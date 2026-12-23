<?php

declare(strict_types=1);

namespace Tests\Feature\Controllers\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class LockControllerTest extends TestCase
{
    #[Test]
    public function lock_screen_offers_signing_in_with_another_user(): void
    {
        $response = $this->get('/lock');

        $response->assertOk();
        $response->assertSee('action="'.route('logout').'"', false);
        $response->assertSee(__('Not :name?', ['name' => $this->user->first_name]));
        $response->assertSee(__('Sign in with another user'));
    }

    #[Test]
    public function a_locked_session_can_log_out_and_sign_in_with_another_user(): void
    {
        $this->get('/lock')->assertSessionHas('locked', true);

        $this->post(route('logout'))->assertRedirect('/');
        $this->assertGuest('web');
        $this->assertFalse(session('locked', false));

        $otherUser = User::factory()->create(['password' => Hash::make('other-password')]);

        $this->post('/login', ['email' => $otherUser->email, 'password' => 'other-password'])
            ->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($otherUser);

        $this->get('/')->assertOk();
    }

    #[Test]
    public function an_inactivity_lock_is_audited_once(): void
    {
        $channel = Mockery::mock();
        $channel->shouldReceive('info')->once()->with('screen locked', Mockery::on(fn (array $context): bool => $context['event'] === 'screen_locked'
            && $context['reason'] === 'inactivity'
            && $context['idle_seconds'] === 1205
            && $context['user_id'] === $this->user->id));
        Log::shouldReceive('channel')->with('security')->andReturn($channel);

        $this->get('/lock?reason=inactivity&idle=1205')->assertOk()->assertSessionHas('locked_at');
        $this->get('/lock')->assertOk();
    }

    #[Test]
    public function a_lock_without_inactivity_reason_is_audited_as_manual(): void
    {
        $channel = Mockery::mock();
        $channel->shouldReceive('info')->once()->with('screen locked', Mockery::on(fn (array $context): bool => $context['reason'] === 'manual'
            && $context['idle_seconds'] === null));
        Log::shouldReceive('channel')->with('security')->andReturn($channel);

        $this->get('/lock')->assertOk();
    }

    #[Test]
    public function an_unlock_is_audited_with_the_locked_duration(): void
    {
        $this->user->forceFill(['password' => Hash::make('secret-password')])->save();
        $this->get('/lock');
        $this->travel(90)->seconds();

        $channel = Mockery::mock();
        $channel->shouldReceive('info')->once()->with('screen unlocked', Mockery::on(fn (array $context): bool => $context['event'] === 'screen_unlocked'
            && $context['locked_seconds'] === 90));
        Log::shouldReceive('channel')->with('security')->andReturn($channel);

        $this->post('/unlock', ['password' => 'secret-password'])->assertRedirect('/');
        $this->assertFalse(session('locked'));
        $this->assertNull(session('locked_at'));
    }

    #[Test]
    public function an_unwritable_security_log_does_not_prevent_locking_or_unlocking(): void
    {
        $this->user->forceFill(['password' => Hash::make('secret-password')])->save();
        config(['logging.channels.security.path' => '/dev/null/security.log']);
        Log::forgetChannel('security');

        $this->get('/lock')->assertOk()->assertSessionHas('locked', true);
        $this->post('/unlock', ['password' => 'secret-password'])->assertRedirect('/');

        $this->assertFalse(session('locked'));
        $this->assertNull(session('locked_at'));
    }

    #[Test]
    public function an_unlock_without_a_previous_lock_is_not_audited(): void
    {
        $this->user->forceFill(['password' => Hash::make('secret-password')])->save();
        Log::shouldReceive('channel')->with('security')->never();

        $this->post('/unlock', ['password' => 'secret-password'])->assertRedirect('/');
    }
}
