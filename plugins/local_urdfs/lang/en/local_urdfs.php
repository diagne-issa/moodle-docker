<?php
/**
 * English strings.
 *
 * @package    local_urdfs
 */
defined('MOODLE_INTERNAL') || die();

$string['pluginname'] = 'URDFS tools';
$string['messageprovider:reclamation'] = 'Complaints (grades, services)';
$string['messageprovider:podcast'] = 'New podcast episode';
$string['messageprovider:rappel_seance'] = 'Reminder before a class session';
$string['task_rappel_seances'] = 'Reminders before class sessions';
$string['rappel_delais'] = 'Reminder delays (hours)';
$string['rappel_delais_desc'] = 'Hours before the session starts, comma separated. Default 24,1: the day before and one hour before.';
$string['demain'] = 'tomorrow';
$string['dansuneheure'] = 'in one hour';
$string['dansnheures'] = 'in {$a} hours';
$string['rappel_sujet'] = 'Reminder: {$a->cours}, {$a->delai} ({$a->heure})';
$string['rappel_texte'] = 'Hello,

You have class {$a->delai}: {$a->cours}, {$a->quand} - {$a->fin}.
Session: {$a->sujet}

Open the course: {$a->url}

Université Rose Dieng France-Sénégal';
$string['rappel_html'] = '<p>Hello,</p><p>You have class {$a->delai}: <strong>{$a->cours}</strong>, <strong>{$a->quand} - {$a->fin}</strong>.<br>Session: {$a->sujet}</p><p><a href="{$a->url}">Open the course</a></p><p>Université Rose Dieng France-Sénégal</p>';
$string['privacy:metadata'] = 'The URDFS tools plugin stores no personal data: it only records which reminders were sent for each session.';
$string['releve_signataire'] = 'Transcript: signatory';
$string['releve_signataire_desc'] = 'Title printed under the place and date on the PDF transcript.';
$string['releve_adresse'] = 'Transcript: contact details';
$string['releve_adresse_desc'] = 'University contact details printed in the PDF transcript footer.';

// Google Agenda.
$string['gcal_titre'] = 'Google Calendar (timetable)';
$string['gcal_titre_desc'] = 'Each slot becomes a Google Calendar event: the class group and the room are invited, the room is booked. Until enabled, slots are sent to groups as e-mail invitations. Check: php local/urdfs/cli/google_agenda.php';
$string['gcal_actif'] = 'Enable Google Calendar';
$string['gcal_actif_desc'] = 'Replaces e-mail invitations. Needs the service account key and the organiser account.';
$string['gcal_sujet'] = 'Organiser account';
$string['gcal_sujet_desc'] = 'Google Workspace account the classes are created for (e.g. support.cfs@urdfs.edu.sn). Domain-wide delegation must be granted to the service account.';
$string['gcal_cle'] = 'Service account key path';
$string['gcal_cle_desc'] = 'JSON file on the server, mounted read-only (URDFS_GOOGLE_KEY in .env). The key is never stored in Moodle.';
$string['gcal_test'] = 'Test mode';
$string['gcal_test_desc'] = 'Neither class groups nor rooms are invited: events, marked [TEST], only go to the organiser calendar (and the test address). Untick to go live.';
$string['gcal_test_email'] = 'Test address';
$string['gcal_test_email_desc'] = 'Optional: invited to every event in test mode, to see what students receive.';
$string['gcal_echec'] = 'The slot is saved, but Google Calendar could not be updated: {$a}';
$string['gcal_err_cle'] = 'Service account key missing or unreadable ({$a}).';
$string['gcal_err_jeton'] = 'Google refused access: {$a}. Check domain-wide delegation (client ID, scopes) and the organiser account.';
$string['gcal_err_reseau'] = 'Google Calendar unreachable: {$a}';
