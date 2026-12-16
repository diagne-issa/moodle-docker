<?php
/**
 * URDFS - vérification de la connexion à Google Agenda.
 *
 *   php local/urdfs/cli/google_agenda.php              # réglages, accès, salles
 *   php local/urdfs/cli/google_agenda.php --essai      # + événement d'essai créé puis supprimé
 *   php local/urdfs/cli/google_agenda.php --sujet=x@urdfs.edu.sn   # règle le compte organisateur
 *
 * L'essai crée un événement avec une réunion Google Meet dans l'agenda de l'organisateur
 * (en mode test, seule l'adresse de test est invitée), puis le supprime.
 * Le contenu de la clé n'est jamais affiché.
 *
 * @package    local_urdfs
 */
define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

use local_urdfs\google_agenda;

[$options] = cli_get_params(['essai' => false, 'sujet' => '', 'help' => false], ['h' => 'help']);
if ($options['help']) {
    echo "Usage : php local/urdfs/cli/google_agenda.php [--essai] [--sujet=adresse]\n";
    exit(0);
}
if ($options['sujet'] !== '') {
    if (!validate_email($options['sujet'])) {
        cli_error('Adresse invalide.');
    }
    set_config('gcal_sujet', $options['sujet'], 'local_urdfs');
}

$ok = fn(bool $b) => $b ? 'oui' : 'NON';
echo "# Réglages\n";
echo '  Activé (remplace les e-mails) : ' . $ok((bool) get_config('local_urdfs', 'gcal_actif')) . "\n";
echo '  Mode test                     : ' . $ok(google_agenda::mode_test()) . "\n";
echo '  Compte organisateur           : ' . (google_agenda::sujet() ?: '(vide)') . "\n";
$path = google_agenda::chemin_cle();
echo '  Clé                           : ' . $path . ' — ' . (is_readable($path) && filesize($path) > 0 ? 'lisible' : 'ABSENTE ou illisible') . "\n";
echo '  Compte de service             : ' . (google_agenda::compte_service() ?: '(clé non lue)') . "\n";
if (google_agenda::sujet() === '' || google_agenda::compte_service() === '') {
    cli_error("\nConfiguration incomplète : renseigner le compte organisateur (--sujet=) et monter la clé.");
}

echo "\n# Accès\n";
try {
    google_agenda::jeton();
    echo "  Jeton d'accès                 : obtenu (délégation OK)\n";
    // Lecture des événements (le champ calendar.events suffit ; pas d'accès aux réglages de l'agenda).
    [$code, $cal] = google_agenda::api('GET', '/calendars/primary/events', null, ['maxResults' => 1]);
    echo '  Agenda de l’organisateur      : ' . ($code === 200 ? 'accessible (' . ($cal['summary'] ?? '') . ', fuseau '
        . ($cal['timeZone'] ?? '?') . ')' : 'ERREUR ' . $code . ' ' . ($cal['error']['message'] ?? '')) . "\n";
} catch (\Throwable $e) {
    cli_error('  ÉCHEC : ' . $e->getMessage());
}

echo "\n# Salles (disponibilité sur 7 jours)\n";
$start = time();
$end = $start + 7 * DAYSECS;
foreach ($DB->get_records('local_urdfs_salle', ['actif' => 1], 'nom') as $s) {
    if (empty($s->email)) {
        echo sprintf("  %-9s pas d'adresse de ressource\n", $s->nom);
        continue;
    }
    $libre = google_agenda::salle_libre($s->email, $start, $end);
    echo sprintf("  %-9s %s\n", $s->nom, $libre === null ? 'INACCESSIBLE (' . google_agenda::$erreur . ')'
        : ($libre ? 'accessible, libre toute la semaine' : 'accessible, déjà réservée sur certains créneaux'));
}

if ($options['essai']) {
    echo "\n# Événement d'essai avec Google Meet\n";
    $cr = (object) ['id' => 0, 'timestart' => usergetmidnight(time() + DAYSECS, core_date::get_server_timezone()) + 7 * HOURSECS,
        'duree' => 15, 'lien' => 'meet'];
    $contenu = ['titre' => 'Essai de connexion Moodle', 'lieu' => '', 'description' => 'Créé puis supprimé par la commande de vérification.',
        'url' => $CFG->wwwroot, 'groupe' => '', 'salle' => ''];
    echo '  Création     : ' . (google_agenda::synchroniser($cr, $contenu) ? 'OK' : 'ÉCHEC ' . google_agenda::$erreur) . "\n";
    echo '  Google Meet  : ' . (google_agenda::$meet !== '' ? 'lien créé (' . google_agenda::$meet . ')' : 'NON créé') . "\n";
    $ev = google_agenda::lire(0);
    echo '  Relecture    : ' . ($ev ? ($ev['summary'] ?? '') . ' — ' . ($ev['start']['dateTime'] ?? '') . ' — organisateur '
        . ($ev['organizer']['email'] ?? '') : 'introuvable') . "\n";
    echo '  Modification : ' . (google_agenda::synchroniser((object) (['duree' => 30] + (array) $cr), $contenu)
        ? 'OK' : 'ÉCHEC ' . google_agenda::$erreur) . "\n";
    echo '  Suppression  : ' . (google_agenda::synchroniser($cr, $contenu, true) ? 'OK' : 'ÉCHEC ' . google_agenda::$erreur) . "\n";
}
echo "\nTerminé.\n";
