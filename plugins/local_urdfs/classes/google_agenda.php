<?php
namespace local_urdfs;

defined('MOODLE_INTERNAL') || die();

/**
 * Emploi du temps -> Google Agenda (API Calendar, compte de service avec
 * délégation au niveau du domaine).
 *
 * Chaque créneau devient un événement de l'agenda principal du compte
 * organisateur (réglage gcal_sujet), avec pour invités le groupe de diffusion
 * de la classe et la salle (ressource Google, réservée ou refusée par Google).
 * L'identifiant de l'événement est dérivé du créneau : une modification met à
 * jour le même événement, une suppression l'annule.
 *
 * Mode test (par défaut) : ni groupe ni salle ; seule l'adresse de test, si
 * elle est renseignée, est invitée. Aucun étudiant n'est prévenu.
 *
 * La clé JSON du compte de service n'est jamais stockée dans Moodle : seul son
 * chemin sur le serveur l'est (monté en lecture seule dans le conteneur).
 *
 * @package    local_urdfs
 */
class google_agenda {

    /** Champs d'application autorisés dans la délégation (console d'administration). */
    const SCOPES = 'https://www.googleapis.com/auth/calendar.events https://www.googleapis.com/auth/calendar.freebusy';
    const API = 'https://www.googleapis.com/calendar/v3';
    const CLE_DEFAUT = '/run/secrets/google-agenda.json';

    /** @var array|null jeton d'accès [valeur, expiration] pour la requête en cours */
    protected static $jeton = null;
    /** @var string dernière erreur (pour l'affichage et la commande de test) */
    public static $erreur = '';

    /** Lien Google Meet du dernier événement synchronisé ('' sans visio Meet). */
    public static $meet = '';

    // -----------------------------------------------------------------
    // Réglages
    // -----------------------------------------------------------------

    /** La synchronisation est-elle activée et configurée ? */
    public static function actif(): bool {
        return (bool) get_config('local_urdfs', 'gcal_actif') && self::sujet() !== '' && self::cle() !== null;
    }

    /** Compte organisateur (au nom duquel le compte de service agit). */
    public static function sujet(): string {
        return trim((string) get_config('local_urdfs', 'gcal_sujet'));
    }

    /** Mode test : ni groupe ni salle invités (activé tant qu'on ne l'a pas décoché). */
    public static function mode_test(): bool {
        $v = get_config('local_urdfs', 'gcal_test');
        return $v === false || $v === null || (bool) $v;
    }

    /** Chemin de la clé JSON sur le serveur. */
    public static function chemin_cle(): string {
        return trim((string) get_config('local_urdfs', 'gcal_cle')) ?: self::CLE_DEFAUT;
    }

    /** Clé du compte de service (client_email, private_key), ou null si absente ou illisible. */
    protected static function cle(): ?array {
        $path = self::chemin_cle();
        if (!is_readable($path) || !is_file($path) || filesize($path) === 0) {
            return null;
        }
        $json = json_decode((string) file_get_contents($path), true);
        if (empty($json['client_email']) || empty($json['private_key'])) {
            return null;
        }
        return ['client_email' => $json['client_email'], 'private_key' => $json['private_key'],
            'token_uri' => $json['token_uri'] ?? 'https://oauth2.googleapis.com/token'];
    }

    /** Adresse du compte de service (pas secrète), pour la commande de test. */
    public static function compte_service(): string {
        return self::cle()['client_email'] ?? '';
    }

    // -----------------------------------------------------------------
    // Accès à l'API
    // -----------------------------------------------------------------

