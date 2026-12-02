<?php

// Removes the demo data from the instance, and only it: the records of the
// register the seeders keep (table seed_records, SeedContext), deleted as
// SuiteCRM does it (mark_deleted: the record and its links). Whatever someone
// typed in the demo stays, a note on a demo account included (it loses that
// link). For the passage of a demo to production; safe to run again.
// Runs inside the app container, as www-data.
//
// @usage php /usr/local/share/suitecrm/database/seeders/unseed.php

declare(strict_types=1);

use SuiteCrmCore\Seed\SeedContext;

if (!defined('sugarEntry')) {
    define('sugarEntry', true);
}

$seedersDir = __DIR__;
chdir('/var/www/html/public/legacy');
require_once 'include/entryPoint.php';
require_once $seedersDir . '/src/SeedContext.php';

// Deleted by the administrator, as the seeders created them.
global $current_user;
$current_user = BeanFactory::getBean('Users', '1');
if (!$current_user instanceof User || empty($current_user->id)) {
    fwrite(STDERR, "unseed : administrateur introuvable, SuiteCRM est-il installé ?\n");
    exit(1);
}

$db = DBManagerFactory::getInstance();
SeedContext::createRegister();

// The newest first: opportunities and contacts before their accounts.
$result = $db->query('SELECT module, record_id FROM ' . SeedContext::REGISTER . ' ORDER BY seeded_at DESC, module DESC');
$records = [];
while (is_array($row = $db->fetchByAssoc($result, false))) {
    if (is_string($row['module'] ?? null) && is_string($row['record_id'] ?? null)) {
        $records[] = [$row['module'], $row['record_id']];
    }
}

$removed = [];
foreach ($records as [$module, $id]) {
    $bean = BeanFactory::getBean($module, $id);
    if ($bean instanceof SugarBean && !empty($bean->id)) {
        $bean->mark_deleted($id);
        $removed[$module] = ($removed[$module] ?? 0) + 1;
    }
    $db->query(sprintf(
        'DELETE FROM %s WHERE module = %s AND record_id = %s',
        SeedContext::REGISTER,
        $db->quoted($module),
        $db->quoted($id),
    ));
}

ksort($removed);
foreach ($removed as $module => $count) {
    printf("  %-20s %d fiche(s) retirée(s)\n", $module, $count);
}
printf("  Données de démo retirées : %d fiche(s)%s.\n", array_sum($removed), $removed === [] ? ' (aucune dans le registre)' : '');
