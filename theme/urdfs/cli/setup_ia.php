<?php
// This file is part of the URDFS theme for Moodle.

/**
 * URDFS - Intelligence artificielle (lot 2).
 *
 * - Fournisseur d'IA natif « Ollama URDFS » (IA locale : les textes restent sur
 *   nos serveurs), modèle configurable, pour générer, résumer et expliquer.
 * - Placements activés : IA dans l'éditeur de texte, assistant de cours
 *   (« Résumer », « Expliquer »).
 * - Question AI Text : correction par l'IA native de Moodle.
 *
 * En production, un fournisseur externe (OpenAI, Azure…) s'ajoute dans
 * Administration du site > IA > Fournisseurs : la clé y est saisie par un
 * administrateur, jamais dans ce script.
 *
 * Par défaut : SIMULATION. Ajouter --apply pour exécuter. Idempotent.
 *
 *   php /var/www/html/public/theme/urdfs/cli/setup_ia.php [--modele=qwen2.5:1.5b] [--chat=gemini] [--apply]
 *
 * @package    theme_urdfs
 * @copyright  2026 URDFS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

[$options] = cli_get_params(['apply' => false, 'modele' => 'qwen2.5:1.5b', 'chat' => 'ollama',
    'modele-gemini' => 'gemini-3.5-flash-lite', 'help' => false], ['h' => 'help']);
if ($options['help']) {
    echo "Configuration de l'IA URDFS. --apply pour exécuter, --modele=<modèle Ollama>.\n"
        . "--chat=gemini : l'assistant (AI Manager) passe par Google Gemini au lieu d'Ollama\n"
        . "  (aucune mémoire locale ; clé API saisie par un administrateur dans AI Manager),\n"
        . "  --modele-gemini=<modèle> (défaut gemini-3.5-flash-lite).\n";
    exit(0);
}
$apply = !empty($options['apply']);
$chat = $options['chat'] === 'gemini' ? 'gemini' : 'ollama';
$model = clean_param($options['modele'], PARAM_TEXT);
$host = getenv('MOODLE_OLLAMA_HOST') ?: 'lms-ollama';
$endpoint = "http://{$host}:11434";
echo $apply ? "== MODE APPLY ==\n" : "== SIMULATION (ajoutez --apply pour executer) ==\n";

/**
 * Température « équilibrée » du modèle d'un outil AI Manager (milieu de sa plage).
 * Sans elle, le formulaire de l'outil plante (customfield1 vide).
 *
 * @param \local_ai_manager\base_instance $instance
 * @return void
 */
function urdfs_ia_temperature(\local_ai_manager\base_instance $instance): void {
    $m = $instance->get_model_object();
    if ($m && $m->record_exists() && $m->supports_temperature()) {
        $min = $m->get_min_temperature();
        $instance->set_customfield1(number_format($min + 0.5 * ($m->get_max_temperature() - $min), 1));
    }
}

$actions = [
    \core_ai\aiactions\generate_text::class,
    \core_ai\aiactions\summarise_text::class,
    \core_ai\aiactions\explain_text::class,
];
$actionconfig = [];
foreach ($actions as $action) {
    $actionconfig[$action] = [
        'enabled' => true,
        'settings' => [
            'model' => $model,
            'systeminstruction' => $action::get_system_instruction(),
            'modelextraparams' => '',
        ],
    ];
}

/** @var \core_ai\manager $manager */
$manager = \core\di::get(\core_ai\manager::class);

echo "\n# Fournisseur Ollama ($endpoint, modèle $model)\n";
$fp = @fsockopen($host, 11434, $errno, $errstr, 2);
echo '  Ollama ' . ($fp ? 'joignable' : 'INJOIGNABLE (le conteneur lms-ollama tourne-t-il ?)') . "\n";
if ($fp) {
    fclose($fp);
}
// Moodle n'autorise ses appels sortants que vers les ports 80 et 443 :
// Ollama écoute sur 11434. (Son adresse interne est autorisée par setup_sso.php.)
$ports = array_values(array_filter(array_map('trim', preg_split('/\R/',
    (string) get_config('core', 'curlsecurityallowedport')))));
if ($ports && !in_array('11434', $ports, true)) {
    echo "  port 11434 ajouté aux ports autorisés (" . implode(', ', $ports) . ")\n";
    if ($apply) {
        $ports[] = '11434';
        set_config('curlsecurityallowedport', implode("\n", $ports));
    }
}
$existing = null;
foreach ($manager->get_provider_instances(['provider' => \aiprovider_ollama\provider::class]) as $p) {
    if ($p->name === 'Ollama URDFS') {
        $existing = $p;
    }
}
$config = ['endpoint' => $endpoint, 'enableuserratelimit' => 1, 'userratelimit' => 30,
    'enableglobalratelimit' => 0, 'globalratelimit' => 0];
