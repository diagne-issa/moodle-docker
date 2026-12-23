<?php
// This file is part of the URDFS theme for Moodle.

namespace theme_urdfs\output;

/**
 * Prépare le contexte du modèle core/email_html : tous les e-mails de la
 * plateforme gardent le même cadre (bandeau, titre, pied de page), seul le
 * contenu change.
 *
 * - urdfslogo : adresse de l'icône du bandeau (pix/logo-mail.png, ou
 *   $CFG->urdfsmaillogo si le site n'est pas joignable depuis Internet) ;
 * - urdfstitre : titre du message, tiré de l'objet (sans la mention
 *   « [DIVERTED …] » ajoutée en développement) ;
 * - body : contenu, où un paragraphe ne contenant qu'un lien devient un
 *   bouton, et où les encadrés reçoivent leurs styles en ligne (les
 *   messageries ignorent souvent les feuilles de style).
 *
 * Encadrés utilisables dans le contenu d'un message :
 * - <div class="urdfs-code">…</div> : valeur mise en avant (code, date, salle) ;
 * - <div class="urdfs-info">…</div> : information (filet bleu à gauche) ;
 * - <div class="urdfs-alerte">…</div> : point d'attention (filet orange).
 *
 * @package    theme_urdfs
 * @copyright  2026 URDFS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mail_habillage {

    /** @var string[] Styles en ligne des encadrés, par classe. */
    const ENCADRES = [
        'urdfs-code' => 'margin:18px 0; padding:18px 16px; background:#f1f5fb; border:1px solid #d5e0f0; '
            . 'border-radius:8px; text-align:center; color:#143876; font-size:15px;',
        'urdfs-info' => 'margin:18px 0; padding:12px 16px; background:#f1f5fb; border-left:3px solid #143876; '
            . 'border-radius:4px; color:#143876; font-size:14px;',
        'urdfs-alerte' => 'margin:18px 0; padding:12px 16px; background:#fff7ed; border-left:3px solid #c2410c; '
            . 'border-radius:4px; color:#7c2d12; font-size:14px;',
    ];

    /**
     * @param array $context Contexte fourni par email_to_user().
     * @return array
     */
    public static function preparer(array $context): array {
        global $CFG;
        $context['urdfslogo'] = !empty($CFG->urdfsmaillogo) ? $CFG->urdfsmaillogo
            : $CFG->wwwroot . '/theme/urdfs/pix/logo-mail.png';
        $context['urdfstitre'] = self::titre((string) ($context['subject'] ?? ''));
        $context['body'] = self::contenu((string) ($context['body'] ?? ''));
        return $context;
    }

    /**
     * Titre affiché en tête du message.
     *
     * @param string $objet
     * @return string
     */
    public static function titre(string $objet): string {
        return trim(preg_replace('/^\s*\[DIVERTED [^\]]*\]\s*/i', '', $objet));
    }

    /**
     * Met en forme le contenu : boutons et encadrés.
     *
     * @param string $html
     * @return string
     */
    public static function contenu(string $html): string {
        // Paragraphe ne contenant qu'un lien : bouton (tableau, seule forme
        // rendue partout, Outlook compris).
        $html = preg_replace_callback(
            '~<p>\s*<a\s+href="([^"]+)"[^>]*>(.+?)</a>\s*</p>~is',
            fn(array $m) => self::bouton($m[1], $m[2]),
            $html
        );
        foreach (self::ENCADRES as $classe => $style) {
            $html = preg_replace('~<div class="' . $classe . '">~', '<div class="' . $classe . '" style="' . $style . '">', $html);
        }
        return $html;
    }

    /**
     * @param string $url Adresse déjà échappée.
     * @param string $libelle Libellé déjà échappé.
     * @return string
     */
    public static function bouton(string $url, string $libelle): string {
        return '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:20px 0;">'
            . '<tr><td style="background:#143876; border-radius:6px;">'
            . '<a href="' . $url . '" style="display:inline-block; padding:11px 22px; color:#ffffff; '
            . 'font-weight:600; font-size:14px; text-decoration:none;">' . $libelle . '</a>'
            . '</td></tr></table>';
    }
}
