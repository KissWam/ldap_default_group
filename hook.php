<?php

// 确保不能直接访问文件
if (!defined('GLPI_ROOT')) {
    die('Sorry. You can\'t access this file directly.');
}

// 由GLPI自动加载核心类，无需手动include

/**
 * 用户添加后的钩子函数
 * 当通过LDAP创建新用户时触发
 */
function plugin_ldapdefaultgroup_item_add_user($item) {
    // 只处理通过LDAP认证创建的用户
    if (!isset($item->fields['auths_id']) || $item->fields['auths_id'] == 0) {
        return true;
    }
    
    // 调用设置默认分组的函数
    plugin_ldapdefaultgroup_set_default_group($item->fields['id']);
    
    return true;
}

/**
 * 用户更新后的钩子函数
 * 当LDAP同步更新用户时触发
 */
function plugin_ldapdefaultgroup_item_update_user($item) {
    global $DB;
    
    if (!isset($item->fields['auths_id']) || $item->fields['auths_id'] == 0) {
        return true;
    }

    $cfg = plugin_ldapdefaultgroup_get_config();

    if (!empty($cfg['only_when_empty'])) {
        if (empty($item->fields['groups_id']) || (int)$item->fields['groups_id'] === 0) {
            plugin_ldapdefaultgroup_set_default_group($item->fields['id'], false);
        }
    } else {
        $force = !empty($cfg['override_manual']);
        plugin_ldapdefaultgroup_set_default_group($item->fields['id'], $force);
    }
    
    return true;
}

function plugin_ldapdefaultgroup_item_add_group_user($item) {
    if (!isset($item->fields['users_id'])) {
        return true;
    }

    $users_id = (int)$item->fields['users_id'];

    $user = new User();
    if ($user->getFromDB($users_id)) {
        if (empty($user->fields['auths_id']) || (int)$user->fields['auths_id'] === 0) {
            return true;
        }

        $cfg = plugin_ldapdefaultgroup_get_config();
        if (!empty($cfg['only_when_empty'])) {
            if (empty($user->fields['groups_id']) || (int)$user->fields['groups_id'] === 0) {
                plugin_ldapdefaultgroup_set_default_group($users_id, false);
            }
        } else {
            $force = !empty($cfg['override_manual']);
            plugin_ldapdefaultgroup_set_default_group($users_id, $force);
        }
    }

    return true;
}

function plugin_ldapdefaultgroup_item_delete_group_user($item) {
    if (!isset($item->fields['users_id']) || !isset($item->fields['groups_id'])) {
        return true;
    }

    $users_id = (int)$item->fields['users_id'];
    $deleted_group_id = (int)$item->fields['groups_id'];

    $user = new User();
    if ($user->getFromDB($users_id)) {
        if (empty($user->fields['auths_id']) || (int)$user->fields['auths_id'] === 0) {
            return true;
        }

        $cfg = plugin_ldapdefaultgroup_get_config();
        if ((int)$user->fields['groups_id'] === $deleted_group_id) {
            if (!empty($cfg['repair_on_delete'])) {
                plugin_ldapdefaultgroup_set_default_group($users_id, false);
            }
        }
    }

    return true;
}

/**
 * 设置用户的默认分组为第一个群组
 * 
 * @param int $users_id 用户ID
 * @return bool
 */
function plugin_ldapdefaultgroup_set_default_group($users_id, $force = false) {
    global $DB;
    $user = new User();
    if (!$user->getFromDB($users_id)) {
        return false;
    }

    $current_group_id = (int)$user->fields['groups_id'];

    if ($current_group_id > 0 && !$force) {
        $has = $DB->request([
            'SELECT' => ['id'],
            'FROM'   => 'glpi_groups_users',
            'WHERE'  => [
                'users_id'  => $users_id,
                'groups_id' => $current_group_id
            ],
            'LIMIT'  => 1
        ]);
        if (count($has) > 0) {
            return true;
        }
    }

    $cfg = plugin_ldapdefaultgroup_get_config();
    $groups_id = plugin_ldapdefaultgroup_pick_group_id(
        $users_id,
        (string)($cfg['selection_strategy'] ?? 'dynamic_first')
    );

    if ($groups_id <= 0) {
        if ($current_group_id !== 0) {
            $user->update([
                'id'        => $users_id,
                'groups_id' => 0,
                '_no_history' => true
            ]);
        }
        return true;
    }

    if ($current_group_id === $groups_id) {
        return true;
    }

    $result = $user->update([
        'id'        => $users_id,
        'groups_id' => $groups_id,
        '_no_history' => true
    ]);

    if ($result) {
        if (class_exists('Toolbox')) {
            Toolbox::logInFile(
                "ldapdefaultgroup",
                sprintf(
                    "为用户 ID %d 自动设置默认分组为 ID %d\n",
                    $users_id,
                    $groups_id
                )
            );
        }
        return true;
    }

    return false;
}
/**
 * 按策略从用户的群组关系中选择首选群组 ID。
 *
 * - dynamic_first（默认，向后兼容）：is_dynamic DESC, relation id ASC
 * - deepest_first（组织层级末级优先）：group.level DESC, is_dynamic DESC, relation id ASC
 *   依赖 Full path of organizational structure 插件维护的 glpi_groups.level/completename；
 *   若层级未建立（level 全为 1 或 0），结果自然退化为动态优先，不产生副作用。
 *
 * @return int 0 表示用户无群组关系
 */
