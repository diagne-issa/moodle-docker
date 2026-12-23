<?php
// This file is part of the URDFS local plugin for Moodle.

namespace local_urdfs;

defined('MOODLE_INTERNAL') || die();

/**
 * Délivrance des documents officiels en ligne : certificat d'inscription
 * (un par année universitaire) et attestation de service fait (une par cours).
 *
 *  - L'original se télécharge une seule fois par son titulaire ; il reçoit
 *    un numéro, imprimé sur le PDF.
 *  - Ensuite, le titulaire demande un duplicata (demande de document de type
 *    dupcertificat ou dupattestation). Quand la scolarité marque la demande
 *    « prête », le duplicata se télécharge une fois, avec la mention
 *    DUPLICATA, et la demande passe à « remise ».
 *  - La scolarité peut éditer le document à tout moment depuis la gestion :
 *    c'est l'original s'il n'a pas encore été délivré, sinon un duplicata.
 *
 * @package    local_urdfs
 * @copyright  2026 URDFS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class delivrance {

    /** Types de documents et type de la demande de duplicata correspondante. */
    const DEMANDES = ['certificat' => 'dupcertificat', 'attestation' => 'dupattestation'];

    /** Préfixes des numéros. */
    const PREFIXES = ['certificat' => 'CI', 'attestation' => 'ASF'];

    /** Année universitaire concernée : le certificat est annuel, l'attestation non. */
    protected static function annee(string $type): string {
        return $type === 'certificat' ? documents::annee() : '';
    }

    /** Délivrances déjà faites d'un document, la plus récente d'abord. */
    public static function delivrances(int $userid, string $type, int $courseid = 0): array {
        global $DB;
        return $DB->get_records('local_urdfs_delivrance', ['userid' => $userid, 'type' => $type, 'courseid' => $courseid,
            'annee' => self::annee($type)], 'timecreated DESC, id DESC');
    }

    /** Demande de duplicata en cours (soumise, en cours ou prête), ou null. */
    public static function demande(int $userid, string $type, int $courseid = 0): ?\stdClass {
        global $DB;
        [$in, $params] = $DB->get_in_or_equal(['soumise', 'encours', 'prete'], SQL_PARAMS_NAMED);
        $r = $DB->get_records_select('local_urdfs_demande', "userid = :u AND type = :t AND courseid = :c AND statut $in",
            ['u' => $userid, 't' => self::DEMANDES[$type], 'c' => $courseid] + $params, 'id DESC', '*', 0, 1);
        return $r ? reset($r) : null;
    }

    /**
     * Ce que le titulaire peut faire.
     *
     * @return string « original » (premier téléchargement), « duplicata » (demande prête),
     *                « demandee » (demande en cours de traitement), « delivre » (peut demander un duplicata)
     */
    public static function etat(int $userid, string $type, int $courseid = 0): string {
        if (!self::delivrances($userid, $type, $courseid)) {
            return 'original';
        }
        $d = self::demande($userid, $type, $courseid);
        if (!$d) {
            return 'delivre';
        }
        return $d->statut === 'prete' ? 'duplicata' : 'demandee';
    }

    /**
     * Enregistre une délivrance et renvoie la référence à imprimer, ou null
     * si le titulaire n'a pas le droit de télécharger.
     *
     * @param bool $gestion Téléchargement par la scolarité (toujours permis)
     * @return array|null ['numero' => string, 'duplicata' => int, 'date' => int]
     */
    public static function delivrer(int $userid, string $type, int $courseid = 0, bool $gestion = false): ?array {
        global $DB, $USER;
        $etat = self::etat($userid, $type, $courseid);
        $demande = null;
        if (!$gestion) {
            if ($etat === 'duplicata') {
                $demande = self::demande($userid, $type, $courseid);
            } else if ($etat !== 'original') {
                return null;
            }
        }
        $deja = self::delivrances($userid, $type, $courseid);
        $original = $deja ? end($deja) : null;
        $duplicata = $deja ? count($deja) : 0;
        $now = time();
        $rec = (object) ['userid' => $userid, 'type' => $type, 'courseid' => $courseid, 'annee' => self::annee($type),
            'numero' => '', 'duplicata' => $duplicata, 'demandeid' => $demande ? (int) $demande->id : 0,
            'delivreby' => (int) $USER->id, 'timecreated' => $now];
        $rec->id = $DB->insert_record('local_urdfs_delivrance', $rec);
        // Numéro : celui de l'original, suivi de -D1, -D2… pour les duplicatas.
        $numero = $original ? $original->numero . '-D' . $duplicata
            : self::PREFIXES[$type] . '-' . userdate($now, '%Y', 99, false) . '-' . str_pad((string) $rec->id, 6, '0', STR_PAD_LEFT);
        $DB->set_field('local_urdfs_delivrance', 'numero', $numero, ['id' => $rec->id]);
        if ($demande) {
            demande::changer_systeme($demande, 'remise');
        }
        return ['numero' => $numero, 'duplicata' => $duplicata, 'date' => $now];
    }

    /**
     * Demande de duplicata par le titulaire.
     *
     * @return int|string identifiant de la demande, ou clé d'erreur
     */
    public static function demander(string $type, int $courseid, string $motif) {
        global $USER;
        if (!isset(self::DEMANDES[$type]) || self::etat((int) $USER->id, $type, $courseid) !== 'delivre') {
            return 'dem_err_type';
        }
        return demande::creer(self::DEMANDES[$type], 1, $motif, $courseid);
    }
}
