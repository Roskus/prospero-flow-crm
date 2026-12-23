<?php

declare(strict_types=1);

namespace Tests\Feature\Models;

use App\Models\Company;
use App\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class UserInactivityLockTest extends TestCase
{
    #[Test]
    public function a_single_company_user_uses_the_lock_time_of_their_company(): void
    {
        $company = Company::factory()->create(['inactivity_lock_time' => 45]);
        $user = User::factory()->create(['company_id' => $company->id]);

        $this->assertSame(45, $user->inactivityLockMinutes());
    }

    #[Test]
    public function a_multi_company_user_keeps_the_lock_time_of_their_own_company_after_switching(): void
    {
        $ownCompany = Company::factory()->create(['inactivity_lock_time' => 60]);
        $otherCompany = Company::factory()->create(['inactivity_lock_time' => 15]);
        $user = User::factory()->create([
            'company_id' => $otherCompany->id,
            'default_company_id' => $ownCompany->id,
        ]);

        $this->assertSame(60, $user->inactivityLockMinutes());
    }

    #[Test]
    public function the_configured_default_is_used_when_the_user_has_no_company(): void
    {
        config(['session.inactivity_lock_time' => 25]);
        $user = User::factory()->make(['company_id' => null, 'default_company_id' => null]);

        $this->assertSame(25, $user->inactivityLockMinutes());
    }

    #[Test]
    public function the_layout_locks_after_the_own_company_lock_time(): void
    {
        $ownCompany = Company::factory()->create(['inactivity_lock_time' => 60]);
        $otherCompany = Company::factory()->create(['inactivity_lock_time' => 15]);
        $this->user->forceFill([
            'company_id' => $otherCompany->id,
            'default_company_id' => $ownCompany->id,
        ])->save();

        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('const inactivityTime = 60 * 60 * 1000;', false);
        $response->assertSee("'prosperoflow.lastActivity.{$this->user->id}'", false);
    }
}
