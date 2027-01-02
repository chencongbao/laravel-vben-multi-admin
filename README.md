# chencongbao/laravel-vben-multi-admin

Laravel 13 多后台基础包。PHP 8.5、Sanctum 4、可选 Vben 5.7 + Ant Design Vue。当前为开发版本，未发布。

## Vben 前端入口

在 frontend/apps/web-antd/src 下，main.ts 按后台初始化偏好，bootstrap.ts 加载 Pinia、国际化、Vben 表单和 Vxe 表格。登录页由 AuthPageLayout 和 AuthenticationLogin 渲染，工作台和业务页面使用 BasicLayout、Page、WorkbenchQuickNav、UserDropdown 及多标签导航。

- 通过宿主入口打开构建产物，直接打开 dist/index.html 缺少服务端注入的当前后台信息。静态服务需覆盖 css、js、jse 目录，深层页面交给当前后台入口处理。本地预览仅允许同源请求。
- router.ts 根据当前后台的 menus、permissions 和双重认证状态注册页面。受限会话仅显示绑定页面。每次请求仍由服务端鉴权。浏览器使用按后台隔离的加密 HttpOnly、SameSite=Strict 会话 Cookie，标签页 sessionStorage 仅保存配对随机值，刷新时重新校验 me、menus、permissions 和原路径。生产部署必须使用 HTTPS 并正确配置可信代理。刷新不延长令牌有效期。权限变更时重建路由，退出后清除标签和访问状态。
- DataGrid.vue 复用 Vben Vxe Grid，分页、筛选和字段投影留在服务端。PanelDrawer.vue 统一使用 Vben 抽屉。登录和系统设置使用 Vben Form，业务编辑保留 Ant Design Vue 控件和原有提交白名单。
- 自定义工作台放在 panels/<id>/Workspace.vue，目录名对应 panel.php 的 id。未配置时使用通用工作台。默认关闭通知入口，不启用第三方登录。

## Artisan 构建与版本发布

在宿主 Laravel 根目录执行。使用 PHP 8.5。构建机器还需 Node 22.18+、pnpm 和完整的包前端工作区。首次在包内 frontend 运行 `pnpm install --frozen-lockfile --ignore-scripts` 和 `pnpm -r --if-present run stub`，上线前运行 `pnpm typecheck`。只提供页面和静态资源的服务器无需运行 Node 服务。

```sh
php artisan multi-admin:install --check
php artisan multi-admin:install
php artisan multi-admin:sync-catalog --dry-run
php artisan multi-admin:sync-catalog
php artisan multi-admin:build --panel=admin
php artisan multi-admin:publish --panel=admin
php artisan multi-admin:versions --panel=admin
```

默认安装会检查数据库，按需运行 Laravel 标准用户和缓存迁移、包内 database/identity 与 database/migrations，发布缺失的配置，创建 Admin 和目录权限，初始化两个账号并发布 resources/prebuilt/admin。无需 Node 或 pnpm。首次可指定 --path=/console 和 --name=运营中心。--skip-frontend 只处理后端。--check 只做预检。已存在的用户身份必须匹配原有迁移记录、账号编号、类型及主体。重复安装保留密码、角色、配置和当前前端版本。

安装时按提示输入两组不同密码。自动化由密钥管理系统向进程环境临时注入（不读取 .env 文件中的初始密码） CMSADMIN_INITIAL_PASSWORD 和 ADMIN_INITIAL_PASSWORD，使用 --no-interaction。勿写入代码、日志或命令行参数。生产环境须先绑定 AuditSink，启用 HTTPS，准备 APP_KEY、GD 和支持原子锁的缓存。生产初始密码至少 14 字节，非生产至少 10 字节，最长 64 字节。默认创建 cmsadmin（编号 1）与 admin（编号 2，仅系统首页）。安装后按命令给出的地址访问。配置了自定义身份服务时，保留宿主原有管理模式，仅创建目录并同步权限，须由宿主自行迁移和初始化账号。