if (!$existing) {
    echo "  instance « Ollama URDFS » créée et activée\n";
    if ($apply) {
        $existing = $manager->create_provider_instance(\aiprovider_ollama\provider::class, 'Ollama URDFS', true,
            $config, $actionconfig);
    }
} else {
    $same = $existing->config['endpoint'] === $endpoint;
    foreach ($actions as $action) {
        $same = $same && (($existing->actionconfig[$action]['settings']['model'] ?? '') === $model)
            && !empty($existing->actionconfig[$action]['enabled']);
    }
    if (!$same) {
        echo "  instance « Ollama URDFS » mise à jour\n";
        if ($apply) {
            $existing = $manager->update_provider_instance($existing, $config, $actionconfig);
        }
    }
    if (!$existing->enabled) {
        echo "  instance « Ollama URDFS » activée\n";
        if ($apply) {
            $existing = $manager->enable_provider_instance($existing);
        }
    }
}

echo "\n# Placements : éditeur de texte et assistant de cours\n";
foreach (['editor', 'courseassist'] as $placement) {
    $plugin = 'aiplacement_' . $placement;
    $enabled = \core\plugininfo\aiplacement::get_enabled_plugins();
    if (empty($enabled[$placement])) {
        echo "  $plugin activé\n";
        if ($apply) {
            \core\plugininfo\aiplacement::enable_plugin($placement, 1);
        }
    }
    foreach ($actions as $action) {
        if (get_config($plugin, $action::get_basename()) === '0') {
            echo "  $plugin : action " . $action::get_basename() . " activée\n";
            if ($apply) {
                set_config($action::get_basename(), 1, $plugin);
            }
        }
    }
}
// Ollama ne génère pas d'images : action désactivée dans l'éditeur pour ne pas
// proposer un bouton qui échouerait.
if (get_config('aiplacement_editor', 'generate_image') !== '0') {
    echo "  aiplacement_editor : génération d'images désactivée (non prise en charge par Ollama)\n";
    if ($apply) {
        set_config('generate_image', 0, 'aiplacement_editor');
    }
}

echo "\n# Question AI Text : correction par l'IA native de Moodle\n";
if (get_config('qtype_aitext', 'version') !== false && get_config('qtype_aitext', 'backend') !== 'core_ai_subsystem') {
    echo "  qtype_aitext/backend -> core_ai_subsystem\n";
    if ($apply) {
        set_config('backend', 'core_ai_subsystem', 'qtype_aitext');
    }
}

echo "\n# AI Manager (chat IA dans les cours, Tiny AI) : outil " . ($chat === 'gemini' ? 'Gemini' : 'Ollama') . "\n";
if (get_config('local_ai_manager', 'version') === false) {
    echo "  AI Manager non installé : section ignorée.\n";
} else {
    // AI Manager connaît le modèle sous le nom « qwen2.5 » : dans Ollama, créer
    // l'alias une fois (même fichier, aucun téléchargement) :
    //   docker exec lms-ollama ollama cp qwen2.5:1.5b qwen2.5
    $aimmodel = preg_replace('/:.*$/', '', $model);
    $aimendpoint = $endpoint . '/api/chat';
    /** @var \local_ai_manager\local\config_manager $aimconfig */
    $aimconfig = \core\di::get(\local_ai_manager\local\config_manager::class);
    $tenant = $aimconfig->get_tenant()->get_identifier();

    if (!$aimconfig->is_tenant_enabled()) {
        echo "  établissement « $tenant » activé\n";
        if ($apply) {
            $aimconfig->set_config('tenantenabled', '1');
        }
    }
    $record = $DB->get_record('local_ai_manager_instance', ['name' => 'Ollama URDFS', 'tenant' => $tenant]);
    if (!$record) {
        echo "  outil « Ollama URDFS » créé ($aimendpoint, modèle $aimmodel)\n";
        $instanceid = 0;
        if ($apply) {
            $instance = new \aitool_ollama\instance();
            $instance->set_name('Ollama URDFS');
            $instance->set_tenant($tenant);
            $instance->set_connector('ollama');
            $instance->set_endpoint($aimendpoint);
            $instance->set_useglobalapikey(false);
            $instance->set_apikey('');
            $instance->set_model_id_from_name($aimmodel);
            urdfs_ia_temperature($instance);
            $instance->store();
            $instanceid = (int) $instance->get_id();
        }
    } else {
        $instanceid = (int) $record->id;
        if ($record->endpoint !== $aimendpoint) {
            echo "  outil « Ollama URDFS » : adresse mise à jour\n";
            if ($apply) {
                $instance = new \aitool_ollama\instance($instanceid);
                $instance->set_endpoint($aimendpoint);
                $instance->store();
            }
        }
    }
    // Variante légère : Google Gemini (rien ne tourne sur nos machines). La clé API
    // n'est jamais écrite ici : un administrateur la colle dans AI Manager
    // (Administration du site > AI Manager > outils > « Gemini URDFS »).
    if ($chat === 'gemini') {
        $model = clean_param($options['modele-gemini'], PARAM_TEXT);
        $grecord = $DB->get_record('local_ai_manager_instance', ['name' => 'Gemini URDFS', 'tenant' => $tenant]);
        if (!$grecord) {
            echo "  outil « Gemini URDFS » créé (modèle $model, clé API à saisir par un administrateur)\n";
            $instanceid = 0;
            if ($apply) {
                $g = new \aitool_gemini\instance();
                $g->set_name('Gemini URDFS');
                $g->set_tenant($tenant);
                $g->set_connector('gemini');
                $g->set_endpoint('');
                $g->set_useglobalapikey(false);
                $g->set_apikey('');
                $g->set_customfield2(\aitool_gemini\instance::GOOGLE_BACKEND_GOOGLEAI);
                $g->set_model_id_from_name($model);
                urdfs_ia_temperature($g);
                $g->store();
                $instanceid = (int) $g->get_id();
            }
        } else {
            $instanceid = (int) $grecord->id;
            echo "  outil « Gemini URDFS » : existe (id $instanceid)"
                . (empty($grecord->apikey) ? " — CLÉ API ENCORE VIDE" : " — clé API renseignée") . "\n";
        }
    }

    // Usages servis par l'outil choisi, pour tous les rôles d'AI Manager.
    foreach (['chat', 'singleprompt', 'feedback', 'translate'] as $purpose) {
        foreach ([\local_ai_manager\local\userinfo::ROLE_BASIC, \local_ai_manager\local\userinfo::ROLE_EXTENDED] as $role) {
            $key = \local_ai_manager\base_purpose::get_purpose_tool_config_key($purpose, $role);
            if ((string) $aimconfig->get_config($key) !== (string) $instanceid || !$instanceid) {
                echo "  usage « $purpose » (rôle $role) -> " . ($chat === 'gemini' ? 'Gemini URDFS' : 'Ollama URDFS') . "\n";
                if ($apply && $instanceid) {
                    $aimconfig->set_config($key, (string) $instanceid);
                }
            }
        }
    }
}

