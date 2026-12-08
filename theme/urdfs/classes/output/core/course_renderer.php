<?php
// This file is part of the URDFS theme for Moodle.

namespace theme_urdfs\output\core;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/course/renderer.php');

/**
 * Liste des cours par catégorie ( /course/index.php ).
 *
 * Moodle place en tête une liste déroulante de TOUTES les catégories, avec
 * leur chemin complet : avec les maquettes (niveaux, semestres, UE), elle
 * devient illisible. On la remplace par :
 *  - un fil d'Ariane cliquable (où suis-je, remonter d'un clic) ;
 *  - un sélecteur court « Aller à une formation » : espaces, domaines,
 *    formations, sans les niveaux, semestres ni UE ;
 *  - la recherche de cours et le menu d'actions de Moodle, inchangés.
 *
 * @package    theme_urdfs
 * @copyright  2026 URDFS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_renderer extends \core_course_renderer {

    /** Profondeur maximale proposée dans « Aller à » : espace, domaine, formation. */
    const URDFS_JUMP_DEPTH = 3;

    /**
     * Page d'une catégorie : notre barre à la place de celle de Moodle.
     *
     * @param int|\stdClass|\core_course_category $category
     * @return string HTML
     */
    public function course_category($category) {
        $html = parent::course_category($category);

        if (empty($category)) {
            $coursecat = \core_course_category::user_top();
        } else if ($category instanceof \core_course_category) {
            $coursecat = $category;
        } else {
            $coursecat = \core_course_category::get(is_object($category) ? $category->id : $category);
        }
        if (!$coursecat) {
            return $html;
        }

        // Le gabarit du thème (core_course/category_actionbar) ne rend qu'un repère.
        $marker = '<!--urdfs-cbar-->';
        if (strpos($html, $marker) === false) {
            return $html;
        }
        $actionbar = new \core_course\output\category_action_bar($this->page, $coursecat);
        $bar = $this->urdfs_category_bar($coursecat, $actionbar->export_for_template($this));
        return str_replace($marker, $bar, $html);
    }

    /**
     * Fil d'Ariane, sélecteur de formation, recherche et actions.
     *
     * @param \core_course_category $cat catégorie affichée
     * @param array $data contexte de la barre de Moodle (recherche, actions)
     * @return string HTML
     */
    protected function urdfs_category_bar(\core_course_category $cat, array $data): string {
        $url = fn(int $id) => new \moodle_url('/course/index.php', ['categoryid' => $id]);

        // --- Fil d'Ariane ---
        $items = [];
        foreach ($cat->get_parents() as $pid) {
            $p = \core_course_category::get($pid, IGNORE_MISSING);
            if ($p && $p->is_uservisible()) {
                $items[] = \html_writer::tag('li', \html_writer::link($url($p->id), $p->get_formatted_name()),
                    ['class' => 'urdfs-cbar-crumb']);
            }
        }
        if ($cat->id) {
            $items[] = \html_writer::tag('li', \html_writer::span($cat->get_formatted_name()),
                ['class' => 'urdfs-cbar-crumb is-current', 'aria-current' => 'page']);
        }
        $home = \html_writer::tag('li', \html_writer::link(new \moodle_url('/course/index.php'),
            '<i class="fa-solid fa-house" aria-hidden="true"></i><span class="visually-hidden">' . get_string('allprogrammes', 'theme_urdfs') . '</span>',
            ['title' => 'Toutes les formations']), ['class' => 'urdfs-cbar-crumb is-home']);
        // À la racine, le fil se réduirait à l'icône de l'accueil, qui pointe
        // sur la page elle-même : on ne l'affiche pas.
        $crumbs = !$cat->id ? '' : \html_writer::tag('nav', \html_writer::tag('ol', $home . implode('', $items)),
            ['class' => 'urdfs-cbar-crumbs', 'aria-label' => 'Fil d’Ariane']);

        // --- Aller à une formation (espaces > domaines > formations) ---
        $jump = '';
        $list = \core_course_category::make_categories_list();
        if (count($list) > 1) {
            $cats = \core_course_category::get_many(array_keys($list));
            $groups = [];
            $current = $url($cat->id)->out(false);
            $selected = '';
            // Formation (ou espace/domaine) contenant la page : présélectionnée.
            $path = array_merge($cat->get_parents(), [$cat->id]);
            $anchor = $path[min(count($path), self::URDFS_JUMP_DEPTH) - 1];
            foreach ($list as $id => $unused) {
                $c = $cats[$id] ?? null;
                if (!$c || (int) $c->depth > self::URDFS_JUMP_DEPTH) {
                    continue;
                }
                $link = $url($c->id)->out(false);
                if ((int) $c->id === (int) $anchor) {
                    $selected = $link;
                }
                if ((int) $c->depth === 1) {
                    $space = $c->get_formatted_name();
                    $groups[$space] = [$link => 'Tout l’espace ' . $space];
                    continue;
                }
                $label = ((int) $c->depth === 2 ? '' : "\u{2003}") . $c->get_formatted_name();
                $groups[$space ?? ''][$link] = $label;
            }
            $options = [];
            foreach ($groups as $label => $entries) {
                $options[] = [$label => $entries];
            }
            $select = new \url_select($options, $selected ?: $current, ['' => get_string('gotoprogramme', 'theme_urdfs') . '…'],
                'urdfs-cbar-jump-form');
            $select->set_label(get_string('gotoprogramme', 'theme_urdfs'), ['class' => 'visually-hidden']);
            $select->class = 'urdfs-cbar-jump';
            $jump = $this->render($select);
        }

        $search = !empty($data['search'])
            ? \html_writer::div($this->render_from_template('core/search_input', $data['search']), 'urdfs-cbar-search')
            : '';
        $actions = !empty($data['additionaloptions'])
            ? \html_writer::div($data['additionaloptions'], 'urdfs-cbar-actions')
            : '';

        return \html_writer::div(
            $crumbs . \html_writer::div($jump . $search . $actions, 'urdfs-cbar-tools'),
            'urdfs-cbar', ['id' => 'action_bar']);
    }

    /**
     * Contenu d'une fiche de cours dans la liste d'une catégorie : au lieu du
     * résumé (fiche « Code, UE, coefficient… ») suivi des champs personnalisés
     * qui le répètent, une carte compacte : code et coefficient, volumes en
     * pastilles (CM, TD, TP, TPE, projet, total), intervenant(e)s.
     * Cours sans volumes dans la maquette : affichage de Moodle.
     *
     * @param \coursecat_helper $chelper
     * @param \core_course_list_element $course
     * @return string HTML
     */
    protected function coursecat_coursebox_content(\coursecat_helper $chelper, $course) {
        if ($chelper->get_show_courses() < self::COURSECAT_SHOW_COURSES_EXPANDED) {
            return '';
        }
        $f = [];
        foreach ($course->get_custom_fields() as $data) {
            $short = $data->get_field()->get('shortname');
            $value = $data->get_value();
            if (str_starts_with($short, 'urdfs_') && $value !== null && $value !== '' && (float) $value > 0) {
                $f[substr($short, 6)] = (float) $value;
            }
        }
        if (!$f) {
            return parent::coursecat_coursebox_content($chelper, $course);
        }
        $h = fn(float $x) => format_float($x, $x == floor($x) ? 0 : 1) . ' h';
        $str = fn(string $k) => get_string($k, 'theme_urdfs');

        $chips = '';
        if ($course->idnumber !== '') {
            $chips .= \html_writer::span(s($course->idnumber), 'urdfs-cbox-code');
        }
        if (!empty($f['coef'])) {
            $chips .= \html_writer::span($str('cbox_coef') . ' ' . format_float($f['coef'], $f['coef'] == floor($f['coef']) ? 0 : 2),
                'urdfs-cbox-coef');
        }
        $vol = '';
        $sum = 0;
        foreach (['cm' => 'CM', 'td' => 'TD', 'tp' => 'TP', 'tpe' => 'TPE'] as $k => $label) {
            if (!empty($f[$k])) {
                $vol .= \html_writer::span($label . ' <b>' . $h($f[$k]) . '</b>');
                // Le TPE (travail personnel) ne compte pas dans le volume total.
                $sum += $k === 'tpe' ? 0 : $f[$k];
            }
        }
        // Reste du volume total (projet SAÉ, stage...) : hors CM/TD/TP.
        if (!empty($f['vht']) && $f['vht'] - $sum > 0.01) {
            $vol .= \html_writer::span($str('cbox_projet') . ' <b>' . $h($f['vht'] - $sum) . '</b>');
        }
        if (!empty($f['vht'])) {
            $vol .= \html_writer::span($str('cbox_total') . ' <b>' . $h($f['vht']) . '</b>', 'is-total');
        }
        $who = '';
        if ($course->has_course_contacts()) {
            $names = array_map(fn($c) => $c['username'], $course->get_course_contacts());
            $who = \html_writer::div('<i class="fa-regular fa-user" aria-hidden="true"></i>' . implode(', ', $names),
                'urdfs-cbox-who');
        }
        return \html_writer::div(
            ($chips ? \html_writer::div($chips, 'urdfs-cbox-chips') : '')
            . ($vol ? \html_writer::div($vol, 'urdfs-cbox-vol') : '') . $who, 'urdfs-cbox');
    }
}
