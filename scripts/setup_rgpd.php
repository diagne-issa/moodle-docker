<?php
/**
 * URDFS - Volet légal RGPD / CDP : politiques à accepter, registre des données,
 * contact du délégué à la protection des données.
 *
 * 1. Politiques (outil « Politiques » de Moodle, tool_policy) : la politique de
 *    confidentialité et les conditions d'utilisation avec les mentions légales.
 *    Elles s'affichent à la première connexion de chaque compte, qui doit les
 *    accepter pour continuer. Chaque acceptation est enregistrée (date, version).
 * 2. Registre des données (tool_dataprivacy) : finalités, bases légales et
 *    durées de conservation par niveau (site, comptes, catégories, cours,
 *    activités). À l'échéance, Moodle propose les suppressions : rien n'est
 *    supprimé sans l'approbation d'un(e) gestionnaire de la vie privée.
 * 3. Contact du délégué (DPO) depuis le profil, demandes d'export et
 *    d'effacement traitées par le rôle Gestionnaire.
 *
 * Les textes et les durées sont des PROPOSITIONS à faire valider par la
 * direction (voir docs/docs/technique/rgpd-registre.md). Les passages
 * « [À compléter : …] » doivent être remplis avant la mise en production.
 *
 * Idempotent : ne crée que ce qui manque. Avec MAJ_TEXTES=1, publie une
 * nouvelle version des politiques si leur texte a changé ; tous les comptes
 * devront alors les accepter de nouveau.
 *
 * Lancement :
 *   cat scripts/setup_rgpd.php | docker compose exec -T -u www-data moodle php
 *   cat scripts/setup_rgpd.php | docker compose exec -T -e MAJ_TEXTES=1 -u www-data moodle php
 *
 * @package   local_urdfs
 * @copyright 2026 URDFS
 */

define('CLI_SCRIPT', true);
require('/var/www/html/config.php');

use tool_policy\api as policyapi;
use tool_policy\policy_version;

\core\session\manager::set_user(get_admin());
$maj = (bool) getenv('MAJ_TEXTES');
$revision = '2026-12';

// ---------------------------------------------------------------------------
// Textes
// ---------------------------------------------------------------------------
$a = '<span style="background:#fff3cd">[À compléter : %s]</span>';
$todo = fn(string $quoi) => sprintf($a, $quoi);

$confidentialite_resume = '<p>L\'Université Rose Dieng France-Sénégal (URDFS) traite vos données personnelles pour organiser '
    . 'vos enseignements, évaluer vos travaux, suivre votre assiduité et délivrer vos documents et diplômes. '
    . 'Vous pouvez consulter, exporter ou faire corriger vos données depuis votre profil, rubrique « Données personnelles ».</p>';

$confidentialite = <<<HTML
<h3>1. Qui traite vos données ?</h3>
<p>Le responsable du traitement est l'<strong>Université Rose Dieng France-Sénégal (URDFS)</strong>,
{$todo('adresse postale')}, représentée par {$todo('nom et fonction du ou de la responsable')}.</p>
<p>Délégué(e) à la protection des données : {$todo('nom')}, {$todo('adresse électronique dédiée, par ex. dpo@urdfs.edu.sn')}.
Vous pouvez aussi le ou la contacter depuis votre profil, rubrique « Données personnelles ».</p>
<p>Ces traitements relèvent de la loi sénégalaise n° 2008-12 du 25 janvier 2008 sur la protection des données à caractère
personnel. Ils ont été déclarés à la Commission de protection des Données Personnelles (CDP) : {$todo('numéro du récépissé ou de l\'autorisation de la CDP')}.</p>

<h3>2. Quelles données ?</h3>
<ul>
<li><strong>Identification</strong> : nom, prénom, adresse électronique, matricule, photo de profil si vous en ajoutez une.</li>
<li><strong>Scolarité</strong> : formation, inscriptions aux cours, contrat pédagogique, notes, décisions de jury, relevés,
diplômes, stages et mémoires, demandes de documents.</li>
<li><strong>Assiduité</strong> : présences, absences, retards et justificatifs d'absence. Un justificatif peut contenir une
information de santé (certificat médical) : il n'est vu que par les personnes chargées de le traiter.</li>
<li><strong>Activité sur la plateforme</strong> : devoirs, réponses aux tests, messages de forum, journaux de connexion
et d'activité (date, adresse IP).</li>
<li><strong>Évaluation des enseignements</strong> : vos réponses sont anonymes. La plateforme garde seulement le fait que vous
avez répondu, sans lien avec vos réponses.</li>
<li><strong>Personnel enseignant</strong> : séances assurées, heures, fiches de vacations signées, disponibilités.</li>
</ul>