echo "\n# Assistant IA sur toutes les pages (bouton flottant du chat)\n";
if (get_config('block_ai_chat', 'version') !== false) {
    foreach (['showonpagetypes' => ['*', 'bouton affiché sur toutes les pages (utilisateurs connectés)'],
            'replacehelp' => ['1', 'remplace le bouton « ? » d’aide en bas à droite']] as $name => [$value, $why]) {
        if ((string) get_config('block_ai_chat', $name) !== $value) {
            echo "  block_ai_chat/$name -> $value ($why)\n";
            if ($apply) {
                set_config($name, $value, 'block_ai_chat');
            }
        }
    }
}

echo "\n# Traduction française de l’assistant IA (moodledata/lang/fr_local)\n";
// Le bloc AI Chat et une partie d’AI Manager n’ont pas de traduction française
// officielle : nos fichiers (theme/urdfs/lang-local/fr_local) sont copiés dans
// le paquet local, prioritaire sur le paquet « fr ».
$srcdir = __DIR__ . '/../lang-local/fr_local';
$dstdir = $CFG->dataroot . '/lang/fr_local';
$copied = 0;
foreach (glob($srcdir . '/*.php') as $file) {
    $dst = $dstdir . '/' . basename($file);
    if (!is_file($dst) || file_get_contents($dst) !== file_get_contents($file)) {
        $copied++;
        echo "  " . basename($file) . "\n";
        if ($apply) {
            check_dir_exists($dstdir);
            copy($file, $dst);
        }
    }
}
if ($apply && $copied) {
    get_string_manager()->reset_caches();
}

echo "\n# Assistant IA utilisable partout pour tous les comptes\n";
// Les nouveaux comptes reçoivent cette portée (local_urdfs\\observer::ia_partout) ;
// les comptes déjà là (migration, import) restaient « cours seulement » : le bouton
// flottant, rattaché au site, leur était alors masqué (étudiant·es surtout).
if (class_exists('\\local_urdfs\\observer') && class_exists('\\local_ai_manager\\local\\userinfo')) {
    $n = 0;
    foreach ($DB->get_fieldset_select('user', 'id', 'deleted = 0 AND suspended = 0 AND id > 2') as $uid) {
        $info = new \local_ai_manager\local\userinfo((int) $uid);
        if (!$info->record_exists() || $info->get_scope() !== \local_ai_manager\local\userinfo::SCOPE_EVERYWHERE) {
            $n++;
            if ($apply) {
                \local_urdfs\observer::set_ia_partout((int) $uid);
            }
        }
    }
    echo "  $n compte(s) " . ($apply ? "passé(s)" : "à passer") . " en portée « partout »\n";
}

echo $apply ? "\nTerminé.\n" : "\nSimulation terminée. Relancez avec --apply.\n";
