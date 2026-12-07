<?php
/**
 * URDFS - Reglages du calendrier.
 *
 * Trois choses :
 *   1. « Les administrateurs voient tous les evenements ».
 *      Sans ce reglage, le type d'evenement « Cours » n'apparait pas dans
 *      le formulaire pour un compte qui n'est inscrit dans aucun cours :
 *      Moodle ne propose que les cours ou l'on est inscrit.
 *   2. L'export du calendrier, necessaire pour s'abonner depuis Google
 *      Agenda ou Outlook.
 *   3. Le premier jour de la semaine et le format horaire, conformes a
 *      l'usage au Senegal et en France.
 *
 * Conforme a la regle du projet : la configuration vit dans le code, pas
 * dans des reglages saisis a la main dans l'interface.
 *
 * Idempotent.
 *
 * Lancement (depuis integrations/moodle/) :
 *   cat scripts/setup_calendrier.php | docker compose exec -T -u www-data moodle php
 *
 * @package   local_urdfs
 * @copyright 2026 URDFS
 */

define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
global $CFG;

$reglages = [
    // Un compte de pilotage voit et gere les evenements de tous les cours,
    // sans avoir a s'inscrire dans chacun.
    'calendar_adminseesall'    => 1,

    // Export iCal : indispensable pour brancher Google Agenda.
    'enablecalendarexport'     => 1,

    // Lundi comme premier jour de semaine, et horaires sur 24 heures.
    'calendar_startwday'       => 1,
    'calendar_site_timeformat' => '%H:%M',

    // Fenetre d'export : une annee scolaire complete.
    'calendar_exportlookahead' => 365,
    'calendar_exportlookback'  => 365,
];

foreach ($reglages as $nom => $valeur) {
    $actuel = get_config('moodle', $nom);
    if ((string) $actuel === (string) $valeur) {
        echo "= $nom : deja a « $valeur »\n";
        continue;
    }
    set_config($nom, $valeur);
    echo "+ $nom : « $actuel » -> « $valeur »\n";
}

purge_all_caches();

echo "\nOK. Reglages du calendrier appliques.\n";
echo "Le type d'evenement « Cours » apparait maintenant dans le formulaire.\n";
echo "L'URL d'abonnement se recupere dans Calendrier > Exporter le calendrier.\n";