<h3>3. Pourquoi ?</h3>
<ul>
<li>Organiser les enseignements, l'emploi du temps et les examens.</li>
<li>Évaluer les travaux, délibérer et délivrer les relevés et diplômes.</li>
<li>Suivre l'assiduité et accompagner les étudiant(e)s en difficulté (tutorat).</li>
<li>Traiter les demandes administratives (documents, réclamations, reports de séance, vacations).</li>
<li>Assurer la sécurité de la plateforme.</li>
</ul>
<p>Base légale : la mission de service public d'enseignement supérieur de l'université, et ses obligations légales pour les
résultats et diplômes. Les services facultatifs (assistant IA, connexion par compte Google) reposent sur votre choix de les utiliser.</p>

<h3>4. Qui y a accès ?</h3>
<p>Seules les personnes qui en ont besoin : vos enseignant(e)s et tuteur(rice)s, le ou la responsable pédagogique de votre
formation, la scolarité, le jury. Les accès sont limités par des rôles.</p>
<p>Prestataires et services extérieurs :</p>
<ul>
<li>Hébergement de la plateforme : {$todo('hébergeur et pays')}.</li>
<li>Classes virtuelles BigBlueButton : {$todo('serveur utilisé en production')}.</li>
<li>Google (si vous choisissez la connexion par compte Google, et pour les réunions Google Meet de l'emploi du temps) :
des données sont alors traitées hors du Sénégal, aux conditions de Google. {$todo('autorisation de transfert de la CDP, si requise')}</li>
<li>L'assistant IA fonctionne sur les serveurs de l'université : vos questions ne sont pas envoyées à un service extérieur.</li>
</ul>
<p>Vos données ne sont ni vendues ni utilisées à des fins publicitaires.</p>

<h3>5. Combien de temps ?</h3>
<ul>
<li>Justificatifs d'absence, demandes de documents, demandes de report, alertes d'absence et places d'examen : 3 ans après
leur clôture, puis supprimés automatiquement.</li>
<li>Activité dans les cours (devoirs, tests, forums) : 3 ans après la fin du cours.</li>
<li>Journaux de connexion et d'activité (dont l'adresse IP) : 1 an.</li>
<li>Compte utilisateur : 3 ans après la dernière connexion ou la fin de la scolarité.</li>
<li>Notes, décisions de jury, relevés et diplômes : conservés sans limite, comme archives de la scolarité.</li>
</ul>

<h3>6. Vos droits</h3>
<p>Vous pouvez accéder à vos données, les faire rectifier, vous opposer à un traitement pour un motif légitime et demander
leur suppression lorsqu'elle est possible. Depuis votre profil, rubrique « Données personnelles », vous pouvez télécharger
vos données et envoyer une demande au délégué(e) à la protection des données. Réponse sous un mois.</p>
<p>Si vous estimez que vos droits ne sont pas respectés, vous pouvez saisir la CDP (www.cdp.sn).</p>

<h3>7. Sécurité et cookies</h3>
<p>Connexion chiffrée (HTTPS), accès par rôles, sauvegardes régulières, analyse antivirus des fichiers déposés.</p>
<p>La plateforme n'utilise que des cookies nécessaires à son fonctionnement : le cookie de session, qui vous garde connecté(e),
et, si vous le demandez, un cookie qui retient votre identifiant. Aucun cookie publicitaire ni de mesure d'audience extérieure.</p>
HTML;

$cgu_resume = '<p>Conditions d\'utilisation de la plateforme d\'apprentissage de l\'URDFS et mentions légales : '
    . 'compte personnel, usage pédagogique, respect des autres et des droits d\'auteur, intégrité aux examens.</p>';

