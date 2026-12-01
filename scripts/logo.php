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
// SuiteCRM rewrites the image to clean it (verify_image_file): it must be ours.
is_writable($path) || fail("image non modifiable par www-data « $path »");
$mime = getimagesize($path)['mime'] ?? '';
in_array($mime, ['image/png', 'image/jpeg', 'image/gif'], true)
    || fail('ce fichier n\'est pas une image PNG, JPEG ou GIF' . ($mime !== '' ? " (c'est $mime)" : ''));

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
    // The checks above passed: what is left is the content scan of SuiteCRM
    // (text such as <script or <meta inside the file, logged as « Found … »).
    fail("image refusée par SuiteCRM ($mime) : contenu suspect, à réenregistrer depuis un éditeur d'images");
}

// SuiteCRM 8 lists the images of the theme once and keeps the list in its
// cache (ThemeImageService, pool cache.app): without clearing it, the header
// keeps showing the previous logo.
$output = [];
exec('php /var/www/html/bin/console cache:pool:clear cache.app 2>&1', $output, $status);
$status === 0 || fail("logo posé, mais cache non vidé :\n" . implode("\n", $output));

echo "  Logo de l'instance posé.\n";
