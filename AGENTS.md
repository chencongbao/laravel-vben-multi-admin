# 多后台包开发约定

本包独立维护，离开宿主后仍须可安装和测试。先检查包内 Git 差异，避免修改宿主私有实现、vendor、node_modules 和生成产物。使用本项目时另读根目录 docs/backend-standards.md、docs/frontend-standards.md 与 docs/security-isolation.md。

## PHP

- PHP 8.5、Laravel 13。按业务拆分请求校验、授权、查询、写入和响应；沿用现有 Contracts、Context、Forms、Models 及日志服务。禁止向 Gateway 和 Manager 持续堆入独立业务流程。新模块先写契约测试。
- 面板由受信任的注册配置确定。目标面板、主体、账号和资源逐项授权，写操作在事务内复核。管理员特权走既有身份判定。日志详情、统计、导出和时间线遵守同一可见性。密码、令牌、动态码、密钥均不得入日志。
- 迁移兼容现有数据与全新安装，关注 MySQL 标识符比较、并发及重复执行。开发依赖使用 require-dev。不得硬编码宿主域名、品牌、账号密码或预建其他业务后台。
- 包根运行 composer test、composer analyse、composer format:check，或 composer check。定向修正用 vendor/bin/pint 文件路径。保留失败与拒绝用例。

## 前端

- 在 frontend/apps/web-antd/src 按功能组织 Vue 3 和 TypeScript。复用 session.ts 与公共列表、弹窗、主题和中英文资源。服务端决定权限，组件负责展示。偏好按面板、用户和页面隔离。
- 在 frontend 运行 pnpm check。可分开运行 pnpm typecheck、pnpm lint:js、pnpm lint:css、pnpm format:check 和 pnpm check:locales。只对明确修改的文件执行 pnpm exec oxfmt --write 文件路径。
- 发布前在隔离环境核对预构建清单、首次安装、重复安装、访问和回滚。不得手改压缩资源。报告检查结果、剩余风险和部署范围。
- 支持任意数量的语言。新增功能按语言代码查找翻译，遵守当前面板的回退规则，不新增 english 布尔分支或逐语种字段。前后端、UI 组件与请求头须使用一致的语言映射。扩展时增加第三语言回归样本。
