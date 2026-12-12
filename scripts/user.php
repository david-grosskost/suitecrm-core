<?php

// Creates or updates an administrator of the instance, found by its login:
// the users of a demo (the salesperson, the prospect), later of a client
// project. Safe to run again: the user is updated, never duplicated.
//
// Two ways to give the password, never printed:
// - USER_PASSWORD_HASH: the hash SuiteCRM stores (bcrypt of the md5 of the
//   password, see make user@password-hash). The password itself never leaves the
//   person who chose it: the same one opens every demo (the salesperson).
// - USER_PASSWORD: the password itself, generated on the server.
// With USER_PASSWORD_ONCE=1, either opens one session only, then SuiteCRM asks
// for a new one (the prospect: generated on the server, or by the
// suite-manager, which sends only its hash).
//
// The login is USER_NAME, or else first name dot last name, lowercase and
// without accents: « Jean-François Dupont » gives jean-francois.dupont. (SuiteCRM signs in
// by login only, not by e-mail.)
//
// Run as www-data inside the app container. Settings come from the environment.
//
// @usage docker exec -u www-data -e USER_NAME -e USER_FIRST_NAME -e USER_LAST_NAME \
//          -e USER_EMAIL -e USER_PASSWORD_HASH <container> php /usr/local/share/suitecrm/user.php
//        docker exec -u www-data -e USER_NAME … -e USER_PASSWORD -e USER_PASSWORD_ONCE=1 <container> php …

declare(strict_types=1);

/**
 * Stops with a message in French.
 */
function fail(string $message): never
{
    fwrite(STDERR, "  user : $message\n");
    exit(1);
}

/**
 * An environment variable, '' when absent.
 */
function setting(string $name): string
{
    $value = getenv($name);

    return is_string($value) ? trim($value) : '';
}

/**
 * "Jean-François" → "jean-francois": lowercase ASCII, words joined by hyphens.
 */
function kebab(string $name): string
{
    $ascii = function_exists('transliterator_transliterate')
        ? (string) transliterator_transliterate('Any-Latin; Latin-ASCII', $name)
        : (string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name);

    return trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($ascii)), '-');
}

$firstName = setting('USER_FIRST_NAME');
$lastName = setting('USER_LAST_NAME');
$lastName !== '' || fail('USER_LAST_NAME manquant');
$login = setting('USER_NAME');
if ($login === '') {
    $login = implode('.', array_filter([kebab($firstName), kebab($lastName)]));
}
$email = setting('USER_EMAIL');
$hash = setting('USER_PASSWORD_HASH');
$password = setting('USER_PASSWORD');
$once = setting('USER_PASSWORD_ONCE') === '1';

preg_match('/^[a-z0-9][a-z0-9._-]{1,59}$/', $login) === 1
    || fail("identifiant invalide « $login » (minuscules, chiffres, point, tiret, 2 à 60 caractères)");
// SuiteCRM wants an address for every user (forgotten password, notifications).
filter_var($email, FILTER_VALIDATE_EMAIL) !== false || fail("USER_EMAIL manquant ou invalide « $email »");
($hash === '') !== ($password === '') || fail('donner USER_PASSWORD_HASH ou USER_PASSWORD, un seul des deux');
$hash === '' || preg_match('/^\$2[aby]\$\d{2}\$[.\/A-Za-z0-9]{53}$/', $hash) === 1
    || fail('USER_PASSWORD_HASH invalide (attendu : une empreinte bcrypt, voir make user@password-hash)');
$password === '' || strlen($password) >= 12 || fail('USER_PASSWORD trop court (12 caractères au moins)');

if (!defined('sugarEntry')) {
    define('sugarEntry', true);
}
chdir('/var/www/html/public/legacy');
require_once 'include/entryPoint.php';

/** @var array<string, mixed> $sugar_config Set by SuiteCRM's entryPoint.php */
global $sugar_config, $current_user;

// Saves are made in the name of the first administrator.
$current_user = BeanFactory::getBean('Users', '1');

$user = BeanFactory::newBean('Users');
$user instanceof User || fail('module Users introuvable');
$found = $user->retrieve_by_string_fields(['user_name' => $login]);
$created = !$found instanceof User;
if (!$created) {
    $user = $found;
}

$user->user_name = $login;
$user->first_name = $firstName;
$user->last_name = $lastName;
$user->is_admin = 1;
$user->status = 'Active';
$user->employee_status = 'Active';
// Primary address, saved with the user.
$user->email1 = $email;
if ($created) {
    // A new user without a password makes save() run GeneratePassword.php
    // (generate a password and e-mail it). A throwaway hash, replaced below,
    // keeps it off.
    $user->user_hash = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
}
$user->save();

// The same preferences as the first administrator (post-install.php): French
// formats, no setup wizard at the first login.
$preferences = [
    'datef' => $sugar_config['datef'],
    'timef' => $sugar_config['timef'],
    'dec_sep' => $sugar_config['default_decimal_seperator'],
    'num_grp_sep' => $sugar_config['default_number_grouping_seperator'],
    'export_delimiter' => $sugar_config['export_delimiter'],
    'currency' => '-99',
    'timezone' => 'Europe/Paris',
    'ut' => '1',
];
foreach ($preferences as $name => $value) {
    $user->setPreference($name, $value);
}
$user->savePreferencesToDB();

if ($hash !== '') {
    $db = DBManagerFactory::getInstance();
    $now = TimeDate::getInstance()->nowDb();
    $db->query(sprintf(
        "UPDATE users SET user_hash = %s, system_generated_password = %s, pwd_last_changed = %s WHERE id = %s",
        $db->quoted($hash),
        $db->quoted($once ? '1' : '0'),
        $db->quoted($now),
        $db->quoted((string) $user->id),
    ));
    $kind = $once
        ? 'mot de passe à usage unique (empreinte), à changer à la première connexion'
        : 'mot de passe choisi par son titulaire (empreinte)';
} else {
    $user->setNewPassword($password, $once ? '1' : '0');
    $kind = $once ? 'mot de passe à usage unique, à changer à la première connexion' : 'mot de passe choisi';
}

printf("  Administrateur %s %s : %s.\n", $login, $created ? 'créé' : 'mis à jour', $kind);