    /** base64url sans remplissage. */
    protected static function b64(string $data): string {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /**
     * Jeton d'accès au nom du compte organisateur (assertion JWT signée RS256).
     *
     * @throws \moodle_exception
     */
    public static function jeton(): string {
        if (self::$jeton && self::$jeton[1] > time() + 60) {
            return self::$jeton[0];
        }
        $cle = self::cle();
        if (!$cle) {
            throw new \moodle_exception('gcal_err_cle', 'local_urdfs', '', self::chemin_cle());
        }
        $now = time();
        $input = self::b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])) . '.' . self::b64(json_encode([
            'iss' => $cle['client_email'], 'sub' => self::sujet(), 'scope' => self::SCOPES,
            'aud' => $cle['token_uri'], 'iat' => $now, 'exp' => $now + 3600]));
        $pkey = openssl_pkey_get_private($cle['private_key']);
        if (!$pkey || !openssl_sign($input, $sig, $pkey, OPENSSL_ALGO_SHA256)) {
            throw new \moodle_exception('gcal_err_cle', 'local_urdfs', '', self::chemin_cle());
        }
        // Séparateur « & » explicite : Moodle règle arg_separator.output sur « &amp; ».
        [$code, $data] = self::http('POST', $cle['token_uri'], http_build_query([
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $input . '.' . self::b64($sig)], '', '&'),
            ['Content-Type: application/x-www-form-urlencoded']);
        if ($code !== 200 || empty($data['access_token'])) {
            // Erreurs courantes : unauthorized_client (délégation absente ou champs
            // d'application différents), invalid_grant (compte organisateur inconnu).
            throw new \moodle_exception('gcal_err_jeton', 'local_urdfs', '',
                ($data['error'] ?? $code) . (isset($data['error_description']) ? ' : ' . $data['error_description'] : ''));
        }
        self::$jeton = [$data['access_token'], $now + (int) ($data['expires_in'] ?? 3600)];
        return self::$jeton[0];
    }

    /**
     * Requête HTTP brute.
     *
     * @return array [code HTTP, réponse JSON décodée]
     */
    protected static function http(string $method, string $url, ?string $body, array $headers): array {
        $ch = curl_init($url);
        // IPv4 forcé : Google répond d'abord en IPv6, que le réseau Docker ne route pas
        // (la connexion attendait alors jusqu'au délai maximal).
        curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_HTTPHEADER => $headers,
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($raw === false) {
            $err = curl_error($ch);
            curl_close($ch);
            throw new \moodle_exception('gcal_err_reseau', 'local_urdfs', '', $err);
        }
        curl_close($ch);
        return [$code, json_decode((string) $raw, true) ?: []];
    }

    /** Appel de l'API Calendar au nom du compte organisateur. */
    public static function api(string $method, string $path, ?array $body = null, array $query = []): array {
        $url = self::API . $path . ($query ? '?' . http_build_query($query, '', '&') : '');
        return self::http($method, $url, $body === null ? null : json_encode($body),
            ['Authorization: Bearer ' . self::jeton(), 'Content-Type: application/json']);
    }

    /** Message d'erreur lisible d'une réponse de l'API. */
    protected static function message(int $code, array $data): string {
        return $code . ' ' . ($data['error']['message'] ?? ($data['error'] ?? ''));
    }

    // -----------------------------------------------------------------
    // Événements
    // -----------------------------------------------------------------

    /**
     * Identifiant Google de l'événement d'un créneau : caractères base32hex
     * (0-9, a-v), propre à ce site pour que le développement et la production
     * ne se marchent pas dessus.
     */
    public static function id_evenement(int $creneauid): string {
        global $CFG;
        return 'urdfs' . substr(sha1($CFG->wwwroot), 0, 8) . 'c' . $creneauid;
    }

    /**
     * Crée, met à jour ou annule l'événement d'un créneau.
     *
     * @param \stdClass $cr créneau
     * @param array $c contenu : titre, lieu, description, url, groupe (adresse de diffusion), salle (adresse de ressource)
     * @param bool $annuler
     */
    public static function synchroniser(\stdClass $cr, array $c, bool $annuler = false): bool {
        self::$erreur = '';
        self::$meet = '';
        $id = self::id_evenement((int) $cr->id);
        try {
            if ($annuler) {
                [$code, $data] = self::api('DELETE', '/calendars/primary/events/' . $id, null, ['sendUpdates' => 'all']);
                if (!in_array($code, [200, 204, 404, 410], true)) {
                    self::$erreur = self::message($code, $data);
                    return false;
                }
                return true;
            }
            $attendees = [];
            if (self::mode_test()) {
                if ($test = trim((string) get_config('local_urdfs', 'gcal_test_email'))) {
                    $attendees[] = ['email' => $test];
                }
            } else {
                if (!empty($c['groupe'])) {
                    $attendees[] = ['email' => $c['groupe']];
                }
                if (!empty($c['salle'])) {
                    $attendees[] = ['email' => $c['salle'], 'resource' => true];
                }
            }
            $fin = (int) $cr->timestart + (int) $cr->duree * MINSECS;
            $tz = \core_date::get_server_timezone();
            $body = [
                'id' => $id,
                'status' => 'confirmed',
                'summary' => (self::mode_test() ? '[TEST] ' : '') . $c['titre'],
                'location' => $c['lieu'],
                'description' => $c['description'],
                'start' => ['dateTime' => gmdate('Y-m-d\TH:i:s\Z', (int) $cr->timestart), 'timeZone' => $tz],
                'end' => ['dateTime' => gmdate('Y-m-d\TH:i:s\Z', $fin), 'timeZone' => $tz],
                'attendees' => $attendees,
                'guestsCanModify' => false,
                'guestsCanInviteOthers' => false,
                'guestsCanSeeOtherGuests' => false,
                'reminders' => ['useDefault' => true],
                'source' => ['title' => 'Moodle URDFS', 'url' => $c['url']],
                'extendedProperties' => ['private' => ['urdfs_creneau' => (string) $cr->id]],
            ];
            $query = ['sendUpdates' => 'all'];
            if (($cr->lien ?? '') === 'meet') {
                // Google crée la réunion Meet avec l'événement. Sans conferenceDataVersion,
                // une mise à jour garde la réunion déjà créée.
                $body['conferenceData'] = ['createRequest' => ['requestId' => $id . '-' . time(),
                    'conferenceSolutionKey' => ['type' => 'hangoutsMeet']]];
                $query['conferenceDataVersion'] = 1;
            }
            [$code, $data] = self::api('POST', '/calendars/primary/events', $body, $query);
            if ($code === 409) {
                // Déjà créé (modification, ou événement annulé puis rétabli) : mise à jour.
                [$code, $data] = self::api('PUT', '/calendars/primary/events/' . $id, $body, $query);
            }
            if ($code !== 200) {
                self::$erreur = self::message($code, $data);
                return false;
            }
            self::$meet = (string) ($data['hangoutLink'] ?? '');
            return true;
        } catch (\Throwable $e) {
            self::$erreur = $e->getMessage();
            return false;
        }
    }

    /** Lit l'événement d'un créneau (commande de test). */
    public static function lire(int $creneauid): ?array {
        [$code, $data] = self::api('GET', '/calendars/primary/events/' . self::id_evenement($creneauid));
        return $code === 200 ? $data : null;
    }

    /**
     * La salle est-elle libre dans Google Agenda ?
     *
     * @param string $email adresse de la ressource
     * @param array|null $ignorer [début, fin] de la plage actuelle du créneau modifié (sa propre réservation)
     * @return bool|null true libre, false occupée, null inconnu (erreur, salle non accessible)
     */
    public static function salle_libre(string $email, int $start, int $end, ?array $ignorer = null): ?bool {
        try {
            [$code, $data] = self::api('POST', '/freeBusy', [
                'timeMin' => gmdate('Y-m-d\TH:i:s\Z', $start), 'timeMax' => gmdate('Y-m-d\TH:i:s\Z', $end),
                'items' => [['id' => $email]]]);
        } catch (\Throwable $e) {
            self::$erreur = $e->getMessage();
            return null;
        }
        $cal = $data['calendars'][$email] ?? null;
        if ($code !== 200 || !$cal || !empty($cal['errors'])) {
            self::$erreur = $code !== 200 ? self::message($code, $data) : ($cal['errors'][0]['reason'] ?? 'inconnu');
            return null;
        }
        foreach ($cal['busy'] ?? [] as $b) {
            $bs = strtotime($b['start']);
            $be = strtotime($b['end']);
            if ($ignorer && $bs >= $ignorer[0] && $be <= $ignorer[1]) {
                continue;
            }
            return false;
        }
        return true;
    }
}
