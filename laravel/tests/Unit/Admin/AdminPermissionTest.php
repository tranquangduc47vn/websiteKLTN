<?php

namespace Tests\Unit\Admin;

use App\Models\Admin;
use App\Support\Admin\AdminPermission;
use Tests\TestCase;

class AdminPermissionTest extends TestCase
{
    public function test_matrix_matches_existing_role_meaning(): void
    {
        $admin = $this->actor(Admin::ROLE_ADMIN);
        $mod = $this->actor(Admin::ROLE_MOD);
        $user = $this->actor(Admin::ROLE_USER);

        foreach (['panel.home', 'order.chat', 'inventory.view', 'stock.view'] as $permission) {
            $this->assertTrue(AdminPermission::can($admin, $permission), $permission);
            $this->assertTrue(AdminPermission::can($mod, $permission), $permission);
            $this->assertTrue(AdminPermission::can($user, $permission), $permission);
        }

        foreach (['order.manage', 'product.submit', 'product.manage', 'content.manage', 'users.manage', 'catalog.manage', 'banner.manage', 'ai.manage', 'stock.receipt'] as $permission) {
            $this->assertTrue(AdminPermission::can($admin, $permission), $permission);
            $this->assertTrue(AdminPermission::can($mod, $permission), $permission);
            $this->assertFalse(AdminPermission::can($user, $permission), $permission);
        }

        foreach (['product.review', 'product.price', 'product.publish', 'voucher.manage', 'staff.manage', 'inventory.adjust', 'audit.view'] as $permission) {
            $this->assertTrue(AdminPermission::can($admin, $permission), $permission);
            $this->assertFalse(AdminPermission::can($mod, $permission), $permission);
            $this->assertFalse(AdminPermission::can($user, $permission), $permission);
        }

        $this->assertTrue(AdminPermission::can($mod, 'inventory.count'));
        $this->assertFalse(AdminPermission::can($user, 'inventory.count'));
        $this->assertFalse(AdminPermission::sidebarAllowed('users', $user));
        $this->assertFalse(AdminPermission::sidebarAllowed('posts', $user));
        $this->assertTrue(AdminPermission::sidebarAllowed('users', $mod));
        $this->assertTrue(AdminPermission::sidebarAllowed('slider', $mod));
    }

    private function actor(int $level): Admin
    {
        $admin = new Admin();
        $admin->level = $level;

        return $admin;
    }
}
