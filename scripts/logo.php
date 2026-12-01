<?php

// Sets the logo of the instance: the same thing as Administration → Paramètres
// système → logo, a function of SuiteCRM itself (not of an extension). The
// image is checked as an upload would be (PNG, JPEG or GIF, read as an image),
// then copied to custom/themes/default/images/company_logo.png for every theme.
//
// Run as www-data inside the app container, with the image copied into it.
//
// @usage docker exec -u www-data <container> php /usr/local/share/suitecrm/logo.php /tmp/logo.png

declare(strict_types=1);

/**
 * Stops with a message in French.
 */
function fail(string $message): never
{
    fwrite(STDERR, "  logo : $message\n");
    exit(1);
}

$path = $argv[1] ?? '';
$path !== '' && is_file($path) || fail("image introuvable « $path »");
filesize($path) <= 2 * 1024 * 1024 || fail('image trop lourde (2 Mo au plus)');

if (!defined('sugarEntry')) {
    define('sugarEntry', true);
}
chdir('/var/www/html/public/legacy');
require_once 'include/entryPoint.php';
require_once 'modules/Configurator/Configurator.php';

global $current_user;
$current_user = BeanFactory::getBean('Users', '1');

$configurator = new Configurator();
if ($configurator->saveCompanyLogo($path) === false) {
    fail('image refusée (attendu : PNG, JPEG ou GIF) : ' . $configurator->getError());
}

echo "  Logo de l'instance posé.\n";
