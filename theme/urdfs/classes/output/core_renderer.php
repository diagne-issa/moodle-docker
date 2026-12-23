<?php
/**
 * Theme URDFS - core renderer override.
 *
 * Adds a role-based CSS class to <body> (urdfs-role-admin,
 * urdfs-role-teacher or urdfs-role-student) so the SCSS in
 * scss/_custom.scss can apply a distinct accent colour per space,
 * matching the 3 spaces (admin / enseignant / etudiant) of the
 * React frontend.
 *
 * @package    theme_urdfs
 * @copyright  2026 URDFS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace theme_urdfs\output;

defined('MOODLE_INTERNAL') || die();

use context_system;
use context_course;

/**
 * Custom core renderer for theme_urdfs.
 */
class core_renderer extends \theme_boost\output\core_renderer {

    use logo_email;

    /**
     * Override body attributes to inject a role-based class.
     *
     * @param string|array $additionalclasses Additional classes to add.
     * @return string HTML attributes.
     */
    /**
     * Ajoute le chargement des polices URDFS (Plus Jakarta Sans + Inter) dans
     * le <head>. On passe par des <link> HTML et non par un @import SCSS, que
     * le compilateur scssphp de Moodle refuse pour les URL distantes.
     *
     * @return string HTML
     */
    public function standard_head_html() {
        $output = parent::standard_head_html();
        // Les polices (Plus Jakarta Sans + Inter) sont désormais AUTO-HÉBERGÉES
        // via @font-face dans le SCSS (theme/urdfs/fonts/). Plus de lien Google
        // Fonts : la plateforme ne dépend plus d'un CDN pour ses polices.
        // Le favicon est fourni par le thème (voir favicon() ci-dessous).
        // (Mode sombre désactivé pour le moment, on y reviendra.)

        // Barres d'onglets (« Général, Utilisateurs, Cours… ») : Moodle range
        // dans « Plus » les onglets qui ne tiennent pas sur une ligne, mais il
        // mesure leur largeur dès l'affichage, avant que nos polices
        // auto-hébergées soient chargées. Le texte s'élargit ensuite, le
        // dernier onglet passe à la ligne et déborde sur le titre de la page.
        // Une fois les polices prêtes (et à la fin du chargement), on relance
        // la mesure : Moodle la refait sur l'événement « resize ».
        $output .= '<script>(function(){'
            . 'function remesure(){window.dispatchEvent(new Event("resize"));}'
            . 'if(document.fonts&&document.fonts.ready){document.fonts.ready.then(remesure);}'
            . 'window.addEventListener("load",remesure);'
            . '})();</script>';

        // Mode clair / sombre des pages publiques (visiteur non connecté),
        // même logique que la page de connexion Keycloak (urdfs-base/theme.js) :
        // cookie « urdfs_theme » partagé sur le domaine (urdfs.dev, urdfs.sn),
        // puis préférence locale, puis réglage du système. Appliqué dans le
        // <head> pour éviter un éclair blanc. Les pages internes restent en
        // clair tant que leur mode sombre n'est pas terminé.
        if ($this->urdfs_public_theme_enabled()) {
            $output .= '<script>(function(){'
                . 'var K="urdfs-hub.theme",C="urdfs_theme",h=location.hostname.toLowerCase(),'
                . 'D=["urdfs.dev","urdfs.sn"].filter(function(v){return h===v||h.slice(-v.length-1)==="."+v;})[0];'
                . 'function shared(){if(!D)return;var m=document.cookie.match(/(?:^|; )urdfs_theme=(dark|light)/);return m?m[1]:undefined;}'
                . 'function stored(){try{var v=localStorage.getItem(K);return v==="dark"||v==="light"?v:undefined;}catch(e){}}'
                . 'function apply(t){var r=document.documentElement;r.classList.toggle("urdfs-dark",t==="dark");r.dataset.theme=t;'
                . 'var b=document.getElementById("urdfs-theme-toggle");if(b){var l=t==="dark"?b.dataset.lightLabel:b.dataset.darkLabel;'
                . 'b.setAttribute("aria-label",l);b.title=l;}}'
                . 'apply(shared()||stored()||(window.matchMedia&&matchMedia("(prefers-color-scheme: dark)").matches?"dark":"light"));'
                . 'document.addEventListener("click",function(e){var b=e.target.closest&&e.target.closest("#urdfs-theme-toggle");if(!b)return;'
                . 'var n=document.documentElement.dataset.theme==="dark"?"light":"dark";apply(n);'
                . 'if(D&&location.protocol==="https:"){document.cookie=C+"="+n+"; Domain="+D+"; Path=/; Max-Age=31536000; SameSite=Lax; Secure";}'
                . 'try{localStorage.setItem(K,n);}catch(e){}});'
                . 'function sync(){var s=shared();if(s)apply(s);}'
                . 'document.addEventListener("DOMContentLoaded",function(){apply(document.documentElement.dataset.theme);});'
                . 'window.addEventListener("focus",sync);window.addEventListener("pageshow",sync);'
                . '})();</script>';
        }
        return $output;
    }

    /**
     * Avant l'en-tête : le cahier de texte est en lecture seule pour qui n'est
     * ni enseignant ni tuteur du cours (administration, responsable
     * pédagogique…). Le formulaire de saisie redirige vers la liste, et les
     * boutons d'ajout, de modification et de suppression sont masqués.
     */
    public function header() {
        $this->urdfs_cahier_readonly_guard();
        if (isloggedin() && !isguestuser()) {
            $this->urdfs_select_all_js();
        }
        if ($this->page->pagetype === 'mod-zoom-index') {
            $this->urdfs_zoom_index_edit_js();
        }
        if (in_array($this->page->pagetype, ['mod-zoom-mod', 'mod-googlemeet-mod'], true)) {
            $this->urdfs_room_names_js();
        }
        return parent::header();
    }

