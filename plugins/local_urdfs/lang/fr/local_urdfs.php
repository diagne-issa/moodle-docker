<?php
/**
 * Textes en français.
 *
 * @package    local_urdfs
 */
defined('MOODLE_INTERNAL') || die();

$string['pluginname'] = 'Outils URDFS';
$string['messageprovider:reclamation'] = 'Réclamations (notes, services)';
$string['messageprovider:podcast'] = 'Nouvel épisode de podcast';
$string['messageprovider:rappel_seance'] = 'Rappel avant une séance de cours';
$string['task_rappel_seances'] = 'Rappels avant les séances de cours';
$string['rappel_delais'] = 'Délais des rappels (heures)';
$string['rappel_delais_desc'] = 'Heures avant le début de la séance, séparées par des virgules. Par défaut 24,1 : la veille et une heure avant.';
$string['demain'] = 'demain';
$string['dansuneheure'] = 'dans une heure';
$string['dansnheures'] = 'dans {$a} heures';
$string['rappel_sujet'] = 'Rappel : {$a->cours}, {$a->delai} ({$a->heure})';
$string['rappel_texte'] = 'Bonjour,

Vous avez cours {$a->delai} : {$a->cours}, {$a->quand} - {$a->fin}.
Séance : {$a->sujet}

Accéder au cours : {$a->url}

Université Rose Dieng France-Sénégal';
$string['rappel_html'] = '<p>Bonjour,</p><p>Vous avez cours {$a->delai} : <strong>{$a->cours}</strong>, <strong>{$a->quand} - {$a->fin}</strong>.<br>Séance : {$a->sujet}</p><p><a href="{$a->url}">Accéder au cours</a></p><p>Université Rose Dieng France-Sénégal</p>';
$string['privacy:metadata'] = 'Le plugin Outils URDFS ne stocke aucune donnée personnelle : il garde seulement la trace des rappels envoyés pour chaque séance.';
$string['releve_signataire'] = 'Relevé de notes : signataire';
$string['releve_signataire_desc'] = 'Fonction imprimée sous « Fait à Dakar, le … » sur le relevé de notes en PDF.';
$string['releve_adresse'] = 'Relevé de notes : coordonnées';
$string['releve_adresse_desc'] = "Coordonnées de l'université imprimées en pied de page du relevé en PDF (une ligne par ligne).";

// Google Agenda.
$string['gcal_titre'] = 'Google Agenda (emploi du temps)';
$string['gcal_titre_desc'] = 'Chaque créneau devient un événement Google Agenda : le groupe de la classe et la salle sont invités, la salle est réservée. Tant que ce n’est pas activé, les créneaux sont envoyés aux groupes par invitation e-mail. Vérification : php local/urdfs/cli/google_agenda.php';
$string['gcal_actif'] = 'Activer Google Agenda';
$string['gcal_actif_desc'] = 'Remplace les invitations par e-mail. Demande la clé du compte de service et le compte organisateur.';
$string['gcal_sujet'] = 'Compte organisateur';
$string['gcal_sujet_desc'] = 'Compte Google Workspace au nom duquel les cours sont créés (ex. support.cfs@urdfs.edu.sn). La délégation au niveau du domaine doit être accordée au compte de service.';
$string['gcal_cle'] = 'Chemin de la clé du compte de service';
$string['gcal_cle_desc'] = 'Fichier JSON sur le serveur, monté en lecture seule (variable URDFS_GOOGLE_KEY du fichier .env). La clé n’est jamais enregistrée dans Moodle.';
$string['gcal_test'] = 'Mode test';
$string['gcal_test_desc'] = 'Ni les groupes des classes ni les salles ne sont invités : les événements, marqués [TEST], ne vont que dans l’agenda de l’organisateur (et à l’adresse de test). À décocher pour la mise en service.';
$string['gcal_test_email'] = 'Adresse de test';
$string['gcal_test_email_desc'] = 'Facultatif : invitée à chaque événement en mode test, pour voir ce que reçoivent les étudiants.';
$string['gcal_echec'] = 'Le créneau est enregistré, mais Google Agenda n’a pas pu être mis à jour : {$a}';
$string['gcal_err_cle'] = 'Clé du compte de service introuvable ou illisible ({$a}).';
$string['gcal_err_jeton'] = 'Google a refusé l’accès : {$a}. Vérifiez la délégation au niveau du domaine (ID client, champs d’application) et le compte organisateur.';
$string['gcal_err_reseau'] = 'Google Agenda injoignable : {$a}';