```sh
php artisan multi-admin:make Merchant --user-type=2 --label=商户后台 --path=/merchant --api-prefix=/api/merchant
php artisan multi-admin:dev --panel=merchant --port=5173
```

新增后台默认关闭管理权限，需要宿主独立配置用户、授权及策略。工作台按 src/panels/merchant/Workspace.vue 精确导入，禁止在公共组件引入其他后台的私有页面。修改配置后重建已启用的配置和路由缓存。热更新只用于 local 环境，APP_URL 应为正在运行的 http://127.0.0.1:端口，Vite 仅绑定本机。开发服务提供源码，不能用于发布。

- build、publish、versions 省略 --panel 时按配置逐个执行。切换以单个后台为单位，批量操作遇错即停，已成功的后台保持生效。并发命令通过每个后台的文件锁互斥。
- build 在 storage/multi-admin/<id>/<版本>/ 生成私有入口和文件摘要。publish 默认使用最近成功构建的版本。验证通过后只把静态文件发布到 public/vendor/multi-admin/<id>/<版本>/，保留旧资源供打开的页面使用。禁止给该目录开启目录浏览和脚本执行，不要公开 storage/multi-admin。
- Laravel 按 state.json 读取当前版本，只注入当前后台的公开配置。入口禁止缓存，响应头 X-Multi-Admin-Version 标识当前版本。静态文件按版本路径缓存，可配置长缓存。没有可用版本时页面返回 503。PHP 用户需要读取私有版本文件，发布用户需要写入权限。
- versions 展示当前、上一版、最近构建和成功切换记录。版本号由 UTC 时间和随机后缀组成。指定版本使用 --version-id，避免与 Artisan 的 --version 参数冲突。

```sh
php artisan multi-admin:rollback --panel=admin
php artisan multi-admin:rollback --panel=admin --version-id=已发布版本号
php artisan multi-admin:publish --panel=admin --version-id=已构建版本号
```

回滚要求显式指定后台，并复核同一后台的已发布文件。切换后刷新页面验证登录、权限和关键操作。回滚仅影响静态前端与页面入口，不能回滚 PHP、身份配置、数据库或已经执行的操作。若接口不兼容，先恢复配套后端。版本不会自动删除。迁移或备份需同时保留私有目录和公开资源，多节点部署需另行协调文件同步和发布锁。

## 本地验证

从包根目录运行。使用 PHP 8.5、Composer 2、Node 22.18+ 和 pnpm。Mac 上如默认 PHP 仍为 8.1，可在当前终端执行 `export PATH="/opt/homebrew/opt/php@8.5/bin:/opt/homebrew/opt/node@22/bin:$PATH"`。

```sh
composer install
vendor/bin/phpunit
cd frontend
pnpm install --frozen-lockfile --ignore-scripts
pnpm -r --if-present run stub
pnpm typecheck
pnpm build
cd ..
```

测试用 Testbench 和内存 SQLite，不读取支付业务库。审计不可用和执行失败测试会输出模拟故障的追踪号。

### 预览总后台

在包根目录使用 zsh 启动。仅限本机演示，请使用临时密码。

```sh
read -rs 'VMA_PREVIEW_PASSWORD?输入临时演示密码：'
VMA_PREVIEW_PASSWORD="$VMA_PREVIEW_PASSWORD" php -S 127.0.0.1:18513 -t frontend/apps/web-antd/dist examples/server.php
unset VMA_PREVIEW_PASSWORD
```

