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
$CFG->smtphosts = getenv('MOODLE_SMTP_HOSTS') ?: '';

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
