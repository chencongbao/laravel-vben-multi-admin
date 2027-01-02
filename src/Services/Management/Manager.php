<?php

namespace Chencongbao\LaravelVbenMultiAdmin\Services\Management;

use Chencongbao\LaravelVbenMultiAdmin\Contracts\AccountDirectory;
use Chencongbao\LaravelVbenMultiAdmin\Contracts\PanelUserDirectory;
use Chencongbao\LaravelVbenMultiAdmin\Http\Requests\Management as Requests;
use Chencongbao\LaravelVbenMultiAdmin\Management\Denied;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Context;
use Chencongbao\LaravelVbenMultiAdmin\Panel\PanelLabels;
use Chencongbao\LaravelVbenMultiAdmin\Panel\Registry;
use Chencongbao\LaravelVbenMultiAdmin\Query\ListQuery;
use Chencongbao\LaravelVbenMultiAdmin\Statistics\ListStatistics;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

final class Manager
{
    private const FORMS = [
        'users/batch' => Requests\BatchStatus::class,
        'roles/batch' => Requests\BatchStatus::class,
        'settings/edit' => Requests\UpdateSettings::class,
        'roles/logs' => Requests\GrantPermissions::class, 'roles/menus' => Requests\RoleMenus::class,
        'users/create' => Requests\CreateUser::class, 'users/edit' => Requests\EditUser::class,
        'users/assign' => Requests\AssignRoles::class, 'roles/create' => Requests\CreateRole::class,
        'roles/edit' => Requests\EditRole::class, 'roles/grant' => Requests\GrantPermissions::class,
        'permissions/edit' => Requests\EditPermission::class, 'menus/edit' => Requests\EditMenu::class,
    ];

    private string $scope;

    private string $version;

    private array $ordinary;

    private array $meta = [];

    private ?string $remote = null;

    public function __construct(private Context $ctx, private array $panel, private ?AccountDirectory $directory, array $rawGrants, private bool $superAdmin = false, ?int $revision = null)
    {
        $this->scope = Catalog::scope($ctx->panel, $ctx->subject);
        $this->ordinary = array_values(array_filter($panel['delegable'] ?? [], fn ($key) => in_array($ctx->panel.'.'.$key, $rawGrants, true)));
        if ($this->superAdmin) {
            $this->ordinary = array_values(array_filter(array_keys($panel['catalog']['permissions']), fn ($k) => ! str_starts_with($k, 'audit.')));
        }
        $this->version = hash('sha256', json_encode([$this->scope, $ctx->account, $revision ?? Catalog::revision($this->scope), $panel['catalog'], $ctx->permissions, $this->ordinary], JSON_THROW_ON_ERROR));
    }

    private function can(string $key): bool
    {
        return in_array($this->ctx->panel.'.manage.'.$key, $this->ctx->permissions, true);
    }