function plugin_ldapdefaultgroup_pick_group_id($users_id, $strategy = 'dynamic_first') {
    global $DB;

    $rows = [];
    $iterator = $DB->request([
        'SELECT' => ['id', 'groups_id', 'is_dynamic'],
        'FROM'   => 'glpi_groups_users',
        'WHERE'  => ['users_id' => (int)$users_id]
    ]);
    foreach ($iterator as $row) {
        $rows[] = [
            'rel_id'    => (int)$row['id'],
            'groups_id' => (int)$row['groups_id'],
            'is_dynamic' => (int)$row['is_dynamic'],
            'level'     => 1,
        ];
    }
    if (count($rows) === 0) {
        return 0;
    }

    if ($strategy === 'deepest_first') {
        $ids = array_values(array_unique(array_column($rows, 'groups_id')));
        $levels = [];
        $git = $DB->request([
            'SELECT' => ['id', 'level'],
            'FROM'   => 'glpi_groups',
            'WHERE'  => ['id' => $ids]
        ]);
        foreach ($git as $grow) {
            $levels[(int)$grow['id']] = (int)$grow['level'];
        }
        foreach ($rows as &$r) {
            $r['level'] = $levels[$r['groups_id']] ?? 1;
        }
        unset($r);
    }

    usort($rows, function ($a, $b) use ($strategy) {
        if ($strategy === 'deepest_first' && $a['level'] !== $b['level']) {
            return $b['level'] <=> $a['level'];
        }
        if ($a['is_dynamic'] !== $b['is_dynamic']) {
            return $b['is_dynamic'] <=> $a['is_dynamic'];
        }
        return $a['rel_id'] <=> $b['rel_id'];
    });

    return (int)$rows[0]['groups_id'];
}

function plugin_ldapdefaultgroup_get_config() {
    $context = 'ldapdefaultgroup';
    $values = Config::getConfigurationValues($context, [
        'only_when_empty',
        'override_manual',
        'repair_on_delete',
        'selection_strategy'
    ]);
    if (!isset($values['only_when_empty'])) {
        $values['only_when_empty'] = 1;
    }
    if (!isset($values['override_manual'])) {
        $values['override_manual'] = 0;
    }
    if (!isset($values['repair_on_delete'])) {
        $values['repair_on_delete'] = 1;
    }
    if (!isset($values['selection_strategy'])
        || !in_array($values['selection_strategy'], ['dynamic_first', 'deepest_first'], true)) {
        $values['selection_strategy'] = 'dynamic_first';
    }
    return $values;
}

/**
 * 只读预览：两套默认分组选择策略结果不同的 LDAP 用户。
 * 不做任何写库操作，供人工判读后再决定是否回填存量。
 */
function plugin_ldapdefaultgroup_strategy_preview_rows($limit = 50) {
    global $DB;

    $users = [];
    $it = $DB->request([
        'SELECT' => ['id', 'name', 'groups_id'],
        'FROM'   => 'glpi_users',
        'WHERE'  => ['auths_id' => ['>', 0]]
    ]);
    foreach ($it as $row) {
        $users[(int)$row['id']] = [
            'id'        => (int)$row['id'],
            'name'      => (string)$row['name'],
            'groups_id' => (int)$row['groups_id'],
        ];
    }
    if (count($users) === 0) {
        return ['total' => 0, 'rows' => []];
    }

    $rels = [];
    $it = $DB->request([
        'SELECT' => ['id', 'users_id', 'groups_id', 'is_dynamic'],
        'FROM'   => 'glpi_groups_users',
        'WHERE'  => ['users_id' => array_keys($users)]
    ]);
    foreach ($it as $row) {
        $uid = (int)$row['users_id'];
        $rels[$uid][] = [
            'rel_id'     => (int)$row['id'],
            'groups_id'  => (int)$row['groups_id'],
            'is_dynamic' => (int)$row['is_dynamic'],
        ];
    }

    $groups = [];
    $it = $DB->request([
        'SELECT' => ['id', 'level', 'completename'],
        'FROM'   => 'glpi_groups'
    ]);
    foreach ($it as $row) {
        $groups[(int)$row['id']] = [
            'level'        => (int)$row['level'],
            'completename' => (string)$row['completename'],
        ];
    }

    $diff = [];
    foreach ($users as $uid => $u) {
        if (empty($rels[$uid])) {
            continue;
        }
        $candidates = $rels[$uid];
        foreach ($candidates as &$c) {
            $c['level'] = $groups[$c['groups_id']]['level'] ?? 1;
        }
        unset($c);

        $dyn = $candidates;
        usort($dyn, function ($a, $b) {
            if ($a['is_dynamic'] !== $b['is_dynamic']) {
                return $b['is_dynamic'] <=> $a['is_dynamic'];
            }
            return $a['rel_id'] <=> $b['rel_id'];
        });
        $deep = $candidates;
        usort($deep, function ($a, $b) {
            if ($a['level'] !== $b['level']) {
                return $b['level'] <=> $a['level'];
            }
            if ($a['is_dynamic'] !== $b['is_dynamic']) {
                return $b['is_dynamic'] <=> $a['is_dynamic'];
            }
            return $a['rel_id'] <=> $b['rel_id'];
        });

        $dyn_id  = (int)$dyn[0]['groups_id'];
        $deep_id = (int)$deep[0]['groups_id'];
        if ($dyn_id === $deep_id) {
            continue;
        }
        $diff[] = [
            'users_id'      => $uid,
            'name'          => $u['name'],
            'current'       => $u['groups_id'],
            'dynamic_first' => $dyn_id,
            'deepest_first' => $deep_id,
            'dynamic_name'  => $groups[$dyn_id]['completename'] ?? ('#' . $dyn_id),
            'deepest_name'  => $groups[$deep_id]['completename'] ?? ('#' . $deep_id),
        ];
    }

    return ['total' => count($diff), 'rows' => array_slice($diff, 0, max(1, (int)$limit))];
}