[总后台](http://127.0.0.1:18513/admin) 使用账号 `admin`。密码为启动时输入的值。使用 Ctrl+C 停止。演示数据写在被 Git 忽略的 `examples/.preview-admin.sqlite`。示例身份实现仅供本机使用，禁止用于生产。

## 接入 Laravel 宿主

1. 在宿主配置 Composer path 仓库指向本包目录。独立仓库已有首个提交后可按当前开发分支引入。包通过 Composer 自动发现服务提供者。
2. 默认运行 `php artisan multi-admin:install`。沿用旧迁移文件名，已存在的兼容 Sanctum 表可直接复用。包自动加载基础表及管理模块迁移，执行迁移前在隔离库审核 `php artisan migrate --pretend`。
3. 默认使用 Services/PanelDirectory 与 Models/User。需要改用宿主认证时，实现 `Contracts/IdentityProvider`，在发布的配置中指定 `identity_provider`。账号模型需支持 Authenticatable 和 HasApiTokens。认证实现负责密码验证及所需的二次挑战。每次 activeSubject 调用必须检查账号、唯一扩展和主体状态，返回稳定且全局唯一的主体键，如 `merchant:42`。不合格返回 null。认证、令牌、角色与审计应使用同一数据库连接。
4. 仅在使用自定义认证并单独发布目录时运行 `php artisan vendor:publish --tag=multi-admin-install`，首次安装只发布 Admin 配置，不创建业务账号。参考 `stubs/Panels`，为每个入口建立 `app/Panels/<Name>/panel.php` 和 `permissions.php`。可选 `menus.php` 和 `routes.php`。修改后重建路由和配置缓存。缺少身份实现、重复编号、路径冲突或未声明权限会阻断注册。
5. 宿主授权流程负责写入 `vma_roles`、`vma_user_roles` 和 `vma_role_permissions`。文件限定可执行范围，vma_panels、vma_permissions、vma_menus、vma_permission_menus 保存目录，vma_role_menus 保存角色菜单范围。新增后台自动同步，其他端菜单和权限定义由 Admin 的受保护超级管理员集中维护。角色关联时写完整权限码，如 `admin.workspace.read`。每次请求将有效角色授权与当前入口声明取交集。没有隐式超管。
6. 宿主由 Frontend/Entry.php 注入当前页面的 panel 元数据。每个 panel.php 独立设置 id、name、user_type、path、api_prefix、brand、color、logo。未配置的路径返回 404。新增后台默认使用通用工作台，可在 frontend/apps/web-antd/src/panels/<id>/Workspace.vue 自定义后构建。Vben 工作区通用源码来自本机既有 5.7 Starter，许可证见 [frontend/LICENSE](frontend/LICENSE)。未引入旧单后台的业务页面或 PHP 包。

## 接口

相对于每个 Panel 的 `api_prefix`。请求和响应使用 JSON。桌面客户端使用 Authorization Bearer 令牌。浏览器使用同源请求，登录时携带 X-VMA-Session: start，后续请求携带对应的 session_key 作为同名请求头，配合 Cookie 校验。响应头 `X-Request-Id` 对应 `vma_events.trace`。

| 方法 | 相对路径 | 用途 |
| --- | --- | --- |
| POST | login | 接收 username、password 及已绑定时必填的 otp，签发限定后台与主体的令牌 |
| GET | me | 账号编号、后台标识、名称与页面路径 |
| GET | permissions | 有效权限码 |
| GET | menus | 已通过权限过滤的平级菜单 |
| POST | logout | 撤销当前令牌 |
| GET 或 POST | actions/{path} | 按权限、字段规则与对象策略执行业务动作 |

`routes.php` 返回数组，每条包含 `method`、`path`、`permission` 和 `handler`。处理类实现 `Contracts/Action`。参考 [测试样例](tests/GatewayTest.php)。顶层未知字段直接拒绝，嵌套字段必须由宿主声明数组键白名单。对象归属校验、查询范围和输出字段由处理类负责。写操作需要在事务内复核状态，禁止将外部付款放入通用动作示例。

## 管理模块接入

各 Panel 默认关闭管理入口。在 panel.php 中设置 `management => true`，`delegable` 仅列出经过宿主批准的低风险相对权限键，默认空列表。参照 stubs/Panels/Admin。示例仅用于开发，不要将示例账号提供者用于业务环境。

| 模块 | 读取及写操作 | 说明 |
| --- | --- | --- |
| users | read、create、edit、assign | 查询、新建、修改显示名、启停、替换普通角色 |
| roles | read、create、edit、grant、menus | 普通角色、权限分配和菜单可见范围 |
| permissions | read、edit | 调整业务权限显示名和主体内启停状态 |
| menus | read、edit | 调整菜单标题、顺序和显隐，路径与权限引用由源文件控制 |

- 路径按 `manage/{模块}/{操作}` 组成。读取使用 GET，支持 q 和 page，每页 20 条。写入只接受 POST JSON，携带读取返回的 version 与变更事由 reason。主体内任一管理写入使旧版本失效。409 后重新查询。表单字段见 src/Management/Forms。禁止在事由中填写隐私、密码或令牌。
- 完整权限码例如 `admin.manage.users.assign`。操作要求本模块 read 和对应写权。分配角色还需 roles.read，分配权限还需 permissions.read，配置角色菜单还需 menus.read。宿主通过受控流程初始化系统管理员和管理权限。管理权限、非白名单权限与系统角色不能通过此界面授予。
- 普通角色只能转授操作者已获授且宿主列入 delegable 的权限。停用权限会立即阻止后续相关请求，保留原角色映射。重新启用会恢复已有映射。角色菜单范围为空数组时禁止显示任何业务菜单，为 null 时按有效权限展示。多个角色按同一角色同时满足菜单和权限的结果合并。隐藏菜单不会撤销接口权限。
- 用户目录由宿主 IdentityProvider 同时实现 AccountDirectory。members 必须提供按主体和用户类型限定的可查询模型，支持以 id、username、label、active、protected 直接查询。id 为正整数，protected 标记主账号等受保护成员。实现需校验主体和唯一扩展、保护管理账号、遵守宿主密码策略、在同一数据库连接事务内建立用户和扩展并保存密码哈希。宿主不得绕开版本管理直接写入相关记录。停用成员和变更其角色会撤销该账号令牌。
- 当前列表最多提供 100 个候选角色，每次最多分配 50 个角色，权限或菜单最多各 100 项。更大规模应增加独立分页选择器。未开放物理删除、任意新建权限码、注册任意前端组件及高权限直接授予。

## 审计与上线条件

- 生产环境必须在 Laravel 容器绑定 Contracts/AuditSink 到独立追加存储。缺失或写入失败时请求返回 503。对接方按 trace 将 prepared 记录与主库 vma_events 最终提交结果核对，不能把预写记录当作已提交业务。拒绝与回滚后另记 denied。监听 multi-admin.security-alert 处理 403 和 429 事件，监测审计写入异常并配置差异告警。
- 本地测试覆盖隔离、越权、撤权、过期表单、角色菜单交集、限流、主库和副本审计故障回滚。SQLite 测试不能证明 MySQL 并发锁行为。上线前须用 MySQL 8.4 验证迁移、锁竞争和恢复，并由独立人员验收五个真实业务后台。生产审计存储、告警、高权限双人审批和宿主数据范围尚需单独接入。
- 升级前备份角色映射及审计数据。遇越权或审计异常先关闭受影响入口，停止相关写入并保全日志。回退应用前核对迁移兼容性，禁止直接回滚迁移丢失审计详情、菜单限制和停用配置。

## 安全中心与日志

迁移 `000003_add_security` 新建 vma_factors、vma_devices，给审计表增加主体范围摘要及索引。旧令牌没有设备记录，升级后需重新登录。旧日志未获可信范围摘要前，只保留在原始审计库，不直接向后台开放。登录限流需跨进程共享缓存。确保数据库、应用和时间同步服务配置正确，客户端使用 HTTPS。

### Google Authenticator

- Panel 通过布尔值 `require_totp` 强制绑定，省略时生产环境默认开启，其他环境默认可选。已绑定账号在任何模式登录都需要六位动态码。绑定记录按账号模型的 morph 标识和主键存储，须保证二者长期稳定、不可复用。不要在其他登录入口绕开此验证。
- 强制模式下，尚未绑定的账号仅有最长十分钟的登记会话，可访问 me、security/status、security/start、security/confirm、logout。宿主的其他接口也必须校验令牌用途，禁止仅凭通用 Sanctum 登录态放行。
- 读取 GET security/status 后，POST security/start 提交当前账号、密码及 revision。服务器本地生成二维码，五分钟内在同一会话 POST security/confirm 提交 challenge 和 otp。关闭界面只清空本地二维码，重新申请会替换旧挑战。动态码允许相邻一个时间步，已接受的时间步不可重放。
- 非强制后台可以 POST security/disable，需当前账号、密码、未使用的验证码和 revision。确认绑定或解绑后撤销该账号的包内令牌。没有管理员跳过验证或直接清除他人绑定的入口。遗失设备的人工恢复及双人审批需另行验收。
- 密钥使用 Laravel Crypt 加密，生产环境必须妥善备份及轮换 APP_KEY。示例使用本地随机密钥文件 examples/.preview-security.key，禁止复制演示库或密钥到生产。不得在代理、监控或调试工具中记录绑定响应、密码、验证码、令牌。
- 将 `php artisan multi-admin:prune-security` 加入宿主定时任务，建议每五分钟运行。仅清理过期绑定挑战和无效会话元数据，不清除已绑定因子或历史日志。

### 会话与审计权限

下表权限码需添加 Panel 前缀，由宿主受控流程授予。本人可查看自己的设备并撤销其他会话。每次登录对应独立会话，设备名为客户端提示，不能视作硬件身份凭证。

| 接口 | 权限或条件 |
| --- | --- |
| GET devices | 默认仅本人，manage.devices.read 可查本主体 |
| POST devices/revoke | 传会话 UUID 及原因 lost、unused 或 unknown。撤销同主体其他成员还需同时具备 manage.devices.read 和 manage.devices.revoke。当前会话走 logout |
| GET logs/login | manage.login_logs.read，登录及退出事件 |
| GET logs/operation | manage.operation_logs.read，其他审计事件，含日志查询 |

仅 Admin 可集中查询已注册来源端。默认只有 Admin，multi-admin:make 创建的后台通过宿主 lang/{zh_CN,en}/panels.php 中的小写 app_name 和 panel_id 匹配 name、menu、permission 和 logs，注册后自动生成两项日志权限，不自动授权，权限为 admin.audit.<source>.<login 或 operation>。受保护的超级管理员通过角色管理的日志权限单独授权。支持 source、page、days、start_time、end_time、username、account、endpoint、method、ip、result、trace。详情按追踪号重新鉴权并记录查阅。只返回允许字段和脱敏网络。可选实现 Contracts/LoginAuditDirectory，按登录名和账号类型唯一查找失败请求的目标，不能将目标当作已验证的操作者。无法可靠确定账号的失败事件不显示账号名。生产环境的独立副本、留存、告警和回滚演练须由宿主落实。

升级异常时冻结相关入口并保全因子和审计数据。禁止回退到跳过双重认证的旧应用版本。验证恢复前不可重开受影响的登录入口。

## 系统设置与数据字典

包按配置目录发现后台，空目录不创建后台。宿主首次只配置 Admin 即可，其他端分别添加后端 panel.php、权限和对应前端入口。Console 和 Studio 仅用于自动化测试。

- 使用前先在测试库应用 000004 迁移。仅为开启 management 的后台注册接口，由宿主明确授予带后台前缀的 manage.settings.read / edit 和 manage.dictionary.read / create / edit。写操作同时需要对应读取权限。
- 工作台欢迎语对本主体已完成认证的成员可见，字典每页可选 10、20、50 条。禁止填写凭据、个人资料等敏感内容。入口、授权和双重认证策略仍由宿主配置。
- 字典分类与编码只能创建时指定，同主体同分类内编码唯一。排序较小的优先，停用保留记录。已授权的业务 Action 可用 (new Operations($context))->options($category) 获取当前主体启用项。Context 由网关传入。
- 写入需要原因和当前模块版本，冲突后重新加载。上线前在 MySQL 独立验证主体隔离、并发锁和审计故障。异常时先撤销新增权限，回退应用版本并保留数据。迁移回滚会删除两张新表，须先备份并核实恢复方案。

## 登录偏好和邮箱找回

记住账号仅在用户勾选并成功登录后按后台 id 保存用户名。取消勾选会清除当前后台记录。共用设备不建议勾选。

启用邮箱找回前应用 000005 迁移，宿主身份服务实现 RecoveryDirectory。按 user_type 精确匹配唯一已验证邮箱，锁定账号行并重新检查活动主体，地址不唯一或未验证时返回空。密码更新必须与重置码消费、会话撤销及审计使用同一数据库事务。采用标准 password 哈希字段。重置不解除 Google 认证。宿主须配置真实邮件服务和发件人，不允许 log 驱动记录重置码。仅预览管理员可以通过本地环境变量 VMA_PREVIEW_VERIFIED_EMAIL 指定已核实邮箱。首次重置成功后本地初始密码文件失效。

入口为各后台路径下的 forgot-password。POST password/request 只接受 email。发送请求按 IP 和邮箱限频，账号不存在时返回相同提示。事务提交后在请求结束阶段发信，接口成功不代表投递成功。POST password/reset 接收 email、code、password、password_confirmation。新码替代旧码，15 分钟过期，一次使用。定期运行 multi-admin:prune-security。不要记录表单、邮件正文和重置码。回退先关闭邮件找回并回退前后端，再评估是否移除专用表。

## SMTP 邮件服务与已验证邮箱

应用 000006 迁移并实现 BoundEmailDirectory。已存在的后台需要宿主明确授予带后台前缀的 manage.smtp.read、manage.smtp.edit、manage.smtp.test，均要求 manage.settings.read。用户邀请需要 manage.users.read 与 manage.users.invite。仅本机预览的初始受保护角色由预览入口补齐权限。生产环境通过宿主审核流程授权。

1. 系统设置 → SMTP 邮件服务。输入公网域名、TLS 465 或 STARTTLS 587、账号、授权码、发件人和变更原因。确认当前登录密码，已绑定 Google 验证器的用户还需新动态码。配置按后台和主体加密保存，切换服务器、端口或账号必须重新填写授权码。
2. 可先关闭服务保存配置，填写测试收件邮箱，发送测试邮件。SMTP 接受后仍需检查收件箱。确认收到后再启用。禁用已配置的 SMTP 会停止该主体发送绑定与找回邮件。没有配置时，原有密码找回仍可使用宿主已配置的真实邮件服务。
3. 用户管理 → 邮箱绑定。本人可绑定或换绑。管理员只能邀请同主体普通成员首次绑定。收件人本人登录后在双重认证页面核对并输入完整邮箱、8 位验证码、当前密码及已启用的动态验证码。验证码有效期 10 分钟，重新发送后旧码失效。未确认前原邮箱仍然有效。
4. 同一后台的已验证邮箱唯一，用户列表仅展示掩码。找回密码按绑定后台、账号和主体复核。邮箱或 SMTP 凭据不能写入日志。保护 APP_KEY 并备份，变更密钥前安排密文重加密和邮箱检索摘要重建。定期运行 multi-admin:prune-security。

仅允许可解析为公网 IPv4 的邮件服务器，连接时验证证书和主机名。部署环境应限制出站连接，禁止在代理、监控和调试工具记录请求正文或邮件内容。回退时先禁用服务，恢复对应后端及前端版本并保留两张表，避免丢失已验证邮箱。

## 个人中心

从右上角头像菜单进入个人中心。强制绑定 Google 双重认证时仅开放认证设置。个人设备接口 profile/devices 和 profile/devices/revoke 始终限制为当前后台、主体和本人，成员设备管理另需对应权限。

修改密码依赖 RecoveryDirectory，需校验当前密码和已启用的动态验证码。新密码为 14 至 64 位可打印 ASCII 字符（不含空格）。修改后保留 Google 绑定，撤销该账号所有多后台会话。邮箱绑定及换绑依赖 BoundEmailDirectory 和当前主体已启用的 SMTP，验证成功后新邮箱才生效。用户管理可向符合权限的成员发送邀请，由本人在个人中心验证。

## 品牌设置

执行包迁移后，在开启 management 的后台为可信平台管理角色分配 manage.settings.read、manage.brand.read 和 manage.brand.edit（带后台 ID 前缀）。多主体后台请在 panel.php 指定 brand_subject 为负责该后台的管理主体，避免将全后台展示权限授予普通租户。保存需要当前密码、已启用的动态验证码及修改原因。权限、版本及审计在同一事务校验。

品牌和验证码策略按固定后台 ID 隔离。升级前保持原 APP_NAME 和面板注册，备份后执行迁移，核对有效策略后再改名。仅复制匹配原名称和面板的配置，保留未知来源记录且不覆盖新值。独立项目使用独立数据库。默认取 lang/zh_CN/admin.php、lang/en/admin.php 中以下划线或连字符等组成的小写应用名对应的文案，panel.php 可用 lang_key 覆盖语言键。中文缺省沿用面板 brand 或 name，英文留空跟随中文。系统设置中保存的名称优先。切换 APP_NAME 仅重新匹配默认译文，宿主可指定 fallback_lang_key。请固定各部署自身的 CACHE_PREFIX、REDIS_PREFIX 和 SESSION_COOKIE。修改 Laravel 环境配置时应同步更新配置缓存。

登录前 GET {api_prefix}/branding 仅返回公开展示字段，请勿上传敏感材料。图片需要 PHP GD，客户端缩放，服务端验证尺寸并重新编码。发布支持品牌设置的前端一次后，保存自动更新当前窗口并通知同源标签页，其他窗口聚焦或前台每 30 秒同步。回退展示可重新保存原值，前端回滚不清空 vma_brands。

### Logo 模式

品牌设置支持 initials（默认）、payment、custom。已有上传图的旧记录沿用 custom。简称可填写 1–3 个文字或数字，留空时从当前语言的品牌名称提取。生成图标默认跟随主题色，可指定独立颜色。自定义上传使用图片本身的颜色。未单独上传浏览器图标时自动同步当前 Logo。保存后复用现有品牌同步机制，不需要额外迁移或重新构建。

## Admin 内置超级管理员

本项目本地预览的 Admin 配置指定 super_admin_subject 为 preview-admin。仅当管理功能已开启，后台 ID 为 admin，主体与该配置严格匹配，受保护账号的主键与认证 ID 均为 1，用户名为 cmsadmin 时，才免角色授权。启用的已注册权限和菜单自动生效。用户类型、主体边界、登录验证、二次验证、业务策略、受保护对象、授权范围与审计仍然生效。操作审计通过 super_admin 标记权限来源。

本地预览 ID 2 为 admin，继续使用原管理员角色。账号调整前的历史日志保留原始 ID，分界事件为 local/account-migration。新建本地预览库使用独立随机初始密码，已有库不会自动覆盖密码。其他宿主默认不启用该特权，需自行核验固定账号和主体后配置。撤销特权时移除 super_admin_subject 并撤销相关会话，先确认 ID 2 仍能管理后台。前端版本回滚不会恢复账号或角色映射。

## 登录行为验证

本包直接依赖 chencongbao/tianai-captcha-php ^1.0，由 Composer 从 Packagist 安装。宿主只为多后台包配置本地 path 软链接。保留自动发现，本包在 register 阶段设置 tianai.routes_enabled=false，关闭全局接口。后台在 panel.php 显式设置 login_captcha 为 true，未启用的后台沿用原登录流程。依赖 PHP GD 和支持跨请求存储、原子锁的 Laravel 默认缓存，多实例应共用缓存。启用前先部署新前端，重建已有路由缓存。回滚旧前端前须同步恢复此前的面板配置。

点击登录后按当前策略弹出行为验证，后台提供 captcha/client、captcha/gen、captcha/check。题目默认 90 秒有效，登录凭证默认 120 秒有效，绑定后台、IP 及客户端，登录前一次性核销。验证通过且密码正确后，已绑定 Google 的账号收到 otp_challenge，前端以 captcha_token 传回，附带当前账号、密码和动态验证码。第二步限时 60 秒并绑定用户名，完成前不会签发登录令牌。取消或超时后重新登录。请勿记录提交内容、轨迹或凭证。

### 系统设置 → 安全设置

执行 000008 迁移，启用 login_captcha，在 panel.php 指定 security_subject 为管理主体，给可信角色分配 manage.settings.read、manage.security.read 和 manage.security.edit。使用配套 Tianai 包的增强组件及带命名空间的风控实现。captcha_font 指定服务端可读的中文字体后可用全部 16 种交互题型。配置按应用名与后台隔离，保存需密码、已启用的 Google 动态码及修改原因。部署配置 require_totp 的强制要求不能由后台解除。

默认随机池为 SLIDER_V2、CURVE2、ROTATE、PUZZLE。固定模式选一种，智能模式按 IP 风险在已选题型中优先选普通或复杂题型，没有对应类别时沿用已选集合。开启风控时按后台和 IP 累计失败，120 秒无新增失败清零，重复轨迹计两次，默认阈值 5，锁定 10 分钟。修改设置更新版本，旧题及凭证失效。预览使用独立作用域，成功仅返回预览结果。

恢复原策略可重新保存原值。若回退至单一题型版，需要同时回退验证码控制器、前端、配套组件及面板配置，保留策略表以便恢复。

## 顶部工具栏

头像左侧依次为当前页面刷新、通知、锁屏和确认退出。通知仅展示空状态。POST security/lock 仅锁定当前会话，刷新后由 me 返回锁定状态。锁定时仅允许查询锁定状态、退出或 POST security/unlock，解锁需当前账号密码和已启用的 Google 动态验证码。解锁后重新读取权限、菜单和原路径。回退到不支持锁屏的旧版前先解锁或退出，遗留锁定会话需重新登录。

列表组件从 frontend/apps/web-antd/src/components/list 引入。ListPage 提供筛选、刷新、工具栏和分页，ListField 统一搜索输入布局，ListTable 复用 Vxe Grid。只读接口 page_size 支持 10、20、50，权限与菜单按完整树在本地分页。当前页导出由服务端再次鉴权并限制字段，仅受保护超级管理员可用。

### 扩展语言

前后端共用 resources/locales.json。当前仅开启 zh-CN 和 en-US，每个面板可通过 locales 和 default_locale 限定语言与默认值。新增语种时配置 label、laravel、ant，不添加 legacy 后缀。同步维护 resources/lang/{语言代码}、frontend/apps/web-antd/src/locales/{语言代码}、Vben 和宿主译文。执行 pnpm check:locales、pnpm typecheck 及后端测试后重新构建各面板前端。语言链为当前、面板默认、系统回退。品牌 translations 在原 JSON 内按语言代码保存，原有中文及英文键继续兼容。
