<?php
/**
 * English strings.
 *
 * @package    local_urdfs
 */
defined('MOODLE_INTERNAL') || die();

$string['pluginname'] = 'URDFS tools';
$string['messageprovider:reclamation'] = 'Complaints (grades, services)';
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
