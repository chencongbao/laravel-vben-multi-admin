<?php

namespace MultiAdminTests;

use Chencongbao\LaravelVbenMultiAdmin\Services\Management\RoleLinks;
use Illuminate\Support\Facades\DB;

trait ChecksListQueries
{
    public function test_management_queries_are_bounded_by_page_not_row_count(): void
    {
        $read = function (string $resource) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $data = $this->getJson($this->base.$resource.'/read')->assertOk()->json();
            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return [$count, $data];
        };

        foreach (['users', 'roles'] as $resource) {
            [$single[$resource]] = $read($resource);
        }
        foreach (range(1, 101) as $n) {
            $id = DB::table('preview_accounts')->insertGetId(['username' => "member$n", 'user_type' => 1, 'subject' => 'preview-console', 'label' => "Member$n"]);
            $role = DB::table('vma_roles')->insertGetId(['panel' => 'console', 'subject' => 'preview-console', 'code' => "role$n", 'label' => "Role$n", 'managed' => true]);
            RoleLinks::attach(['account' => $id, 'role_id' => $role]);

            if ($n === 100) {
                RoleLinks::grant(['role_id' => $role, 'permission' => 'console.denied']);
            }
            if (in_array($n, [1, 15, 19, 99], true)) {
                foreach (['users', 'roles'] as $resource) {
                    [$counts[$n][$resource],$data] = $read($resource);
                    $this->assertCount(min(20, $n + 1), $data['items']);
                    if ($resource === 'users') {
                        $this->assertSame(['Role1'], $data['items'][1]['role_names']);
                    }
                }
            }
        }
        $this->assertLessThanOrEqual(20, $single['users']);
        $this->assertLessThanOrEqual(17, $single['roles']);
        $this->assertLessThanOrEqual(20, $counts[99]['users']);
        $this->assertLessThanOrEqual(17, $counts[99]['roles']);
        $this->assertSame($counts[1], $counts[15]);
        $this->assertSame($counts[1], $counts[19]);
        $this->assertSame($counts[19], $counts[99]);
        DB::table('vma_roles')->insert(['panel' => 'console', 'subject' => 'foreign', 'code' => 'outside', 'label' => 'Outside', 'managed' => true]);

        [, $users] = $read('users');
        $labels = array_column($users['choices'], 'label');
        $this->assertContains('Role101', $labels);
        $this->assertNotContains('Outside', $labels);
        $this->assertNotContains('Role100', $labels);
    }

    public function test_foreign_role_is_hidden_and_mixed_assignment_preserves_existing_grants(): void
    {
        $id = DB::table('preview_accounts')->insertGetId(['username' => 'reader', 'user_type' => 1, 'subject' => 'preview-console', 'label' => 'Reader']);
        $role = fn (string $panel, string $subject, string $code) => DB::table('vma_roles')->insertGetId(compact('panel', 'subject', 'code') + ['label' => $code, 'managed' => true]);
        $local = $role('console', 'preview-console', 'local');
        $other = $role('studio', 'preview-console', 'foreign-panel');
        $foreign = $role('console', 'preview-Console', 'foreign-subject');
        RoleLinks::attach(['account' => (string) $id, 'role_id' => $local]);
        $read = $this->getJson($this->base.'users/read?id='.$id)->assertOk()->assertJsonPath('items.0.roles', [$local])->json();
        $choices = array_column($read['choices'], 'value');
        $this->assertContains($local, $choices);
        foreach ([$other, $foreign] as $invalid) {
            $this->assertNotContains($invalid, $choices);
            $this->postJson($this->base.'users/assign', ['id' => $id, 'roles' => [$local, $invalid], 'version' => $read['version'], 'reason' => 'scope test'])->assertForbidden();
            $this->assertSame([$local], DB::table('vma_role_users')->where('account', (string) $id)->pluck('role_id')->all());
        }
    }
}