// Ma séance : appel et cahier de texte d'un créneau.
$string['seance_titre'] = 'Ma séance';
$string['seance_refus'] = 'Cette séance est réservée à son intervenant(e) et aux tuteur(rice)s du cours.';
$string['seance_rejoindre'] = 'Rejoindre la visio';
$string['seance_tot'] = 'La saisie ouvre le {$a}, 15 minutes avant le début de la séance.';
$string['seance_ferme'] = 'Le délai de saisie (24 h après la séance) est passé. Pour une correction, contactez l’administration.';
$string['seance_jusqua'] = 'Modifiable jusqu’au {$a}.';
$string['seance_appel'] = 'Appel';
$string['seance_touspresents'] = 'Tous présents';
$string['seance_aide_appel'] = 'Tout le monde est présent par défaut : touchez seulement les absent(e)s et les retards.';
$string['seance_appelfait'] = 'Appel déjà enregistré : vous pouvez le corriger.';
$string['seance_sanspresence'] = 'Ce créneau n’a pas de séance de présence.';
$string['seance_sansetudiant'] = 'Aucun(e) étudiant(e) inscrit(e) dans ce cours.';
$string['seance_cahier'] = 'Cahier de texte';
$string['seance_aide_cahier'] = 'Séance du {$a}, reprise de l’emploi du temps. Écrivez seulement ce qui a été fait ; seul l’intitulé est obligatoire.';
$string['seance_aide_cahier_fait'] = 'Fiche déjà enregistrée : vous pouvez la compléter.';
$string['seance_intitule'] = 'Intitulé de la séance';
$string['seance_intitule_ph'] = 'Ex. Chapitre 2 : les tableaux';
$string['seance_contenu'] = 'Contenu traité';
$string['seance_travail'] = 'Travail à faire';
$string['seance_echeance'] = 'À rendre pour le';
$string['seance_vacation'] = 'Fiche de vacations';
$string['seance_vacation_txt'] = 'Rien à remplir : une fois le cahier de texte enregistré, cette séance compte pour {$a->h} sur votre fiche ({$a->attr} attribuées dans ce cours). Vous la vérifiez et la signez depuis votre fiche de vacations.';
$string['seance_voirfiche'] = 'Voir la fiche';
$string['seance_valider'] = 'Valider la séance';
$string['seance_ok'] = 'Séance enregistrée.';
$string['seance_err_intitule'] = 'Indiquez l’intitulé de la séance pour enregistrer le cahier de texte.';
$string['seance_cahierintro'] = 'Les séances du cours : contenu traité et travail à faire. Rempli après chaque séance, depuis « Ma séance ».';
$string['seance_faire'] = 'Remplir le cahier et faire l’appel';
$string['seance_acompleter'] = 'Séance à compléter';

$string['seance_cahier_ok'] = 'Cahier de texte enregistré.';
$string['seance_appel_ok'] = 'Appel enregistré.';
$string['seance_etape_cahier'] = 'Cahier de texte';
$string['seance_etape_appel'] = 'Appel';
$string['seance_etape_fin'] = 'Fiche de vacations';
$string['seance_etat_fait'] = 'Fait';
$string['seance_etat_afaire'] = 'À faire';
$string['seance_etat_pret'] = 'À signer';
$string['seance_deroulement'] = 'Déroulement';
$string['seance_evaluation'] = 'Évaluation';
$string['seance_r_objectifs'] = 'Objectifs de la séance';
$string['seance_r_competences'] = 'Compétences visées';
$string['seance_r_contenu'] = 'Contenu traité';
$string['seance_r_supports'] = 'Supports et outils utilisés';
$string['seance_r_methodes'] = 'Méthodes pédagogiques';
$string['seance_r_travail'] = 'Devoirs et travaux demandés';
$string['seance_ph_objectifs'] = 'Ce que les étudiant(e)s doivent savoir faire à la fin de la séance';
$string['seance_ph_competences'] = 'Ex. C1 - Transporter des marchandises';
$string['seance_ph_contenu'] = 'Notions abordées, exercices faits';
$string['seance_ph_supports'] = 'Diaporama, polycopié, logiciel, vidéo…';
$string['seance_ph_methodes'] = 'Cours magistral, étude de cas, travail en groupe…';
$string['seance_ph_travail'] = 'Exercices, lectures, devoir à rendre…';
$string['seance_suivant_appel'] = 'Enregistrer et passer à l’appel';
$string['seance_suivant_fin'] = 'Enregistrer l’appel et terminer';
$string['seance_suivant_cahier'] = 'Enregistrer l’appel et remplir le cahier';
$string['seance_enregistrer'] = 'Enregistrer';
$string['seance_precedent'] = 'Retour au cahier';
$string['seance_fin_titre'] = 'Séance enregistrée';
$string['seance_fin_incomplet'] = 'Il reste à compléter la séance';
$string['seance_fin_fiche'] = 'Cette séance compte pour {$a} sur votre fiche de vacations. Vérifiez-la et signez-la maintenant, ou plus tard depuis « Fiche de vacations ».';
$string['seance_modifier'] = 'Modifier';
$string['seance_completer'] = 'Compléter';
$string['seance_plustard'] = 'Plus tard';
$string['seance_signer'] = 'Vérifier et signer ma fiche';
$string['rappel_fin_sujet'] = '{$a->cours} : {$a->reste} avant {$a->fin}';
$string['rappel_fin_tout'] = 'appel et cahier de texte à faire';
$string['rappel_fin_appel'] = 'appel à faire';
$string['rappel_fin_cahier'] = 'cahier de texte à remplir';
$string['rappel_fin_texte'] = 'Bonjour,

