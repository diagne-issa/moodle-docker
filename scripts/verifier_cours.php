<?php
/**
 * URDFS - Etat de visibilite d'un cours.
 *
 * Repond a « j'ai cree une activite et elle n'apparait pas ».
 * Trois causes possibles, et une seule facon de savoir laquelle :
 *   - le COURS est masque ;
 *   - la SECTION qui accueille l'activite est masquee ;
 *   - l'ACTIVITE elle-meme est masquee.
 *
 * Une activite creee dans une section masquee nait masquee. C'est le
 * cas le plus frequent, et le plus deroutant.
 *
 * Par defaut le script ne fait que LIRE.
 *
 * Lancement (depuis moodle-docker/), COURS = identifiant du cours,
 * celui qui figure dans l'adresse ( /course/view.php?id=7 ) :
 *   cat scripts/verifier_cours.php | \
 *     docker compose exec -T -e COURS=7 -u www-data moodle php
 *
 * Pour tout rendre visible d'un coup, cours, sections et activites :
 *   cat scripts/verifier_cours.php | \
 *     docker compose exec -T -e COURS=7 -e AFFICHER=1 -u www-data moodle php
 *
 * @package   local_urdfs
 * @copyright 2026 URDFS
 */

define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
global $DB, $CFG;
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/enrol/locallib.php');

\core\session\manager::set_user(get_admin());

$courseid = (int) getenv('COURS');
$afficher = getenv('AFFICHER') === '1';

if (!$courseid) {
    echo "Indiquer le cours : -e COURS=7\n";
    exit(1);
}

$course = $DB->get_record('course', ['id' => $courseid]);
if (!$course) {
    echo "Cours $courseid introuvable.\n";
    exit(1);
}

echo "Cours : " . $course->fullname . " (" . $course->shortname . ")\n";
echo $afficher ? "MODE CORRECTION\n\n" : "MODE LECTURE SEULE\n\n";

$problemes = 0;

// =====================================================================
// 1. Le cours
// =====================================================================
echo "== Le cours\n";
if ((int) $course->visible === 1) {
    echo "   - visible.\n";
} else {
    $problemes++;
    echo "   ! MASQUE. Tant qu'il l'est, aucun etudiant ne voit rien,\n";
    echo "     quelle que soit la visibilite des activites.\n";
    if ($afficher) {
        course_change_visibility($course->id, true);
        echo "     -> rendu visible.\n";
    }
}

// La categorie d'accueil compte aussi : masquer une categorie masque
// les cours qu'elle contient.
$cat = $DB->get_record('course_categories', ['id' => $course->category], 'id, name, visible, idnumber');
if ($cat && (int) $cat->visible === 0) {
    $problemes++;
    echo "   ! la categorie d'accueil « $cat->name » ($cat->idnumber) est masquee.\n";
    echo "     C'est elle qui masque le cours. Rouvrir la formation dans\n";
    echo "     scripts/setup_offre_formation.php, variable \$masquees.\n";
} else if ($cat) {
    echo "   - categorie d'accueil : $cat->name, visible.\n";
}
echo "\n";

// =====================================================================
// 2. Sections et activites
// =====================================================================
echo "== Sections et activites\n";
$modinfo  = get_fast_modinfo($course);
$sections = $modinfo->get_section_info_all();

foreach ($sections as $section) {
    $nom = $section->name ?: ('Section ' . $section->section);
    $etat = ((int) $section->visible === 1) ? 'visible' : 'MASQUEE';
    if ((int) $section->visible === 0) {
        $problemes++;
    }
    echo "\n   [$etat] $nom\n";

    if ((int) $section->visible === 0 && $afficher) {
        set_section_visible($course->id, $section->section, 1);
        echo "        -> section rendue visible.\n";
    }

    $cms = $modinfo->sections[$section->section] ?? [];
    if (!$cms) {
        echo "        (aucune activite)\n";
        continue;
    }

    foreach ($cms as $cmid) {
        $cm = $modinfo->cms[$cmid];
        $etatcm = ((int) $cm->visible === 1) ? 'visible' : 'MASQUEE';
        if ((int) $cm->visible === 0) {
            $problemes++;
        }
        echo "        [$etatcm] " . $cm->modname . " · " . format_string($cm->name) . "\n";

        if ((int) $cm->visible === 0 && $afficher) {
            set_coursemodule_visible($cm->id, 1);
            echo "             -> activite rendue visible.\n";
        }
    }
}

