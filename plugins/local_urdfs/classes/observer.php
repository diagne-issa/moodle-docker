<?php
// This file is part of the URDFS local plugin for Moodle.

namespace local_urdfs;

/**
 * Observateurs d'événements (voir db/events.php).
 *
 * @package    local_urdfs
 * @copyright  2026 URDFS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {

    /**
     * Nouveau compte : l'assistant IA (block_ai_chat) est disponible sur toutes
     * les pages, pas seulement dans les cours.
     *
     * Par défaut, AI Manager donne aux comptes de base la portée « cours
     * uniquement » : l'assistant n'apparaît alors que dans les pages de cours.
     * Choix URDFS : portée « partout » pour tous. Un administrateur peut la
     * restreindre compte par compte (AI Manager > Gestion des droits).
     *
     * N'empêche jamais la création du compte : sans AI Manager, ou en cas
     * d'erreur, rien n'est fait.
     *
     * @param \core\event\user_created $event
     */
    public static function ia_partout(\core\event\user_created $event): void {
        self::set_ia_partout((int)$event->objectid);
    }

    /**
     * Donne la portée « partout » à l'assistant IA d'un compte.
     *
     * @param int $userid
     * @return bool vrai si la portée a été enregistrée
     */
    public static function set_ia_partout(int $userid): bool {
        $class = '\local_ai_manager\local\userinfo';
        if (!class_exists($class)) {
            return false;
        }
        try {
            $info = new $class($userid);
            if ($info->record_exists() && $info->get_scope() === $class::SCOPE_EVERYWHERE) {
                return false;
            }
            $info->set_scope($class::SCOPE_EVERYWHERE);
            $info->store();
            return true;
        } catch (\Throwable $e) {
            debugging('local_urdfs : portée de l\'assistant IA non modifiée (' . $e->getMessage() . ')', DEBUG_DEVELOPER);
            return false;
        }
    }

    /**
     * Nouveau cours d'une UE : pondération contrôle continu / examen.
     *
     * @param \core\event\course_created $event
     */
    public static function cours_cree(\core\event\course_created $event): void {
        try {
            if (ponderation::concerne((int) $event->courseid)) {
                ponderation::appliquer((int) $event->courseid);
            }
        } catch (\Throwable $e) {
            debugging('local_urdfs : pondération non appliquée (' . $e->getMessage() . ')', DEBUG_DEVELOPER);
        }
    }

    /**
     * Nouvelle activité notée : rangée dans le contrôle continu du cours.
     *
     * @param \core\event\base $event course_module_created ou course_module_updated
     */
    public static function activite_creee(\core\event\base $event): void {
        try {
            if (ponderation::categorie_cc((int) $event->courseid)) {
                if (ponderation::ranger((int) $event->courseid)) {
                    grade_regrade_final_grades((int) $event->courseid);
                }
            }
        } catch (\Throwable $e) {
            debugging('local_urdfs : activité non rangée (' . $e->getMessage() . ')', DEBUG_DEVELOPER);
        }
    }
}
