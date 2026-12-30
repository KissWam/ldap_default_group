<?php
if (!defined('GLPI_ROOT')) {
    die('Sorry. You can\'t access this file directly.');
}

Session::checkRight('config', READ);

require_once dirname(__DIR__) . '/hook.php';

$context = 'ldapdefaultgroup';
$current = Config::getConfigurationValues($context, [
    'only_when_empty',
    'override_manual',
    'repair_on_delete',
    'selection_strategy'
]);

$defaults = [
    'only_when_empty' => 1,
    'override_manual' => 0,
    'repair_on_delete' => 1,
    'selection_strategy' => 'dynamic_first'
];

foreach ($defaults as $k => $v) {
    if (!isset($current[$k])) {
        $current[$k] = $v;
    }
}
if (!in_array($current['selection_strategy'], ['dynamic_first', 'deepest_first'], true)) {
    $current['selection_strategy'] = 'dynamic_first';
}

if (isset($_POST['save'])) {
    Session::checkRight('config', UPDATE);
    $strategy = isset($_POST['selection_strategy']) ? (string)$_POST['selection_strategy'] : 'dynamic_first';
    if (!in_array($strategy, ['dynamic_first', 'deepest_first'], true)) {
        $strategy = 'dynamic_first';
    }
    $values = [
        'only_when_empty' => isset($_POST['only_when_empty']) ? 1 : 0,
        'override_manual' => isset($_POST['override_manual']) ? 1 : 0,
        'repair_on_delete' => isset($_POST['repair_on_delete']) ? 1 : 0,
        'selection_strategy' => $strategy
    ];
    Config::setConfigurationValues($context, $values);
    global $CFG_GLPI;
    Html::redirect($CFG_GLPI['root_doc'].'/plugins/ldapdefaultgroup/front/config.form.php');
}

Html::header(__('LDAP Default Group', 'ldapdefaultgroup'), $_SERVER['PHP_SELF'], 'config', 'plugins');

echo '<style>';
echo '.ldapgov-guide{background:var(--tblr-bg-surface-secondary,transparent);border:1px solid var(--tblr-border-color,#d8dee4);border-radius:.375rem;padding:.75rem 1rem;color:var(--tblr-body-color,#1d1d1f);line-height:1.55}';
echo '.ldapgov-guide strong,.ldapgov-guide b{color:var(--tblr-body-color,#1d1d1f)}';
echo '.ldapgov-section{margin:1.25rem 0 .5rem;padding-bottom:.35rem;border-bottom:1px solid var(--tblr-border-color,#d8dee4);font-size:1.05rem;font-weight:600;color:var(--tblr-body-color,#1d1d1f)}';
echo '.ldapgov-field{padding:.45rem 0}';
echo '.ldapgov-field>label,.ldapgov-label{display:inline-flex;align-items:center;gap:.5rem;margin:0;font-weight:500;color:var(--tblr-body-color,#1d1d1f);cursor:pointer}';
echo '.ldapgov-help{margin:.2rem 0 0 1.6rem;color:var(--tblr-body-color,#1d1d1f);opacity:.85;font-size:.875rem;line-height:1.5}';
echo '.ldapgov-input{margin:.35rem 0 0 1.6rem;max-width:42rem}';
echo '.ldapgov-input .form-select{width:100%}';
echo '.ldapgov-actions{margin-top:1.25rem;padding-top:.75rem;border-top:1px solid var(--tblr-border-color,#d8dee4)}';
echo '.ldapgov-form code,.ldapgov-guide code,.ldapgov-help code{color:var(--tblr-body-color,#1d1d1f);background:color-mix(in srgb,var(--tblr-body-color,#1d1d1f) 12%,transparent);padding:.05rem .25rem;border-radius:.2rem}';
echo '</style>';

echo '<div class="card"><div class="card-body">';
echo '<h3 class="card-title">'.__('LDAP Default Group', 'ldapdefaultgroup').'</h3>';
echo '<div class="ldapgov-guide mb-3">';
echo '<strong>配置说明：</strong>本插件在 LDAP 用户新增/同步更新、或用户-群组关系增删时触发，仅处理 <code>auths_id &gt; 0</code> 的 LDAP 认证用户，';
echo '从该用户的 <code>glpi_groups_users</code> 成员关系中按所选策略挑出首选群组，写入 <code>glpi_users.groups_id</code>（默认分组）。';
echo '在 LDAP 治理链中位于中间一环：<code>Full path of organizational structure（群组层级）</code> → <strong>LDAP Default Group（用户默认分组）</strong> → <code>Auto Group from User（资产群组）</code>。';
echo '</div>';

echo '<form method="post" action="" class="ldapgov-form">';
echo Html::hidden('save', ['value' => 1]);
echo Html::hidden('_glpi_csrf_token', ['value' => Session::getNewCSRFToken()]);

echo '<div class="ldapgov-section">覆盖策略</div>';

echo '<div class="ldapgov-field">';
echo '<label><input type="checkbox" class="form-check-input" name="only_when_empty" '.($current['only_when_empty'] ? 'checked' : '').'>'.__('Only set when empty', 'ldapdefaultgroup').'</label>';
echo '<div class="ldapgov-help">'.__('If enabled, do not override manual default group.', 'ldapdefaultgroup').' 默认开启；仅在用户默认分组为空（0）时自动设置，保护管理员手工指定的默认分组。</div></div>';

echo '<div class="ldapgov-field">';
echo '<label><input type="checkbox" class="form-check-input" name="override_manual" '.($current['override_manual'] ? 'checked' : '').'>'.__('Override manual choice', 'ldapdefaultgroup').'</label>';
echo '<div class="ldapgov-help">'.__('If enabled, force default group to first priority even if manually set.', 'ldapdefaultgroup').' 默认关闭；仅当「仅在为空时设置」关闭时生效，开启后每次 LDAP 同步都会按策略重算并覆盖用户当前默认分组。</div></div>';

