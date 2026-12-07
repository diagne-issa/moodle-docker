<?php
/**
 * URDFS - authentification unique : Moodle se connecte via Keycloak (Hub).
 *
 * Cree ou met a jour l'emetteur OAuth 2 « URDFS » (Keycloak, realm urdfs),
 * active auth_oauth2 et auth_urdfs (renvoi automatique vers la page de
 * connexion du Hub, deconnexion du Hub). Les comptes Moodle existants sont
 * relies a Keycloak par leur adresse e-mail a la premiere connexion.
 *
 * Valeurs lues dans l'environnement du conteneur (centralisees dans le .env racine) :
 *   MOODLE_OIDC_ISSUER_URL     ex. https://auth.urdfs.dev/realms/urdfs
 *   MOODLE_OIDC_CLIENT_ID      ex. urdfs-moodle
 *   MOODLE_OIDC_CLIENT_SECRET  le secret du client « urdfs-moodle » dans Keycloak
 * Le script detecte l'adresse IPv4 de l'emetteur et autorise uniquement cette
 * adresse dans la plage Docker privee Moodle, sans valeur propre a la machine.
 *
 * Par defaut : SIMULATION. Ajouter --apply pour executer. Idempotent.
 *
 * docker compose --env-file ../../.env --env-file .env exec -u www-data moodle \
 *     php /var/www/html/public/theme/urdfs/cli/setup_sso.php --apply
 *
 * Secours : /login/index.php?manuel=1 affiche le formulaire Moodle (compte
 * administrateur local). --disable remet la connexion Moodle seule.
 *
 * @package    theme_urdfs
 */
define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');

[$options, $unrecognized] = cli_get_params(['apply' => false, 'disable' => false], ['a' => 'apply']);
$apply = !empty($options['apply']);

\core\session\manager::set_user(get_admin());

echo $apply ? "== MODE APPLY ==\n" : "== SIMULATION (ajoutez --apply pour executer) ==\n";

/** Active ou desactive des plugins d'authentification, sans toucher aux autres. */
function urdfs_set_auths(array $add, array $remove, bool $apply): void {
    $auths = array_filter(explode(',', (string)get_config('core', 'auth')));
    $new = array_values(array_unique(array_merge(array_diff($auths, $remove), $add)));
    echo "auth : " . implode(',', $auths) . "  ->  " . implode(',', $new) . "\n";
    if ($apply) {
        set_config('auth', implode(',', $new));
    }
}

if (!empty($options['disable'])) {
    urdfs_set_auths([], ['urdfs'], $apply);
    echo $apply ? "Connexion par le Hub desactivee (oauth2 reste actif).\n" : "Simulation terminee.\n";
    exit(0);
}

$baseurl  = rtrim((string)getenv('MOODLE_OIDC_ISSUER_URL'), '/');
$clientid = (string)getenv('MOODLE_OIDC_CLIENT_ID');
$secret   = (string)getenv('MOODLE_OIDC_CLIENT_SECRET');
if ($baseurl === '' || $clientid === '' || $secret === '') {
    cli_error("MOODLE_OIDC_ISSUER_URL, MOODLE_OIDC_CLIENT_ID et MOODLE_OIDC_CLIENT_SECRET doivent etre definis "
        . "dans le .env racine du Hub (charge avec --env-file ../../.env ; puis docker compose "
        . "--env-file ../../.env --env-file .env up -d depuis integrations/moodle/).");
}

// Moodle n'accepte un emetteur OAuth 2 qu'en HTTPS (issuer::validate_baseurl,
// endpoint::validate_url), sans reglage pour l'eviter. On verifie avant de
// toucher a quoi que ce soit.
if (strpos($baseurl, 'https://') !== 0) {
    cli_error("MOODLE_OIDC_ISSUER_URL doit etre en HTTPS ({$baseurl}) : Moodle refuse un emetteur OAuth 2 en HTTP. "
        . "Keycloak doit etre servi en HTTPS (KC_HOSTNAME en https://).");
}

/**
 * Decoupe le bloc CIDR $block pour en retirer $hole (contenu dans $block).
 *
 * @return string[] blocs restants
 */