    public function run(Request $request, string $endpoint, array &$event, array &$details): array
    {
        $operation = substr($endpoint, 7);
        [$resource,$verb] = explode('/', $operation);
        $event['permission'] = $this->ctx->panel.'.manage.'.$resource.'.'.$verb;
        $this->meta = &$details;
        $this->meta['resource'] = $resource;
        if (! $this->can($resource.'.read') || ($operation === 'roles/logs' ? ! $this->superAdmin : ! $this->can($resource.'.'.$verb))) {
            throw new Denied('missing_permission');
        }
        if ($resource === 'users' && ! $this->directory) {
            throw new Denied('directory_unavailable');
        }
        if ($verb === 'batch' && (! $this->can($resource.'.edit') || ($resource === 'users' && ! ($this->directory instanceof PanelUserDirectory)))) {
            throw new Denied('missing_permission');
        }
        if (! RateLimiter::attempt('vma:'.$this->scope.':'.$this->ctx->account, 120, fn () => true, 60)) {
            throw new Denied('rate_limited', 429);
        }
        $global = ($details['global_settings'] ?? false) === true;
        if ($global) {
            if (! $this->superAdmin || $this->ctx->panel !== 'admin' || $resource !== 'settings') {
                throw new Denied('missing_permission');
            }
            $this->scope = Operations::globalScope();
            if ($request->isMethod('post')) {
                Catalog::lock($this->scope);
            }
        }
        $ops = $resource === 'settings' ? new Operations($this->ctx, $global) : null;
        if ($ops) {
            $this->version = hash('sha256', $resource.':'.$this->scope.':'.Catalog::revision(Operations::globalScope()).':'.$this->version);
        }
        $form = $verb === 'read' ? ($ops ? Requests\Browse::class : Requests\ListBrowse::class) : self::FORMS[$operation];
        $catalog = in_array($resource, ['permissions', 'menus'], true);
        $targets = [];
        if ($catalog) {
            $registry = app(Registry::class)->all();
            if ($this->ctx->panel !== 'admin' && (isset($registry['admin']) || $this->panel['user_type'] !== 1)) {
                throw new Denied('missing_permission');
            }
            $targets = $this->superAdmin ? $registry : [$this->ctx->panel => $this->panel];
            $input = $request->isMethod('post') ? $request->json()->all() : $request->query->all();
            $key = array_key_exists('target_panel', $input) ? $input['target_panel'] : $this->ctx->panel;
            if (! is_string($key) || ! isset($targets[$key]) || ! ($targets[$key]['modules']['management'] ?? true)) {
                throw new Denied('invalid_target');
            }
            $this->meta['target_panel'] = $key;
            if ($key !== $this->ctx->panel) {
                $this->remote = $key;
                $this->panel = Catalog::resolve($targets[$key], null);
            }
            $this->version = hash('sha256', json_encode([$this->version, $key, $resource, $this->panel['catalog']], JSON_THROW_ON_ERROR));
        }
        $access = new ManagementAccess($this->ctx, $this->panel, $this->directory, $this->superAdmin, $this->ordinary, $this->scope, $this->version, $this->remote, $details);
        $data = (new $form)->checked($request, $catalog);
        if ($verb === 'read') {
            if ($ops) {
                $result = $ops->browse($data);
                $this->meta['count'] = count($result['items']);
                $this->meta['page'] = $data['page'] ?? 1;
                $this->meta['filtered'] = ($data['q'] ?? '') !== '';

                return $result + ['version' => $this->version];
            }

            if (isset($data['statistics'])) {
                ListStatistics::authorize($this->ctx, $resource, $data);
                $event['permission'] = $this->ctx->panel.'.manage.'.$resource.'.'.($data['statistics'] === 'detail' ? 'analysis' : 'statistics');

                return (new ManagementLists($access))->browse($resource, $data, []);
            }
            $ids = ListQuery::exportIds($data, $this->superAdmin, $details);
            $result = (new ManagementLists($access))->browse($resource, $data, $ids);
            if ($ids) {
                $fields = match ($resource) {
                    'users' => ['id', 'username', 'label', 'active'],
                    'roles' => ['id', 'code', 'label', 'active'],
                    'menus' => ['id', 'label', 'active', 'position', 'permission'],
                    'permissions' => ['id', 'label', 'active'],
                    default => throw new Denied('invalid_target', 422),
                };
                $export = ListQuery::project($result['items'], $ids, 'id', $fields);
                $details['count'] = $export['total'];

                return $export;
            }
            $result['can_export'] = $this->superAdmin;
            $result['page_size'] = (int) ($data['page_size'] ?? 20);
            $result['page'] = (int) ($data['page'] ?? 1);
            if ($resource === 'roles' && $this->superAdmin) {
                $result['labels'] = PanelLabels::messages($this->panel, []);
            }
            if ($catalog) {
                $result['panels'] = array_values(array_map(fn ($panel) => ['value' => $panel['id'], 'label' => $panel['name']], $targets));
                $result['target_panel'] = $key;
                $result['labels'] = PanelLabels::messages($this->panel, []);
            }

            return $result;
        }
        if ($resource === 'users' && $verb !== 'assign') {
            $model = $this->directory->members($this->ctx)->getModel();
            $this->meta['account_fields'] = defined($model::class.'::AUDIT_FIELDS') ? constant($model::class.'::AUDIT_FIELDS') : ['active', 'created'];
        }
        $target = $verb === 'batch' ? 'batch' : ($data['id'] ?? 'new');
        if (is_string($target) && ! preg_match('~^[a-z0-9_./-]{1,150}$~D', $target)) {
            throw new Denied('invalid_target', 422);
        }
        $this->meta['target'] = $target;
        $this->meta['reason'] = $data['reason'];
        if (! hash_equals($this->version, $data['version'])) {
            throw new Denied('stale_form', 409);
        }
        if ($verb === 'batch') {
            (new BatchStatus($access))->batchStatus($resource, $data);
        } elseif ($ops) {
            $ops->write($data, $this->meta);
        } else {
            match ($resource) {
                'users' => (new UserActions($access))->users($verb, $data),
                'roles' => (new RoleActions($access))->roles($verb, $data),
                'permissions','menus' => (new CatalogEditor($access))->settings($resource, $data),
                default => throw new Denied('invalid_target', 422),
            };
        }
        DB::table('vma_revisions')->where('scope', $this->scope)->increment('revision');

        return ['ok' => true];
    }
}
