<?php
namespace local_urdfs;

defined('MOODLE_INTERNAL') || die();

/**
 * Disponibilités hebdomadaires des intervenant(e)s, pour construire l'emploi du temps.
 *
 * Grille : lundi à samedi, trois demi-journées (matin 8 h-12 h 30, après-midi
 * 12 h 30-17 h 30, soir 17 h 30-21 h). Un commentaire libre précise les
 * indisponibilités ponctuelles. À la planification, un créneau hors des
 * disponibilités déclarées est signalé (sans être bloqué).
 *
 * @package    local_urdfs
 */
class dispo {

    /** Jours (ISO : 1 = lundi). */
    const JOURS = [1, 2, 3, 4, 5, 6];
    /** Demi-journées : clé => [début, fin] en minutes depuis minuit. */
    const PERIODES = ['matin' => [480, 750], 'apresmidi' => [750, 1050], 'soir' => [1050, 1260]];

    /** Fiche de disponibilités, ou null si rien n'est déclaré. */
    public static function get(int $userid): ?\stdClass {
        global $DB;
        $d = $DB->get_record('local_urdfs_dispo', ['userid' => $userid]);
        if (!$d) {
            return null;
        }
        $d->grille = json_decode((string) $d->grille, true) ?: [];
        return $d;
    }

    /** Enregistre la grille ([jour => [période, ...]]) et le commentaire. */
    public static function enregistrer(int $userid, array $grille, string $commentaire): void {
        global $DB;
        $propre = [];
        foreach (self::JOURS as $j) {
            $propre[$j] = array_values(array_intersect(array_keys(self::PERIODES), (array) ($grille[$j] ?? [])));
        }
        $rec = (object) ['userid' => $userid, 'grille' => json_encode($propre), 'commentaire' => trim($commentaire) ?: null,
            'timemodified' => time()];
        if ($old = $DB->get_record('local_urdfs_dispo', ['userid' => $userid], 'id')) {
            $rec->id = $old->id;
            $DB->update_record('local_urdfs_dispo', $rec);
        } else {
            $DB->insert_record('local_urdfs_dispo', $rec);
        }
    }

    /**
     * Le créneau tombe-t-il dans les disponibilités déclarées ?
     *
     * @return bool|null null si l'intervenant(e) n'a rien déclaré
     */
    public static function disponible(int $userid, int $timestart, int $minutes): ?bool {
        $d = self::get($userid);
        if (!$d) {
            return null;
        }
        $jour = (int) userdate($timestart, '%u', 99, false);
        $debut = (int) userdate($timestart, '%H', 99, false) * 60 + (int) userdate($timestart, '%M', 99, false);
        $fin = $debut + $minutes;
        $libres = $d->grille[$jour] ?? [];
        // Le créneau doit être couvert par des demi-journées disponibles contiguës.
        $t = $debut;
        foreach (self::PERIODES as $p => [$a, $b]) {
            if ($t >= $a && $t < $b) {
                if (!in_array($p, $libres, true)) {
                    return false;
                }
                $t = $b;
                if ($t >= $fin) {
                    return true;
                }
            }
        }
        return false;
    }

    /** Intervenant(e)s des cours d'une liste de formations (ou de tout le site), avec leur fiche. */
    public static function intervenants(?array $categories): array {
        global $DB;
        $sql = "SELECT DISTINCT u.id, u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic, u.middlename, u.alternatename
                  FROM {local_urdfs_affectation} a JOIN {user} u ON u.id = a.userid AND u.deleted = 0
                  JOIN {course} c ON c.id = a.courseid JOIN {course_categories} cc ON cc.id = c.category";
        $params = [];
        if ($categories !== null) {
            if (!$categories) {
                return [];
            }
            [$in, $params] = $DB->get_in_or_equal($categories, SQL_PARAMS_NAMED);
            $sql .= " WHERE cc.id $in";
        }
        $users = $DB->get_records_sql($sql . ' ORDER BY u.lastname, u.firstname', $params);
        foreach ($users as $u) {
            $u->dispo = self::get((int) $u->id);
        }
        return $users;
    }
}