function urdfs_cidr_without(string $block, string $hole): array {
    [$bip, $bbits] = explode('/', $block);
    [$hip, $hbits] = explode('/', $hole);
    $b = ip2long($bip);
    $h = ip2long($hip);
    $bbits = (int)$bbits;
    $hbits = (int)$hbits;
    $mask = fn(int $bits) => $bits === 0 ? 0 : (~0 << (32 - $bits)) & 0xFFFFFFFF;
    if ($hbits <= $bbits) {
        return (($h & $mask($hbits)) === ($b & $mask($hbits))) ? [] : [$block];
    }
    if (($h & $mask($bbits)) !== ($b & $mask($bbits))) {
        return [$block];
    }
    $out = [];
    for ($bits = $bbits + 1; $bits <= $hbits; $bits++) {
        // A chaque niveau, garder la moitie qui ne contient pas $hole.
        $half = 1 << (32 - $bits);
        $sibling = ($h & $mask($bits)) ^ $half;
        $out[] = long2ip($sibling) . '/' . $bits;
    }
    sort($out, SORT_NATURAL);
    return $out;
}

/** Indique si une adresse IPv4 appartient au bloc CIDR fourni. */
function urdfs_cidr_contains(string $block, string $ip): bool {
    [$network, $bits] = explode('/', $block);
    $network = ip2long($network);
    $address = ip2long($ip);
    $bits = (int)$bits;
    if ($network === false || $address === false) {
        return false;
    }
    $mask = $bits === 0 ? 0 : (~0 << (32 - $bits)) & 0xFFFFFFFF;
    return ($address & $mask) === ($network & $mask);
}

// Moodle bloque par defaut les adresses privees. En developpement, le DNS
// Docker de auth.urdfs.dev pointe vers Traefik sur urdfs-dev-network, dont
// l'adresse varie selon la machine. On resout l'emetteur et ne debloque que
// son IPv4 /32 dans sa plage privee RFC 1918. En production, son IP publique
// ne requiert aucune exception.
$issuerhost = parse_url($baseurl, PHP_URL_HOST);
$resolvedips = $issuerhost ? gethostbynamel($issuerhost) : false;
if (!$resolvedips) {
    cli_error("Impossible de resoudre l'adresse IPv4 de l'emetteur OIDC {$baseurl}.");
}
$privateblocks = ['10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16'];
$privateips = [];
foreach ($resolvedips as $ip) {
    foreach ($privateblocks as $block) {
        if (urdfs_cidr_contains($block, $ip)) {
            $privateips[] = $ip;
            break;
        }
    }
}
// Serveur Jobe de CodeRunner (exécution du code des étudiants) : conteneur
// interne lui aussi, dont l'adresse change à chaque recréation. Même exception
// /32 que pour l'émetteur, relevée à chaque démarrage par dev.sh.
// Même chose pour l'IA locale (Ollama), appelée par Moodle et par AI Manager.
$internalhosts = [
    'Jobe' => preg_replace('/:\d+$/', '', (string) get_config('qtype_coderunner', 'jobe_host')),
    'Ollama' => getenv('MOODLE_OLLAMA_HOST') ?: 'lms-ollama',
];
foreach ($internalhosts as $label => $internalhost) {
    if ($internalhost === '' || !($internalips = gethostbynamel($internalhost))) {
        continue;
    }
    foreach ($internalips as $ip) {
        foreach ($privateblocks as $block) {
            if (urdfs_cidr_contains($block, $ip)) {
                $privateips[] = $ip;
                echo "{$label} ({$internalhost}) : adresse interne {$ip} autorisée\n";
                break;
            }
        }
    }
}
$privateips = array_values(array_unique($privateips));
$baselinekey = 'oidc_base_curlsecurityblockedhosts';
$ipskey = 'oidc_allowed_private_ips';
$savedbaseline = get_config('theme_urdfs', $baselinekey);
$currentblocked = array_values(array_filter(array_map('trim',
    preg_split('/\R/', (string)get_config('core', 'curlsecurityblockedhosts')))));
$blocked = $savedbaseline !== false
    ? array_values(array_filter(array_map('trim', preg_split('/\R/', $savedbaseline))))
    : $currentblocked;

// Migre l'ancienne configuration qui debloquait tout un /16.
if ($savedbaseline === false) {
    foreach (range(16, 31) as $third) {
        $previous = urdfs_cidr_without('172.16.0.0/12', "172.{$third}.0.0/16");
        if (count(array_diff($previous, $blocked)) === 0) {
            $blocked = array_values(array_diff($blocked, $previous));
            $blocked[] = '172.16.0.0/12';
            break;
        }
    }
}