$cgu = <<<HTML
<h3>Mentions légales</h3>
<ul>
<li><strong>Éditeur</strong> : Université Rose Dieng France-Sénégal (URDFS), {$todo('statut juridique')}, {$todo('adresse postale')},
{$todo('téléphone')}, {$todo('adresse électronique de contact')}.</li>
<li><strong>Directeur(rice) de la publication</strong> : {$todo('nom et fonction')}.</li>
<li><strong>Hébergeur</strong> : {$todo('nom, adresse et téléphone de l\'hébergeur')}.</li>
<li><strong>Logiciel</strong> : Moodle, logiciel libre (licence GNU GPL), adapté par l'URDFS.</li>
<li><strong>Données personnelles</strong> : voir la politique de confidentialité.</li>
</ul>

<h3>Conditions d'utilisation</h3>
<p><strong>1. Objet.</strong> La plateforme est réservée aux étudiant(e)s, enseignant(e)s et personnels de l'URDFS, pour les
activités d'enseignement, d'évaluation et de vie universitaire.</p>
<p><strong>2. Compte.</strong> Votre compte est personnel. Ne communiquez pas votre mot de passe ; vous êtes responsable de ce qui
est fait avec votre compte. Signalez sans délai toute utilisation suspecte à {$todo('adresse du support')}.</p>
<p><strong>3. Comportement.</strong> Respectez les autres utilisateur(rice)s dans les forums, messages et classes virtuelles.
Sont interdits les propos injurieux, discriminatoires ou diffamatoires, le harcèlement, la diffusion de contenus illicites,
et toute tentative d'accéder à des données ou à des espaces qui ne vous sont pas destinés.</p>
<p><strong>4. Examens et travaux.</strong> Les travaux rendus doivent être personnels, sauf consigne contraire. Le plagiat, la
fraude aux tests en ligne et l'usage non autorisé d'outils (dont l'intelligence artificielle) relèvent du règlement des
examens et peuvent entraîner des sanctions disciplinaires.</p>
<p><strong>5. Contenus et droits d'auteur.</strong> Les cours, documents et enregistrements restent la propriété de leurs auteurs
et de l'URDFS. Ils sont réservés à votre usage personnel dans le cadre de votre formation : ne les diffusez pas hors de la
plateforme. Les contenus que vous déposez doivent respecter les droits des tiers.</p>
<p><strong>6. Disponibilité.</strong> L'université s'efforce d'assurer l'accès à la plateforme mais peut l'interrompre pour
maintenance. Conservez une copie de vos travaux importants.</p>
<p><strong>7. Manquements.</strong> En cas de non-respect de ces conditions, l'accès peut être suspendu, sans préjudice de
poursuites disciplinaires ou judiciaires.</p>
<p><strong>8. Modifications.</strong> Ces conditions peuvent évoluer ; la nouvelle version vous sera présentée à votre connexion.</p>
HTML;

$politiques = [
    ['name' => 'Politique de confidentialité', 'type' => policy_version::TYPE_PRIVACY,
        'summary' => $confidentialite_resume, 'content' => $confidentialite],
    ['name' => 'Conditions d\'utilisation et mentions légales', 'type' => policy_version::TYPE_SITE,
        'summary' => $cgu_resume, 'content' => $cgu],
];

// ---------------------------------------------------------------------------
// 1. Politiques à accepter
// ---------------------------------------------------------------------------
set_config('sitepolicyhandler', 'tool_policy');
foreach ($politiques as $p) {
    $form = (object) ['name' => $p['name'], 'type' => $p['type'], 'audience' => policy_version::AUDIENCE_ALL,
        'optional' => policy_version::AGREEMENT_COMPULSORY, 'agreementstyle' => policy_version::AGREEMENTSTYLE_CONSENTPAGE,
        'revision' => $revision, 'summary_editor' => ['text' => $p['summary'], 'format' => FORMAT_HTML, 'itemid' => 0],
        'content_editor' => ['text' => $p['content'], 'format' => FORMAT_HTML, 'itemid' => 0]];
    $actuelle = $DB->get_record_sql('SELECT v.* FROM {tool_policy_versions} v JOIN {tool_policy} p ON p.currentversionid = v.id
                                      WHERE v.name = ?', [$p['name']]);
    if (!$actuelle) {
        $v = policyapi::form_policydoc_add($form);
        policyapi::make_current($v->get('id'));
        echo "Politique publiée : {$p['name']}\n";
    } else if ($maj && ($actuelle->content !== $p['content'] || $actuelle->summary !== $p['summary'])) {
        $form->policyid = $actuelle->policyid;
        $v = policyapi::form_policydoc_update_new($form);
        policyapi::make_current($v->get('id'));
        echo "Nouvelle version publiée : {$p['name']} (à accepter de nouveau)\n";
    } else {
        echo "Politique déjà en place : {$p['name']}\n";
    }
}

// ---------------------------------------------------------------------------
// 2. Registre des données : finalités, catégories, valeurs par défaut
// ---------------------------------------------------------------------------
$finalite = function(string $nom, string $desc, string $bases, string $duree) use ($DB): int {
    if ($id = $DB->get_field('tool_dataprivacy_purpose', 'id', ['name' => $nom])) {
        return (int) $id;
    }
    $f = \tool_dataprivacy\api::create_purpose((object) ['name' => $nom, 'description' => $desc, 'descriptionformat' => FORMAT_HTML,
        'lawfulbases' => $bases, 'retentionperiod' => $duree, 'protected' => 1]);
    echo "Finalité créée : $nom ($duree)\n";
    return (int) $f->get('id');
};
$categorie = function(string $nom, string $desc) use ($DB): int {
    if ($id = $DB->get_field('tool_dataprivacy_category', 'id', ['name' => $nom])) {
        return (int) $id;
    }
    $c = \tool_dataprivacy\api::create_category((object) ['name' => $nom, 'description' => $desc, 'descriptionformat' => FORMAT_HTML]);
    echo "Catégorie créée : $nom\n";
    return (int) $c->get('id');
};

$fscol = $finalite('Scolarité, résultats et diplômes',
    '<p>Résultats, délibérations, relevés, diplômes et dossiers administratifs. Archives de la scolarité.</p>',
    'gdpr_art_6_1_c,gdpr_art_6_1_e', 'P50Y');
$fcompte = $finalite('Comptes utilisateurs',
    '<p>Compte, profil et accès à la plateforme. Conservé 3 ans après la dernière connexion ou la fin de la scolarité.</p>',
    'gdpr_art_6_1_e', 'P3Y');
$fens = $finalite('Enseignement et évaluation',
    '<p>Activité dans les cours : devoirs, tests, forums, présences, journaux. Conservée 3 ans après la fin du cours.</p>',
    'gdpr_art_6_1_e', 'P3Y');

$cid = $categorie('Identification et scolarité', '<p>Identité, matricule, inscriptions, notes, décisions, diplômes.</p>');
$cact = $categorie('Activité pédagogique', '<p>Travaux, réponses, messages, présences, journaux de connexion.</p>');

\tool_dataprivacy\api::set_contextlevel((object) ['contextlevel' => CONTEXT_SYSTEM, 'purposeid' => $fscol, 'categoryid' => $cid]);
\tool_dataprivacy\api::set_contextlevel((object) ['contextlevel' => CONTEXT_USER, 'purposeid' => $fcompte, 'categoryid' => $cid]);
foreach ([CONTEXT_COURSECAT, CONTEXT_COURSE, CONTEXT_MODULE, CONTEXT_BLOCK] as $niveau) {
    \tool_dataprivacy\api::set_context_defaults($niveau, $cact, $fens);
}
echo "Registre des données : valeurs par défaut réglées.\n";

// ---------------------------------------------------------------------------
// 3. Délégué(e) à la protection des données
// ---------------------------------------------------------------------------
set_config('contactdataprotectionofficer', 1, 'tool_dataprivacy');
set_config('showdataretentionsummary', 1, 'tool_dataprivacy');
if ($manager = $DB->get_record('role', ['shortname' => 'manager'])) {
    // Les demandes (export, effacement, question) arrivent aux gestionnaires du site.
    set_config('dporoles', $manager->id, 'tool_dataprivacy');
}
// Journaux d'activité (adresses IP) : 1 an au lieu de « jamais supprimés ».
set_config('loglifetime', 365, 'logstore_standard');
echo "Journaux d'activité conservés 365 jours.\n";
// Pas d'approbation automatique : chaque export ou effacement est vérifié.
set_config('automaticdataexportapproval', 0, 'tool_dataprivacy');
set_config('automaticdatadeletionapproval', 0, 'tool_dataprivacy');
echo "Contact du délégué activé ; demandes traitées par le rôle Gestionnaire.\n";