echo '<div class="ldapgov-field">';
echo '<label><input type="checkbox" class="form-check-input" name="repair_on_delete" '.($current['repair_on_delete'] ? 'checked' : '').'>'.__('Repair on group deletion', 'ldapdefaultgroup').'</label>';
echo '<div class="ldapgov-help">'.__('If enabled, when current default group is removed, pick a new one or clear.', 'ldapdefaultgroup').' 默认开启；删除 <code>glpi_groups_users</code> 成员关系且被删组正是该用户默认分组时，自动按策略改选，无候选组则清空为 0。</div></div>';

echo '<div class="ldapgov-section">默认分组选择策略</div>';
echo '<div class="ldapgov-field">';
echo '<label class="ldapgov-label" for="selection_strategy">首选群组排序</label>';
echo '<div class="ldapgov-input">';
echo '<select class="form-select" id="selection_strategy" name="selection_strategy">';
echo '<option value="dynamic_first"'.($current['selection_strategy'] === 'dynamic_first' ? ' selected' : '').'>动态群组优先（原有口径：is_dynamic DESC, 关系 id ASC）</option>';
echo '<option value="deepest_first"'.($current['selection_strategy'] === 'deepest_first' ? ' selected' : '').'>组织层级末级优先（level DESC, is_dynamic DESC, 关系 id ASC）</option>';
echo '</select>';
echo '<div class="ldapgov-help" style="margin-left:0">';
echo '「末级优先」依赖 Full path 插件维护的 <code>glpi_groups.level</code>，优先选择组织路径更深的业务组；若群组层级尚未建立（level 全为 1），结果自然退化为动态优先。<br>';
echo '新策略<strong>仅对新增、默认分组为空或失效的用户生效，不自动改写存量用户的既有默认分组</strong>；请先看下方只读差异预览再决定是否回填。默认值为 <code>dynamic_first</code>。';
echo '</div></div></div>';

echo '<div class="ldapgov-actions"><button type="submit" class="btn btn-primary">'.__('Save').'</button></div>';
echo '</form>';
echo '</div></div>';

// 只读预览：两套策略差异（不写库）
$preview = plugin_ldapdefaultgroup_strategy_preview_rows(50);
echo '<div class="card mt-3"><div class="card-body">';
echo '<h5 class="card-title">策略差异只读预览（共 '.(int)$preview['total'].' 人，最多列出 50 人）</h5>';
echo '<p class="ldapgov-help" style="margin-left:0">以下用户按「动态优先」与「末级优先」选出的默认分组不同。本页仅做只读判读，不修改存量 <code>glpi_users.groups_id</code>；如需统一口径，请人工复核「当前默认组」后再规划回填。</p>';
if (count($preview['rows']) === 0) {
    echo '<div class="alert alert-info mb-0">两套策略结果一致，无差异用户。</div>';
} else {
    echo '<div class="table-responsive"><table class="table table-sm table-striped">';
    echo '<thead><tr><th>用户 ID</th><th>账号</th><th>当前默认组 ID</th><th>动态优先</th><th>末级优先</th></tr></thead><tbody>';
    foreach ($preview['rows'] as $row) {
        echo '<tr>'
            . '<td>'.(int)$row['users_id'].'</td>'
            . '<td>'.htmlspecialchars($row['name'], ENT_QUOTES, 'UTF-8').'</td>'
            . '<td>'.(int)$row['current'].'</td>'
            . '<td>'.(int)$row['dynamic_first'].' '.htmlspecialchars($row['dynamic_name'], ENT_QUOTES, 'UTF-8').'</td>'
            . '<td>'.(int)$row['deepest_first'].' '.htmlspecialchars($row['deepest_name'], ENT_QUOTES, 'UTF-8').'</td>'
            . '</tr>';
    }
    echo '</tbody></table></div>';
}
echo '</div></div>';

echo '<div class="card mt-3"><div class="card-body">';
echo '<h5 class="card-title">协同与排障要点</h5>';
echo '<ul class="mb-2 small ldapgov-help" style="margin-left:0">';
echo '<li>本插件只把群组写入用户默认分组，不修改 <code>glpi_groups_users</code> 成员关系；若用户无 LDAP 群组关系，默认分组会被清空为 0，此时应先排查 AD/LDAP 同步与成员关系。</li>';
echo '<li>「末级优先」的效果取决于 Full path 插件建立的 <code>glpi_groups.level</code> 与 <code>completename</code>；建议先完成群组层级回填，再切换策略。</li>';
echo '<li>自动调整记录写入 GLPI 日志 <code>files/_log/ldapdefaultgroup.log</code>；配置保存后立即生效，无需停用或重装插件。</li>';
echo '</ul>';

// 统一治理入口（仅当 Full path 插件激活时显示，避免死链）
global $DB, $CFG_GLPI;
$gov_active = false;
$gov_it = $DB->request([
    'SELECT' => ['state'],
    'FROM'   => 'glpi_plugins',
    'WHERE'  => ['directory' => 'fullpathoforganizationalstructure'],
    'LIMIT'  => 1
]);
foreach ($gov_it as $gov_row) {
    $gov_active = ((int)$gov_row['state'] === 1);
}
if ($gov_active) {
    echo '<a href="'.htmlspecialchars($CFG_GLPI['root_doc'], ENT_QUOTES, 'UTF-8').'/plugins/fullpathoforganizationalstructure/governance" class="btn btn-outline-primary btn-sm">LDAP 用户与群组治理总览</a>';
}
echo '</div></div>';

Html::footer();
