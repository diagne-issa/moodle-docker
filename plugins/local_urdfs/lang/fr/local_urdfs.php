<?php
/**
 * Textes en français.
 *
 * @package    local_urdfs
 */
defined('MOODLE_INTERNAL') || die();

$string['pluginname'] = 'Outils URDFS';
$string['messageprovider:reclamation'] = 'Réclamations (notes, services)';
$string['messageprovider:podcast'] = 'Nouvel épisode de podcast';
$string['messageprovider:rappel_seance'] = 'Rappel avant une séance de cours';
$string['task_rappel_seances'] = 'Rappels avant les séances de cours';
$string['rappel_delais'] = 'Délais des rappels (heures)';
$string['rappel_delais_desc'] = 'Heures avant le début de la séance, séparées par des virgules. Par défaut 24,1 : la veille et une heure avant.';
$string['demain'] = 'demain';
$string['dansuneheure'] = 'dans une heure';
$string['dansnheures'] = 'dans {$a} heures';
$string['rappel_sujet'] = 'Rappel : {$a->cours}, {$a->delai} ({$a->heure})';
$string['rappel_texte'] = 'Bonjour,

Vous avez cours {$a->delai} : {$a->cours}, {$a->quand} - {$a->fin}.
Séance : {$a->sujet}

Accéder au cours : {$a->url}

Université Rose Dieng France-Sénégal';
$string['rappel_html'] = '<p>Bonjour,</p><p>Vous avez cours {$a->delai} : <strong>{$a->cours}</strong>, <strong>{$a->quand} - {$a->fin}</strong>.<br>Séance : {$a->sujet}</p><p><a href="{$a->url}">Accéder au cours</a></p><p>Université Rose Dieng France-Sénégal</p>';
$string['privacy:metadata'] = 'Le plugin Outils URDFS ne stocke aucune donnée personnelle : il garde seulement la trace des rappels envoyés pour chaque séance.';
$string['releve_signataire'] = 'Relevé de notes : signataire';
$string['releve_signataire_desc'] = 'Fonction imprimée sous « Fait à Dakar, le … » sur le relevé de notes en PDF.';
$string['releve_adresse'] = 'Relevé de notes : coordonnées';
$string['releve_adresse_desc'] = "Coordonnées de l'université imprimées en pied de page du relevé en PDF (une ligne par ligne).";

// Google Agenda.
$string['gcal_titre'] = 'Google Agenda (emploi du temps)';
$string['gcal_titre_desc'] = 'Chaque créneau devient un événement Google Agenda : le groupe de la classe et la salle sont invités, la salle est réservée. Tant que ce n’est pas activé, les créneaux sont envoyés aux groupes par invitation e-mail. Vérification : php local/urdfs/cli/google_agenda.php';
$string['gcal_actif'] = 'Activer Google Agenda';
$string['gcal_actif_desc'] = 'Remplace les invitations par e-mail. Demande la clé du compte de service et le compte organisateur.';
$string['gcal_sujet'] = 'Compte organisateur';
$string['gcal_sujet_desc'] = 'Compte Google Workspace au nom duquel les cours sont créés (ex. support.cfs@urdfs.edu.sn). La délégation au niveau du domaine doit être accordée au compte de service.';
$string['gcal_cle'] = 'Chemin de la clé du compte de service';
$string['gcal_cle_desc'] = 'Fichier JSON sur le serveur, monté en lecture seule (variable URDFS_GOOGLE_KEY du fichier .env). La clé n’est jamais enregistrée dans Moodle.';
$string['gcal_test'] = 'Mode test';
$string['gcal_test_desc'] = 'Ni les groupes des classes ni les salles ne sont invités : les événements, marqués [TEST], ne vont que dans l’agenda de l’organisateur (et à l’adresse de test). À décocher pour la mise en service.';
$string['gcal_test_email'] = 'Adresse de test';
$string['gcal_test_email_desc'] = 'Facultatif : invitée à chaque événement en mode test, pour voir ce que reçoivent les étudiants.';
$string['gcal_echec'] = 'Le créneau est enregistré, mais Google Agenda n’a pas pu être mis à jour : {$a}';
$string['gcal_err_cle'] = 'Clé du compte de service introuvable ou illisible ({$a}).';
$string['gcal_err_jeton'] = 'Google a refusé l’accès : {$a}. Vérifiez la délégation au niveau du domaine (ID client, champs d’application) et le compte organisateur.';
$string['gcal_err_reseau'] = 'Google Agenda injoignable : {$a}';
