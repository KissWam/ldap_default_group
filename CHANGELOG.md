# 变更日志

## v1.1.0
- 新增默认分组选择策略 `selection_strategy`：`dynamic_first`（原有口径，默认兼容）与 `deepest_first`（按 `glpi_groups.level` 组织层级末级优先），仅对新增、默认分组为空或失效的用户生效，不改写存量
- 配置页新增只读「策略差异预览」表，供人工判读是否回填存量
- 配置页重构为卡片/表单组布局，补充覆盖策略、选择策略、生效范围与协同排障说明；保存后返回本页便于复核预览；适配暗色主题对比度
- 配置页增加「LDAP 用户与群组治理总览」入口（Full path 插件激活时显示）

## v1.0.3
- **GLPI 12 兼容性更新**
- 适配 GLPI 12 的 hook 注册与 `check_prerequisites` 判定
- 更新插件要求范围至 GLPI 12.0.x
- 保留 GLPI 10/11 兼容

## v1.0.2
- 新增插件配置页面与三项配置开关
- 尊重手动默认分组（仅在为空或失效时自动设置）
- 删除默认分组关联时自动修复
- 修复配置页权限与 CSRF 的错误
- 补充 `locales/` 多语言文件与 `LICENSE`
- 规范 `plugin_ldapdefaultgroup_check_config($verbose=false)` 签名
- 提供插件目录 XML 元数据文件 `ldapdefaultgroup.xml`

## v1.0.1
- 更新作者信息显示
- 修复兼容性问题

## v1.0.0
- 初始版本发布
- 实现 LDAP 用户同步时自动设置默认分组功能
- 支持优先选择动态群组