// =====================================================================
// 3. Methodes d'inscription
//    Le bouton « Inscrire des utilisateurs » de la page Participants
//    n'apparait QUE si une methode « Inscriptions manuelles » existe
//    et est ACTIVE sur ce cours. Sans elle, aucune permission ne suffit.
// =====================================================================
echo "\n== Methodes d'inscription\n";
$instances = $DB->get_records('enrol', ['courseid' => $course->id], 'sortorder ASC');
$manuel = null;

foreach ($instances as $i) {
    $etat = ((int) $i->status === 0) ? 'active' : 'DESACTIVEE';
    echo "   [$etat] $i->enrol" . ($i->name ? " · $i->name" : '') . "\n";
    if ($i->enrol === 'manual') {
        $manuel = $i;
    }
}

if (!$manuel) {
    $problemes++;
    echo "   ! aucune methode « Inscriptions manuelles » sur ce cours.\n";
    echo "     C'est elle qui fait apparaitre le bouton « Inscrire des\n";
    echo "     utilisateurs ». Sans elle, la page reste vide.\n";
    if ($afficher && ($plugin = enrol_get_plugin('manual'))) {
        $plugin->add_default_instance($course);
        echo "     -> methode manuelle ajoutee.\n";
    }
} else if ((int) $manuel->status !== 0) {
    $problemes++;
    echo "   ! la methode manuelle existe mais elle est DESACTIVEE.\n";
    if ($afficher && ($plugin = enrol_get_plugin('manual'))) {
        $plugin->update_status($manuel, ENROL_INSTANCE_ENABLED);
        echo "     -> methode manuelle reactivee.\n";
    }
} else {
    echo "   - methode manuelle presente et active.\n";
}

// L'auto-inscription est un trou dans le cloisonnement : elle permet a
// n'importe quel utilisateur connecte de s'inscrire lui-meme au cours,
// sauf si une cle d'inscription est definie. Dans une architecture ou
// les etudiants viennent de leur cohorte, elle n'a pas lieu d'etre.
foreach ($instances as $i) {
    if ($i->enrol !== 'self' || (int) $i->status !== 0) {
        continue;
    }
    $cle = !empty($i->password);
    echo "   ! AUTO-INSCRIPTION ACTIVE" . ($cle ? " (protegee par une cle)" : " SANS CLE") . ".\n";
    if (!$cle) {
        $problemes++;
        echo "     N'importe quel compte connecte peut rejoindre ce cours\n";
        echo "     de lui-meme. A desactiver : Participants > Methodes\n";
        echo "     d'inscription > icone en forme d'oeil sur la ligne\n";
        echo "     « Auto-inscription ».\n";
    }
}

