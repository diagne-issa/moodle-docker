<?php
/**
 * URDFS - Réseau interne autorisé.
 *
 * Moodle refuse d'appeler les adresses privées (protection contre les
 * requêtes forgées vers le réseau interne). Or Jobe (CodeRunner) et Ollama
 * (IA locale) sont des conteneurs de ce même réseau Docker. Ce script repart
 * de la liste de blocage par défaut de Moodle et n'en retire QUE la plage du
 * réseau de la plateforme (MOODLE_SUBNET, réseau « urdfs-moodle »), qui ne
 * contient que nos propres services. Les ports restent limités par
 * « curlsecurityallowedport » (80, 443, 11434 pour Ollama).
 *
 * Idempotent. À relancer si MOODLE_SUBNET change.
 *
 *   docker compose exec -u www-data moodle \
 *     php /opt/urdfs-scripts/reseau_interne.php --subnet=172.31.250.0/24 [--apply]
 *
 * @package    local_urdfs
 */
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
require_once($CFG->libdir . '/clilib.php');

[$options] = cli_get_params(['subnet' => '', 'apply' => false]);
$subnet = trim((string) $options['subnet']);
if (!preg_match('#^(\d{1,3}\.){3}\d{1,3}/\d{1,2}$#', $subnet)) {
    cli_error('Indiquez la plage du réseau : --subnet=172.31.250.0/24');
}

/** Retire $hole de $block (deux blocs CIDR, $hole contenu dans $block). */
function urdfs_cidr_without(string $block, string $hole): array {
    [$bip, $bbits] = explode('/', $block);
    [$hip, $hbits] = explode('/', $hole);
    $mask = fn(int $bits) => $bits === 0 ? 0 : (~0 << (32 - $bits)) & 0xFFFFFFFF;
    $b = ip2long($bip);
    $h = ip2long($hip);
    if ((int) $hbits <= (int) $bbits || ($h & $mask((int) $bbits)) !== ($b & $mask((int) $bbits))) {
        return [$block];
    }
    $out = [];
    for ($bits = (int) $bbits + 1; $bits <= (int) $hbits; $bits++) {
        $out[] = long2ip((($h & $mask($bits)) ^ (1 << (32 - $bits)))) . '/' . $bits;
    }
    sort($out, SORT_NATURAL);
    return $out;
}

// Liste par défaut de Moodle (admin/settings/security.php).
$default = ['127.0.0.0/8', '192.168.0.0/16', '10.0.0.0/8', '172.16.0.0/12', '0.0.0.0', 'localhost',
    '169.254.169.254', '0000::1'];
$blocked = [];
foreach ($default as $entry) {
    $blocked = array_merge($blocked, str_contains($entry, '/') && !str_contains($entry, ':')
        ? urdfs_cidr_without($entry, $subnet) : [$entry]);
}
$value = implode("\n", $blocked);
$ports = "443\n80\n11434";

echo "Plage autorisée : $subnet\n";
echo "Hôtes bloqués : " . count($blocked) . " entrées (liste par défaut de Moodle moins la plage).\n";
echo "Ports autorisés : 443, 80, 11434 (Ollama).\n";
if ($options['apply']) {
    set_config('curlsecurityblockedhosts', $value);
    set_config('curlsecurityallowedport', $ports);
    echo "Appliqué.\n";
} else {
    echo "Simulation : ajoutez --apply pour appliquer.\n";
}
