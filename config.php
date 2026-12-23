<?php  // Moodle configuration file - URDFS (persiste via bind-mount Docker)

// -----------------------------------------------------------------------------
// AUCUN SECRET DANS CE FICHIER.
//
// Les identifiants viennent des variables d'environnement passées aux
// conteneurs par docker-compose, qui les lit lui-même dans le fichier .env
// (non versionné, voir .gitignore). Ce fichier peut donc être partagé sur
// GitHub sans rien exposer.
//
// Pour installer le projet : copier .env.example vers .env et y renseigner
// ses propres valeurs.
// -----------------------------------------------------------------------------

unset($CFG);
global $CFG;
$CFG = new stdClass();

$CFG->dbtype    = getenv('MOODLE_DB_TYPE')     ?: 'pgsql';
$CFG->dblibrary = 'native';
$CFG->dbhost    = getenv('MOODLE_DB_HOST')     ?: 'postgres';
$CFG->dbname    = getenv('MOODLE_DB_NAME')     ?: 'urdfs_moodle';
$CFG->dbuser    = getenv('MOODLE_DB_USER')     ?: 'urdfs_moodle_user';
$CFG->dbpass    = getenv('MOODLE_DB_PASSWORD') ?: '';
$CFG->prefix    = 'mdl_';
$CFG->dboptions = array (
  'dbpersist' => 0,
  'dbport' => '',
  'dbsocket' => '',
  'dbcollation' => 'utf8mb4_unicode_ci',
);

$CFG->wwwroot   = getenv('MOODLE_WWWROOT')   ?: 'http://localhost:8090';
// Derriere Traefik, qui termine le HTTPS et transmet en HTTP au conteneur :
// sans sslproxy, Moodle croirait recevoir du HTTP et redirigerait en boucle.
$CFG->sslproxy  = strpos($CFG->wwwroot, 'https://') === 0;
$CFG->dataroot  = getenv('MOODLE_DATA_ROOT') ?: '/var/www/moodledata';
$CFG->admin     = 'admin';

// Serveur d'envoi des e-mails (hote:port). En developpement : Mailpit, qui
// garde les e-mails sans les delivrer. Vide = fonction mail() de PHP.
$urdfsenv = fn(string $n) => (($v = getenv($n)) === false) ? '' : trim($v);
// Noms partages avec le Hub : MOODLE_SMTP_HOST + MOODLE_SMTP_PORT, _PASSWORD,
// _STARTTLS / _SSL (true/false), _FROM. Les noms MOODLE_SMTP_HOSTS, _SECURE,
// _PASS, MOODLE_NOREPLY restent acceptes et passent en priorite.
$CFG->smtphosts = $urdfsenv('MOODLE_SMTP_HOSTS')
    ?: ($urdfsenv('MOODLE_SMTP_HOST') ? $urdfsenv('MOODLE_SMTP_HOST') . ':' . ($urdfsenv('MOODLE_SMTP_PORT') ?: '587') : '');
// Serveur reel : chiffrement (tls pour le port 587, ssl pour 465), compte et
// mot de passe, adresse d'expedition. Vides = reglages de l'interface.
$urdfsvrai = fn(string $n) => in_array(strtolower($urdfsenv($n)), ['1', 'true', 'yes', 'oui'], true);
$urdfssecure = $urdfsenv('MOODLE_SMTP_SECURE')
    ?: ($urdfsvrai('MOODLE_SMTP_SSL') ? 'ssl' : ($urdfsvrai('MOODLE_SMTP_STARTTLS') ? 'tls' : ''));
if ($urdfssecure !== '') {
    $CFG->smtpsecure = $urdfssecure;
}
if ($urdfsenv('MOODLE_SMTP_USER') && strtolower($urdfsenv('MOODLE_SMTP_AUTH')) !== 'false') {
    $CFG->smtpuser = $urdfsenv('MOODLE_SMTP_USER');
    $CFG->smtppass = $urdfsenv('MOODLE_SMTP_PASS') ?: $urdfsenv('MOODLE_SMTP_PASSWORD');
    $CFG->smtpauthtype = 'LOGIN';
}
if ($urdfsenv('MOODLE_NOREPLY') ?: $urdfsenv('MOODLE_SMTP_FROM')) {
    $CFG->noreplyaddress = $urdfsenv('MOODLE_NOREPLY') ?: $urdfsenv('MOODLE_SMTP_FROM');
}
// Poste de developpement ou recette avec un vrai serveur SMTP : tous les
// e-mails partent vers cette adresse (sujet complete du vrai destinataire),
// pour ne jamais ecrire aux comptes reels. Vide en production.
if ($urdfsenv('MOODLE_DIVERT_EMAILS')) {
    $CFG->divertallemailsto = $urdfsenv('MOODLE_DIVERT_EMAILS');
}
// Adresses qui recoivent quand meme leurs e-mails (listes de test), separees
// par des virgules.
if ($urdfsenv('MOODLE_DIVERT_EXCEPT')) {
    $CFG->divertallemailsexcept = implode("\n", array_map(fn($a) => preg_quote(trim($a), '/'),
        explode(',', $urdfsenv('MOODLE_DIVERT_EXCEPT'))));
}
// Logo des e-mails : adresse publique de l'image, si le site lui-meme n'est
// pas joignable depuis Internet (poste local). Vide = logo du site.
if ($urdfsenv('MOODLE_MAIL_LOGO_URL')) {
    $CFG->urdfsmaillogo = $urdfsenv('MOODLE_MAIL_LOGO_URL');
}
unset($urdfsenv, $urdfsvrai, $urdfssecure);

// Visiteur non connecte : jamais le tableau de bord (chronologie, calendrier
// vides), toujours l'accueil URDFS. /my/ le renvoie vers la page d'accueil.
$CFG->allowguestmymoodle = 0;

$CFG->directorypermissions = 0777;

// Sessions dans Redis (service « redis » du compose) : plus rapide que la base
// quand beaucoup d'étudiants sont connectés. Sans MOODLE_REDIS_HOST, Moodle
// garde ses sessions en base, comme avant.
if (getenv('MOODLE_REDIS_HOST')) {
    $CFG->session_handler_class = '\\core\\session\\redis';
    $CFG->session_redis_host = getenv('MOODLE_REDIS_HOST');
    $CFG->session_redis_port = 6379;
    $CFG->session_redis_database = 0;
    $CFG->session_redis_prefix = 'mdl_sess_';
    $CFG->session_redis_acquire_lock_timeout = 120;
    $CFG->session_redis_lock_expire = 7200;
}

require_once(__DIR__ . '/lib/setup.php');

// There is no php closing tag in this file,
// it is intentional because it prevents trailing whitespace problems!