// =====================================================================
// 4. Quels roles le technopedagogue peut-il attribuer
//    Meme avec le bouton, si la matrice d'attribution est vide, la
//    liste des roles proposes le sera aussi.
// =====================================================================
echo "\n== Roles attribuables par le technopedagogue\n";
$techno = $DB->get_record('role', ['shortname' => 'technopedagogue']);
if (!$techno) {
    echo "   ! role technopedagogue introuvable.\n";
} else {
    $cibles = $DB->get_records_sql(
        "SELECT raa.id, r.shortname, r.name
           FROM {role_allow_assign} raa
           JOIN {role} r ON r.id = raa.allowassign
          WHERE raa.roleid = ?
       ORDER BY r.shortname", [$techno->id]);

    if (!$cibles) {
        $problemes++;
        echo "   ! aucun. La liste des roles sera vide au moment d'inscrire.\n";
        echo "     Relancer scripts/setup_roles.php.\n";
    }
    foreach ($cibles as $c) {
        echo "   - $c->shortname (" . format_string($c->name) . ")\n";
    }
}

// =====================================================================
// 5. Le cours VU PAR UNE PERSONNE PRECISE
//    Une activite peut etre « visible » et rester invisible a l'ecran :
//    restriction d'acces, groupe, groupement. Seul le calcul fait pour
//    l'utilisateur lui-meme donne la reponse.
//
//    Lancement : -e UTILISATEUR=mkane
// =====================================================================
$username = getenv('UTILISATEUR');
if ($username) {
    echo "\n== Le cours vu par « $username »\n";
    $u = $DB->get_record('user', ['username' => $username]);

    if (!$u) {
        echo "   ! utilisateur introuvable.\n";
    } else {
        $ctx = context_course::instance($course->id);

        echo "   Inscrit au cours : "
             . (is_enrolled($ctx, $u->id) ? "oui" : "non (normal pour un compte de pilotage)") . "\n";

        $caps = [
            'moodle/course:view',
            'moodle/course:viewhiddenactivities',
            'moodle/course:viewhiddensections',
            'moodle/course:ignoreavailabilityrestrictions',
            'moodle/site:accessallgroups',
            'moodle/course:manageactivities',
        ];
        foreach ($caps as $cap) {
            $ok = has_capability($cap, $ctx, $u->id) ? 'oui' : 'NON';
            if ($ok === 'NON') {
                $problemes++;
            }
            echo "   $cap : $ok\n";
        }

        echo "\n   Activites reellement visibles pour lui :\n";
        $mi = get_fast_modinfo($course, $u->id);
        foreach ($mi->get_cms() as $cm) {
            $vu = $cm->uservisible ? 'VISIBLE' : 'invisible';
            echo "     [$vu] " . $cm->modname . " · " . format_string($cm->name) . "\n";
            if (!$cm->uservisible) {
                $problemes++;
                $capview = 'mod/' . $cm->modname . ':view';

                if (!empty($cm->availableinfo)) {
                    echo "            raison : "
                         . trim(html_to_text($cm->availableinfo, 0, false)) . "\n";
                } else if (!$cm->available) {
                    echo "            raison : restriction d'acces non remplie.\n";
                } else if (get_capability_info($capview)
                        && !has_capability($capview, $cm->context, $u->id)) {
                    // Cause la plus sournoise : chaque module a sa propre
                    // permission de consultation. Sans elle, l'activite
                    // disparait de la page alors qu'elle est bien visible.
                    echo "            raison : permission « $capview » manquante.\n";
                    echo "            -> relancer scripts/setup_roles.php\n";
                } else if ((int) $cm->visible === 0) {
                    echo "            raison : activite masquee.\n";
                } else {
                    echo "            raison : indeterminee, verifier les groupes.\n";
                }
            }
        }
    }
}

if ($afficher) {
    rebuild_course_cache($course->id, true);
    purge_all_caches();
}

echo "\n=========================================\n";
if ($problemes === 0) {
    echo "Tout est visible. Si une activite reste introuvable a l'ecran,\n";
    echo "c'est une restriction d'acces ( dates, note, appartenance a un\n";
    echo "groupe ) : la verifier dans les reglages de l'activite.\n";
} else if ($afficher) {
    echo "$problemes point(s) traites. Recharger la page du cours.\n";
} else {
    echo "$problemes point(s) a corriger. Pour appliquer les corrections :\n";
    echo "  -e COURS=$courseid -e AFFICHER=1\n";
    echo "Le script rend visibles le cours, les sections et les activites,\n";
    echo "et ajoute la methode d'inscription manuelle si elle manque.\n";
    echo "Il ne touche PAS a l'auto-inscription : c'est une decision.\n";
}
