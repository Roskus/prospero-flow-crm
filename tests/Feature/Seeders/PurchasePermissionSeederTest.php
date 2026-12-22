<?php

declare(strict_types=1);

namespace Tests\Feature\Seeders;

use Database\Seeders\ModuleSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PurchasePermissionSeederTest extends TestCase
{
    private const array PURCHASE_PERMISSIONS = ['create purchase', 'read purchase', 'update purchase', 'delete purchase', 'pay purchase'];

    #[Test]
    public function company_admins_and_accountants_get_every_purchase_permission(): void
    {
        $this->seed([RoleSeeder::class, ModuleSeeder::class, PermissionSeeder::class]);

        $this->assertTrue(Role::findByName('CompanyAdmin')->hasAllPermissions(self::PURCHASE_PERMISSIONS));
        $this->assertTrue(Role::findByName('Accountant')->hasAllPermissions(self::PURCHASE_PERMISSIONS));
    }

    #[Test]
    public function sellers_get_no_purchase_permission(): void
    {
        $this->seed([RoleSeeder::class, ModuleSeeder::class, PermissionSeeder::class]);

        $this->assertFalse(Role::findByName('Seller')->hasAnyPermission(self::PURCHASE_PERMISSIONS));
    }
}
