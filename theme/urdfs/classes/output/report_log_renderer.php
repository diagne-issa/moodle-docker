<?php
// This file is part of Moodle - http://moodle.org/

namespace theme_urdfs\output;

/**
 * Rapport « Journaux » : 20 lignes par page au lieu de 100.
 *
 * Moodle fixe 100 lignes par page dans report/log/index.php, sans réglage.
 * Le tableau devenait trop long à parcourir : on ramène la page à 20 lignes,
 * le reste se consulte par la pagination. Une adresse qui précise
 * ?perpage=… garde son choix (les liens de pagination le transmettent).
 *
 * @package    theme_urdfs
 */
class report_log_renderer extends \report_log_renderer {

    /** Lignes par page du rapport des journaux. */
    const PERPAGE = 20;

    /**
     * Affiche le rapport avec la taille de page URDFS.
     *
     * @param \report_log_renderable $reportlog
     */
    protected function render_report_log(\report_log_renderable $reportlog) {
        if (optional_param('perpage', 0, PARAM_INT) === 0) {
            $reportlog->perpage = self::PERPAGE;
            // Les liens de pagination doivent garder la même taille de page.
            $reportlog->url->param('perpage', self::PERPAGE);
            if (!empty($reportlog->tablelog)) {
                $reportlog->tablelog->define_baseurl($reportlog->url);
            }
        }
        parent::render_report_log($reportlog);
    }
}