    /**
     * Création ou modification d'une réunion Zoom ou Google Meet : le champ
     * « Nom de la salle » (« Titre » pour Zoom) propose les salles qui existent
     * déjà, Zoom et Meet confondus. On peut en choisir une ou écrire un nom
     * nouveau ; pendant la frappe, la liste ne garde que les noms qui
     * correspondent (liste <datalist> du navigateur, sans bibliothèque).
     */
    protected function urdfs_room_names_js(): void {
        global $DB;
        try {
            $names = array_merge($DB->get_fieldset_sql('SELECT DISTINCT name FROM {zoom}'),
                $DB->get_fieldset_sql('SELECT DISTINCT name FROM {googlemeet}'));
        } catch (\Throwable $e) {
            return;
        }
        $names = array_values(array_unique(array_filter(array_map('trim', $names))));
        if (!$names) {
            return;
        }
        \core_collator::asort($names);
        $this->page->requires->js_amd_inline('require([], function() {
    var input = document.getElementById("id_name");
    if (!input) { return; }
    var list = document.createElement("datalist");
    list.id = "urdfs-room-names";
    ' . json_encode(array_values($names)) . '.forEach(function(n) {
        var o = document.createElement("option");
        o.value = n;
        list.appendChild(o);
    });
    input.insertAdjacentElement("afterend", list);
    input.setAttribute("list", list.id);
    input.setAttribute("autocomplete", "off");
    input.setAttribute("placeholder", ' . json_encode(theme_urdfs_str('room_placeholder')) . ');
});');
    }

    /**
     * Liste des réunions Zoom d'un cours (mod/zoom/index.php) : bouton
     * « Modifier » sur chaque réunion que l'utilisateur peut modifier. Le plugin
     * n'en propose pas : il fallait ouvrir la réunion puis « Paramètres ».
     * La liste des réunions modifiables est calculée ici (capacité
     * moodle/course:manageactivities dans le contexte de l'activité) ; la page
     * de modification revérifie de toute façon les droits.
     */
    protected function urdfs_zoom_index_edit_js(): void {
        $courseid = optional_param('id', 0, PARAM_INT);
        if (!$courseid) {
            return;
        }
        $editable = [];
        try {
            foreach (get_fast_modinfo($courseid)->get_instances_of('zoom') as $cm) {
                if (has_capability('moodle/course:manageactivities', \context_module::instance($cm->id))) {
                    $editable[(int) $cm->id] = (new \moodle_url('/course/modedit.php',
                        ['update' => $cm->id, 'return' => 0]))->out(false);
                }
            }
        } catch (\Throwable $e) {
            return;
        }
        if (!$editable) {
            return;
        }
        $this->page->requires->js_amd_inline('require([], function() {
    var urls = ' . json_encode($editable) . ', L = ' . json_encode(get_string('edit')) . ';
    document.querySelectorAll("#region-main table.generaltable").forEach(function(table) {
        var head = table.tHead && table.tHead.rows[0];
        if (!head) { return; }
        var col = -1;
        Array.prototype.forEach.call(head.cells, function(th, i) { if (/action/i.test(th.textContent)) { col = i; } });
        Array.prototype.forEach.call(table.tBodies[0] ? table.tBodies[0].rows : [], function(tr) {
            var a = tr.querySelector("a[href*=\"view.php?id=\"]");
            var m = a && a.getAttribute("href").match(/view\\.php\\?id=(\\d+)/);
            if (!m || !urls[m[1]]) { return; }
            var link = document.createElement("a");
            link.className = "btn btn-outline-secondary btn-sm urdfs-zoom-edit";
            link.href = urls[m[1]];
            link.innerHTML = "<i class=\"fa-solid fa-pen\" aria-hidden=\"true\"></i> " + L;
            var cell = col >= 0 ? tr.cells[col] : null;
            if (cell) {
                if (cell.textContent.trim() === "--") { cell.textContent = ""; }
                cell.appendChild(link);
            } else {
                var td = tr.insertCell(-1);
                td.appendChild(link);
            }
        });
        if (col < 0 && table.querySelector(".urdfs-zoom-edit")) {
            var th = document.createElement("th");
            th.textContent = L;
            head.appendChild(th);
        }
    });
});');
    }

    /**
     * Listes à choix multiples (champ « autocomplete » de Moodle : participants,
     * hôtes alternatifs, groupes…) : liens « Tout sélectionner » et « Tout
     * désélectionner » sous la liste, quand ses options sont déjà dans la page
     * (au moins 3). Les listes qui cherchent au fil de la frappe (recherche
     * d'utilisateurs sur tout le site) et les étiquettes ne sont pas concernées.
     *
     * Le composant de Moodle n'a pas d'API pour rafraîchir sa sélection : on
     * coche toutes les options sauf une dans la liste d'origine, puis on fait
     * choisir la dernière par le composant lui-même (clic sur sa suggestion),
     * ce qui lui fait réafficher toute la sélection et signaler le changement
     * au formulaire. Même principe, inversé, pour tout désélectionner.
     */
    protected function urdfs_select_all_js(): void {
        $labels = json_encode(['all' => get_string('selectall'), 'none' => get_string('deselectall')]);
        $this->page->requires->js_amd_inline('require([], function() { var L = ' . $labels . ';' . <<<'JS'
    var sleep = function(ms) { return new Promise(function(r) { setTimeout(r, ms); }); };
    var waitFor = async function(fn) {
        for (var i = 0; i < 30; i++) { var el = fn(); if (el) { return el; } await sleep(100); }
        return null;
    };
    var esc = function(v) { return window.CSS && CSS.escape ? CSS.escape(v) : v.replace(/"/g, '\\"'); };
    var choices = function(select) {
        return Array.prototype.filter.call(select.options, function(o) { return o.value !== '' && !o.disabled; });
    };
    var selectAll = async function(select, wrap) {
        var todo = choices(select).filter(function(o) { return !o.selected; });
        if (!todo.length) { return; }
        var last = todo.pop();
        todo.forEach(function(o) { o.selected = true; });
        var input = wrap.querySelector('input[data-fieldtype="autocomplete"]');
        var arrow = wrap.querySelector('.form-autocomplete-downarrow');
        if (input) { input.focus(); }
        if (arrow) { arrow.click(); }
        var li = await waitFor(function() {
            return wrap.querySelector('.form-autocomplete-suggestions [role="option"][data-value="' + esc(last.value) + '"]');
        });
        if (li) { li.click(); } else { last.selected = true; select.dispatchEvent(new Event('change', {bubbles: true})); }
    };
    var clearAll = async function(select, wrap) {
        var sel = choices(select).filter(function(o) { return o.selected; });
        if (!sel.length) { return; }
        var keep = sel.pop();
        sel.forEach(function(o) { o.selected = false; });
        var badge = wrap.querySelector('.form-autocomplete-selection [role="option"][data-value="' + esc(keep.value) + '"]');
        if (badge) { badge.click(); } else { keep.selected = false; select.dispatchEvent(new Event('change', {bubbles: true})); }
    };
    var enhance = function() {
        document.querySelectorAll('select[multiple]').forEach(function(select) {
            if (select.dataset.urdfsAll || /tags/i.test(select.name)) { return; }
            var wrap = select.parentElement;
            var selection = wrap && wrap.querySelector('.form-autocomplete-selection');
            if (!selection || choices(select).length < 3) { return; }
            select.dataset.urdfsAll = '1';
            var bar = document.createElement('div');
            bar.className = 'urdfs-selectall';
            bar.innerHTML = '<button type="button" class="btn btn-link" data-act="all"></button>'
                + '<span aria-hidden="true">·</span>'
                + '<button type="button" class="btn btn-link" data-act="none"></button>';
            bar.querySelector('[data-act="all"]').textContent = L.all;
            bar.querySelector('[data-act="none"]').textContent = L.none;
            bar.addEventListener('click', function(e) {
                var b = e.target.closest('button');
                if (!b) { return; }
                e.preventDefault();
                (b.dataset.act === 'all' ? selectAll : clearAll)(select, wrap);
            });
            selection.insertAdjacentElement('afterend', bar);
        });
    };
    enhance();
    new MutationObserver(function() { enhance(); }).observe(document.body, {childList: true, subtree: true});
});
JS
        );
    }

    /**
     * « Mes notes » (vue d'ensemble des notes) : l'étudiant qui consulte ses
     * propres notes voit un en-tête de suivi (moyenne, cours notés, accès au
     * relevé par UE) au lieu de la carte de profil, dont le bouton « Message
     * personnel » l'invitait à s'écrire à lui-même.
     *
     * @return string HTML
     */
    public function full_header() {
        global $USER;
        $page = $this->page;
        if (in_array($page->pagetype, ['user-profile', 'course-view-user', 'user-view'], true)) {
            return $this->urdfs_profile_head(parent::full_header());
        }
        if ($page->pagetype === 'calendar-view' && !theme_urdfs_is_planner()) {
            // Enseignant(e), étudiant(e) : le calendrier est leur emploi du temps.
            $html = parent::full_header();
            $heading = s($page->heading);
            $pos = strpos($html, '>' . $heading . '</h1>');
            return $pos === false ? $html
                : substr_replace($html, '>' . theme_urdfs_str('edt_mytitle') . '</h1>', $pos, strlen($heading) + 6);
        }
        if ($page->pagetype !== 'grade-report-overview-index'
                || optional_param('userid', $USER->id, PARAM_INT) != $USER->id) {
            return parent::full_header();
        }
        return $this->urdfs_notes_head((int) $USER->id);
    }

    /**
     * Pages de profil (profil général et profil dans un cours) : sous le nom,
     * une ligne « rôle · membre depuis » ; sur son propre profil, « Modifier le
     * profil » remplace « Message personnel » (s'écrire à soi-même n'a pas de
     * sens). Le reste de la mise en forme est dans le palier 57 du SCSS.
     *
     * N'affiche que des informations que la page montre déjà ailleurs (rôles
     * dans les cours, date de première connexion) : aucune donnée de profil
     * masquée n'est révélée.
     *
     * @param string $html en-tête produit par Moodle
     * @return string HTML
     */
    protected function urdfs_profile_head(string $html): string {
        global $USER, $DB;
        $userid = optional_param('id', $USER->id, PARAM_INT);
        $user = \core_user::get_user($userid, 'id, firstaccess, deleted');
        if (!$user || $user->deleted || !str_contains($html, '</h1>')) {
            return $html;
        }

        // Rôle principal, du plus « large » au plus courant.
        $label = '';
        if (is_siteadmin($userid)) {
            $label = theme_urdfs_str('role_admin');
        } else {
            $roles = $DB->get_fieldset_sql('SELECT DISTINCT r.shortname FROM {role_assignments} ra
                JOIN {role} r ON r.id = ra.roleid WHERE ra.userid = ?', [$userid]);
            $labels = ['technopedagogue' => theme_urdfs_str('role_techno'),
                'responsablepedagogique' => theme_urdfs_str('role_responsable'),
                'manager' => theme_urdfs_str('role_manager'),
                'editingteacher' => theme_urdfs_str('role_teacher'),
                'teacher' => theme_urdfs_str('role_teacher'),
                'tuteur' => theme_urdfs_str('role_tutor'),
                'student' => theme_urdfs_str('role_student')];
            foreach ($labels as $short => $name) {
                if (in_array($short, $roles, true)) {
                    $label = $name;
                    break;
                }
            }
        }
        $meta = [];
        if ($label !== '') {
            $meta[] = '<span class="urdfs-pf-role">' . s($label) . '</span>';
        }
        if (!empty($user->firstaccess)) {
            $meta[] = '<span><i class="fa-regular fa-calendar" aria-hidden="true"></i>'
                . s(theme_urdfs_str('membersince', userdate($user->firstaccess, '%B %Y'))) . '</span>';
        }
        $extra = $meta ? '<p class="urdfs-pf-meta">' . implode('', $meta) . '</p>' : '';

        if ((int) $userid === (int) $USER->id && !isguestuser()) {
            $extra .= '<a class="btn urdfs-pf-edit" href="' . (new \moodle_url('/user/edit.php',
                ['id' => $userid, 'returnto' => 'profile']))->out() . '"><i class="fa-solid fa-pen" aria-hidden="true"></i>'
                . theme_urdfs_str('editprofile') . '</a>';
        }
        $pos = strpos($html, '</h1>') + 5;
        return substr($html, 0, $pos) . $extra . substr($html, $pos);
    }

    /**
     * « Mes notes » : en-tête (formation, semestre en cours, chiffres du
     * semestre) puis un bloc dépliable par semestre ouvert, du plus récent au
     * plus ancien — le semestre en cours est déplié, les précédents restent
     * consultables. Les cours hors maquette sont regroupés à la fin. Remplace
     * le tableau à plat de Moodle (masqué par le thème sur cette page).
     *
     * @param int $userid
     * @return string HTML
     */
    protected function urdfs_notes_head(int $userid): string {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $fmt = fn(?float $n) => $n === null ? '–' : number_format($n, 2, ',', ' ');
        $cls = fn(?float $n) => $n === null ? 'is-none' : ($n >= 10 ? 'is-ok' : 'is-ko');
        $num = fn($n) => rtrim(rtrim(number_format((float) $n, 2, ',', ''), '0'), ',');

        $semestres = [];
        $inmaquette = [];
        if (class_exists('\local_urdfs\releve')) {
            foreach (\local_urdfs\releve::etudiant($userid, false) as $sem) {
                $inmaquette = array_merge($inmaquette, \local_urdfs\releve::courseids($sem));
                if (!empty($sem['ouvert'])) {
                    $semestres[] = $sem;
                }
            }
        }
        $semestres = array_reverse($semestres);
        $current = $semestres[0] ?? null;

        // --- En-tête : formation et semestre en cours ---
        $tile = fn(string $icon, string $label, string $value, string $mod = '') =>
            '<div class="urdfs-notes-stat ' . $mod . '"><i class="fa-solid fa-' . $icon . '" aria-hidden="true"></i>'
            . '<span class="urdfs-notes-k">' . $label . '</span><span class="urdfs-notes-v">' . $value . '</span></div>';
        $html = '<header class="urdfs-notes-head"><div class="urdfs-notes-title">';
        if ($current) {
            $ecs = array_merge(...array_map(fn($ue) => $ue['ecs'], $current['ues']));
            $notees = count(array_filter($ecs, fn($e) => $e['note'] !== null));
            $html .= '<span class="urdfs-notes-eyebrow">' . s($current['programme']) . '</span><h1>'
                . theme_urdfs_str('nav_mygrades') . '</h1>'
                . '<p><strong>' . s($current['niveau']) . ' · '
                . s(theme_urdfs_str('semester', preg_replace('/^S/i', '', $current['semestre'])))
                . '</strong> · ' . s(\local_urdfs\releve::maquettes()['annee'] ?? '') . '</p></div>'
                . '<a class="btn btn-primary urdfs-notes-cta" href="' . (new \moodle_url('/local/urdfs/releve.php'))->out()
                . '"><i class="fa-solid fa-file-lines me-2" aria-hidden="true"></i>'
                . theme_urdfs_str('mytranscript') . '</a>'
                . '<div class="urdfs-notes-stats">'
                . $tile('chart-line', theme_urdfs_str('semesteraverage'), $fmt($current['moyenne']) . ($current['moyenne'] === null ? '' : ' / 20'),
                    $cls($current['moyenne']))
                . $tile('award', theme_urdfs_str('creditsearned'), $num($current['acquis']) . ' / ' . $num($current['credits']))
                . $tile('check-double', theme_urdfs_str('gradedcourses'), $notees . ' / ' . count($ecs))
                . '</div>';
        } else {
            $html .= '<span class="urdfs-notes-eyebrow">' . theme_urdfs_str('notes_eyebrow') . '</span><h1>'
                . theme_urdfs_str('nav_mygrades') . '</h1>'
                . '<p>' . theme_urdfs_str('notes_desc') . '</p></div>';
        }
        $html .= '</header>';

        // --- Un bloc par semestre ---
        $row = fn(string $code, string $name, ?int $courseid, ?float $note) =>
            '<li class="urdfs-notes-row">'
            . ($code !== '' ? '<span class="urdfs-notes-code">' . s($code) . '</span>' : '')
            . '<span class="urdfs-notes-name">' . ($courseid
                ? '<a href="' . (new \moodle_url('/grade/report/user/index.php', ['id' => $courseid]))->out() . '">'
                    . s($name) . '</a>' : s($name)) . '</span>'
            . '<span class="urdfs-notes-grade ' . $cls($note) . '">' . $fmt($note)
            . ($note === null ? '' : '<small> / 20</small>') . '</span></li>';
        foreach ($semestres as $i => $sem) {
            $html .= '<details class="urdfs-notes-sem"' . ($i === 0 ? ' open' : '') . '><summary>'
                . '<span class="urdfs-notes-semtitle">' . s($sem['niveau']) . ' · '
                . s(theme_urdfs_str('semester', preg_replace('/^S/i', '', $sem['semestre'])))
                . ($i === 0 ? ' <em>' . theme_urdfs_str('current') . '</em>' : '') . '</span>'
                . '<span class="urdfs-notes-semavg ' . $cls($sem['moyenne']) . '">' . $fmt($sem['moyenne'])
                . ($sem['moyenne'] === null ? '' : '<small> / 20</small>') . '</span>'
                . '<i class="fa-solid fa-chevron-down" aria-hidden="true"></i></summary>';
            foreach ($sem['ues'] as $ue) {
                $html .= '<div class="urdfs-notes-ue"><div class="urdfs-notes-uehead"><span>' . s($ue['code']) . '</span>'
                    . s($ue['nom']) . '</div><ul>';
                foreach ($ue['ecs'] as $ec) {
                    $html .= $row($ec['code'], $ec['nom'], $ec['courseid'] ?: null, $ec['note']);
                }
                $html .= '</ul></div>';
            }
            $html .= '</details>';
        }

        // --- Cours hors maquette (formation continue, certificats…) ---
        $others = '';
        foreach (enrol_get_users_courses($userid, true, 'id, fullname') as $c) {
            if (in_array((int) $c->id, $inmaquette, true)) {
                continue;
            }
            $note = class_exists('\local_urdfs\releve') ? \local_urdfs\releve::note_cours((int) $c->id, $userid, false) : null;
            $others .= $row('', format_string($c->fullname), (int) $c->id, $note);
        }
        if ($others !== '') {
            $html .= '<details class="urdfs-notes-sem"' . ($semestres ? '' : ' open') . '><summary>'
                . '<span class="urdfs-notes-semtitle">' . theme_urdfs_str('othercourses') . '</span>'
                . '<i class="fa-solid fa-chevron-down" aria-hidden="true"></i></summary>'
                . '<div class="urdfs-notes-ue"><ul>' . $others . '</ul></div></details>';
        }
        return $html;
    }

    /**
     * Cahier de texte : page allégée (classe urdfs-cahier) et barre de recherche
     * réduite à « Rechercher une séance » + ordre (plus récentes / plus anciennes),
     * appliquée dès qu'on change l'ordre ou qu'on valide la recherche.
     */
    protected function urdfs_cahier_toolbar(): void {
        $page = $this->page;
        $page->add_body_class('urdfs-cahier');
        $s = json_encode([
            'search' => theme_urdfs_str('cahier_search_ph'),
            'desc' => theme_urdfs_str('cahier_order_desc'),
            'asc' => theme_urdfs_str('cahier_order_asc'),
            'go' => theme_urdfs_str('cahier_search_go'),
        ]);
        $page->requires->js_amd_inline("(function(L){
            var f = document.getElementById('options');
            if (!f) { return; }
            var q = f.querySelector('#pref_search');
            if (q) { q.placeholder = L.search; q.setAttribute('aria-label', L.search); }
            var o = f.querySelector('#pref_order');
            if (o) {
                Array.prototype.forEach.call(o.options, function(x) { x.textContent = x.value === 'ASC' ? L.asc : L.desc; });
                o.addEventListener('change', function() { f.submit(); });
            }
            var b = f.querySelector('#advsearch-save-sec input[type=submit]');
            if (b) { b.value = L.go; }
            f.classList.add('urdfs-cdt-tools');
        })($s);");
    }

    /** Voir header(). */
    protected function urdfs_cahier_readonly_guard(): void {
        global $CFG;
        $page = $this->page;
        if (strpos((string) $page->pagetype, 'mod-data-') !== 0 || !$page->cm
                || $page->cm->modname !== 'data') {
            return;
        }
        require_once($CFG->dirroot . '/theme/urdfs/lib.php');
        $dataid = (int) $page->cm->instance;
        if (!theme_urdfs_is_cahier($dataid)) {
            return;
        }
        $this->urdfs_cahier_toolbar();
        if (theme_urdfs_can_fill_cahier((int) $page->course->id)) {
            return;
        }
        if (in_array($page->pagetype, ['mod-data-edit', 'mod-data-import'], true)) {
            redirect(new \moodle_url('/mod/data/view.php', ['d' => $dataid]),
                theme_urdfs_str('cahier_readonly'),
                null, \core\output\notification::NOTIFY_INFO);
        }
        $page->add_body_class('urdfs-cahier-readonly');
    }

    /**
     * Le mode clair / sombre est proposé sur les pages publiques seulement :
     * visiteur non connecté ou invité.
     *
     * @return bool
     */
    protected function urdfs_public_theme_enabled(): bool {
        return !isloggedin() || isguestuser();
    }

    /**
     * Bouton lune / soleil de l'en-tête public (voir navbar.mustache).
     *
     * @return string HTML (vide une fois connecté)
     */
    public function urdfs_theme_toggle(): string {
        if (!$this->urdfs_public_theme_enabled()) {
            return '';
        }
        $light = s(theme_urdfs_str('lightmode'));
        $dark = s(theme_urdfs_str('darkmode'));
        return '<button type="button" class="urdfs-theme-toggle align-self-center" id="urdfs-theme-toggle"'
            . ' data-light-label="' . $light . '" data-dark-label="' . $dark . '"'
            . ' aria-label="' . $dark . '" title="' . $dark . '">'
            . '<i class="fa-solid fa-moon urdfs-theme-moon" aria-hidden="true"></i>'
            . '<i class="fa-solid fa-sun urdfs-theme-sun" aria-hidden="true"></i></button>';
    }

    /**
     * Favicon URDFS servi par le THÈME plutôt que par le réglage
     * Apparence > Logos, qui vit en base de données et disparaît à la
     * moindre réinstallation. Le fichier attendu est :
     *
     *     theme/urdfs/pix/favicon.png   (ou .ico / .svg)
     *
     * Si le fichier est absent, on retombe sur le comportement de Moodle.
     *
     * @return \moodle_url
     */
    public function favicon() {
        global $CFG;

        // Le dossier pix/ du thème est sous la racine web : on peut donc
        // servir le fichier par son URL directe. On ne passe PAS par
        // image_url(), qui ne sait résoudre que svg, png, jpg et gif : un
        // favicon .ico, format le plus courant, y serait introuvable.
        $dir = $CFG->dirroot . '/theme/urdfs/pix/';

        // urdfs-icon.svg est l'icône déjà fournie avec le thème ; les noms
        // favicon.* permettent d'en déposer une autre sans toucher au code.
        foreach (['favicon.ico', 'favicon.png', 'favicon.svg', 'urdfs-icon.svg'] as $file) {
            if (file_exists($dir . $file)) {
                return new \moodle_url('/theme/urdfs/pix/' . $file);
            }
        }

        return parent::favicon();
    }

    public function body_attributes($additionalclasses = []) {
        if (!is_array($additionalclasses)) {
            $additionalclasses = explode(' ', $additionalclasses);
        }

        $additionalclasses[] = $this->get_urdfs_role_class();

        return parent::body_attributes($additionalclasses);
    }

    /**
     * Determine which "space" the current user belongs to and return
     * the matching body class.
     *
     * Priority:
     *  - Not logged in / guest    -> urdfs-role-guest
     *  - Site admin                -> urdfs-role-admin
     *  - Has a teaching capability  -> urdfs-role-teacher
     *  - Everyone else (logged in)  -> urdfs-role-student
     *
     * @return string
     */
    protected function get_urdfs_role_class(): string {
        global $USER, $COURSE, $PAGE;

        if (!isloggedin() || isguestuser()) {
            return 'urdfs-role-guest';
        }

        if (is_siteadmin($USER)) {
            return 'urdfs-role-admin';
        }

        // Le responsable pédagogique n'a AUCUNE capability d'enseignement
        // (il ne modifie ni les cours ni les notes) : sans ce test il
        // retombait sur l'espace étudiant. On le teste donc avant, par
        // son attribution de rôle et non par une capability.
        if (theme_urdfs_is_responsable()) {
            return 'urdfs-role-responsable';
        }

        if (theme_urdfs_is_tuteur()) {
            return 'urdfs-role-tuteur';
        }

        // Use the current course context if we are inside a course,
        // otherwise fall back to the system context.
        $context = ($COURSE && $COURSE->id != SITEID)
            ? context_course::instance($COURSE->id)
            : context_system::instance();

        $teachercapabilities = [
            'moodle/course:update',
            'moodle/course:manageactivities',
            'mod/assign:grade',
        ];

        foreach ($teachercapabilities as $capability) {
            if (has_capability($capability, $context)) {
                return 'urdfs-role-teacher';
            }
        }

        return 'urdfs-role-student';
    }

    /**
     * Rendu de la sidebar sur-mesure URDFS (coquille d'administration).
     *
     * Génère une navigation groupée fixe à gauche à partir de
     * theme_urdfs_nav_tree(). Chaque entrée pointe vers une page Moodle
     * existante ; l'élément correspondant à la page courante est marqué actif
     * et sa section dépliée. Appelée depuis le template de layout via
     * {{{ output.urdfs_sidebar }}}.
     *
     * @return string HTML
     */
    public function urdfs_sidebar(): string {
        global $CFG, $PAGE;

        // Jamais de sidebar pour un visiteur non connecté (ou invité) :
        // il ne doit pas voir la navigation d'administration.
        if (!isloggedin() || isguestuser()) {
            return '';
        }

        // Navigation adaptée au rôle : administrateur -> coquille d'admin ;
        // enseignant -> espace enseignant ; sinon -> espace étudiant.
        if (is_siteadmin()) {
            $tree = theme_urdfs_nav_tree();
        } else if (theme_urdfs_is_technopedagogue()) {
            $tree = theme_urdfs_nav_tree_technopedagogue();
        } else if (theme_urdfs_is_responsable()) {
            $tree = theme_urdfs_nav_tree_responsable();
        } else if (theme_urdfs_is_tuteur()) {
            $tree = theme_urdfs_nav_tree_tuteur();
        } else if (theme_urdfs_is_teacher()) {
            $tree = theme_urdfs_nav_tree_teacher();
        } else {
            $tree = theme_urdfs_nav_tree_student();
        }
        $current = $PAGE->url ? $PAGE->url->out_as_local_url(false) : '';

        // Marque de la sidebar.
        // 1) Si un « logo compact » est configuré dans Moodle (Apparence > Logos),
        //    on affiche CE fichier (le vrai logo de l'université).
        // 2) Sinon seulement, on retombe sur le « C » vert SVG intégré.
        $logo = $this->get_compact_logo_url(200, 44);
        if (!empty($logo)) {
            $html  = '<aside class="urdfs-sidebar" id="urdfs-sidebar" aria-label="Navigation URDFS">';
            $html .= '<div class="urdfs-sb-head">';
            $html .= '<a href="' . $CFG->wwwroot . '/my/" class="urdfs-brand urdfs-brand--img">';
            $html .= '<img src="' . $logo . '" alt="URDFS">';
            $html .= '</a>';
        } else {
            $mark = '<span class="urdfs-brand-mark" aria-hidden="true">'
                . '<svg viewBox="0 0 100 100" xmlns="http://www.w3.org/2000/svg">'
                . '<g transform="translate(50 50) rotate(45)" fill="none" stroke="#067d3b" stroke-linecap="round">'
                . '<circle r="43" stroke-width="8" pathLength="100" stroke-dasharray="75 25"/>'
                . '<circle r="32" stroke-width="7" pathLength="100" stroke-dasharray="75 25"/>'
                . '<circle r="22" stroke-width="6" pathLength="100" stroke-dasharray="75 25"/>'
                . '<circle r="12" stroke-width="5" pathLength="100" stroke-dasharray="75 25"/>'
                . '</g></svg></span>';
            $html  = '<aside class="urdfs-sidebar" id="urdfs-sidebar" aria-label="Navigation URDFS">';
            $html .= '<div class="urdfs-sb-head">';
            $html .= '<a href="' . $CFG->wwwroot . '/my/" class="urdfs-brand">' . $mark;
            $html .= '<span class="urdfs-brand-text"><span class="urdfs-brand-name">Université Rose Dieng</span>';
            $html .= '<span class="urdfs-brand-sub">' . theme_urdfs_str('space_admin') . '</span></span></a>';
        }
        // Bouton de repli, à côté du logo.
        $collapse = s(theme_urdfs_str('collapsemenu'));
        $html .= '<button type="button" class="urdfs-collapse" id="urdfs-collapse" aria-label="' . $collapse
               . '" title="' . $collapse . '">'
               . '<svg class="urdfs-collapse-ico" viewBox="0 0 24 24" aria-hidden="true" focusable="false">'
               . '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M9 3v18"/></svg></button>';
        $html .= '</div>';
        // Recherche : filtre les entrées du menu (JS dans le layout).
        $html .= '<div class="urdfs-navsearch">' . lucide::svg('search', 'urdfs-navsearch-ico')
               . '<input type="search" id="urdfs-nav-search" placeholder="' . s(theme_urdfs_str('searchmenu')) . '" '
               . 'aria-label="' . s(theme_urdfs_str('searchmenu_aria')) . '" autocomplete="off"></div>';

        $html .= '<nav class="urdfs-nav">';

        foreach ($tree as $section) {
            $html .= '<div class="urdfs-group">';
            $html .= '<div class="urdfs-group-label">' . s($section['group']) . '</div>';

            foreach ($section['items'] as $item) {
                $children = $item['children'] ?? [];
                $itemurl  = $this->urdfs_url($item);

                // Un item est « courant » si sa page ou l'un de ses enfants
                // correspond au chemin de la page affichée.
                $isactive = $this->urdfs_match($item, $current);
                foreach ($children as $c) {
                    if ($this->urdfs_match($c, $current)) {
                        $isactive = true;
                    }
                }

                $haschildren = !empty($children);
                $classes = 'urdfs-item' . ($isactive ? ' active open' : '');
                $html .= '<div class="' . $classes . '">';

                if ($haschildren) {
                    // Parent avec sous-menu : le LIBELLE ouvre la page
                    // principale, le CHEVRON déplie/replie la section.
                    $html .= '<div class="urdfs-parent">';
                    $html .= '<a class="urdfs-link urdfs-parent-link" href="' . $itemurl . '">';
                    $html .= lucide::svg($item['icon']);
                    $html .= '<span class="urdfs-lbl">' . s($item['label']) . '</span>';
                    if (($pnote = (string) ($item['note'] ?? '')) !== '') {
                        $html .= '<span class="urdfs-link-note">' . s($pnote) . '</span>';
                    }
                    $html .= '</a>';
                    $html .= '<button type="button" class="urdfs-toggle urdfs-chevbtn" aria-expanded="'
                           . ($isactive ? 'true' : 'false') . '" aria-label="'
                           . s(theme_urdfs_str('expand', $item['label'])) . '">';
                    $html .= lucide::svg('chevron-right', 'urdfs-chev');
                    $html .= '</button>';
                    $html .= '</div>';

                    $html .= '<div class="urdfs-subnav"><div class="urdfs-subnav-inner">';
                    foreach ($children as $c) {
                        $suburl = $this->urdfs_url($c);
                        $subcur = $this->urdfs_match($c, $current) ? ' current' : '';
                        $cnote = (string) ($c['note'] ?? '');
                        $html .= '<a class="urdfs-sublink' . $subcur . '" href="' . $suburl . '"'
                               . (!empty($c['external']) ? ' target="_blank" rel="noopener"' : '') . '>'
                               . s($c['label'])
                               . ($cnote !== '' ? ' <span class="urdfs-link-note">' . s($cnote) . '</span>' : '') . '</a>';
                    }
                    $html .= '</div></div>';
                } else {
                    // Élément simple : lien direct vers la page ; « note » le met en avant (ex. « à faire »).
                    $note = (string) ($item['note'] ?? '');
                    $html .= '<a class="urdfs-link' . ($note !== '' ? ' urdfs-link--todo' : '') . '" href="' . $itemurl . '"'
                           . (!empty($item['external']) ? ' target="_blank" rel="noopener"' : '') . '>';
                    $html .= lucide::svg($item['icon']);
                    $html .= '<span class="urdfs-lbl">' . s($item['label']) . '</span>';
                    if ($note !== '') {
                        $html .= '<span class="urdfs-link-note">' . s($note) . '</span>';
                    }
                    $html .= '</a>';
                }

                $html .= '</div>'; // .urdfs-item
            }
            $html .= '</div>'; // .urdfs-group
        }

        $html .= '</nav>';

        $html .= '</aside>';
        $html .= '<div class="urdfs-scrim" id="urdfs-scrim"></div>';

        return $html;
    }

    /**
     * Bandeau « dashboard premium » URDFS : cartes KPI (données réelles) +
     * graphique des inscriptions + actions rapides. Rendu uniquement sur la
     * page d'accueil de l'administrateur ( /my/ ). Injecté dans le layout via
     * {{{ output.urdfs_dashboard_hero }}}.
     *
     * Robuste par construction : toute erreur d'accès aux données renvoie une
     * chaîne vide, la page n'est jamais cassée.
     *
     * @return string HTML
     */
    public function urdfs_dashboard_hero(): string {
        global $DB, $CFG, $PAGE;

        // Tableau de bord de l'ADMINISTRATEUR uniquement : le technopédagogue a
        // son propre tableau de pilotage (urdfs_techno_hero).
        if ($PAGE->pagetype !== 'my-index' || $this->urdfs_is_mycourses_page() || !is_siteadmin()) {
            return '';
        }

        try {
            $now = time();
            $monthstart = strtotime('first day of this month midnight');
            $role = fn(string $short) => (int) $DB->get_field('role', 'id', ['shortname' => $short]);
            $people = fn(int $roleid) => $roleid ? (int) $DB->count_records_sql(
                'SELECT COUNT(DISTINCT userid) FROM {role_assignments} WHERE roleid = ?', [$roleid]) : 0;
            $students = $people($role('student'));
            $teachers = $people($role('editingteacher'));
            $newstudents = (int) $DB->count_records_sql(
                'SELECT COUNT(DISTINCT ra.userid) FROM {role_assignments} ra JOIN {user} u ON u.id = ra.userid
                  WHERE ra.roleid = ? AND u.deleted = 0 AND u.timecreated >= ?', [$role('student'), $monthstart]);
            $activecourses = $DB->count_records_select('course', 'id > 1 AND visible = 1');
            $hiddencourses = $DB->count_records_select('course', 'id > 1 AND visible = 0');
            $online = $DB->count_records_select('user', 'deleted = 0 AND lastaccess > ?', [$now - 300]);
            $week = $DB->count_records_select('user', 'deleted = 0 AND lastaccess > ?', [$now - 7 * DAYSECS]);

            // Comptes créés sur les 6 derniers mois.
            $labels = $series = [];
            for ($i = 5; $i >= 0; $i--) {
                $start = strtotime("-$i month", $monthstart);
                $labels[] = userdate($start, '%b');
                $series[] = (int) $DB->count_records_select('user', 'deleted = 0 AND timecreated >= ? AND timecreated < ?',
                    [$start, strtotime('+1 month', $start)]);
            }

            // À traiter.
            $todo = [];
            if ($DB->get_manager()->table_exists('local_urdfs_reclamation')) {
                $todo[] = [theme_urdfs_str('dash_todo_reclam'), '/theme/urdfs/reclamations.php',
                    $DB->count_records_select('local_urdfs_reclamation', "statut IN ('soumise', 'encours')")];
            }
            $todo[] = [theme_urdfs_str('dash_todo_requests'), '/course/pending.php', $DB->count_records('course_request')];
            $todo[] = [theme_urdfs_str('dash_todo_noteacher'), '/course/management.php', (int) $DB->count_records_sql(
                "SELECT COUNT(1) FROM {course} c
                  WHERE c.id > 1 AND c.visible = 1 AND NOT EXISTS (
                        SELECT 1 FROM {context} x
                          JOIN {role_assignments} ra ON ra.contextid = x.id
                          JOIN {role} r ON r.id = ra.roleid AND r.shortname IN ('editingteacher', 'teacher')
                         WHERE x.contextlevel = :lvl AND x.instanceid = c.id)", ['lvl' => CONTEXT_COURSE])];
            $vht = (int) $DB->get_field('customfield_field', 'id', ['shortname' => 'urdfs_vht']);
            if ($vht) {
                $todo[] = [theme_urdfs_str('dash_todo_novolume'), '/theme/urdfs/emploi.php', (int) $DB->count_records_sql(
                    "SELECT COUNT(1) FROM {course} c
                      WHERE c.id > 1 AND NOT EXISTS (SELECT 1 FROM {customfield_data} d
                                                      WHERE d.fieldid = ? AND d.instanceid = c.id AND d.decvalue > 0)",
                    [$vht])];
            }
            $todo[] = [theme_urdfs_str('dash_todo_neverlogged'), '/admin/user.php', $DB->count_records_select('user',
                'deleted = 0 AND confirmed = 1 AND lastaccess = 0 AND id > 2')];

            // Séances de la semaine (emploi du temps URDFS).
            $monday = strtotime('monday this week midnight');
            $sessions = [];
            $nsessions = 0;
            if ($DB->get_manager()->table_exists('local_urdfs_creneau')) {
                $nsessions = $DB->count_records_select('local_urdfs_creneau', 'timestart >= ? AND timestart < ?',
                    [$monday, $monday + 7 * DAYSECS]);
                $sessions = $DB->get_records_sql("SELECT cr.id, cr.timestart, cr.duree, cr.type, cr.mode, c.idnumber, c.fullname,
                                                         s.nom AS salle
                                                    FROM {local_urdfs_creneau} cr
                                                    JOIN {course} c ON c.id = cr.courseid
                                               LEFT JOIN {local_urdfs_salle} s ON s.id = cr.salleid
                                                   WHERE cr.timestart >= ? AND cr.timestart < ?
                                                ORDER BY cr.timestart", [$monday, $monday + 7 * DAYSECS], 0, 6);
            }

            $newusers = $DB->get_records_select('user', 'deleted = 0 AND id > 2', null, 'timecreated DESC',
                'id, firstname, lastname, firstnamephonetic, lastnamephonetic, middlename, alternatename, timecreated', 0, 5);
        } catch (\Throwable $e) {
            return '';
        }

        $n = fn($v) => number_format((int) $v, 0, ',', ' ');
        $url = fn(string $path) => $CFG->wwwroot . $path;
        $kpi = fn($value, string $label, string $note = '', string $link = '') =>
            '<div class="urdfs-kpi"><div class="urdfs-kpi-value">' . $n($value) . '</div>'
            . '<div class="urdfs-kpi-label">' . $label . '</div>'
            . ($note !== '' ? '<div class="urdfs-kpi-note">' . ($link !== '' ? '<a href="' . $url($link) . '">' . $note . '</a>' : $note)
                . '</div>' : '')
            . '</div>';
        $panel = fn(string $title, string $body, string $aside = '') =>
            '<section class="urdfs-panel"><header class="urdfs-panel-head"><h2>' . $title . '</h2>' . $aside . '</header>'
            . $body . '</section>';

        // En-tête : titre, date, actions principales.
        $h = '<section class="urdfs-dash">';
        $h .= '<div class="urdfs-dash-head"><div><h1 class="urdfs-dash-title">' . theme_urdfs_str('nav_dashboard') . '</h1>'
            . '<p class="urdfs-dash-sub">' . theme_urdfs_str('dash_sub_date', userdate($now, get_string('strftimedaydate'))) . '</p></div>'
            . '<div class="urdfs-dash-actions">'
            . '<a class="btn btn-primary" href="' . $url('/user/editadvanced.php?id=-1') . '">' . theme_urdfs_str('createuser') . '</a>'
            . '<a class="btn btn-outline-secondary" href="' . $url('/course/edit.php') . '">' . theme_urdfs_str('nav_createcourse') . '</a>'
            . '<a class="btn btn-outline-secondary" href="' . $url('/reportbuilder/index.php') . '">' . theme_urdfs_str('nav_reports') . '</a>'
            . '</div></div>';

        // Chiffres clés.
        $h .= '<div class="urdfs-kpis">'
            . $kpi($students, theme_urdfs_str('nav_students'), $newstudents ? theme_urdfs_str('dash_new_month', $newstudents) : '')
            . $kpi($teachers, theme_urdfs_str('teachers'))
            . $kpi($activecourses, theme_urdfs_str('activecourses'), $hiddencourses ? theme_urdfs_str('dash_hidden', $n($hiddencourses)) : '')
            . $kpi($online, theme_urdfs_str('online5'), theme_urdfs_str('dash_week_users', $n($week)), '/report/loglive/index.php')
            . '</div>';

        // Inscriptions (6 mois) et à traiter.
        $max = max(1, max($series));
        $bars = '';
        foreach ($series as $i => $v) {
            $bars .= '<div class="urdfs-bar-col"><div class="urdfs-bar-val">' . (int) $v . '</div>'
                . '<div class="urdfs-bar-track"><div class="urdfs-bar' . ($i === count($series) - 1 ? ' is-current' : '') . '" style="height:'
                . max(2, (int) round($v / $max * 100)) . '%"></div></div>'
                . '<div class="urdfs-bar-label">' . s($labels[$i]) . '</div></div>';
        }
        $todolist = '';
        foreach ($todo as [$label, $path, $count]) {
            $todolist .= '<li><a href="' . $url($path) . '"><span>' . $label . '</span><span class="urdfs-count'
                . ($count ? ' is-on' : '') . '">' . $n($count) . '</span></a></li>';
        }
        $h .= '<div class="urdfs-dash-grid">'
            . $panel(theme_urdfs_str('newsignups'), '<div class="urdfs-bars">' . $bars . '</div>',
                '<span class="urdfs-panel-meta">' . theme_urdfs_str('dash_signups_total', $n(array_sum($series))) . '</span>')
            . $panel(theme_urdfs_str('dash_todo'), '<ul class="urdfs-list urdfs-todo">' . $todolist . '</ul>')
            . '</div>';

        // Séances de la semaine et derniers comptes.
        $rows = '';
        foreach ($sessions as $s) {
            $rows .= '<li' . ($s->timestart + $s->duree * 60 < $now ? ' class="is-past"' : '') . '><span class="urdfs-list-when">' . userdate($s->timestart, '%a %d %b, %H:%M') . '</span>'
                . '<span class="urdfs-list-main">' . s($s->idnumber) . ' – ' . format_string($s->fullname) . '</span>'
                . '<span class="urdfs-list-meta">' . s(strtoupper((string) $s->type))
                . ($s->salle ? ' · ' . s($s->salle) : ($s->mode !== 'presentiel' ? ' · ' . theme_urdfs_str('dash_online') : ''))
                . '</span></li>';
        }
        $users = '';
        foreach ($newusers as $u) {
            $users .= '<li><a class="urdfs-list-main" href="' . $url('/user/profile.php?id=' . $u->id) . '">' . s(fullname($u)) . '</a>'
                . '<span class="urdfs-list-meta">' . userdate($u->timecreated, get_string('strftimedatefullshort')) . '</span></li>';
        }
        $h .= '<div class="urdfs-dash-grid">'
            . $panel(theme_urdfs_str('dash_sessions'), $rows ? '<ul class="urdfs-list urdfs-sessions">' . $rows . '</ul>'
                : '<p class="urdfs-panel-empty">' . theme_urdfs_str('dash_nosessions') . '</p>',
                '<a class="urdfs-panel-meta" href="' . $url('/theme/urdfs/emploi.php') . '">'
                . theme_urdfs_str('dash_sessions_week', $n($nsessions)) . '</a>')
            . $panel(theme_urdfs_str('dash_newusers'), '<ul class="urdfs-list">' . $users . '</ul>',
                '<a class="urdfs-panel-meta" href="' . $url('/admin/user.php') . '">' . theme_urdfs_str('viewall') . '</a>')
            . '</div>';

        return $h . '</section>';
    }

    /**
     * Bandeau d'accueil ÉTUDIANT : bienvenue nommée, nombre de cours et
     * actions rapides. Affiché sur /my/ pour tout utilisateur connecté qui
     * n'est PAS administrateur. Robuste : renvoie '' en cas de souci.
     *
     * @return string HTML
     */
    public function urdfs_student_hero(): string {
        global $USER, $CFG, $PAGE, $DB;

        if ($PAGE->pagetype !== 'my-index' || $this->urdfs_is_mycourses_page()
                || !isloggedin() || isguestuser()
                || is_siteadmin() || theme_urdfs_is_technopedagogue()
                || theme_urdfs_is_responsable()
                || theme_urdfs_is_teacher()) {
            return '';
        }

        // --- Collecte de données (toujours défensive) --------------------
        $courses = [];
        $coursecount = 0;
        $badgecount = 0;
        $upcomingcount = 0;
        $events = [];
        try {
            $courses = enrol_get_users_courses($USER->id, true);
            $coursecount = count($courses);
        } catch (\Throwable $e) {
            $courses = [];
        }
        try {
            $badgecount = (int)$DB->count_records('badge_issued', ['userid' => $USER->id]);
        } catch (\Throwable $e) {
            $badgecount = 0;
        }
        if (!empty($courses)) {
            try {
                list($insql, $inparams) = $DB->get_in_or_equal(array_keys($courses), SQL_PARAMS_NAMED, 'c');
                $params = $inparams + ['now' => time(), 'end' => time() + (30 * DAYSECS)];
                $where = "timestart >= :now AND timestart <= :end AND courseid $insql AND visible = 1";
                $upcomingcount = (int)$DB->count_records_select('event', $where, $params);
                $events = $DB->get_records_select('event', $where, $params, 'timestart ASC',
                    'id, name, timestart, courseid, modulename', 0, 4);
            } catch (\Throwable $e) {
                $events = [];
            }
        }

        $qa = function ($url, $label, $icon, $primary = false) use ($CFG) {
            $cls = $primary ? 'urdfs-wbtn urdfs-wbtn--solid' : 'urdfs-wbtn';
            return '<a class="' . $cls . '" href="' . $CFG->wwwroot . $url . '">'
                . '<span>' . $label . '</span></a>';
        };

        $sub = $coursecount > 0
            ? theme_urdfs_str('student_sub', $coursecount)
            : theme_urdfs_str('student_welcome');

        // --- Bandeau de bienvenue ---------------------------------------
        $h  = '<section class="urdfs-welcome">';
        $h .= '<div class="urdfs-welcome-inner">';
        $h .= '<div class="urdfs-welcome-copy">';
        $h .= '<h1 class="urdfs-welcome-title">' . theme_urdfs_str('nav_dashboard') . '</h1>';
        $h .= '<p class="urdfs-welcome-sub">' . $sub . '</p>';
        $h .= '<div class="urdfs-welcome-actions">';
        $h .= $qa('/my/courses.php', theme_urdfs_str('continuecourse'), 'play', true);
        $h .= $qa('/calendar/view.php', theme_urdfs_str('nav_calendar'), 'calendar-days');
        $h .= $qa('/grade/report/overview/index.php', theme_urdfs_str('nav_mygrades'), 'chart-line');
        $h .= $qa('/message/index.php', theme_urdfs_str('nav_messages'), 'comments');
        $h .= '</div></div>';
        $h .= '</div></section>';

        // --- Strip de statistiques + prochaines échéances ---------------
        $stat = function ($value, $label, $icon, $variant) {
            return '<div class="urdfs-sstat">'
                . '<div><div class="urdfs-sstat-val">' . (is_string($value) ? s($value) : (int)$value) . '</div>'
                . '<div class="urdfs-sstat-lbl">' . $label . '</div></div></div>';
        };

        $h .= '<div class="urdfs-sgrid">';
        $h .= '<div class="urdfs-sstats urdfs-sstats--four">';
        // Les 4 indicateurs les plus parlants pour l'étudiant.
        $ind = $this->urdfs_student_indicators();
        $h .= $stat($ind['progress'], theme_urdfs_str('progress'), 'chart-line', 'is-blue');
        $h .= $stat($ind['grade'], theme_urdfs_str('overallaverage'), 'star', 'is-green');
        $h .= $stat($ind['presence'], theme_urdfs_str('presence'), 'clipboard-user', 'is-blue');
        $h .= $stat($ind['submitted'], theme_urdfs_str('submitted'), 'file-pen', 'is-amber');
        $h .= '</div>';

        // Carte « Prochaines échéances ».
        $modicons = ['assign' => 'file-pen', 'quiz' => 'clipboard-question', 'forum' => 'comments',
                     'lesson' => 'book-open', 'feedback' => 'square-poll-vertical', 'workshop' => 'users'];
        $h .= '<div class="urdfs-up card">';
        $h .= '<div class="urdfs-up-head"><span class="urdfs-card-title">' . theme_urdfs_str('upcoming') . '</span>';
        $h .= '<a class="urdfs-up-all" href="' . $CFG->wwwroot . '/calendar/view.php?view=upcoming">' . theme_urdfs_str('viewall') . '</a></div>';

        if (!empty($events)) {
            $h .= '<div class="urdfs-up-list">';
            foreach ($events as $e) {
                $icon = $modicons[$e->modulename] ?? 'calendar-day';
                $coursename = isset($courses[$e->courseid])
                    ? format_string($courses[$e->courseid]->shortname) : '';
                $when = userdate($e->timestart, '%d %b · %H:%M');
                $url = $CFG->wwwroot . '/calendar/view.php?view=day&time=' . (int)$e->timestart;
                $h .= '<a class="urdfs-up-item" href="' . $url . '">'
                    . '<span class="urdfs-up-body"><span class="urdfs-up-name">' . format_string($e->name) . '</span>'
                    . '<span class="urdfs-up-meta">' . $coursename . '</span></span>'
                    . '<span class="urdfs-up-when">' . $when . '</span></a>';
            }
            $h .= '</div>';
        } else {
            $h .= '<div class="urdfs-up-empty"><i class="fa-solid fa-circle-check"></i>'
                . '<span>' . theme_urdfs_str('noupcoming_student') . '</span></div>';
        }
        $h .= '</div>'; // .urdfs-up
        $h .= '</div>'; // .urdfs-sgrid


        return $h;
    }

    /**
     * Encart « Prochaine séance » du bandeau enseignant (emploi du temps URDFS).
     *
     * @return string HTML
     */
    protected function urdfs_teacher_next_session(): string {
        global $DB, $USER, $CFG;
        try {
            if (!$DB->get_manager()->table_exists('local_urdfs_creneau')) {
                return '';
            }
            $cr = $DB->get_records_sql("SELECT cr.*, c.fullname, c.idnumber, c.shortname
                                          FROM {local_urdfs_creneau} cr
                                          JOIN {course} c ON c.id = cr.courseid
                                         WHERE cr.userid = ? AND cr.timestart + cr.duree * 60 > ?
                                      ORDER BY cr.timestart", [$USER->id, time()], 0, 1);
            $cr = reset($cr);
            // Séance en cours ou terminée depuis moins de 24 h, sans appel ou sans cahier : elle passe avant.
            $todo = \local_urdfs\seance::a_completer((int) $USER->id);
            if ($todo) {
                $todo = $DB->get_record_sql("SELECT cr.*, c.fullname, c.idnumber, c.shortname
                                               FROM {local_urdfs_creneau} cr JOIN {course} c ON c.id = cr.courseid
                                              WHERE cr.id = ?", [$todo->id]);
                $cr = $todo ?: $cr;
            }
        } catch (\Throwable $e) {
            return '';
        }
        $finie = $cr && $cr->timestart + $cr->duree * 60 < time();
        $h = '<aside class="urdfs-next card" id="urdfs-next"><span class="urdfs-next-k">'
            . ($finie ? get_string('seance_acompleter', 'local_urdfs') : theme_urdfs_str('tdash_next')) . '</span>';
        if (!$cr) {
            return $h . '<p class="urdfs-next-empty">' . theme_urdfs_str('tdash_nonext') . '</p>'
                . '<a class="urdfs-next-link" href="' . $CFG->wwwroot . '/calendar/view.php?view=month">'
                . theme_urdfs_str('nav_timetable') . ' →</a></aside>';
        }
        $now = time();
        $live = $cr->timestart <= $now && !$finie;
        $ouverte = $cr->timestart - \local_urdfs\seance::AVANT <= $now;
        $lieu = '';
        try {
            $lieu = \local_urdfs\emploi::lieu_texte($cr);
        } catch (\Throwable $e) {
            $lieu = '';
        }
        $h .= '<strong class="urdfs-next-when">' . ($live && !$finie ? theme_urdfs_str('tdash_now')
                : userdate($cr->timestart, '%A %d %B · %H:%M')) . '</strong>'
            . '<span class="urdfs-next-course">' . s($cr->idnumber ?: $cr->shortname) . ' – ' . format_string($cr->fullname) . '</span>'
            . '<span class="urdfs-next-meta">' . s(strtoupper((string) $cr->type)) . ' · ' . \local_urdfs\emploi::h($cr->duree / 60)
            . ($lieu !== '' ? ' · ' . s($lieu) : '') . '</span>';
        $h .= $ouverte
            ? '<a class="urdfs-next-link" href="' . $CFG->wwwroot . '/theme/urdfs/seance.php?id=' . (int) $cr->id . '">'
                . get_string('seance_faire', 'local_urdfs') . ' →</a>'
            : '<a class="urdfs-next-link" href="' . $CFG->wwwroot . '/course/view.php?id=' . (int) $cr->courseid . '">'
                . theme_urdfs_str('tdash_opencourse') . ' →</a>';
        return $h . '</aside>';
    }

    /**
     * Grille « Mes enseignements » : une carte par cours confié, avec l'image
     * du cours, le nombre d'étudiants et l'avancement des heures.
     *
     * @return string HTML
     */
    protected function urdfs_teacher_courses_grid(): string {
        global $DB, $USER, $CFG;
        try {
            $services = class_exists('\local_urdfs\documents') ? \local_urdfs\documents::services((int) $USER->id) : [];
            // Cours avec heures attribuées d'abord, puis les autres cours enseignés.
            $ids = array_keys($services);
            foreach (theme_urdfs_get_teacher_courses() as $tc) {
                $ids[] = (int) $tc->id;
            }
            $ids = array_slice(array_values(array_unique(array_filter($ids, fn($id) => $id != SITEID))), 0, 6);
            if (!$ids) {
                return '';
            }
            $courses = $DB->get_records_list('course', 'id', $ids);
        } catch (\Throwable $e) {
            return '';
        }
        $cards = '';
        foreach ($ids as $id) {
            if (empty($courses[$id])) {
                continue;
            }
            $c = $courses[$id];
            $ctx = \context_course::instance($c->id);
            $img = \core_course\external\course_summary_exporter::get_course_image($c)
                ?: \core_course\external\course_summary_exporter::get_course_pattern($c);
            $students = count_enrolled_users($ctx, 'mod/assign:submit', 0, true);
            $sv = $services[$id] ?? null;
            $progress = '';
            if ($sv && $sv->heures > 0) {
                $pct = (int) min(100, round($sv->faites / $sv->heures * 100));
                $progress = '<div class="urdfs-tc-prog"><div class="urdfs-tc-bar"><span style="width:' . $pct . '%"></span></div>'
                    . '<span>' . theme_urdfs_str('tdash_hours', (object) ['faites' => \local_urdfs\emploi::h($sv->faites),
                        'heures' => \local_urdfs\emploi::h($sv->heures)]) . '</span></div>';
            }
            $url = $CFG->wwwroot . '/course/view.php?id=' . $c->id;
            $cards .= '<article class="urdfs-tc">'
                . '<a class="urdfs-tc-img" href="' . $url . '" style="background-image:url(\'' . s($img) . '\')" tabindex="-1" aria-hidden="true">'
                . '<span class="urdfs-tc-code">' . s($c->idnumber ?: $c->shortname) . '</span></a>'
                . '<div class="urdfs-tc-body"><a class="urdfs-tc-name" href="' . $url . '">' . format_string($c->fullname) . '</a>'
                . '<span class="urdfs-tc-meta">' . theme_urdfs_str('tdash_students', $students) . '</span>'
                . $progress
                . '<div class="urdfs-tc-links">'
                . '<a href="' . $CFG->wwwroot . '/grade/report/grader/index.php?id=' . $c->id . '">' . theme_urdfs_str('nav_gradebook') . '</a>'
                . '<a href="' . $CFG->wwwroot . '/user/index.php?id=' . $c->id . '">' . theme_urdfs_str('tdash_participants') . '</a>'
                . '</div></div></article>';
        }
        return '<section class="urdfs-tcourses"><header class="urdfs-panel-head"><h2>' . theme_urdfs_str('tdash_mycourses') . '</h2>'
            . '<a class="urdfs-panel-meta" href="' . $CFG->wwwroot . '/my/courses.php">' . theme_urdfs_str('viewall') . '</a></header>'
            . '<div class="urdfs-tc-grid">' . $cards . '</div></section>';
    }

    /**
     * Bandeau d'accueil ENSEIGNANT : bienvenue, statistiques (cours, étudiants,
     * échéances) et actions rapides. Affiché sur /my/ pour un enseignant.
     * Robuste : toute erreur d'accès aux données renvoie '' pour la section.
     *
     * @return string HTML
     */
    public function urdfs_teacher_hero(): string {
        global $USER, $CFG, $PAGE, $DB;

        if ($PAGE->pagetype !== 'my-index' || $this->urdfs_is_mycourses_page()
                || !isloggedin() || isguestuser()
                || is_siteadmin() || theme_urdfs_is_technopedagogue()
                || !theme_urdfs_is_teacher()) {
            return '';
        }

        $courses = [];
        $coursecount = 0;
        $studentcount = 0;
        $upcomingcount = 0;
        $events = [];
        try {
            $courses = enrol_get_users_courses($USER->id, true);
            $coursecount = count($courses);
        } catch (\Throwable $e) {
            $courses = [];
        }
        try {
            foreach ($courses as $c) {
                $studentcount += (int)count_enrolled_users(\context_course::instance($c->id));
            }
        } catch (\Throwable $e) {
            $studentcount = 0;
        }
        if (!empty($courses)) {
            try {
                list($insql, $inparams) = $DB->get_in_or_equal(array_keys($courses), SQL_PARAMS_NAMED, 'c');
                $params = $inparams + ['now' => time(), 'end' => time() + (30 * DAYSECS)];
                $where = "timestart >= :now AND timestart <= :end AND courseid $insql AND visible = 1";
                $upcomingcount = (int)$DB->count_records_select('event', $where, $params);
                $events = $DB->get_records_select('event', $where, $params, 'timestart ASC',
                    'id, name, timestart, courseid, modulename', 0, 4);
            } catch (\Throwable $e) {
                $events = [];
            }
        }

        $qa = function ($url, $label, $icon, $primary = false) use ($CFG) {
            $cls = $primary ? 'urdfs-wbtn urdfs-wbtn--solid' : 'urdfs-wbtn';
            return '<a class="' . $cls . '" href="' . $CFG->wwwroot . $url . '">'
                . '<span>' . $label . '</span></a>';
        };
        $stat = function ($value, $label, $icon, $variant) {
            return '<div class="urdfs-sstat">'
                . '<div><div class="urdfs-sstat-val">' . (is_string($value) ? s($value) : (int)$value) . '</div>'
                . '<div class="urdfs-sstat-lbl">' . $label . '</div></div></div>';
        };


        // --- Travaux a corriger (donnees reelles) -----------------------
        $tograde = [];
        $togradecount = 0;
        try {
            foreach ($courses as $c) {
                if ($c->id == SITEID) {
                    continue;
                }
                $cctx = \context_course::instance($c->id);
                if (!has_capability('mod/assign:grade', $cctx)) {
                    continue;
                }
                $modinfo = get_fast_modinfo($c->id);
                foreach ($modinfo->get_instances_of('assign') as $cm) {
                    if (!$cm->uservisible) {
                        continue;
                    }
                    $assign = new \assign($cm->context, $cm, $c);
                    $need = (int) $assign->count_submissions_need_grading();
                    if ($need > 0) {
                        $togradecount += $need;
                        $tograde[] = [
                            'name'   => format_string($cm->name),
                            'course' => format_string($c->shortname ?: $c->fullname),
                            'count'  => $need,
                            'url'    => $CFG->wwwroot . '/mod/assign/view.php?id=' . $cm->id . '&action=grading',
                        ];
                    }
                }
            }
        } catch (\Throwable $e) {
            $tograde = [];
        }

        $h  = '<section class="urdfs-welcome urdfs-welcome--teacher">';
        $h .= '<div class="urdfs-welcome-inner"><div class="urdfs-welcome-copy">';
        // Salutation et date du jour.
        $h .= '<h1 class="urdfs-welcome-title">' . theme_urdfs_str('tdash_hello', s($USER->firstname)) . '</h1>';
        $h .= '<p class="urdfs-welcome-sub urdfs-welcome-date">' . s(\core_text::strtotitle(userdate(time(), '%A %d %B %Y'))) . '</p>';
        $h .= '<div class="urdfs-welcome-actions">';
        $h .= $qa('/my/courses.php', theme_urdfs_str('nav_mycourses'), 'graduation-cap', true);
        if (!empty($courses)) {
            $first = reset($courses);
            $h .= $qa('/theme/urdfs/etudiants.php', theme_urdfs_str('nav_mystudents'), 'users');
            $h .= $qa('/grade/report/grader/index.php?id=' . $first->id, theme_urdfs_str('nav_gradebook'), 'table-list');
        }
        $h .= $qa('/calendar/view.php?view=month', theme_urdfs_str('nav_calendar'), 'calendar-days');
        $h .= '</div></div>';
        $h .= '</div></section>';

        $h .= '<div class="urdfs-sgrid"><div class="urdfs-sstats urdfs-sstats--teacher">';
        // Les 4 indicateurs les plus parlants pour l'enseignant, sur ses cours.
        $ind = $this->urdfs_teacher_indicators($courses);
        $h .= $stat($ind['grade'], theme_urdfs_str('courseaverage'), 'star', 'is-blue');
        $h .= $stat($ind['success'], theme_urdfs_str('successrate'), 'trophy', 'is-green');
        $h .= $stat($ind['presence'], theme_urdfs_str('presence'), 'clipboard-user', 'is-blue');
        $h .= $stat($ind['absences'], theme_urdfs_str('absences'), 'user-xmark', 'is-amber');
        $h .= '</div>';
        $h .= $this->urdfs_teacher_courses_grid();
        // Rangée du bas : prochaine séance, travaux à corriger, échéances.
        $h .= '<div class="urdfs-tgrid">';
        $h .= $this->urdfs_teacher_next_session();

        // --- Panneau « Travaux a corriger » ------------------------------
        $h .= '<div class="urdfs-tograde card" id="urdfs-tograde"><div class="urdfs-up-head">'
            . '<span class="urdfs-card-title">' . theme_urdfs_str('tograde') . '</span></div>';
        if (!empty($tograde)) {
            $h .= '<div class="urdfs-up-list">';
            foreach (array_slice($tograde, 0, 6) as $t) {
                $h .= '<a class="urdfs-up-item" href="' . $t['url'] . '">'
                    . '<span class="urdfs-up-ic"><i class="fa-solid fa-file-pen"></i></span>'
                    . '<span class="urdfs-up-body"><span class="urdfs-up-name">' . $t['name'] . '</span>'
                    . '<span class="urdfs-up-meta">' . $t['course'] . '</span></span>'
                    . '<span class="urdfs-grade-badge">' . $t['count'] . '</span></a>';
            }
            $h .= '</div>';
        } else {
            $h .= '<div class="urdfs-up-empty"><i class="fa-solid fa-circle-check"></i>'
                . '<span>' . theme_urdfs_str('nothingtograde') . '</span></div>';
        }
        $h .= '</div>';

        $modicons = ['assign' => 'file-pen', 'quiz' => 'clipboard-question', 'forum' => 'comments',
                     'lesson' => 'book-open', 'feedback' => 'square-poll-vertical', 'workshop' => 'users'];
        $h .= '<div class="urdfs-up card" id="urdfs-upcoming"><div class="urdfs-up-head">'
            . '<span class="urdfs-card-title">' . theme_urdfs_str('upcoming') . '</span>'
            . '<a class="urdfs-up-all" href="' . $CFG->wwwroot . '/calendar/view.php?view=upcoming">' . theme_urdfs_str('viewall') . '</a></div>';
        if (!empty($events)) {
            $h .= '<div class="urdfs-up-list">';
            foreach ($events as $e) {
                $icon = $modicons[$e->modulename] ?? 'calendar-day';
                $coursename = isset($courses[$e->courseid]) ? format_string($courses[$e->courseid]->shortname) : '';
                $when = userdate($e->timestart, '%d %b · %H:%M');
                $url = $CFG->wwwroot . '/calendar/view.php?view=day&time=' . (int)$e->timestart;
                $h .= '<a class="urdfs-up-item" href="' . $url . '">'
                    . '<span class="urdfs-up-body"><span class="urdfs-up-name">' . format_string($e->name) . '</span>'
                    . '<span class="urdfs-up-meta">' . $coursename . '</span></span>'
                    . '<span class="urdfs-up-when">' . $when . '</span></a>';
            }
            $h .= '</div>';
        } else {
            $h .= '<div class="urdfs-up-empty"><i class="fa-solid fa-circle-check"></i>'
                . '<span>' . theme_urdfs_str('noupcoming_teacher') . '</span></div>';
        }
        $h .= '</div></div></div>';

        // Note : la grille « Mes cours » a ete retiree du tableau de bord
        // (elle faisait doublon avec la page « Mes cours » et la sidebar).


        return $h;
    }

    /**
     * Construit l'URL absolue d'une entrée de navigation.
     *
     * @param array $item
     * @return string
     */
    /**
     * Tableau de PILOTAGE du technopedagogue.
     *
     * Vue globale de la plateforme pedagogique : indicateurs, derniers cours
     * crees, dernieres inscriptions, cours a verifier. Distinct de l'espace
     * enseignant (qui gere SES cours) et de l'espace admin (technique).
     *
     * @return string HTML
     */
    public function urdfs_techno_hero(): string {
        global $DB, $USER, $CFG, $PAGE;

        if ($PAGE->pagetype !== 'my-index' || $this->urdfs_is_mycourses_page()
                || is_siteadmin() || !theme_urdfs_is_technopedagogue()) {
            return '';
        }

        try {
            $studentroleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
            $teacherroleid = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);

            $students = $studentroleid ? (int) $DB->count_records_sql(
                'SELECT COUNT(DISTINCT userid) FROM {role_assignments} WHERE roleid = ?', [$studentroleid]) : 0;
            $teachers = $teacherroleid ? (int) $DB->count_records_sql(
                'SELECT COUNT(DISTINCT userid) FROM {role_assignments} WHERE roleid = ?', [$teacherroleid]) : 0;

            $courses       = (int) $DB->count_records_select('course', 'id > 1');
            $activecourses = (int) $DB->count_records_select('course', 'id > 1 AND visible = 1');
            $categories    = (int) $DB->count_records('course_categories');

            // Inscriptions aux cours sur les 6 derniers mois (graphique).
            $labels = [];
            $series = [];
            $base = strtotime('first day of this month midnight');
            for ($i = 5; $i >= 0; $i--) {
                $start = strtotime("-$i month", $base);
                $end   = strtotime('+1 month', $start);
                $labels[] = userdate($start, '%b');
                $series[] = (int) $DB->count_records_select('user_enrolments',
                    'timecreated >= ? AND timecreated < ?', [$start, $end]);
            }
        } catch (\Throwable $e) {
            return '';
        }

        $kpi = function ($value, $label, $icon, $variant) {
            return '<div class="urdfs-kpi">'
                . '<div class="urdfs-kpi-body"><div class="urdfs-kpi-value">' . (is_string($value) ? s($value) : (int) $value) . '</div>'
                . '<div class="urdfs-kpi-label">' . $label . '</div></div></div>';
        };
        $qa = function ($url, $label, $icon, $primary = false) use ($CFG) {
            $cls = $primary ? 'urdfs-wbtn urdfs-wbtn--solid' : 'urdfs-wbtn';
            return '<a class="' . $cls . '" href="' . $CFG->wwwroot . $url . '">'
                . '<span>' . $label . '</span></a>';
        };

        $h  = '<section class="urdfs-welcome urdfs-welcome--techno">';
        $h .= '<div class="urdfs-welcome-inner"><div class="urdfs-welcome-copy">';
        $h .= '<h1 class="urdfs-welcome-title">' . theme_urdfs_str('nav_dashboard') . '</h1>';
        $h .= '<p class="urdfs-welcome-sub">' . theme_urdfs_str('techno_sub') . '</p>';
        $h .= '<div class="urdfs-welcome-actions">';
        $h .= $qa('/course/management.php', theme_urdfs_str('managecourses'), 'layer-group', true);
        $h .= $qa('/course/edit.php', theme_urdfs_str('nav_createcourse'), 'circle-plus');
        $h .= $qa('/cohort/index.php', theme_urdfs_str('classes'), 'user-group');
        $h .= $qa('/admin/user.php', theme_urdfs_str('nav_users'), 'users');
        $h .= '</div></div>';
        $h .= '</div></section>';

        $h .= '<section class="urdfs-kpi-grid">';
        // Les 4 indicateurs les plus parlants à l'échelle de la plateforme.
        $ind = $this->urdfs_techno_indicators();
        $h .= $kpi($ind['grade'], theme_urdfs_str('overallaverage'), 'star', 'is-blue');
        $h .= $kpi($ind['success'], theme_urdfs_str('successrate'), 'trophy', 'is-green');
        $h .= $kpi($ind['presence'], theme_urdfs_str('presence'), 'clipboard-user', 'is-blue');
        $h .= $kpi($ind['abandon'], theme_urdfs_str('dropout30'), 'user-slash', 'is-green');
        $h .= '</section>';

        // --- Graphique : inscriptions des 6 derniers mois ----------------
        // Barres en CSS pur : aucune dependance externe, fonctionne hors ligne.
        $maxv = 1;
        foreach ($series as $v) {
            if ($v > $maxv) {
                $maxv = $v;
            }
        }
        $bars = '';
        $lastidx = count($series) - 1;
        foreach ($series as $i => $v) {
            $pct = (int) round(($v / $maxv) * 100);
            $cls = ($i === $lastidx) ? 'urdfs-bar is-current' : 'urdfs-bar';
            $bars .= '<div class="urdfs-bar-col">'
                . '<div class="urdfs-bar-val">' . (int) $v . '</div>'
                . '<div class="urdfs-bar-track"><div class="' . $cls . '" style="height:' . $pct . '%"></div></div>'
                . '<div class="urdfs-bar-label">' . s($labels[$i]) . '</div></div>';
        }

        // Lien d'action rapide (style « liste » du tableau de bord admin).
        $qalink = function ($url, $label, $icon) use ($CFG) {
            return '<a class="urdfs-qa" href="' . $CFG->wwwroot . $url . '">'
                . '<span class="urdfs-qa-lbl">' . $label . '</span>'
                . '<i class="fa-solid fa-arrow-right urdfs-qa-arw"></i></a>';
        };

        // Graphique + actions rapides, cote a cote.
        $h .= '<div class="urdfs-dash-grid urdfs-techno-dash">';

        $h .= '<div class="card urdfs-chart-card">'
            . '<div class="urdfs-card-head">'
            . '<div class="urdfs-card-title">' . theme_urdfs_str('courseenrolments') . '</div>'
            . '<div class="urdfs-card-sub">' . theme_urdfs_str('last6months') . '</div></div>'
            . '<div class="urdfs-bars">' . $bars . '</div></div>';

        $h .= '<div class="card urdfs-actions">'
            . '<div class="urdfs-card-head"><div class="urdfs-card-title">' . theme_urdfs_str('quickactions') . '</div></div>'
            . '<div class="urdfs-actions-list">';
        $h .= $qalink('/course/edit.php', theme_urdfs_str('nav_createcourse'), 'circle-plus');
        $h .= $qalink('/course/editcategory.php?parent=0', theme_urdfs_str('nav_createcategory'), 'folder-plus');
        $h .= $qalink('/cohort/edit.php?contextid=1', theme_urdfs_str('createclass'), 'user-group');
        $h .= $qalink('/user/editadvanced.php?id=-1', theme_urdfs_str('nav_adduser'), 'user-plus');
        $h .= $qalink('/course/management.php', theme_urdfs_str('managecourses'), 'layer-group');
        $h .= $qalink('/report/log/index.php', theme_urdfs_str('viewreports'), 'chart-column');
        $h .= '</div></div>';

        $h .= '</div>';


        return $h;
    }

    /**
     * Indicateurs de l'étudiant connecté : progression, moyenne, présence,
     * devoirs remis.
     *
     * @return array
     */
    protected function urdfs_student_indicators(): array {
        global $USER;
        $ind = ['progress' => '-', 'grade' => '-', 'presence' => '-', 'submitted' => '-'];
        try {
            $progress = $grades = $presence = [];
            $submitted = $expected = 0;
            foreach (enrol_get_users_courses($USER->id, true, 'id') as $c) {
                if ($c->id == SITEID) {
                    continue;
                }
                $u = \theme_urdfs\indicators::course((int) $c->id, [(int) $USER->id])->peruser[$USER->id];
                $progress[] = $u->progress;
                $grades[] = $u->grade;
                $presence[] = $u->presence;
                $submitted += $u->submitted;
                $expected += $u->expected;
            }
            $ind['progress'] = \theme_urdfs\indicators::pct(\theme_urdfs\indicators::mean($progress));
            $ind['grade'] = \theme_urdfs\indicators::pct(\theme_urdfs\indicators::mean($grades));
            $ind['presence'] = \theme_urdfs\indicators::pct(\theme_urdfs\indicators::mean($presence));
            $ind['submitted'] = $expected ? $submitted . ' / ' . $expected : '-';
        } catch (\Throwable $e) {
            debugging('Indicateurs étudiant : ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
        return $ind;
    }

    /**
     * Moyenne, réussite, présence, abandon et absences d'un ensemble de cours.
     *
     * @param int[] $courseids
     * @return array
     */
    protected function urdfs_courses_indicators(array $courseids): array {
        $ind = ['grade' => '-', 'success' => '-', 'presence' => '-', 'abandon' => '-', 'absences' => '-'];
        try {
            $results = [];
            foreach ($courseids as $courseid) {
                $r = \theme_urdfs\indicators::course((int) $courseid);
                if ($r->students) {
                    $results[] = $r;
                }
            }
            $all = \theme_urdfs\indicators::merge($results);
            foreach (['grade', 'success', 'presence', 'abandon'] as $key) {
                $ind[$key] = \theme_urdfs\indicators::pct($all->$key);
            }
            // Un nombre, pas un pourcentage : absences relevées aux appels.
            $ind['absences'] = (string) $all->absences;
        } catch (\Throwable $e) {
            debugging('Indicateurs : ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
        return $ind;
    }

    /**
     * Indicateurs de l'enseignant, sur ses cours.
     *
     * @param array $courses cours de l'enseignant
     * @return array
     */
    protected function urdfs_teacher_indicators(array $courses): array {
        return $this->urdfs_courses_indicators(array_map(fn($c) => (int) $c->id, $courses));
    }

    /**
     * Indicateurs du technopédagogue, sur tous les cours qui ont des étudiants.
     *
     * @return array
     */
    protected function urdfs_techno_indicators(): array {
        global $DB;
        try {
            $courseids = $DB->get_fieldset_sql(
                "SELECT DISTINCT e.courseid
                   FROM {enrol} e
                   JOIN {user_enrolments} ue ON ue.enrolid = e.id AND ue.status = 0
                  WHERE e.status = 0 AND e.courseid <> :site", ['site' => SITEID]);
        } catch (\Throwable $e) {
            $courseids = [];
        }
        return $this->urdfs_courses_indicators($courseids);
    }

    /**
     * Tableau de bord du RESPONSABLE PEDAGOGIQUE.
     *
     * Il suit une ou plusieurs formations : on lui montre son perimetre
     * (formations, cours, etudiants) et un acces direct a chacune de ses
     * formations. Aucune action de creation : ce role observe et rapporte.
     *
     * @return string HTML
     */
    public function urdfs_responsable_hero(): string {
        global $DB, $USER, $CFG, $PAGE;

        if ($PAGE->pagetype !== 'my-index' || $this->urdfs_is_mycourses_page()
                || is_siteadmin() || theme_urdfs_is_technopedagogue()
                || !theme_urdfs_is_responsable()) {
            return '';
        }

        $cats = theme_urdfs_get_responsable_categories();
        $catids = theme_urdfs_get_responsable_category_ids();

        $courses = 0;
        $students = 0;
        try {
            if (!empty($catids)) {
                list($insql, $params) = $DB->get_in_or_equal($catids, SQL_PARAMS_NAMED, 'cat');
                $courses = (int) $DB->count_records_select('course', "category $insql", $params);
                $students = (int) $DB->count_records_sql(
                    "SELECT COUNT(DISTINCT ue.userid)
                       FROM {user_enrolments} ue
                       JOIN {enrol} e ON e.id = ue.enrolid
                       JOIN {course} c ON c.id = e.courseid
                      WHERE c.category $insql", $params);
            }
        } catch (\Throwable $e) {
            $courses = 0;
            $students = 0;
        }

        $kpi = function ($value, $label, $icon, $variant) {
            return '<div class="urdfs-kpi">'
                . '<div class="urdfs-kpi-body"><div class="urdfs-kpi-value">' . (int) $value . '</div>'
                . '<div class="urdfs-kpi-label">' . $label . '</div></div></div>';
        };
        $qa = function ($url, $label, $icon, $primary = false) use ($CFG) {
            $cls = $primary ? 'urdfs-wbtn urdfs-wbtn--solid' : 'urdfs-wbtn';
            return '<a class="' . $cls . '" href="' . $CFG->wwwroot . $url . '">'
                . '<span>' . $label . '</span></a>';
        };

        $firsturl = !empty($cats)
            ? '/course/index.php?categoryid=' . $cats[0]->id
            : '/course/index.php';

        $sub = !empty($cats)
            ? theme_urdfs_str(count($cats) > 1 ? 'resp_sub_many'
                : 'resp_sub_one', count($cats))
            : theme_urdfs_str('resp_none');

        $h  = '<section class="urdfs-welcome urdfs-welcome--responsable">';
        $h .= '<div class="urdfs-welcome-inner"><div class="urdfs-welcome-copy">';
        $h .= '<h1 class="urdfs-welcome-title">' . theme_urdfs_str('nav_dashboard') . '</h1>';
        $h .= '<p class="urdfs-welcome-sub">' . $sub . '</p>';
        $h .= '<div class="urdfs-welcome-actions">';
        $h .= $qa($firsturl, theme_urdfs_str('nav_myprogrammes'), 'folder-tree', true);
        $h .= $qa('/calendar/view.php?view=month', theme_urdfs_str('nav_calendar'), 'calendar-days');
        $h .= $qa('/message/index.php', theme_urdfs_str('nav_messages'), 'comments');
        $h .= '</div></div>';
        $h .= '</div></section>';

        $h .= '<section class="urdfs-kpi-grid">';
        $h .= $kpi(count($cats), theme_urdfs_str('programmesfollowed'), 'folder-tree', 'is-blue');
        $h .= $kpi($courses, theme_urdfs_str('coursesinscope'), 'book', 'is-blue');
        $h .= $kpi($students, theme_urdfs_str('nav_students'), 'users', 'is-green');
        $h .= '</section>';

        // Acces direct a chaque formation confiee.
        if (!empty($cats)) {
            $h .= '<div class="card urdfs-actions">'
                . '<div class="urdfs-card-head"><div class="urdfs-card-title">' . theme_urdfs_str('nav_myprogrammes') . '</div>'
                . '<div class="urdfs-card-sub">' . theme_urdfs_str('directaccess') . '</div></div>'
                . '<div class="urdfs-actions-list">';
            foreach ($cats as $cat) {
                $h .= '<a class="urdfs-qa" href="' . $CFG->wwwroot
                    . '/course/index.php?categoryid=' . (int) $cat->id . '">'
                    . '<span class="urdfs-qa-ic"><i class="fa-solid fa-folder-open"></i></span>'
                    . '<span class="urdfs-qa-lbl">' . format_string($cat->name) . '</span>'
                    . '<i class="fa-solid fa-arrow-right urdfs-qa-arw"></i></a>';
            }
            $h .= '</div></div>';
        }

        return $h;
    }

    /**
     * Sommes-nous sur la page « Mes cours » (/my/courses.php) ?
     *
     * Moodle donne le meme pagetype ('my-index') au tableau de bord et a
     * « Mes cours » : on distingue par l'URL pour ne pas repeter le bandeau.
     *
     * @return bool
     */
    protected function urdfs_is_mycourses_page(): bool {
        global $PAGE;
        $path = $PAGE->url ? $PAGE->url->get_path() : '';
        return strpos($path, '/my/courses.php') !== false;
    }

    protected function urdfs_url(array $item): string {
        global $CFG;
        $url = $item['url'] ?? '#';
        if (!empty($item['external'])) {
            return $url;
        }
        return $CFG->wwwroot . $url;
    }

    /**
     * Indique si une entrée correspond au chemin de la page courante.
     *
     * @param array $item
     * @param string $currentfull URL locale complète de la page courante.
     * @return bool
     */
    protected function urdfs_match(array $item, string $currentfull): bool {
        if (empty($item['url']) || !empty($item['external']) || $currentfull === '') {
            return false;
        }
        $itempath = parse_url($item['url'], PHP_URL_PATH) ?? '';
        $curpath  = parse_url($currentfull, PHP_URL_PATH) ?? '';
        // La vue Semaine fait partie du calendrier.
        if ($curpath === '/theme/urdfs/semaine.php') {
            $curpath = '/calendar/view.php';
        }
        // « /my/ » et « /my/index.php » désignent la même page.
        $norm = fn(string $p) => preg_replace('~/index\.php$~', '/', $p);
        if ($itempath === '' || $norm($itempath) !== $norm($curpath)) {
            return false;
        }
        // Si l'entrée précise une section/catégorie/type, on l'exige aussi, afin
        // de distinguer p.ex. /admin/settings.php?section=manageenrols de
        // ?section=manageauths : ainsi la bonne entrée est surlignée, et sa
        // section reste dépliée - l'utilisateur sait toujours où il est.
        parse_str((string)(parse_url($item['url'], PHP_URL_QUERY) ?? ''), $iq);
        parse_str((string)(parse_url($currentfull, PHP_URL_QUERY) ?? ''), $cq);
        foreach (['section', 'category', 'type', 'outil'] as $k) {
            if (isset($iq[$k]) && (!isset($cq[$k]) || (string)$cq[$k] !== (string)$iq[$k])) {
                return false;
            }
        }
        return true;
    }

    // =====================================================================
    // VITRINE PUBLIQUE : accueil (site-index), pages de l'offre
    // (catalogue.php) et actualites (actualites.php)
    // =====================================================================

    /** Racines de l'offre : idnumber => [variante, clé du titre, clé de l'accroche] (lang/). */
    protected const URDFS_SPACES = [
        'FORMATION-INITIALE' => ['initiale', 'space_initiale', 'space_initiale_desc'],
        'FORMATION-CONTINUE' => ['continue', 'space_continue', 'space_continue_desc'],
        'CERTIFICATS' => ['certificats', 'space_certificats', 'space_certificats_desc'],
    ];

    /** Clé de langue du nom de chaque etage, d'apres la profondeur de la categorie. */
    protected const URDFS_LEVELS = [1 => 'level_espace', 2 => 'level_domaine', 3 => 'level_programme',
        4 => 'level_niveau', 5 => 'level_semestre', 6 => 'level_ue'];

    /** Nombre d'actualites par page sur actualites.php. */
    protected const URDFS_NEWS_PERPAGE = 9;

    /**
     * Lien public vers une categorie : la page vitrine du theme, pas
     * course/index.php (reserve a l'usage interne, une fois connecte).
     */
    protected function urdfs_catalogue_url(int $id): string {
        return (new \moodle_url('/theme/urdfs/catalogue.php', ['id' => $id]))->out(false);
    }

    /** Categorie racine retrouvee par son idnumber, ou null (absente / masquee). */
    protected function urdfs_root(string $idnumber): ?\core_course_category {
        global $DB;
        try {
            $id = $DB->get_field('course_categories', 'id', ['idnumber' => $idnumber]);
            return $id ? \core_course_category::get($id, IGNORE_MISSING) : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** Nombre de cours visibles sous une categorie, sous-categories comprises. */
    protected function urdfs_count_courses(\core_course_category $cat): int {
        // Une seule requete par page (et non une verification cours par cours) :
        // cours visibles par categorie visible, puis somme sur le sous-arbre.
        static $bypath = null;
        global $DB;
        if ($bypath === null) {
            $bypath = $DB->get_records_sql_menu(
                "SELECT cc.path, COUNT(co.id)
                   FROM {course} co
                   JOIN {course_categories} cc ON cc.id = co.category
                  WHERE co.visible = 1 AND cc.visible = 1
               GROUP BY cc.path");
        }
        $n = 0;
        $prefix = $cat->path;
        foreach ($bypath as $path => $count) {
            if ($path === $prefix || strpos($path, $prefix . '/') === 0) {
                $n += (int) $count;
            }
        }
        return $n;
    }

    /** Description d'une categorie en texte brut, eventuellement raccourcie. */
    protected function urdfs_plain_description(\core_course_category $cat, int $max = 0): string {
        $text = trim(html_to_text(format_text((string)$cat->description, $cat->descriptionformat,
            ['context' => $cat->get_context()]), 0, false));
        return $max ? shorten_text($text, $max) : $text;
    }

    /** Libellé traduit d'un type de formation (urdfs_programme_type). */
    protected function urdfs_type_label(string $type): string {
        return theme_urdfs_str('ptype_' . strtolower($type));
    }

    /** Type de formation d'apres son intitule (badge des listes ; identifiant, voir urdfs_type_label). */
    protected function urdfs_programme_type(string $name): string {
        foreach (['BUT' => 'BUT', 'Licence' => 'Licence', 'Master' => 'Master', 'Mastère' => 'Master',
                'Executive Certificate' => 'Certificat', 'Certificat' => 'Certificat'] as $prefix => $type) {
            if (strpos($name, $prefix) === 0) {
                return $type;
            }
        }
        return 'Formation';
    }

    /** En-tete commun aux pages de la vitrine. */
    protected function urdfs_pagehead(array $crumbs, string $eyebrow, string $title, string $desc = '',
            string $extra = '', string $icon = ''): string {
        global $CFG;
        $nav = '<a href="' . $CFG->wwwroot . '/"><i class="fa-solid fa-house"></i> ' . get_string('home') . '</a>';
        foreach ($crumbs as [$url, $label]) {
            $nav .= '<i class="fa-solid fa-chevron-right"></i><a href="' . $url . '">' . $label . '</a>';
        }
        return '<section class="urdfs-vt-pagehead">'
            . '<div class="urdfs-vt-pagehead-text">'
            . '<nav class="urdfs-vt-crumbs" aria-label="' . s(theme_urdfs_str('breadcrumb')) . '">' . $nav . '</nav>'
            . '<span class="urdfs-vt-eyebrow">' . $eyebrow . '</span>'
            . '<h1>' . $title . '</h1>' . $desc . $extra
            . '</div></section>';
    }

    /**
     * Contenu d'une formation : ses niveaux en escalier (niveau › semestre ›
     * UE › cours), ou ses cours directement pour un certificat.
     */
    protected function urdfs_programme_body(\core_course_category $p): string {
        $levels = $p->get_children();
        if ($levels) {
            $body = '<div class="urdfs-vt-levels">';
            foreach (array_values($levels) as $i => $level) {
                $body .= $this->urdfs_level_section($level, true, $i + 1, $i === 0);
            }
            return $body . '</div>';
        }
        $inner = $this->urdfs_ue_blocks($p);
        return '<section class="urdfs-vt-level is-flat"><div class="urdfs-vt-sems"><div class="urdfs-vt-sem is-flat">'
            . ($inner !== '' ? $inner : '<p class="urdfs-vt-soon">' . theme_urdfs_str('contentcoming') . '</p>')
            . '</div></div></section>';
    }

    /**
     * Formation (pages espace et domaine) : badges, intitule, presentation
     * courte. Un clic la deplie sur place et montre son programme en escalier.
     */
    protected function urdfs_programme_row(\core_course_category $p): string {
        $type = $this->urdfs_programme_type($p->name);
        $years = count($p->get_children());
        $n = $this->urdfs_count_courses($p);
        $badges = '<span class="urdfs-vt-badge">' . $this->urdfs_type_label($type) . '</span>';
        if ($years && $type !== 'Certificat') {
            $badges = '<span class="urdfs-vt-badge is-plain">'
                . theme_urdfs_str($years > 1 ? 'years_many' : 'years_one', $years)
                . '</span>' . $badges;
        }
        $badges .= $n
            ? '<span class="urdfs-vt-badge is-ok">' . theme_urdfs_str('coursesonline', $n) . '</span>'
            : '<span class="urdfs-vt-badge is-muted">' . theme_urdfs_str('coursescoming') . '</span>';
        $desc = $this->urdfs_plain_description($p, 180);
        return '<details class="urdfs-vt-prow" id="formation-' . $p->id . '"><summary>'
            . '<div class="urdfs-vt-prow-main"><div class="urdfs-vt-badges">' . $badges . '</div>'
            . '<h3>' . $p->get_formatted_name() . '</h3>'
            . ($desc !== '' ? '<p>' . s($desc) . '</p>' : '') . '</div>'
            . '<span class="urdfs-vt-prow-toggle" aria-hidden="true"><i class="fa-solid fa-chevron-down"></i></span>'
            . '</summary><div class="urdfs-vt-prow-body">' . $this->urdfs_programme_body($p) . '</div></details>';
    }

    /**
     * Domaines d'un espace en accordeon : une carte par domaine, qui se
     * deplie sur place pour montrer ses formations. Une seule carte ouverte
     * a la fois (attribut name des <details>, complete par un script pour
     * les navigateurs qui l'ignorent).
     */
    protected function urdfs_domain_accordion(array $domains): string {
        $rows = '';
        $single = count($domains) === 1;
        foreach ($domains as $d) {
            $progs = $d->get_children();
            $n = count($progs);
            $types = array_values(array_unique(array_map(fn($p) => $this->urdfs_programme_type($p->name), $progs)));
            $label = ($types === ['Certificat'] ? 'count_certificat_' : 'count_formation_') . ($n > 1 ? 'many' : 'one');
            $badges = '<span class="urdfs-vt-badge is-ok">' . theme_urdfs_str($label, $n) . '</span>';
            if ($types && $types !== ['Certificat']) {
                $badges .= '<span class="urdfs-vt-badge is-plain">'
                    . implode(' · ', array_map([$this, 'urdfs_type_label'], $types)) . '</span>';
            }
            $desc = $this->urdfs_plain_description($d);
            $body = $progs
                ? implode('', array_map([$this, 'urdfs_programme_row'], $progs))
                : '<p class="urdfs-vt-soon">' . theme_urdfs_str('programmessoon') . '</p>';
            $rows .= '<details class="urdfs-vt-drow" name="urdfs-domaines" id="domaine-' . $d->id . '"'
                . ($single ? ' open' : '') . '>'
                . '<summary><div class="urdfs-vt-drow-main"><div class="urdfs-vt-badges">' . $badges . '</div>'
                . '<h2>' . $d->get_formatted_name() . '</h2>'
                . ($desc !== '' ? '<p>' . s($desc) . '</p>' : '') . '</div>'
                . '<span class="urdfs-vt-drow-toggle" aria-hidden="true"><i class="fa-solid fa-chevron-down"></i></span>'
                . '</summary><div class="urdfs-vt-drow-body">' . $body . '</div></details>';
        }
        $this->page->requires->js_amd_inline(<<<'JS'
require([], function() {
    var rows = document.querySelectorAll('.urdfs-vt-drow');
    rows.forEach(function(row) {
        row.addEventListener('toggle', function() {
            if (!row.open) { return; }
            rows.forEach(function(other) { if (other !== row) { other.open = false; } });
        });
    });
    var target = location.hash ? document.getElementById(location.hash.slice(1)) : null;
    if (target && target.classList.contains('urdfs-vt-drow')) {
        target.open = true;
        target.scrollIntoView({block: 'start'});
    }
});
JS
        );
        return '<div class="urdfs-vt-drows">' . $rows . '</div>';
    }

    // ---------------------------------------------------------------------
    // Actualites (forum « Annonces du site » de la page d'accueil)
    // ---------------------------------------------------------------------

    /** [forum, cm, contexte] des annonces du site, ou null si absent / masque. */
    protected function urdfs_news_forum(): ?array {
        global $DB;
        $forum = $DB->get_record('forum', ['course' => SITEID, 'type' => 'news']);
        $cm = $forum ? get_coursemodule_from_instance('forum', $forum->id, SITEID) : null;
        if (!$cm || !$cm->visible) {
            return null;
        }
        $ctx = \context_module::instance($cm->id);
        return has_capability('mod/forum:viewdiscussion', $ctx) ? [$forum, $cm, $ctx] : null;
    }

    /** Clause SQL des annonces publiees (dates d'affichage respectees). */
    protected function urdfs_news_where(): array {
        $now = time();
        return ["d.forum = :forum AND (d.timestart = 0 OR d.timestart <= :now1)
                 AND (d.timeend = 0 OR d.timeend > :now2)", ['now1' => $now, 'now2' => $now]];
    }

    /** Annonces publiees, les epinglees d'abord puis les plus recentes. */
    protected function urdfs_news_posts(int $forumid, int $limit, int $offset = 0, int $exclude = 0): array {
        global $DB;
        [$where, $params] = $this->urdfs_news_where();
        $params['forum'] = $forumid;
        if ($exclude) {
            $where .= ' AND d.id <> :ex';
            $params['ex'] = $exclude;
        }
        return $DB->get_records_sql("SELECT d.id, d.name, p.id AS postid, p.message, p.messageformat, p.created
                                       FROM {forum_discussions} d
                                       JOIN {forum_posts} p ON p.id = d.firstpost
                                      WHERE $where
                                   ORDER BY d.pinned DESC, p.created DESC", $params, $offset, $limit);
    }

    /** Texte du message, liens vers les fichiers integres reecrits. */
    protected function urdfs_news_html(\stdClass $post, \context $ctx): string {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        $text = file_rewrite_pluginfile_urls($post->message, 'pluginfile.php', $ctx->id, 'mod_forum', 'post',
            $post->postid);
        return format_text($text, $post->messageformat, ['context' => $ctx]);
    }

    /** URL de l'article sur la page Actualites du theme. */
    protected function urdfs_news_url(int $id = 0, int $page = 0): string {
        $params = $id ? ['d' => $id] : ($page ? ['page' => $page] : []);
        return (new \moodle_url('/theme/urdfs/actualites.php', $params))->out(false);
    }

    /** Carte d'actualite : image (premiere du message), date, titre, extrait. */
    protected function urdfs_news_card(\stdClass $post, \context $ctx): string {
        $html = $this->urdfs_news_html($post, $ctx);
        $img = '';
        if (preg_match('/<img[^>]+src="([^"]+)"/i', $html, $m)) {
            $img = '<span class="urdfs-vt-news-img" style="background-image: url(\'' . s($m[1]) . '\')"></span>';
        }
        $text = shorten_text(trim(html_to_text($html, 0, false)), 160);
        return '<a class="urdfs-vt-news-card' . ($img ? ' has-img' : '') . '" href="'
            . $this->urdfs_news_url((int)$post->id) . '">' . $img . '<span class="urdfs-vt-news-text">'
            . '<time>' . userdate($post->created, get_string('strftimedate', 'langconfig')) . '</time>'
            . '<h3>' . format_string($post->name, true, ['context' => $ctx]) . '</h3>'
            . '<p>' . s($text) . '</p>'
            . '<span class="urdfs-vt-more">' . theme_urdfs_str('readmore') . ' <i class="fa-solid fa-arrow-right"></i></span></span></a>';
    }

    /** Lien « Publier », pour qui peut ecrire dans les annonces. */
    protected function urdfs_news_post_link(\stdClass $forum, \context $ctx, string $class): string {
        global $CFG;
        if (!isloggedin() || isguestuser() || !has_capability('mod/forum:addnews', $ctx)) {
            return '';
        }
        return '<a class="' . $class . '" href="' . $CFG->wwwroot . '/mod/forum/post.php?forum=' . $forum->id
            . '">' . theme_urdfs_str('publishnews') . '</a>';
    }

    /** Etat vide : fausses cartes estompees, message par-dessus. */
    protected function urdfs_news_empty(\stdClass $forum, \context $ctx): string {
        $ghost = str_repeat('<span class="urdfs-vt-ghost"><i></i><b></b><b></b><b class="is-short"></b></span>', 3);
        return '<div class="urdfs-vt-news-empty"><div class="urdfs-vt-ghosts" aria-hidden="true">' . $ghost . '</div>'
            . '<div class="urdfs-vt-news-empty-msg"><h3>' . theme_urdfs_str('nonews') . '</h3>'
            . '<p>' . theme_urdfs_str('nonews_desc') . '</p>'
            . $this->urdfs_news_post_link($forum, $ctx, 'urdfs-btn urdfs-btn--primary urdfs-btn--sm')
            . '</div></div>';
    }

    /** Section Actualites de l'accueil : les 3 dernieres annonces. */
    protected function urdfs_news(): string {
        $nf = $this->urdfs_news_forum();
        if (!$nf) {
            return '';
        }
        [$forum, , $ctx] = $nf;
        $posts = $this->urdfs_news_posts((int)$forum->id, 3);
        $items = $posts
            ? '<div class="urdfs-vt-news">' . implode('', array_map(fn($p) => $this->urdfs_news_card($p, $ctx), $posts))
                . '</div>'
            : $this->urdfs_news_empty($forum, $ctx);
        $links = $posts ? '<a href="' . $this->urdfs_news_url() . '">' . theme_urdfs_str('allnews') . ' '
            . '<i class="fa-solid fa-arrow-right"></i></a>' : '';
        if ($posts) {
            $links = $this->urdfs_news_post_link($forum, $ctx, '') . $links;
        }
        return '<section class="urdfs-vt-section" id="actualites">'
            . '<div class="urdfs-vt-head"><div><h2>' . theme_urdfs_str('news') . '</h2>'
            . '<p class="urdfs-vt-lead">' . theme_urdfs_str('news_lead') . '</p></div>'
            . '<div class="urdfs-vt-head-links">' . $links . '</div></div>' . $items . '</section>';
    }

    /**
     * Page Actualites (theme/urdfs/actualites.php) : la liste paginee, ou un
     * article si $discussionid est fourni.
     *
     * @param int $discussionid 0 pour la liste
     * @param int $page page de la liste (0 = premiere)
     * @return string HTML
     */
    public function urdfs_news_page(int $discussionid, int $page = 0): string {
        global $DB, $CFG;

        $nf = $this->urdfs_news_forum();
        if (!$nf) {
            throw new \moodle_exception('invalidaccess');
        }
        [$forum, , $ctx] = $nf;
        $listurl = $this->urdfs_news_url();

        if ($discussionid) {
            [$where, $params] = $this->urdfs_news_where();
            $params += ['forum' => $forum->id, 'id' => $discussionid];
            $post = $DB->get_record_sql("SELECT d.id, d.name, p.id AS postid, p.message, p.messageformat, p.created
                                           FROM {forum_discussions} d
                                           JOIN {forum_posts} p ON p.id = d.firstpost
                                          WHERE $where AND d.id = :id", $params);
            if (!$post) {
                throw new \moodle_exception('invaliddiscussionid', 'forum');
            }
            $title = format_string($post->name, true, ['context' => $ctx]);
            $this->page->set_title($title . ' | ' . theme_urdfs_str('news'));
            $edit = has_capability('mod/forum:addnews', $ctx) && isloggedin() && !isguestuser()
                ? '<a class="urdfs-vt-article-edit" href="' . $CFG->wwwroot . '/mod/forum/discuss.php?d='
                    . $post->id . '">' . theme_urdfs_str('news_editforum') . '</a>'
                : '';
            $others = $this->urdfs_news_posts((int)$forum->id, 3, 0, (int)$post->id);
            $more = $others
                ? '<section class="urdfs-vt-section"><div class="urdfs-vt-head"><div><h2>' . theme_urdfs_str('othernews') . '</h2></div>'
                    . '<div class="urdfs-vt-head-links"><a href="' . $listurl . '">' . theme_urdfs_str('allnews') . ' '
                    . '<i class="fa-solid fa-arrow-right"></i></a></div></div><div class="urdfs-vt-news">'
                    . implode('', array_map(fn($p) => $this->urdfs_news_card($p, $ctx), $others)) . '</div></section>'
                : '';
            return '<div class="urdfs-vt urdfs-vt--catalogue">'
                . $this->urdfs_pagehead([[$listurl, theme_urdfs_str('news')]],
                    userdate($post->created, get_string('strftimedate', 'langconfig')), $title)
                . '<article class="urdfs-vt-article">' . $this->urdfs_news_html($post, $ctx)
                . '<footer><a href="' . $listurl . '"><i class="fa-solid fa-arrow-left"></i> ' . theme_urdfs_str('allnews') . '</a>'
                . $edit . '</footer></article>'
                . $more . '</div>';
        }

        [$where, $params] = $this->urdfs_news_where();
        $params['forum'] = $forum->id;
        $total = $DB->count_records_sql("SELECT COUNT(1) FROM {forum_discussions} d WHERE $where", $params);
        $pages = max(1, (int)ceil($total / self::URDFS_NEWS_PERPAGE));
        $page = min(max(0, $page), $pages - 1);
        $posts = $this->urdfs_news_posts((int)$forum->id, self::URDFS_NEWS_PERPAGE, $page * self::URDFS_NEWS_PERPAGE);

        $body = $posts
            ? '<div class="urdfs-vt-news">' . implode('', array_map(fn($p) => $this->urdfs_news_card($p, $ctx), $posts))
                . '</div>'
            : $this->urdfs_news_empty($forum, $ctx);
        $pager = '';
        if ($pages > 1) {
            $pager = '<nav class="urdfs-vt-pager" aria-label="' . s(theme_urdfs_str('pages')) . '">'
                . ($page > 0 ? '<a href="' . $this->urdfs_news_url(0, $page - 1) . '">'
                    . '<i class="fa-solid fa-arrow-left"></i> ' . theme_urdfs_str('newer') . '</a>' : '<span></span>')
                . '<span>' . theme_urdfs_str('pageof', (object) ['page' => $page + 1, 'pages' => $pages]) . '</span>'
                . ($page < $pages - 1 ? '<a href="' . $this->urdfs_news_url(0, $page + 1) . '">' . theme_urdfs_str('older') . ' '
                    . '<i class="fa-solid fa-arrow-right"></i></a>' : '<span></span>')
                . '</nav>';
        }
        // Liste vide : le bouton est déjà dans l'état vide.
        $publish = $posts ? $this->urdfs_news_post_link($forum, $ctx, 'urdfs-btn urdfs-btn--light urdfs-btn--sm') : '';
        return '<div class="urdfs-vt urdfs-vt--catalogue">'
            . $this->urdfs_pagehead([], theme_urdfs_str('theuniversity'), theme_urdfs_str('news'),
                '<div class="urdfs-vt-desc"><p>' . theme_urdfs_str('news_desc') . '</p></div>',
                $publish ? '<div class="urdfs-vt-chips">' . $publish . '</div>' : '')
            . $body . $pager . '</div>';
    }

    // ---------------------------------------------------------------------
    // Accueil
    // ---------------------------------------------------------------------

    /**
     * Accueil public URDFS. Appelee depuis drawers.mustache via
     * {{{ output.urdfs_frontpage_hero }}}, uniquement sur la page d'accueil.
     *
     * @return string HTML
     */
    public function urdfs_frontpage_hero(): string {
        global $PAGE, $CFG;

        if ($PAGE->pagetype !== 'site-index') {
            return '';
        }

        $domains = [];
        $nprogs = $ncourses = 0;
        $cards = '';
        foreach (self::URDFS_SPACES as $idn => [$variant, $title, $text]) {
            $title = theme_urdfs_str($title);
            $text = theme_urdfs_str($text);
            $root = $this->urdfs_root($idn);
            $sd = $sp = 0;
            if ($root) {
                $ncourses += $this->urdfs_count_courses($root);
                foreach ($root->get_children() as $d) {
                    // Un meme domaine existe dans plusieurs espaces : compte une fois.
                    $domains[$d->name] = true;
                    $sd++;
                    $sp += count($d->get_children());
                }
            }
            $nprogs += $sp;

            if ($root && $sp) {
                $label = ($variant === 'certificats' ? 'count_certificat_' : 'count_programme_') . ($sp > 1 ? 'many' : 'one');
                $kicker = theme_urdfs_str($label, $sp) . ' · ' . theme_urdfs_str('count_domaine_' . ($sd > 1 ? 'many' : 'one'), $sd);
                $cta = $variant === 'certificats' ? theme_urdfs_str('discovercerts')
                    : theme_urdfs_str('exploreprogrammes');
                $cards .= '<a class="urdfs-vt-space urdfs-vt-space--' . $variant . '" href="'
                    . $this->urdfs_catalogue_url($root->id) . '">'
                    . '<span class="urdfs-vt-space-kicker">' . $kicker . '</span>'
                    . '<h3>' . $title . '</h3><p>' . $text . '</p>'
                    . '<span class="urdfs-vt-space-cta">' . $cta . ' <i class="fa-solid fa-arrow-right"></i></span></a>';
            } else {
                // Espace encore vide : la carte se deplie sur place, sans page vide derriere.
                $cards .= '<details class="urdfs-vt-space urdfs-vt-space--' . $variant . '"><summary>'
                    . '<span class="urdfs-vt-space-kicker">' . theme_urdfs_str('comingsoon') . '</span>'
                    . '<h3>' . $title . '</h3><p>' . $text . '</p>'
                    . '<span class="urdfs-vt-space-cta">' . theme_urdfs_str('learnmore') . ' <i class="fa-solid fa-chevron-down"></i></span>'
                    . '</summary><div class="urdfs-vt-space-note">'
                    . theme_urdfs_str('comingsoon_note')
                    . '</div></details>';
            }
        }

        $nclusters = count($domains);
        $logged = isloggedin() && !isguestuser();
        $second = $logged
            ? '<a class="urdfs-btn urdfs-btn--ghost" href="' . $CFG->wwwroot . '/my/">' . theme_urdfs_str('myspace') . '</a>'
            : '<a class="urdfs-btn urdfs-btn--ghost" href="' . get_login_url() . '">' . theme_urdfs_str('accessmyspace') . '</a>';
        $stat = fn($n, $label) => '<li><strong>' . $n . '</strong> ' . $label . '</li>';

        return '<div class="urdfs-vt">'
            . '<section class="urdfs-vt-hero">'
            .   '<div class="urdfs-vt-hero-text">'
            .     '<h1>' . theme_urdfs_str('hero_title') . '</h1>'
            .     '<p>' . theme_urdfs_str('hero_text') . '</p>'
            .     '<ul class="urdfs-vt-stats">'
            .       $stat($nclusters, theme_urdfs_str('word_domaine_' . ($nclusters > 1 ? 'many' : 'one')))
            .       $stat($nprogs, theme_urdfs_str('word_formation_' . ($nprogs > 1 ? 'many' : 'one')))
            .       $stat($ncourses, theme_urdfs_str('word_coursesonline'))
            .     '</ul>'
            .     '<div class="urdfs-vt-actions">'
            .       '<a class="urdfs-btn urdfs-btn--primary" href="#formations">' . theme_urdfs_str('discoverprogrammes') . '</a>'
            .       $second
            .     '</div>'
            .   '</div>'
            . '</section>'
            . '<section class="urdfs-vt-section" id="formations">'
            .   '<div class="urdfs-vt-head"><div><h2>' . theme_urdfs_str('ourprogrammes') . '</h2>'
            .   '<p class="urdfs-vt-lead">' . theme_urdfs_str('ourprogrammes_lead') . '</p></div></div>'
            .   '<div class="urdfs-vt-spaces">' . $cards . '</div>'
            . '</section>'
            // Section Actualités retirée de l'accueil (la page actualites.php reste en place).
            . '</div>';
    }

    // ---------------------------------------------------------------------
    // Pages de l'offre (catalogue.php)
    // ---------------------------------------------------------------------

    /** Liste des cours (EC) d'une categorie : lien seulement si accessible. */
    protected function urdfs_ec_list(\core_course_category $cat): string {
        $logged = isloggedin() && !isguestuser();
        $out = '';
        // Ordre de la maquette : par code (idnumber), puis par nom.
        foreach ($cat->get_courses(['recursive' => false, 'sort' => ['idnumber' => 1, 'fullname' => 1]]) as $c) {
            $name = $c->get_formatted_name();
            if ($logged && can_access_course(get_course($c->id))) {
                $url = (new \moodle_url('/course/view.php', ['id' => $c->id]))->out(false);
                $name = '<a href="' . $url . '">' . $name . '</a>';
            }
            $out .= '<li>' . $name . '</li>';
        }
        return $out === '' ? '' : '<ul class="urdfs-vt-ec">' . $out . '</ul>';
    }

    /** Pastille « n cours » ou « À venir » d'une categorie. */
    protected function urdfs_count_badge(\core_course_category $cat): string {
        $n = $this->urdfs_count_courses($cat);
        return '<span class="urdfs-vt-badge' . ($n ? ' is-ok">' . theme_urdfs_str('ncourses', $n)
            : ' is-muted">' . theme_urdfs_str('soon')) . '</span>';
    }

    /** Chevron des blocs depliables de la page programme. */
    protected function urdfs_chev(): string {
        return '<i class="fa-solid fa-chevron-down urdfs-vt-chev" aria-hidden="true"></i>';
    }

    /**
     * UE (et sous-categories eventuelles) d'une categorie, avec leurs EC.
     * Chaque UE est un bloc depliable : un clic sur son nom montre ses cours.
     */
    protected function urdfs_ue_blocks(\core_course_category $cat, int $guard = 0): string {
        if ($guard > 6) {
            return '';
        }
        $out = $this->urdfs_ec_list($cat);
        foreach ($cat->get_children() as $ue) {
            $inner = $this->urdfs_ue_blocks($ue, $guard + 1);
            $out .= '<details class="urdfs-vt-ue"><summary>'
                . '<span class="urdfs-vt-ue-ico"><i class="fa-solid fa-book-open" aria-hidden="true"></i></span>'
                . '<h4>' . $ue->get_formatted_name() . '</h4>'
                . $this->urdfs_count_badge($ue) . $this->urdfs_chev() . '</summary>'
                . '<div class="urdfs-vt-ue-body">'
                . ($inner !== '' ? $inner : '<p class="urdfs-vt-soon">' . theme_urdfs_str('contentcoming') . '</p>') . '</div></details>';
        }
        return $out;
    }

    /**
     * Un niveau, en escalier : niveau › semestres › UE › cours. Chaque marche
     * se deplie au clic. Sans titre (page d'un niveau), les semestres sont
     * affiches directement.
     *
     * @param \core_course_category $level
     * @param bool $withtitle affiche la marche « niveau »
     * @param int $index rang du niveau (numero de la marche)
     * @param bool $open niveau deplie a l'arrivee
     */
    protected function urdfs_level_section(\core_course_category $level, bool $withtitle = true,
            int $index = 1, bool $open = true): string {
        $sems = '';
        $first = true;
        foreach ($level->get_children() as $sem) {
            $inner = $this->urdfs_ue_blocks($sem);
            $sems .= '<details class="urdfs-vt-sem"' . ($first && $inner !== '' ? ' open' : '') . '><summary>'
                . '<h3>' . $sem->get_formatted_name() . '</h3>'
                . $this->urdfs_count_badge($sem) . $this->urdfs_chev() . '</summary>'
                . '<div class="urdfs-vt-sem-body">'
                . ($inner !== '' ? $inner : '<p class="urdfs-vt-soon">' . theme_urdfs_str('contentcoming') . '</p>') . '</div></details>';
            $first = false;
        }
        if ($sems === '') {
            $inner = $this->urdfs_ue_blocks($level);
            $sems = '<div class="urdfs-vt-sem is-flat">'
                . ($inner !== '' ? $inner : '<p class="urdfs-vt-soon">' . theme_urdfs_str('contentcoming') . '</p>') . '</div>';
        }
        if (!$withtitle) {
            return '<section class="urdfs-vt-level is-flat"><div class="urdfs-vt-sems">' . $sems . '</div></section>';
        }
        return '<details class="urdfs-vt-level"' . ($open ? ' open' : '') . '><summary>'
            . '<span class="urdfs-vt-step">' . $index . '</span>'
            . '<h2>' . $level->get_formatted_name() . '</h2>'
            . $this->urdfs_count_badge($level) . $this->urdfs_chev() . '</summary>'
            . '<div class="urdfs-vt-sems">' . $sems . '</div></details>';
    }

    /**
     * Page vitrine d'une categorie (theme/urdfs/catalogue.php). L'affichage
     * depend de l'etage : un espace presente ses domaines en accordeon, un
     * domaine ses formations, un programme ses niveaux, semestres, UE et EC.
     *
     * @param \core_course_category $cat categorie visible par l'utilisateur
     * @return string HTML
     */
    public function urdfs_catalogue_page(\core_course_category $cat): string {
        global $CFG;

        $depth = (int)$cat->depth;
        $ctx = $cat->get_context();

        $crumbs = [];
        foreach ($cat->get_parents() as $pid) {
            $p = \core_course_category::get($pid, IGNORE_MISSING);
            if ($p) {
                $crumbs[] = [$this->urdfs_catalogue_url($p->id), $p->get_formatted_name()];
            }
        }

        $desc = '';
        if (trim(strip_tags((string)$cat->description, '<img>')) !== '') {
            require_once($CFG->libdir . '/filelib.php');
            $text = file_rewrite_pluginfile_urls($cat->description, 'pluginfile.php', $ctx->id,
                'coursecat', 'description', null);
            $desc = '<div class="urdfs-vt-desc">'
                . format_text($text, $cat->descriptionformat, ['context' => $ctx, 'overflowdiv' => false])
                . '</div>';
        }

        $children = $cat->get_children();
        $eyebrow = theme_urdfs_str(self::URDFS_LEVELS[$depth] ?? 'level_category');
        if ($depth === 3 && !$children) {
            $eyebrow = theme_urdfs_str('ptype_certificat');
        }
        $ncourses = $this->urdfs_count_courses($cat);
        $chip = fn(string $ico, string $text) => '<span class="urdfs-vt-chip"><i class="fa-solid fa-' . $ico
            . '" aria-hidden="true"></i>' . $text . '</span>';
        $plural = fn(int $n, string $key) => theme_urdfs_str($key . ($n > 1 ? '_many' : '_one'), $n);

        // Espace sans description : la phrase de présentation de l'accueil.
        $icon = 'folder-open';
        if ($depth === 1) {
            foreach (self::URDFS_SPACES as $idn => [$variant, , $text]) {
                if ($cat->idnumber === $idn) {
                    $icon = ['initiale' => 'graduation-cap', 'continue' => 'briefcase',
                        'certificats' => 'award'][$variant];
                    if ($desc === '') {
                        $desc = '<div class="urdfs-vt-desc"><p>' . theme_urdfs_str($text) . '</p></div>';
                    }
                }
            }
        } else if ($depth === 2) {
            $icon = 'layer-group';
        } else if ($depth === 3) {
            $icon = $children ? 'book-open' : 'award';
        }

        $chips = '';
        if ($depth === 1) {
            $nprog = 0;
            foreach ($children as $d) {
                $nprog += count($d->get_children());
            }
            $chips .= $chip('layer-group', $plural(count($children), 'count_domaine'))
                . $chip('graduation-cap', $plural($nprog, 'count_formation'));
        } else if ($depth === 2) {
            $chips .= $chip('graduation-cap', $plural(count($children), 'count_formation'));
        } else if ($depth === 3 && $children) {
            $chips .= $chip('stairs', implode(' · ', array_map(fn($c) => $c->get_formatted_name(), $children)));
        }
        $chips .= $chip('laptop', $ncourses ? theme_urdfs_str('coursesonline', $ncourses) : theme_urdfs_str('coursescoming'));

        $body = '';
        if ($depth === 1 && $children) {
            $body = $this->urdfs_domain_accordion($children);
        } else if ($depth === 2 && $children) {
            $body = '<div class="urdfs-vt-plist">'
                . implode('', array_map([$this, 'urdfs_programme_row'], $children)) . '</div>';
        } else if ($depth === 3 && $children) {
            $body = $this->urdfs_programme_body($cat);
        } else if ($depth === 3) {
            // Certificat : pas de niveau, ses cours sont ranges directement dedans.
            $inner = $this->urdfs_ue_blocks($cat);
            $body = '<section class="urdfs-vt-level is-flat"><div class="urdfs-vt-sems"><div class="urdfs-vt-sem is-flat">'
                . ($inner !== '' ? $inner : '<p class="urdfs-vt-soon">' . theme_urdfs_str('contentcoming') . '</p>')
                . '</div></div></section>';
        } else if ($depth === 4) {
            $body = $this->urdfs_level_section($cat, false);
        } else if ($depth > 4) {
            $inner = $this->urdfs_ue_blocks($cat);
            $body = $inner !== '' ? '<section class="urdfs-vt-level is-flat"><div class="urdfs-vt-sems">'
                . '<div class="urdfs-vt-sem is-flat">' . $inner . '</div></div></section>' : '';
        }
        if ($body === '') {
            $body = '<div class="urdfs-vt-empty">' . theme_urdfs_str('spacesoon') . '</div>';
        }

        $note = '';
        if ($depth >= 3 && !(isloggedin() && !isguestuser())) {
            $note = '<p class="urdfs-vt-note">' . theme_urdfs_str('restricted_note') . ' '
                . '<a href="' . get_login_url() . '">' . theme_urdfs_str('signin') . '</a></p>';
        }

        return '<div class="urdfs-vt urdfs-vt--catalogue">'
            . $this->urdfs_pagehead($crumbs, $eyebrow, $cat->get_formatted_name(), $desc,
                '<div class="urdfs-vt-chips">' . $chips . '</div>', $icon)
            . $body . $note . '</div>';
    }


    /**
     * Calendrier : carte « Ajouter à Google Agenda » au-dessus du calendrier,
     * pour tous les comptes (les étudiant·es n'ont pas la page Emploi du temps).
     */
    public function main_content() {
        $html = parent::main_content();
        if ($this->page->pagetype === 'calendar-view') {
            $html = '<div class="urdfs-cal-gcal">' . theme_urdfs_gcal_card() . '</div>' . $html;
        }
        return $html;
    }

    // =============================================================
    // ASSISTANT IA : suggestions personnalisées pour les étudiant(e)s
    // =============================================================

    /**
     * Ajoute, pour les étudiant(e)s, les suggestions de l'assistant IA :
     * données (JSON) lues par le script qui les affiche quand la discussion
     * est vide. Un clic envoie la question à l'assistant.
     */
    public function standard_end_of_body_html() {
        $html = parent::standard_end_of_body_html();
        // Accessibilité : le lien « retour » du tiroir de messagerie de Moodle n'a
        // qu'une icône, sans nom lisible par un lecteur d'écran (audit 2026-12).
        $html .= '<script>document.querySelectorAll("[data-route-back]:not([aria-label])").forEach(function(a){'
            . 'a.setAttribute("aria-label", ' . json_encode(get_string('back')) . ');});</script>';
        if (!during_initial_install() && $this->get_urdfs_role_class() === 'urdfs-role-student'
                && get_config('block_ai_chat', 'version') !== false) {
            try {
                $html .= $this->urdfs_ai_suggestions();
            } catch (\Throwable $e) {
                debugging('Suggestions IA : ' . $e->getMessage(), DEBUG_DEVELOPER);
            }
        }
        return $html;
    }

    /** Suggestions calculées à partir des cours, notes, échéances et séances de l'étudiant(e). */
    protected function urdfs_ai_suggestions(): string {
        global $USER, $COURSE, $DB, $CFG;
        $now = time();
        $s = [];
        $add = function (string $icon, string $key, $a, bool $send = true) use (&$s) {
            $s[] = ['icon' => $icon, 'label' => theme_urdfs_str("ai_sugg_{$key}_l", $a),
                    'prompt' => theme_urdfs_str("ai_sugg_{$key}_p", $a), 'send' => $send];
        };
        $courses = enrol_get_my_courses(['id', 'fullname', 'idnumber']);

        // 1. Dans un cours : le résumer, se tester.
        if ($COURSE && $COURSE->id != SITEID && isset($courses[$COURSE->id])) {
            $name = format_string($COURSE->fullname);
            $add('book-open', 'coursesum', $name);
            $add('list-check', 'coursequiz', $name);
        }

        // 2. Prochaine échéance : devoir ou quiz à venir (14 jours).
        if ($courses) {
            [$in, $p] = $DB->get_in_or_equal(array_keys($courses), SQL_PARAMS_NAMED);
            $p += ['now' => $now, 'end' => $now + 14 * DAYSECS];
            $due = array_merge(
                array_values($DB->get_records_sql("SELECT id, name, course, duedate AS t FROM {assign}
                    WHERE course $in AND duedate > :now AND duedate < :end ORDER BY duedate", $p, 0, 1)),
                array_values($DB->get_records_sql("SELECT id, name, course, timeclose AS t FROM {quiz}
                    WHERE course $in AND timeclose > :now AND timeclose < :end ORDER BY timeclose", $p, 0, 1)));
            usort($due, fn($x, $y) => $x->t <=> $y->t);
            if ($d = reset($due)) {
                $add('calendar-check', 'due', (object) ['nom' => format_string($d->name),
                    'cours' => format_string($courses[$d->course]->fullname),
                    'date' => userdate($d->t, get_string('strftimedaydatetime', 'langconfig'))]);
            }

            // 3. Prochaine séance de l'emploi du temps.
            [$in2, $p2] = $DB->get_in_or_equal(array_keys($courses), SQL_PARAMS_NAMED, 'c');
            $next = $DB->get_records_sql("SELECT * FROM {local_urdfs_creneau} WHERE courseid $in2 AND timestart > :now
                                          ORDER BY timestart", $p2 + ['now' => $now], 0, 1);
            if ($n = reset($next)) {
                $add('chalkboard-user', 'next', (object) ['cours' => format_string($courses[$n->courseid]->fullname),
                    'type' => $n->type, 'date' => userdate($n->timestart, get_string('strftimedaydatetime', 'langconfig'))]);
            }
        }

        // 4. Notes : le cours le plus faible (< 10) et la moyenne du semestre.
        $moyenne = null;
        if (class_exists('\local_urdfs\releve')) {
            $weak = null;
            foreach (\local_urdfs\releve::etudiant((int) $USER->id) as $sem) {
                if ($moyenne === null && $sem['moyenne'] !== null) {
                    $moyenne = (object) ['moy' => format_float($sem['moyenne'], 2), 'sem' => $sem['semestre']];
                }
                foreach ($sem['ues'] as $ue) {
                    foreach ($ue['ecs'] as $ec) {
                        if ($ec['note'] !== null && $ec['note'] < 10 && (!$weak || $ec['note'] < $weak['note'])) {
                            $weak = $ec;
                        }
                    }
                }
            }
            if ($weak) {
                $add('arrow-trend-up', 'weak', (object) ['cours' => $weak['nom'], 'note' => format_float($weak['note'], 2),
                    'code' => $weak['code']]);
            }
        }
        if ($moyenne) {
            $add('calculator', 'avg', $moyenne);
        }

        // 5. Toujours utiles.
        $add('calendar-week', 'plan', implode(', ', array_slice(array_map(fn($c) => format_string($c->fullname), $courses), 0, 6)));
        $add('pen-to-square', 'write', null, false);

        $data = ['title' => theme_urdfs_str('ai_sugg_title'), 'items' => array_slice($s, 0, 5)];
        return '<script type="application/json" id="urdfs-ai-suggest">'
            . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . '</script>'
            . '<script src="' . $CFG->wwwroot . '/theme/urdfs/javascript/ai_suggest.js?v=' . (int) theme_get_revision() . '" defer></script>';
    }

}
