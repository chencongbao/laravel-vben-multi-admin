<?php

use Chencongbao\LaravelVbenMultiAdmin\Migrations\ExactIdentifiers;
use Illuminate\Database\Migrations\Migration;

require_once __DIR__.'/../support/ExactIdentifiers.php';

return new class extends Migration
{
    public function up(): void
    {
        ExactIdentifiers::apply([
            'vma_panels' => 'panel_id',
            'vma_roles' => 'panel subject code',
            'vma_role_permissions' => 'permission',
            'vma_user_roles' => 'account',
            'vma_permissions' => 'panel_id code parent_key',
            'vma_menus' => 'panel_id code parent_key',
            'vma_permission_menus' => 'panel_id menu permission',
            'vma_role_menus' => 'panel_id menu',
            'vma_settings' => 'scope resource item',
            'vma_revisions' => 'scope',
            'vma_devices' => 'id scope account',
            'vma_factors' => 'principal challenge',
            'vma_recovery' => 'principal digest',
            'vma_mailboxes' => 'scope account lookup digest',
            'vma_smtp' => 'scope',
            'vma_workspace_settings' => 'scope',
            'vma_dictionary' => 'scope category code',
            'vma_brands' => 'scope version',
            'vma_login_policies' => 'scope version',
            'vma_login_protection' => 'panel_id',
            'vma_login_blacklists' => 'panel_id ip operator_id released_by',
            'vma_user_preferences' => 'owner page_key',
            'vma_events' => 'trace panel subject scope account target_account username permission endpoint ip object_key',
        ], [
            ['vma_permissions', ['panel_id'], 'vma_panels', ['panel_id'], false],
            ['vma_menus', ['panel_id'], 'vma_panels', ['panel_id'], false],
            ['vma_permission_menus', ['panel_id', 'menu'], 'vma_menus', ['panel_id', 'code'], false],
            ['vma_permission_menus', ['panel_id', 'permission'], 'vma_permissions', ['panel_id', 'code'], false],
            ['vma_role_menus', ['panel_id', 'menu'], 'vma_menus', ['panel_id', 'code'], false],
            ['vma_role_menus', ['panel_id', 'role_id'], 'vma_roles', ['panel', 'id'], true],
        ]);
    }

    public function down(): void
    {
        ExactIdentifiers::rollback();
    }
};
