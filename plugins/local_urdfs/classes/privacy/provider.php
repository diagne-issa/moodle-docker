<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_urdfs\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Données personnelles du plugin Outils URDFS (RGPD).
 *
 * Toutes les données sont rangées dans le contexte système.
 *
 * Deux sortes de données :
 * - les données propres à une personne (justificatifs, réclamations, fiches de
 *   vacations, alertes d'absences, participation aux évaluations, écoutes de
 *   podcasts, décisions de jury, affectations) : exportées et supprimées ;
 * - les traces d'une action sur les données d'autrui ou sur un contenu partagé
 *   (traitement d'un justificatif, validation d'une fiche, création d'une
 *   campagne, d'une session d'examens ou d'un jury, créneau d'emploi du temps,
 *   épisode de podcast) : exportées, puis anonymisées (identifiant mis à 0)
 *   au lieu d'être supprimées, pour ne pas faire disparaître les données des
 *   autres personnes.
 *
 * Évaluation des enseignements : seule la participation (qui a évalué quel
 * cours) est personnelle. Les réponses (local_urdfs_eval_reponse) sont
 * anonymes : ce provider ne les lit jamais et ne les relie à personne.
 *
 * @package    local_urdfs
 * @copyright  2026 URDFS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
        \core_privacy\local\metadata\provider,
        \core_privacy\local\request\plugin\provider,
        \core_privacy\local\request\core_userlist_provider {

    /** Zones de fichiers rattachées à un enregistrement propre à une personne : zone => table. */
    const ZONES_PERSONNELLES = [
        'justif' => 'local_urdfs_justif',
        'reclamation' => 'local_urdfs_reclamation',
        'fiche' => 'local_urdfs_fiche',
        'demande' => 'local_urdfs_demande',
        'stage' => 'local_urdfs_stage',
    ];

    /** Tables dont les lignes appartiennent à une personne (champ userid) et sont supprimées avec elle. */
    const TABLES_PERSONNELLES = [
        'local_urdfs_justif',
        'local_urdfs_reclamation',
        'local_urdfs_fiche',
        'local_urdfs_abs_alerte',
        'local_urdfs_eval_particip',
        'local_urdfs_podcast_ecoute',
        'local_urdfs_jury_decision',
        'local_urdfs_affectation',
        'local_urdfs_exam_place',
        'local_urdfs_demande',
        'local_urdfs_stage',
        'local_urdfs_report',
        'local_urdfs_dispo',
        'local_urdfs_contrat',
        'local_urdfs_suivi',
        'local_urdfs_signalement',
        'local_urdfs_delivrance',
    ];

    /** Champs qui identifient une personne sans que la ligne lui appartienne : anonymisés (mis à 0). */
    const CHAMPS_ANONYMISES = [
        ['local_urdfs_creneau', 'userid'],
        ['local_urdfs_creneau', 'usermodified'],
        ['local_urdfs_affectation', 'usermodified'],
        ['local_urdfs_podcast', 'userid'],
        ['local_urdfs_reclamation', 'handledby'],
        ['local_urdfs_reclam_campagne', 'usercreated'],
        ['local_urdfs_fiche', 'validepar'],
        ['local_urdfs_fiche', 'payepar'],
        ['local_urdfs_justif', 'traitepar'],
        ['local_urdfs_eval_campagne', 'usercreated'],
        ['local_urdfs_exam_session', 'usercreated'],
        ['local_urdfs_jury', 'usercreated'],
        ['local_urdfs_jury_decision', 'usermodified'],
        ['local_urdfs_demande', 'handledby'],
        ['local_urdfs_stage', 'encadrantid'],
        ['local_urdfs_exam_valid', 'userid'],
        ['local_urdfs_exam_valid', 'controlepar'],
        ['local_urdfs_exam_epreuve', 'sujetvalidepar'],
        ['local_urdfs_report', 'handledby'],
        ['local_urdfs_contrat', 'validepar'],
        ['local_urdfs_diplome', 'delivrepar'],
        ['local_urdfs_suivi', 'tuteurid'],
        ['local_urdfs_qualite', 'userid'],
        ['local_urdfs_signalement', 'handledby'],
        ['local_urdfs_delivrance', 'delivreby'],
    ];

    /**
     * Décrit les données personnelles stockées ou transmises par le plugin.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $p = 'privacy:metadata:';

        $collection->add_database_table('local_urdfs_affectation', [
            'courseid' => $p . 'courseid',
            'userid' => $p . 'affectation:userid',
            'heures' => $p . 'affectation:heures',
            'timecreated' => $p . 'timecreated',
            'timemodified' => $p . 'timemodified',
            'usermodified' => $p . 'usermodified',
        ], $p . 'local_urdfs_affectation');

        $collection->add_database_table('local_urdfs_creneau', [
            'courseid' => $p . 'courseid',
            'userid' => $p . 'creneau:userid',
            'timestart' => $p . 'creneau:timestart',
            'duree' => $p . 'creneau:duree',
            'type' => $p . 'creneau:type',
            'timecreated' => $p . 'timecreated',
            'usermodified' => $p . 'usermodified',
        ], $p . 'local_urdfs_creneau');

        $collection->add_database_table('local_urdfs_reclam_campagne', [
            'categoryid' => $p . 'categoryid',
            'usercreated' => $p . 'usercreated',
            'timecreated' => $p . 'timecreated',
        ], $p . 'local_urdfs_reclam_campagne');

        $collection->add_database_table('local_urdfs_reclamation', [
            'userid' => $p . 'reclamation:userid',
            'type' => $p . 'reclamation:type',
            'courseid' => $p . 'courseid',
            'note' => $p . 'reclamation:note',
            'motif' => $p . 'reclamation:motif',
            'objet' => $p . 'reclamation:objet',
            'description' => $p . 'reclamation:description',
            'statut' => $p . 'statut',
            'reponse' => $p . 'reponse',
            'notecorrigee' => $p . 'reclamation:notecorrigee',
            'handledby' => $p . 'reclamation:handledby',
            'timecreated' => $p . 'timecreated',
            'timemodified' => $p . 'timemodified',
            'timeclosed' => $p . 'reclamation:timeclosed',
        ], $p . 'local_urdfs_reclamation');

        $collection->add_database_table('local_urdfs_podcast', [
            'userid' => $p . 'podcast:userid',
            'titre' => $p . 'podcast:titre',
            'description' => $p . 'podcast:description',
            'timecreated' => $p . 'timecreated',
            'timepublished' => $p . 'podcast:timepublished',
        ], $p . 'local_urdfs_podcast');

        $collection->add_database_table('local_urdfs_podcast_ecoute', [
            'userid' => $p . 'podcast_ecoute:userid',
            'podcastid' => $p . 'podcast_ecoute:podcastid',
            'timecreated' => $p . 'podcast_ecoute:timecreated',
        ], $p . 'local_urdfs_podcast_ecoute');

        $collection->add_database_table('local_urdfs_fiche', [
            'userid' => $p . 'fiche:userid',
            'datefrom' => $p . 'fiche:datefrom',
            'dateto' => $p . 'fiche:dateto',
            'heures' => $p . 'fiche:heures',
            'seances' => $p . 'fiche:seances',
            'formation' => $p . 'fiche:formation',
            'statut' => $p . 'statut',
            'motif' => $p . 'fiche:motif',
            'validepar' => $p . 'fiche:validepar',
            'timevalide' => $p . 'fiche:timevalide',
            'payepar' => $p . 'fiche:payepar',
            'timepaye' => $p . 'fiche:timepaye',
            'refpaiement' => $p . 'fiche:refpaiement',
            'timecreated' => $p . 'fiche:timecreated',
        ], $p . 'local_urdfs_fiche');

        $collection->add_database_table('local_urdfs_justif', [
            'userid' => $p . 'justif:userid',
            'sessionid' => $p . 'justif:sessionid',
            'courseid' => $p . 'courseid',
            'statutinitial' => $p . 'justif:statutinitial',
            'motif' => $p . 'justif:motif',
            'commentaire' => $p . 'justif:commentaire',
            'statut' => $p . 'statut',
            'reponse' => $p . 'reponse',
            'traitepar' => $p . 'justif:traitepar',
            'timecreated' => $p . 'timecreated',
            'timemodified' => $p . 'timemodified',
            'timetraite' => $p . 'justif:timetraite',
        ], $p . 'local_urdfs_justif');

        $collection->add_database_table('local_urdfs_abs_alerte', [
            'userid' => $p . 'abs_alerte:userid',
            'courseid' => $p . 'courseid',
            'niveau' => $p . 'abs_alerte:niveau',
            'points' => $p . 'abs_alerte:points',
            'timecreated' => $p . 'abs_alerte:timecreated',
        ], $p . 'local_urdfs_abs_alerte');

        $collection->add_database_table('local_urdfs_eval_campagne', [
            'categoryid' => $p . 'categoryid',
            'usercreated' => $p . 'usercreated',
            'timecreated' => $p . 'timecreated',
        ], $p . 'local_urdfs_eval_campagne');

        $collection->add_database_table('local_urdfs_eval_particip', [
            'userid' => $p . 'eval_particip:userid',
            'campagneid' => $p . 'eval_particip:campagneid',
            'courseid' => $p . 'courseid',
            'timecreated' => $p . 'eval_particip:timecreated',
        ], $p . 'local_urdfs_eval_particip');

        $collection->add_database_table('local_urdfs_exam_session', [
            'categoryid' => $p . 'categoryid',
            'nom' => $p . 'exam_session:nom',
            'usercreated' => $p . 'usercreated',
            'timecreated' => $p . 'timecreated',
            'timemodified' => $p . 'timemodified',
        ], $p . 'local_urdfs_exam_session');

        $collection->add_database_table('local_urdfs_exam_epreuve', [
            'surveillants' => $p . 'exam_epreuve:surveillants',
        ], $p . 'local_urdfs_exam_epreuve');

        $collection->add_database_table('local_urdfs_jury', [
            'categoryid' => $p . 'categoryid',
            'president' => $p . 'jury:president',
            'membres' => $p . 'jury:membres',
            'usercreated' => $p . 'usercreated',
            'timecreated' => $p . 'timecreated',
            'timemodified' => $p . 'timemodified',
        ], $p . 'local_urdfs_jury');

        $collection->add_database_table('local_urdfs_jury_decision', [
            'userid' => $p . 'jury_decision:userid',
            'juryid' => $p . 'jury_decision:juryid',
            'moyenne' => $p . 'jury_decision:moyenne',
            'points' => $p . 'jury_decision:points',
            'credits' => $p . 'jury_decision:credits',
            'acquis' => $p . 'jury_decision:acquis',
            'uesko' => $p . 'jury_decision:uesko',
            'decision' => $p . 'jury_decision:decision',
            'mention' => $p . 'jury_decision:mention',
            'observation' => $p . 'jury_decision:observation',
            'usermodified' => $p . 'usermodified',
            'timemodified' => $p . 'timemodified',
        ], $p . 'local_urdfs_jury_decision');

        $collection->add_database_table('local_urdfs_exam_place', [
            'userid' => $p . 'exam_place:userid',
            'epreuveid' => $p . 'exam_place:epreuveid',
            'place' => $p . 'exam_place:place',
        ], $p . 'local_urdfs_exam_place');

        $collection->add_database_table('local_urdfs_demande', [
            'userid' => $p . 'demande:userid',
            'type' => $p . 'demande:type',
            'exemplaires' => $p . 'demande:exemplaires',
            'commentaire' => $p . 'demande:commentaire',
            'statut' => $p . 'statut',
            'reponse' => $p . 'reponse',
            'handledby' => $p . 'demande:handledby',
            'timecreated' => $p . 'timecreated',
            'timemodified' => $p . 'timemodified',
        ], $p . 'local_urdfs_demande');

        $collection->add_database_table('local_urdfs_delivrance', [
            'userid' => $p . 'delivrance:userid',
            'type' => $p . 'delivrance:type',
            'numero' => $p . 'delivrance:numero',
            'duplicata' => $p . 'delivrance:duplicata',
            'delivreby' => $p . 'delivrance:delivreby',
            'timecreated' => $p . 'timecreated',
        ], $p . 'local_urdfs_delivrance');

        $collection->add_database_table('local_urdfs_stage', [
            'userid' => $p . 'stage:userid',
            'categoryid' => $p . 'categoryid',
            'sujet' => $p . 'stage:sujet',
            'organisme' => $p . 'stage:organisme',
            'tuteur' => $p . 'stage:tuteur',
            'encadrantid' => $p . 'stage:encadrantid',
            'statut' => $p . 'statut',
            'motif' => $p . 'stage:motif',
            'avis' => $p . 'stage:avis',
            'timesoutenance' => $p . 'stage:timesoutenance',
            'jury' => $p . 'stage:jury',
            'note' => $p . 'stage:note',
            'timecreated' => $p . 'timecreated',
            'timemodified' => $p . 'timemodified',
        ], $p . 'local_urdfs_stage');

        $collection->add_database_table('local_urdfs_exam_valid', [
            'userid' => $p . 'exam_valid:userid',
            'controlepar' => $p . 'exam_valid:controlepar',
            'motif' => $p . 'exam_valid:motif',
            'timevalide' => $p . 'exam_valid:timevalide',
        ], $p . 'local_urdfs_exam_valid');

        $collection->add_database_table('local_urdfs_report', [
            'userid' => $p . 'report:userid',
            'courseid' => $p . 'courseid',
            'type' => $p . 'report:type',
            'motif' => $p . 'report:motif',
            'statut' => $p . 'statut',
            'reponse' => $p . 'reponse',
            'handledby' => $p . 'report:handledby',
            'timecreated' => $p . 'timecreated',
        ], $p . 'local_urdfs_report');

        $collection->add_database_table('local_urdfs_dispo', [
            'userid' => $p . 'dispo:userid',
            'grille' => $p . 'dispo:grille',
            'commentaire' => $p . 'dispo:commentaire',
            'timemodified' => $p . 'timemodified',
        ], $p . 'local_urdfs_dispo');

        $collection->add_database_table('local_urdfs_contrat', [
            'userid' => $p . 'contrat:userid',
            'categoryid' => $p . 'categoryid',
            'cours' => $p . 'contrat:cours',
            'statut' => $p . 'statut',
            'validepar' => $p . 'contrat:validepar',
            'timecreated' => $p . 'timecreated',
        ], $p . 'local_urdfs_contrat');

        $collection->add_database_table('local_urdfs_diplome', [
            'userid' => $p . 'diplome:userid',
            'intitule' => $p . 'diplome:intitule',
            'numero' => $p . 'diplome:numero',
            'delivrepar' => $p . 'diplome:delivrepar',
            'timecreated' => $p . 'timecreated',
        ], $p . 'local_urdfs_diplome');

        $collection->add_database_table('local_urdfs_suivi', [
            'tuteurid' => $p . 'suivi:tuteurid',
            'userid' => $p . 'suivi:userid',
            'compterendu' => $p . 'suivi:compterendu',
            'timecreated' => $p . 'timecreated',
        ], $p . 'local_urdfs_suivi');

        $collection->add_database_table('local_urdfs_qualite', [
            'userid' => $p . 'qualite:userid',
            'commentaire' => $p . 'qualite:commentaire',
            'timecreated' => $p . 'timecreated',
        ], $p . 'local_urdfs_qualite');

        $collection->add_database_table('local_urdfs_signalement', [
            'userid' => $p . 'signalement:userid',
            'description' => $p . 'signalement:description',
            'reponse' => $p . 'reponse',
            'handledby' => $p . 'signalement:handledby',
            'timecreated' => $p . 'timecreated',
        ], $p . 'local_urdfs_signalement');

        // Pièces jointes (justificatifs, réclamations, fiches signées, audio des podcasts).
        $collection->add_subsystem_link('core_files', [], $p . 'core_files');
        // Notifications envoyées (rappels, décisions, convocations, résultats...).
        $collection->add_subsystem_link('core_message', [], $p . 'core_message');

        // Invitations d'agenda envoyées par le compte de service Google.
        $collection->add_external_location_link('googlecalendar', [
            'fullname' => $p . 'googlecalendar:fullname',
            'course' => $p . 'googlecalendar:course',
            'timestart' => $p . 'googlecalendar:timestart',
            'email' => $p . 'googlecalendar:email',
        ], $p . 'googlecalendar');

        return $collection;
    }

    /**
     * Contextes où la personne a des données : le contexte système, ou aucun.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        if (self::a_des_donnees($userid)) {
            $contextlist->add_system_context();
        }
        return $contextlist;
    }

    /**
     * Personnes qui ont des données dans le contexte donné.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist) {
        if ($userlist->get_context()->contextlevel != CONTEXT_SYSTEM) {
            return;
        }
        foreach (self::champs_utilisateur() as [$table, $field]) {
            $userlist->add_from_sql($field, "SELECT $field FROM {{$table}} WHERE $field > 0", []);
        }
    }

    /**
     * Exporte les données de la personne.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        if (!self::contexte_systeme_present($contextlist->get_contexts())) {
            return;
        }
        $userid = (int) $contextlist->get_user()->id;
        $context = \context_system::instance();
        $writer = writer::with_context($context);
        $racine = get_string('pluginname', 'local_urdfs');
        $chemin = function (string $cle, ...$suite) use ($racine): array {
            return array_merge([$racine, get_string('privacy:path:' . $cle, 'local_urdfs')], array_map('strval', $suite));
        };

        // Justificatifs d'absence, avec leurs pièces.
        foreach ($DB->get_records('local_urdfs_justif', ['userid' => $userid], 'timecreated') as $r) {
            $sub = $chemin('justif', $r->id);
            $writer->export_data($sub, (object) [
                'cours' => self::cours($r->courseid),
                'seance' => (int) $r->sessionid,
                'statutinitial' => $r->statutinitial,
                'motif' => $r->motif,
                'commentaire' => $r->commentaire,
                'statut' => $r->statut,
                'reponse' => $r->reponse,
                'timecreated' => self::date($r->timecreated),
                'timemodified' => self::date($r->timemodified),
                'timetraite' => self::date($r->timetraite),
            ]);
            $writer->export_area_files($sub, 'local_urdfs', 'justif', $r->id);
        }

        // Réclamations, avec leurs pièces.
        foreach ($DB->get_records('local_urdfs_reclamation', ['userid' => $userid], 'timecreated') as $r) {
            $sub = $chemin('reclamation', $r->id);
            $writer->export_data($sub, (object) [
                'type' => $r->type,
                'cours' => $r->courseid ? self::cours($r->courseid) : null,
                'note' => $r->note,
                'motif' => $r->motif,
                'objet' => $r->objet,
                'description' => $r->description,
                'statut' => $r->statut,
                'reponse' => $r->reponse,
                'notecorrigee' => $r->notecorrigee,
                'timecreated' => self::date($r->timecreated),
                'timemodified' => self::date($r->timemodified),
                'timeclosed' => self::date($r->timeclosed),
            ]);
            $writer->export_area_files($sub, 'local_urdfs', 'reclamation', $r->id);
        }

        // Fiches de vacations signées, avec le PDF.
        foreach ($DB->get_records('local_urdfs_fiche', ['userid' => $userid], 'timecreated') as $r) {
            $sub = $chemin('fiche', $r->id);
            $writer->export_data($sub, (object) [
                'datefrom' => self::date($r->datefrom),
                'dateto' => self::date($r->dateto),
                'heures' => $r->heures,
                'seances' => $r->seances,
                'formation' => $r->formation,
                'statut' => $r->statut,
                'motif' => $r->motif,
                'timecreated' => self::date($r->timecreated),
                'timevalide' => self::date($r->timevalide),
                'timepaye' => self::date($r->timepaye),
                'refpaiement' => $r->refpaiement,
            ]);
            $writer->export_area_files($sub, 'local_urdfs', 'fiche', $r->id);
        }

        // Avertissements et alertes d'absences.
        $lignes = [];
        foreach ($DB->get_records('local_urdfs_abs_alerte', ['userid' => $userid], 'timecreated') as $r) {
            $lignes[] = ['cours' => self::cours($r->courseid), 'niveau' => (int) $r->niveau,
                'points' => (int) $r->points, 'timecreated' => self::date($r->timecreated)];
        }
        if ($lignes) {
            $writer->export_data($chemin('abs_alerte'), (object) ['alertes' => $lignes]);
        }

        // Évaluation des enseignements : la participation seulement, jamais la réponse.
        $lignes = [];
        foreach ($DB->get_records('local_urdfs_eval_particip', ['userid' => $userid], 'timecreated') as $r) {
            $lignes[] = ['campagne' => (int) $r->campagneid, 'cours' => self::cours($r->courseid),
                'timecreated' => self::date($r->timecreated)];
        }
        if ($lignes) {
            $writer->export_data($chemin('eval_particip'), (object) [
                'note' => get_string('privacy:eval_anonyme', 'local_urdfs'),
                'participations' => $lignes,
            ]);
        }

        // Écoutes de podcasts.
        $lignes = [];
        $sql = "SELECT e.id, e.timecreated, p.titre
                  FROM {local_urdfs_podcast_ecoute} e
                  JOIN {local_urdfs_podcast} p ON p.id = e.podcastid
                 WHERE e.userid = ?
              ORDER BY e.timecreated";
        foreach ($DB->get_records_sql($sql, [$userid]) as $r) {
            $lignes[] = ['episode' => format_string($r->titre, true, ['context' => $context]),
                'timecreated' => self::date($r->timecreated)];
        }
        if ($lignes) {
            $writer->export_data($chemin('podcast_ecoute'), (object) ['ecoutes' => $lignes]);
        }

        // Décisions de jury.
        $sql = "SELECT d.*, j.categoryid, j.session, j.timejury, j.statut AS jurystatut
                  FROM {local_urdfs_jury_decision} d
                  JOIN {local_urdfs_jury} j ON j.id = d.juryid
                 WHERE d.userid = ?
              ORDER BY j.timejury";
        foreach ($DB->get_records_sql($sql, [$userid]) as $r) {
            $writer->export_data($chemin('jury_decision', $r->id), (object) [
                'semestre' => self::categorie($r->categoryid),
                'session' => $r->session,
                'timejury' => self::date($r->timejury),
                'statutjury' => $r->jurystatut,
                'moyenne' => $r->moyenne,
                'points' => $r->points,
                'credits' => $r->credits,
                'acquis' => $r->acquis,
                'uesko' => (int) $r->uesko,
                'decision' => $r->decision,
                'manuelle' => transform::yesno($r->manuelle),
                'mention' => $r->mention,
                'observation' => $r->observation,
                'timemodified' => self::date($r->timemodified),
            ]);
        }

        // Places d'examen.
        $lignes = [];
        $sql = "SELECT p.id, p.place, e.courseid, e.timestart, e.salle, s.nom
                  FROM {local_urdfs_exam_place} p
                  JOIN {local_urdfs_exam_epreuve} e ON e.id = p.epreuveid
                  JOIN {local_urdfs_exam_session} s ON s.id = e.sessionid
                 WHERE p.userid = ?
              ORDER BY e.timestart";
        foreach ($DB->get_records_sql($sql, [$userid]) as $r) {
            $lignes[] = ['session' => format_string($r->nom, true, ['context' => $context]), 'cours' => self::cours($r->courseid),
                'date' => self::date($r->timestart), 'salle' => $r->salle, 'place' => $r->place];
        }
        if ($lignes) {
            $writer->export_data($chemin('exam_place'), (object) ['places' => $lignes]);
        }

        // Demandes de documents, avec le document remis.
        foreach ($DB->get_records('local_urdfs_demande', ['userid' => $userid], 'timecreated') as $r) {
            $sub = $chemin('demande', $r->id);
            $writer->export_data($sub, (object) [
                'type' => $r->type,
                'exemplaires' => (int) $r->exemplaires,
                'commentaire' => $r->commentaire,
                'statut' => $r->statut,
                'reponse' => $r->reponse,
                'timecreated' => self::date($r->timecreated),
                'timemodified' => self::date($r->timemodified),
                'timeclosed' => self::date($r->timeclosed),
            ]);
            $writer->export_area_files($sub, 'local_urdfs', 'demande', $r->id);
        }

        // Documents délivrés (certificats, attestations) : numéros et dates.
        $lignes = [];
        foreach ($DB->get_records('local_urdfs_delivrance', ['userid' => $userid], 'timecreated') as $r) {
            $lignes[] = ['type' => $r->type, 'cours' => $r->courseid ? self::cours($r->courseid) : '', 'annee' => $r->annee,
                'numero' => $r->numero, 'duplicata' => (int) $r->duplicata, 'date' => self::date($r->timecreated)];
        }
        if ($lignes) {
            $writer->export_data($chemin('delivrance'), (object) ['documents' => $lignes]);
        }

        // Stages et mémoires, avec la convention et le rapport.
        foreach ($DB->get_records('local_urdfs_stage', ['userid' => $userid], 'timecreated') as $r) {
            $sub = $chemin('stage', $r->id);
            $writer->export_data($sub, (object) [
                'formation' => self::categorie($r->categoryid),
                'type' => $r->type,
                'sujet' => $r->sujet,
                'organisme' => $r->organisme,
                'tuteur' => $r->tuteur,
                'datedebut' => self::date($r->datedebut),
                'datefin' => self::date($r->datefin),
                'statut' => $r->statut,
                'motif' => $r->motif,
                'avis' => $r->avis,
                'timesoutenance' => self::date($r->timesoutenance),
                'salle' => $r->salle,
                'jury' => $r->jury,
                'note' => $r->note,
                'timecreated' => self::date($r->timecreated),
                'timemodified' => self::date($r->timemodified),
            ]);
            $writer->export_area_files($sub, 'local_urdfs', 'stage', $r->id);
        }

        // Reports et annulations de séances demandés.
        foreach ($DB->get_records('local_urdfs_report', ['userid' => $userid], 'timecreated') as $r) {
            $writer->export_data($chemin('report', $r->id), (object) [
                'cours' => self::cours($r->courseid),
                'type' => $r->type,
                'seance' => self::date($r->anciendebut),
                'nouvelledate' => self::date($r->nouveaudebut),
                'motif' => $r->motif,
                'statut' => $r->statut,
                'reponse' => $r->reponse,
                'timecreated' => self::date($r->timecreated),
            ]);
        }

        // Contrats pédagogiques.
        foreach ($DB->get_records('local_urdfs_contrat', ['userid' => $userid], 'timecreated') as $r) {
            $writer->export_data($chemin('contrat', $r->id), (object) [
                'semestre' => self::categorie($r->categoryid),
                'annee' => $r->annee,
                'cours' => array_map(fn($c) => self::cours($c), json_decode((string) $r->cours, true) ?: []),
                'statut' => $r->statut,
                'motif' => $r->motif,
                'timesigne' => self::date($r->timesigne),
                'timevalide' => self::date($r->timevalide),
            ]);
        }

        // Diplômes (registre légal : exporté, jamais effacé).
        foreach ($DB->get_records('local_urdfs_diplome', ['userid' => $userid], 'timedelivre') as $r) {
            $writer->export_data($chemin('diplome', $r->id), (object) [
                'formation' => self::categorie($r->categoryid),
                'intitule' => $r->intitule,
                'mention' => $r->mention,
                'numero' => $r->numero,
                'timedelivre' => self::date($r->timedelivre),
                'revoque' => self::date($r->revoque),
            ]);
        }

        // Comptes rendus de suivi qui concernent la personne (comme étudiant(e)).
        foreach ($DB->get_records('local_urdfs_suivi', ['userid' => $userid], 'timesuivi') as $r) {
            $writer->export_data($chemin('suivi', $r->id), (object) ['date' => self::date($r->timesuivi), 'type' => $r->type,
                'objet' => $r->objet, 'compterendu' => $r->compterendu, 'actions' => $r->actions, 'niveau' => $r->niveau,
                'partage' => transform::yesno($r->partage)]);
        }

        // Signalements faits comme responsable de classe.
        foreach ($DB->get_records('local_urdfs_signalement', ['userid' => $userid], 'timecreated') as $r) {
            $writer->export_data($chemin('signalement', $r->id), (object) ['classe' => self::cours($r->courseid),
                'categorie' => $r->categorie, 'titre' => $r->titre, 'description' => $r->description, 'statut' => $r->statut,
                'reponse' => $r->reponse, 'timecreated' => self::date($r->timecreated)]);
        }

        // Disponibilités déclarées.
        if ($d = $DB->get_record('local_urdfs_dispo', ['userid' => $userid])) {
            $writer->export_data($chemin('dispo'), (object) ['grille' => json_decode((string) $d->grille, true),
                'commentaire' => $d->commentaire, 'timemodified' => self::date($d->timemodified)]);
        }

        // Enseignement : affectations et créneaux d'emploi du temps.
        $lignes = [];
        foreach ($DB->get_records('local_urdfs_affectation', ['userid' => $userid], 'courseid') as $r) {
            $lignes[] = ['cours' => self::cours($r->courseid), 'heures' => $r->heures,
                'timecreated' => self::date($r->timecreated), 'timemodified' => self::date($r->timemodified)];
        }
        if ($lignes) {
            $writer->export_data($chemin('affectation'), (object) ['affectations' => $lignes]);
        }
        $lignes = [];
        foreach ($DB->get_records('local_urdfs_creneau', ['userid' => $userid], 'timestart') as $r) {
            $lignes[] = ['cours' => self::cours($r->courseid), 'timestart' => self::date($r->timestart),
                'duree' => (int) $r->duree, 'type' => $r->type, 'mode' => $r->mode];
        }
        if ($lignes) {
            $writer->export_data($chemin('creneau'), (object) ['creneaux' => $lignes]);
        }

        // Épisodes de podcast publiés par la personne, avec l'audio.
        foreach ($DB->get_records('local_urdfs_podcast', ['userid' => $userid], 'timecreated') as $r) {
            $sub = $chemin('podcast', $r->id);
            $writer->export_data($sub, (object) [
                'titre' => format_string($r->titre, true, ['context' => $context]),
                'description' => $r->description,
                'theme' => $r->theme,
                'publie' => transform::yesno($r->publie),
                'timepublished' => self::date($r->timepublished),
                'timecreated' => self::date($r->timecreated),
                'timemodified' => self::date($r->timemodified),
            ]);
            $writer->export_area_files($sub, 'local_urdfs', 'podcast', $r->id);
        }

        // Actions de la personne sur les données d'autrui ou sur des contenus partagés.
        $actions = [];
        $traces = [
            ['local_urdfs_justif', 'traitepar', 'timetraite'],
            ['local_urdfs_reclamation', 'handledby', 'timemodified'],
            ['local_urdfs_fiche', 'validepar', 'timevalide'],
            ['local_urdfs_fiche', 'payepar', 'timepaye'],
            ['local_urdfs_reclam_campagne', 'usercreated', 'timecreated'],
            ['local_urdfs_eval_campagne', 'usercreated', 'timecreated'],
            ['local_urdfs_exam_session', 'usercreated', 'timecreated'],
            ['local_urdfs_jury', 'usercreated', 'timecreated'],
            ['local_urdfs_jury_decision', 'usermodified', 'timemodified'],
            ['local_urdfs_affectation', 'usermodified', 'timemodified'],
            ['local_urdfs_creneau', 'usermodified', 'timecreated'],
            ['local_urdfs_demande', 'handledby', 'timemodified'],
            ['local_urdfs_stage', 'encadrantid', 'timemodified'],
            ['local_urdfs_exam_valid', 'userid', 'timevalide'],
            ['local_urdfs_exam_valid', 'controlepar', 'timecontrole'],
            ['local_urdfs_exam_epreuve', 'sujetvalidepar', 'sujetvalide'],
            ['local_urdfs_report', 'handledby', 'timemodified'],
            ['local_urdfs_suivi', 'tuteurid', 'timesuivi'],
            ['local_urdfs_qualite', 'userid', 'timecreated'],
            ['local_urdfs_signalement', 'handledby', 'timemodified'],
            ['local_urdfs_delivrance', 'delivreby', 'timecreated'],
        ];
        foreach ($traces as [$table, $field, $time]) {
            foreach ($DB->get_records($table, [$field => $userid], 'id', "id, $time") as $r) {
                $actions[] = ['table' => $table, 'champ' => $field, 'id' => (int) $r->id, 'date' => self::date($r->$time)];
            }
        }
        if ($actions) {
            $writer->export_data($chemin('actions'), (object) ['actions' => $actions]);
        }
    }

    /**
     * Supprime les données de toutes les personnes dans le contexte.
     *
     * @param \context $context
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;
        if ($context->contextlevel != CONTEXT_SYSTEM) {
            return;
        }
        $fs = get_file_storage();
        foreach (array_keys(self::ZONES_PERSONNELLES) as $zone) {
            $fs->delete_area_files($context->id, 'local_urdfs', $zone);
        }
        foreach (self::TABLES_PERSONNELLES as $table) {
            $DB->delete_records($table);
        }
        foreach (self::CHAMPS_ANONYMISES as [$table, $field]) {
            $DB->set_field_select($table, $field, 0, "$field > 0");
        }
    }

    /**
     * Supprime les données de la personne dans les contextes approuvés.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        if (!self::contexte_systeme_present($contextlist->get_contexts())) {
            return;
        }
        self::supprimer_utilisateur((int) $contextlist->get_user()->id);
    }

    /**
     * Supprime les données des personnes approuvées dans le contexte.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        if ($userlist->get_context()->contextlevel != CONTEXT_SYSTEM) {
            return;
        }
        foreach ($userlist->get_userids() as $userid) {
            self::supprimer_utilisateur((int) $userid);
        }
    }

    /**
     * Supprime les données propres à une personne (fichiers compris) et anonymise ses traces.
     *
     * @param int $userid
     */
    protected static function supprimer_utilisateur(int $userid): void {
        global $DB;
        if ($userid <= 0) {
            return;
        }
        $fs = get_file_storage();
        $contextid = \context_system::instance()->id;
        foreach (self::ZONES_PERSONNELLES as $zone => $table) {
            foreach ($DB->get_fieldset_select($table, 'id', 'userid = ?', [$userid]) as $id) {
                $fs->delete_area_files($contextid, 'local_urdfs', $zone, $id);
            }
        }
        foreach (self::TABLES_PERSONNELLES as $table) {
            $DB->delete_records($table, ['userid' => $userid]);
        }
        foreach (self::CHAMPS_ANONYMISES as [$table, $field]) {
            $DB->set_field($table, $field, 0, [$field => $userid]);
        }
    }

    /**
     * Tous les champs qui contiennent un identifiant de personne.
     *
     * @return array liste de [table, champ]
     */
    protected static function champs_utilisateur(): array {
        $champs = [];
        foreach (self::TABLES_PERSONNELLES as $table) {
            $champs[] = [$table, 'userid'];
        }
        // Le registre des diplômes est exporté mais conservé (obligation légale) : jamais effacé ni anonymisé.
        $champs[] = ['local_urdfs_diplome', 'userid'];
        return array_merge($champs, self::CHAMPS_ANONYMISES);
    }

    /**
     * La personne a-t-elle au moins une donnée dans le plugin ?
     *
     * @param int $userid
     * @return bool
     */
    protected static function a_des_donnees(int $userid): bool {
        global $DB;
        if ($userid <= 0) {
            return false;
        }
        foreach (self::champs_utilisateur() as [$table, $field]) {
            if ($DB->record_exists($table, [$field => $userid])) {
                return true;
            }
        }
        return false;
    }

    /**
     * Le contexte système fait-il partie des contextes donnés ?
     *
     * @param \context[] $contexts
     * @return bool
     */
    protected static function contexte_systeme_present(array $contexts): bool {
        foreach ($contexts as $context) {
            if ($context->contextlevel == CONTEXT_SYSTEM) {
                return true;
            }
        }
        return false;
    }

    /**
     * Date lisible, ou null si la date n'est pas renseignée.
     *
     * @param int|string|null $time
     * @return string|null
     */
    protected static function date($time): ?string {
        return empty($time) ? null : transform::datetime((int) $time);
    }

    /**
     * Nom d'un cours (code et intitulé), ou son identifiant s'il n'existe plus.
     *
     * @param int|string $courseid
     * @return string
     */
    protected static function cours($courseid): string {
        global $DB;
        static $cache = [];
        $courseid = (int) $courseid;
        if (!array_key_exists($courseid, $cache)) {
            $c = $DB->get_record('course', ['id' => $courseid], 'id, idnumber, fullname');
            $cache[$courseid] = $c ? trim(($c->idnumber ? $c->idnumber . ' – ' : '') . format_string($c->fullname, true,
                ['context' => \context_system::instance(), 'escape' => false])) : (string) $courseid;
        }
        return $cache[$courseid];
    }

    /**
     * Nom d'une catégorie (formation, niveau, semestre), ou son identifiant.
     *
     * @param int|string $categoryid
     * @return string
     */
    protected static function categorie($categoryid): string {
        global $DB;
        $nom = $DB->get_field('course_categories', 'name', ['id' => (int) $categoryid]);
        return $nom !== false ? format_string($nom, true, ['context' => \context_system::instance(), 'escape' => false])
            : (string) $categoryid;
    }
}