Votre séance de {$a->cours} se termine à {$a->fin} : {$a->reste}.
Cela prend une minute, et la séance comptera sur votre fiche de vacations : {$a->url}

Université Rose Dieng France-Sénégal';
$string['rappel_fin_html'] = '<p>Bonjour,</p><p>Votre séance de <strong>{$a->cours}</strong> se termine à <strong>{$a->fin}</strong> : {$a->reste}.<br>Cela prend une minute, et la séance comptera sur votre fiche de vacations.</p><p><a href="{$a->url}">Ouvrir ma séance</a></p><p>Université Rose Dieng France-Sénégal</p>';
$string['seance_rien'] = 'Aucune séance n’attend l’appel ou le cahier de texte. Voici votre semaine.';
$string['messageprovider:justificatif'] = 'Justificatifs d’absence (dépôt et décision)';
$string['justif_delai'] = 'Délai des justificatifs d’absence (heures)';
$string['justif_delai_desc'] = 'Nombre d’heures après la fin d’une séance pendant lesquelles l’étudiant(e) peut déposer ou modifier un justificatif d’absence ou de retard. Par défaut 48.';
$string['task_alertes_absences'] = 'Avertissements et alertes d’absences';
$string['messageprovider:assiduite'] = 'Assiduité (avertissements et alertes d’absences)';
$string['abs_seuil_avert'] = 'Seuil d’avertissement (absences)';
$string['abs_seuil_avert_desc'] = 'Nombre d’absences non justifiées dans un cours à partir duquel l’étudiant(e) reçoit un avertissement. Par défaut 3.';
$string['abs_seuil_alerte'] = 'Seuil d’alerte (absences)';
$string['abs_seuil_alerte_desc'] = 'Nombre d’absences non justifiées dans un cours à partir duquel l’étudiant(e), les enseignant(e)s du cours et le responsable pédagogique sont alertés (convocation possible). Par défaut 5.';
$string['abs_retards'] = 'Retards valant une absence';
$string['abs_retards_desc'] = 'Nombre de retards comptés comme une absence pour les seuils (3 par défaut). 0 : les retards ne comptent pas.';
$string['messageprovider:fiche'] = 'Fiches de vacations (validation et paiement)';
$string['task_annonces_evaluations'] = 'Annonce des campagnes d’évaluation des enseignements';
$string['messageprovider:evaluation'] = 'Évaluation des enseignements (ouverture d’une campagne)';
$string['eval_min'] = 'Évaluation des enseignements : réponses minimales';
$string['eval_min_desc'] = 'En dessous de ce nombre de réponses pour un cours, les résultats ne sont pas affichés, pour préserver l’anonymat. Par défaut 5.';
$string['messageprovider:examen'] = 'Examens (convocations, épreuve modifiée ou annulée)';
$string['messageprovider:jury'] = 'Résultats du jury et rappels de saisie des notes';
$string['jury_compensation'] = 'Jury : compensation entre UE';
$string['jury_compensation_desc'] = 'Si coché, un semestre dont la moyenne (points de jury compris) atteint 10/20 est validé par compensation, même avec des UE non validées.';
