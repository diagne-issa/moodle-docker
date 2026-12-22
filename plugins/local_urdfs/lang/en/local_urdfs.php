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

// My session: roll call and class log of a timetable slot.
$string['seance_titre'] = 'My session';
$string['seance_refus'] = 'This session is reserved for its teacher and the course tutors.';
$string['seance_rejoindre'] = 'Join the video call';
$string['seance_tot'] = 'Entry opens on {$a}, 15 minutes before the session starts.';
$string['seance_ferme'] = 'The entry period (24 h after the session) is over. Contact the administration for a correction.';
$string['seance_jusqua'] = 'Can be edited until {$a}.';
$string['seance_appel'] = 'Roll call';
$string['seance_touspresents'] = 'All present';
$string['seance_aide_appel'] = 'Everyone is present by default: only tap the absent and late students.';
$string['seance_appelfait'] = 'Roll call already saved: you can correct it.';
$string['seance_sanspresence'] = 'This slot has no attendance session.';
$string['seance_sansetudiant'] = 'No student enrolled in this course.';
$string['seance_cahier'] = 'Class log';
$string['seance_aide_cahier'] = 'Session of {$a}, taken from the timetable. Only write what was done; only the title is required.';
$string['seance_aide_cahier_fait'] = 'Entry already saved: you can complete it.';
$string['seance_intitule'] = 'Session title';
$string['seance_intitule_ph'] = 'E.g. Chapter 2: arrays';
$string['seance_contenu'] = 'Content covered';
$string['seance_travail'] = 'Homework';
$string['seance_echeance'] = 'Due on';
$string['seance_vacation'] = 'Teaching hours sheet';
$string['seance_vacation_txt'] = 'Nothing to fill in: once the class log is saved, this session counts for {$a->h} on your sheet ({$a->attr} assigned in this course). You check and sign it from your hours sheet.';
$string['seance_voirfiche'] = 'View the sheet';
$string['seance_valider'] = 'Save the session';
$string['seance_ok'] = 'Session saved.';
$string['seance_err_intitule'] = 'Enter the session title to save the class log.';
$string['seance_cahierintro'] = 'The course sessions: content covered and homework. Filled in after each session, from “My session”.';
$string['seance_faire'] = 'Fill in the log and take the roll call';
$string['seance_acompleter'] = 'Session to complete';

$string['seance_cahier_ok'] = 'Class log saved.';
$string['seance_appel_ok'] = 'Roll call saved.';
$string['seance_etape_cahier'] = 'Class log';
$string['seance_etape_appel'] = 'Roll call';
$string['seance_etape_fin'] = 'Hours sheet';
$string['seance_etat_fait'] = 'Done';
$string['seance_etat_afaire'] = 'To do';
$string['seance_etat_pret'] = 'To sign';
$string['seance_deroulement'] = 'Course of the session';
$string['seance_evaluation'] = 'Assessment';
$string['seance_r_objectifs'] = 'Session objectives';
$string['seance_r_competences'] = 'Target skills';
$string['seance_r_contenu'] = 'Content covered';
$string['seance_r_supports'] = 'Materials and tools used';
$string['seance_r_methodes'] = 'Teaching methods';
$string['seance_r_travail'] = 'Homework and assignments';
$string['seance_ph_objectifs'] = 'What students should be able to do by the end of the session';
$string['seance_ph_competences'] = 'E.g. C1 - Transport goods';
$string['seance_ph_contenu'] = 'Topics covered, exercises done';
$string['seance_ph_supports'] = 'Slides, handout, software, video…';
$string['seance_ph_methodes'] = 'Lecture, case study, group work…';
$string['seance_ph_travail'] = 'Exercises, reading, assignment due…';
$string['seance_suivant_appel'] = 'Save and go to roll call';
$string['seance_suivant_fin'] = 'Save roll call and finish';
$string['seance_suivant_cahier'] = 'Save roll call and fill in the log';
$string['seance_enregistrer'] = 'Save';
$string['seance_precedent'] = 'Back to the log';
$string['seance_fin_titre'] = 'Session saved';
$string['seance_fin_incomplet'] = 'The session still needs to be completed';
$string['seance_fin_fiche'] = 'This session counts for {$a} on your hours sheet. Check and sign it now, or later from “Hours sheet”.';
$string['seance_modifier'] = 'Edit';
$string['seance_completer'] = 'Complete';
$string['seance_plustard'] = 'Later';
$string['seance_signer'] = 'Check and sign my sheet';
$string['rappel_fin_sujet'] = '{$a->cours}: {$a->reste} before {$a->fin}';
$string['rappel_fin_tout'] = 'roll call and class log to do';
$string['rappel_fin_appel'] = 'roll call to do';
$string['rappel_fin_cahier'] = 'class log to fill in';
$string['rappel_fin_texte'] = 'Hello,

Your {$a->cours} session ends at {$a->fin}: {$a->reste}.
It takes a minute, and the session will count on your hours sheet: {$a->url}

Université Rose Dieng France-Sénégal';
$string['rappel_fin_html'] = '<p>Hello,</p><p>Your <strong>{$a->cours}</strong> session ends at <strong>{$a->fin}</strong>: {$a->reste}.<br>It takes a minute, and the session will count on your hours sheet.</p><p><a href="{$a->url}">Open my session</a></p><p>Université Rose Dieng France-Sénégal</p>';
$string['seance_rien'] = 'No session is waiting for roll call or the class log. Here is your week.';
$string['messageprovider:justificatif'] = 'Absence excuses (submission and decision)';
$string['justif_delai'] = 'Absence excuse deadline (hours)';
$string['justif_delai_desc'] = 'Number of hours after the end of a session during which students can submit or edit an excuse for an absence or late arrival. Default 48.';
$string['task_alertes_absences'] = 'Absence warnings and alerts';
$string['messageprovider:assiduite'] = 'Attendance (absence warnings and alerts)';
$string['abs_seuil_avert'] = 'Warning threshold (absences)';
$string['abs_seuil_avert_desc'] = 'Number of unexcused absences in a course from which the student gets a warning. Default 3.';
$string['abs_seuil_alerte'] = 'Alert threshold (absences)';
$string['abs_seuil_alerte_desc'] = 'Number of unexcused absences in a course from which the student, the course teachers and the programme manager are alerted. Default 5.';
$string['abs_retards'] = 'Late arrivals counting as one absence';
$string['abs_retards_desc'] = 'Number of late arrivals counted as one absence for the thresholds (default 3). 0: late arrivals do not count.';
$string['messageprovider:fiche'] = 'Timesheets (validation and payment)';
$string['task_annonces_evaluations'] = 'Course evaluation campaign announcements';
$string['messageprovider:evaluation'] = 'Course evaluation (campaign opening)';
$string['eval_min'] = 'Course evaluation: minimum responses';
$string['eval_min_desc'] = 'Below this number of responses for a course, results are not shown, to protect anonymity. Default 5.';
$string['messageprovider:examen'] = 'Exams (notices, exam changed or cancelled)';
$string['messageprovider:jury'] = 'Exam board results and grade entry reminders';
$string['jury_compensation'] = 'Exam board: compensation between units';
$string['jury_compensation_desc'] = 'If ticked, a semester whose average (board points included) reaches 10/20 is passed by compensation, even with failed units.';