$updatedblocked = $blocked;
if ($privateips) {
    foreach ($privateips as $ip) {
        foreach ($privateblocks as $privateblock) {
            if (!urdfs_cidr_contains($privateblock, $ip)) {
                continue;
            }
            [, $privatebits] = explode('/', $privateblock);
            foreach ($updatedblocked as $index => $entry) {
                if (strpos($entry, '/') === false) {
                    continue;
                }
                [$entrynetwork, $entrybits] = explode('/', $entry);
                if ((int)$entrybits >= (int)$privatebits
                    && urdfs_cidr_contains($privateblock, $entrynetwork)
                    && urdfs_cidr_contains($entry, $ip)) {
                    array_splice($updatedblocked, $index, 1, urdfs_cidr_without($entry, "{$ip}/32"));
                    break 2;
                }
            }
        }
    }
    echo "curlsecurityblockedhosts : exception limitee aux IP de l'emetteur "
        . implode(', ', $privateips) . " (resolues depuis {$issuerhost})\n";
} else if ($privateips) {
    echo "curlsecurityblockedhosts : aucune plage privee correspondante dans la liste de blocage\n";
} else {
    echo "curlsecurityblockedhosts : emetteur public, aucune exception privee requise\n";
}

if ($apply) {
    if ($updatedblocked !== $currentblocked) {
        $blockedvalue = implode("\n", $updatedblocked);
        set_config('curlsecurityblockedhosts', $blockedvalue);
        $CFG->curlsecurityblockedhosts = $blockedvalue;
    }
    if ($privateips) {
        if ($savedbaseline === false) {
            set_config($baselinekey, implode("\n", $blocked), 'theme_urdfs');
        }
        set_config($ipskey, implode("\n", $privateips), 'theme_urdfs');
    } else if ($savedbaseline !== false) {
        unset_config($baselinekey, 'theme_urdfs');
        unset_config($ipskey, 'theme_urdfs');
    }
}

// Emetteur OAuth 2 « URDFS ».
$issuer = \core\oauth2\issuer::get_record(['name' => 'URDFS']);
$data = (object)[
    'name' => 'URDFS',
    // Colonne obligatoire ; vide, Moodle la remplit avec l'icone du fournisseur.
    'image' => '',
    'baseurl' => $baseurl,
    'clientid' => $clientid,
    'clientsecret' => $secret,
    'loginscopes' => 'openid profile email',
    'loginscopesoffline' => 'openid profile email',
    // Page de connexion seulement : pas de depot ni de service OAuth.
    'showonloginpage' => \core\oauth2\issuer::LOGINONLY,
    // Les e-mails viennent de Keycloak (comptes crees par l'administration,
    // inscription libre fermee) : liaison directe avec le compte Moodle de
    // meme adresse, sans e-mail de confirmation (aucun SMTP ici).
    'requireconfirmation' => 0,
    'enabled' => 1,
];
if ($issuer) {
    echo "Emetteur URDFS : existe (id {$issuer->get('id')}) -> mise a jour\n";
    if ($apply) {
        $data->id = $issuer->get('id');
        $issuer = \core\oauth2\api::update_issuer($data);
        \core\oauth2\service\custom::discover_endpoints($issuer);
    }
} else {
    echo "Emetteur URDFS : absent -> creation ({$baseurl})\n";
    if ($apply) {
        $issuer = \core\oauth2\api::create_issuer($data);
    }
}

if ($apply && $issuer) {
    $endpoints = array_map(fn($e) => $e->get('name'), \core\oauth2\api::get_endpoints($issuer));
    if (!in_array('authorization_endpoint', $endpoints, true)) {
        cli_error("Decouverte OIDC impossible sur {$baseurl}/.well-known/openid-configuration "
            . "(Keycloak demarre ? nom DNS de l'emetteur resolu ? exception d'IP appliquee ?)");
    }
    echo "Points d'acces decouverts : " . implode(', ', $endpoints) . "\n";
    set_config('issuerid', $issuer->get('id'), 'auth_urdfs');
}

urdfs_set_auths(['oauth2', 'urdfs'], [], $apply);

echo $apply
    ? "\nTermine. Connexion : " . $CFG->wwwroot . "/login/index.php (secours : ?manuel=1)\n"
    : "\nSimulation terminee. Relancez avec --apply.\n";
