<?php

// Production: sends SuiteCRM's emails through the client's mail server.
// The settings come from the GitHub environment production (SMTP_* variables,
// SMTP_PASSWORD secret), written to .env.local by each deployment (devkit,
// deploy.yml and server.sh) and given to the app by compose.prod.yaml.
//
// - the system outgoing account (notifications, reminders, campaigns) uses
//   that server, with its user and password (encrypted by SuiteCRM itself);
// - the sender of the notifications is SMTP_FROM_ADDRESS / SMTP_FROM_NAME;
// - the users' own outgoing accounts and the inbound mailboxes are not
//   touched: in production, they are real accounts set by the client.
//
// Runs as www-data, at install (suitecrm-install) and at each start of the app
// container (suitecrm-entrypoint), only when SMTP_HOST is set and
// MAIL_SMTP_HOST (Mailpit, local and demo) is not: without SMTP_HOST, the
// administrator sets the sending in SuiteCRM.
//
// @usage SMTP_HOST=smtp.example.com SMTP_PORT=587 SMTP_SECURITY=tls \
//          SMTP_USER=crm@example.com SMTP_PASSWORD_B64=… \
//          SMTP_FROM_ADDRESS=crm@example.com SMTP_FROM_NAME="Example" \
//          php /usr/local/share/suitecrm/smtp.php

if (!defined('sugarEntry')) {
    define('sugarEntry', true);
}
chdir('/var/www/html/public/legacy');
require_once 'include/entryPoint.php';
require_once 'include/OutboundEmail/OutboundEmail.php';

$host = (string) getenv('SMTP_HOST');
$port = (int) (getenv('SMTP_PORT') ?: 587);
$security = (string) (getenv('SMTP_SECURITY') ?: 'tls');
$user = (string) getenv('SMTP_USER');
$password = base64_decode((string) getenv('SMTP_PASSWORD_B64'), true);
$fromAddress = (string) getenv('SMTP_FROM_ADDRESS');
$fromName = (string) (getenv('SMTP_FROM_NAME') ?: 'SuiteCRM');

// mail_smtpssl of SuiteCRM: 0 none, 1 SSL, 2 TLS (STARTTLS).
$ssl = ['none' => 0, 'ssl' => 1, 'tls' => 2][$security] ?? null;

if ($host === '' || $fromAddress === '' || $ssl === null || $port < 1 || $port > 65535) {
    fwrite(STDERR, "smtp : SMTP_HOST, SMTP_FROM_ADDRESS obligatoires ; SMTP_SECURITY tls, ssl ou none ; SMTP_PORT valide\n");
    exit(1);
}
if ($password === false || ($user !== '' && $password === '')) {
    fwrite(STDERR, "smtp : SMTP_PASSWORD_B64 absent ou illisible alors que SMTP_USER est renseigné\n");
    exit(1);
}

// Saving settings refreshes the admin's cached navigation: it needs a user.
global $current_user;
$current_user = BeanFactory::getBean('Users', '1');
if (!$current_user instanceof User || empty($current_user->id)) {
    fwrite(STDERR, "smtp : administrateur introuvable\n");
    exit(1);
}

// The system account: created by SuiteCRM if it does not exist yet. The
// password is encrypted by OutboundEmail::save().
$system = (new OutboundEmail())->getSystemMailerSettings();
$system->mail_sendtype = 'SMTP';
$system->mail_smtptype = 'other';
$system->mail_smtpserver = $host;
$system->mail_smtpport = $port;
$system->mail_smtpssl = $ssl;
$system->mail_smtpauth_req = $user !== '' ? 1 : 0;
$system->mail_smtpuser = $user;
$system->mail_smtppass = $user !== '' ? $password : '';
$system->smtp_from_name = $fromName;
$system->smtp_from_addr = $fromAddress;
$system->save();

// Sender shown in the admin email settings and used by the notifications.
$administration = BeanFactory::newBean('Administration');
if (!$administration instanceof Administration) {
    fwrite(STDERR, "smtp : module Administration introuvable\n");
    exit(1);
}
$administration->saveSetting('notify', 'fromaddress', $fromAddress);
$administration->saveSetting('notify', 'fromname', $fromName);

echo "  E-mails envoyés par $host:$port ($security), expéditeur $fromAddress.\n";
