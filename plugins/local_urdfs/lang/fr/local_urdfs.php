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
// Vie privée (RGPD).
$string['privacy:metadata:local_urdfs_affectation'] = 'Affectation d\'un cours à un(e) intervenant(e), avec les heures attribuées.';
$string['privacy:metadata:local_urdfs_creneau'] = 'Créneaux de l\'emploi du temps, avec l\'intervenant(e) qui assure le cours.';
$string['privacy:metadata:local_urdfs_reclam_campagne'] = 'Périodes de réclamation de notes ouvertes par l\'équipe pédagogique.';
$string['privacy:metadata:local_urdfs_reclamation'] = 'Réclamations déposées par les étudiant(e)s, sur une note ou sur un service.';
$string['privacy:metadata:local_urdfs_podcast'] = 'Épisodes de podcast publiés, avec leur auteur·rice.';
$string['privacy:metadata:local_urdfs_podcast_ecoute'] = 'Épisodes de podcast écoutés par chaque personne.';
$string['privacy:metadata:local_urdfs_fiche'] = 'Fiches de vacations vérifiées et signées par les intervenant(e)s, puis validées et payées.';
$string['privacy:metadata:local_urdfs_justif'] = 'Justificatifs d\'absence ou de retard déposés par les étudiant(e)s.';
$string['privacy:metadata:local_urdfs_abs_alerte'] = 'Avertissements et alertes d\'absences envoyés aux étudiant(e)s.';
$string['privacy:metadata:local_urdfs_eval_campagne'] = 'Campagnes d\'évaluation des enseignements.';
$string['privacy:metadata:local_urdfs_eval_particip'] = 'Cours déjà évalués par chaque étudiant(e). Les réponses aux évaluations sont anonymes et ne sont jamais reliées à l\'étudiant(e).';
$string['privacy:metadata:local_urdfs_exam_session'] = 'Sessions d\'examens et personne qui les a créées.';
$string['privacy:metadata:local_urdfs_exam_epreuve'] = 'Épreuves d\'une session d\'examens.';
$string['privacy:metadata:local_urdfs_jury'] = 'Jurys de délibération d\'un semestre.';
$string['privacy:metadata:local_urdfs_jury_decision'] = 'Résultats et décision du jury pour chaque étudiant(e).';
$string['privacy:metadata:courseid'] = 'Cours concerné.';
$string['privacy:metadata:categoryid'] = 'Formation, niveau ou semestre concerné.';
$string['privacy:metadata:timecreated'] = 'Date de création.';
$string['privacy:metadata:timemodified'] = 'Date de la dernière modification.';
$string['privacy:metadata:usercreated'] = 'Personne qui a créé l\'enregistrement.';
$string['privacy:metadata:usermodified'] = 'Personne qui a modifié l\'enregistrement en dernier.';
$string['privacy:metadata:statut'] = 'Statut du traitement.';
$string['privacy:metadata:reponse'] = 'Réponse de l\'équipe pédagogique ou administrative.';
$string['privacy:metadata:affectation:userid'] = 'Intervenant(e) affecté(e) au cours.';
$string['privacy:metadata:affectation:heures'] = 'Heures attribuées dans le cours.';
$string['privacy:metadata:creneau:userid'] = 'Intervenant(e) qui assure le créneau.';
$string['privacy:metadata:creneau:timestart'] = 'Début du créneau.';
$string['privacy:metadata:creneau:duree'] = 'Durée du créneau.';
$string['privacy:metadata:creneau:type'] = 'Type de séance (CM, TD, TP...).';
$string['privacy:metadata:reclamation:userid'] = 'Étudiant(e) qui a déposé la réclamation.';
$string['privacy:metadata:reclamation:type'] = 'Type de réclamation : note ou générale.';
$string['privacy:metadata:reclamation:note'] = 'Note au moment de la réclamation.';
$string['privacy:metadata:reclamation:motif'] = 'Motif de la réclamation ou service concerné.';
$string['privacy:metadata:reclamation:objet'] = 'Objet de la réclamation.';
$string['privacy:metadata:reclamation:description'] = 'Description de la réclamation.';
$string['privacy:metadata:reclamation:notecorrigee'] = 'Note corrigée après traitement.';
$string['privacy:metadata:reclamation:handledby'] = 'Personne qui a traité la réclamation.';
$string['privacy:metadata:reclamation:timeclosed'] = 'Date de clôture.';
$string['privacy:metadata:podcast:userid'] = 'Auteur·rice de l\'épisode.';
$string['privacy:metadata:podcast:titre'] = 'Titre de l\'épisode.';
$string['privacy:metadata:podcast:description'] = 'Description de l\'épisode.';
$string['privacy:metadata:podcast:timepublished'] = 'Date de publication.';
$string['privacy:metadata:podcast_ecoute:userid'] = 'Personne qui a écouté l\'épisode.';
$string['privacy:metadata:podcast_ecoute:podcastid'] = 'Épisode écouté.';
$string['privacy:metadata:podcast_ecoute:timecreated'] = 'Date de l\'écoute.';
$string['privacy:metadata:fiche:userid'] = 'Intervenant(e) qui a signé la fiche.';
$string['privacy:metadata:fiche:datefrom'] = 'Début de la période couverte.';
$string['privacy:metadata:fiche:dateto'] = 'Fin de la période couverte.';
$string['privacy:metadata:fiche:heures'] = 'Heures déclarées.';
$string['privacy:metadata:fiche:seances'] = 'Nombre de séances.';
$string['privacy:metadata:fiche:formation'] = 'Formations concernées.';
$string['privacy:metadata:fiche:motif'] = 'Motif de la demande de correction.';
$string['privacy:metadata:fiche:validepar'] = 'Personne qui a validé la fiche.';
$string['privacy:metadata:fiche:timevalide'] = 'Date de la validation.';
$string['privacy:metadata:fiche:payepar'] = 'Personne qui a enregistré le paiement.';
$string['privacy:metadata:fiche:timepaye'] = 'Date du paiement.';
$string['privacy:metadata:fiche:refpaiement'] = 'Référence du paiement.';
$string['privacy:metadata:fiche:timecreated'] = 'Date de la signature.';
$string['privacy:metadata:justif:userid'] = 'Étudiant(e) qui a déposé le justificatif.';
$string['privacy:metadata:justif:sessionid'] = 'Séance concernée.';
$string['privacy:metadata:justif:statutinitial'] = 'Absence ou retard au moment du dépôt.';
$string['privacy:metadata:justif:motif'] = 'Motif de l\'absence ou du retard (santé, famille...).';
$string['privacy:metadata:justif:commentaire'] = 'Commentaire de l\'étudiant(e).';
$string['privacy:metadata:justif:traitepar'] = 'Personne qui a traité le justificatif.';
$string['privacy:metadata:justif:timetraite'] = 'Date du traitement.';
$string['privacy:metadata:abs_alerte:userid'] = 'Étudiant(e) averti(e).';
$string['privacy:metadata:abs_alerte:niveau'] = 'Niveau : avertissement ou alerte.';
$string['privacy:metadata:abs_alerte:points'] = 'Absences comptées à l\'envoi.';
$string['privacy:metadata:abs_alerte:timecreated'] = 'Date de l\'envoi.';
$string['privacy:metadata:eval_particip:userid'] = 'Étudiant(e) qui a évalué le cours.';
$string['privacy:metadata:eval_particip:campagneid'] = 'Campagne d\'évaluation.';
$string['privacy:metadata:eval_particip:timecreated'] = 'Date de la participation.';
$string['privacy:metadata:exam_session:nom'] = 'Nom de la session d\'examens.';
$string['privacy:metadata:exam_epreuve:surveillants'] = 'Noms des surveillant(e)s, saisis en texte libre.';
$string['privacy:metadata:jury:president'] = 'Nom du ou de la président(e) du jury, saisi en texte libre.';
$string['privacy:metadata:jury:membres'] = 'Noms des membres du jury, saisis en texte libre.';
$string['privacy:metadata:jury_decision:userid'] = 'Étudiant(e) concerné(e).';
$string['privacy:metadata:jury_decision:juryid'] = 'Jury de délibération.';
$string['privacy:metadata:jury_decision:moyenne'] = 'Moyenne du semestre.';
$string['privacy:metadata:jury_decision:points'] = 'Points de jury.';
$string['privacy:metadata:jury_decision:credits'] = 'Crédits du semestre.';
$string['privacy:metadata:jury_decision:acquis'] = 'Crédits acquis.';
$string['privacy:metadata:jury_decision:uesko'] = 'Nombre d\'UE non validées.';
$string['privacy:metadata:jury_decision:decision'] = 'Décision du jury.';
$string['privacy:metadata:jury_decision:mention'] = 'Mention obtenue.';
$string['privacy:metadata:jury_decision:observation'] = 'Observation du jury.';
$string['privacy:metadata:core_files'] = 'Pièces jointes des justificatifs et des réclamations, fiches de vacations signées (PDF) et fichiers audio des podcasts.';
$string['privacy:metadata:core_message'] = 'Notifications envoyées : rappels de séance, décisions sur les justificatifs et les réclamations, alertes d\'absences, fiches de vacations, évaluations, podcasts, examens et résultats du jury.';
$string['privacy:metadata:googlecalendar'] = 'Les créneaux de cours sont envoyés à Google Agenda sous forme d\'invitations à la liste de diffusion de la classe et à la salle.';
$string['privacy:metadata:googlecalendar:fullname'] = 'Nom de l\'intervenant(e) qui assure le cours.';
$string['privacy:metadata:googlecalendar:course'] = 'Cours et type de séance.';
$string['privacy:metadata:googlecalendar:timestart'] = 'Date, heure et durée du créneau.';
$string['privacy:metadata:googlecalendar:email'] = 'Adresses de diffusion de la classe et de la salle invitées.';
$string['privacy:path:justif'] = 'Justificatifs d\'absence';
$string['privacy:path:reclamation'] = 'Réclamations';
$string['privacy:path:fiche'] = 'Fiches de vacations';
$string['privacy:path:abs_alerte'] = 'Alertes d\'absences';
$string['privacy:path:eval_particip'] = 'Évaluation des enseignements';
$string['privacy:path:podcast_ecoute'] = 'Podcasts écoutés';
$string['privacy:path:podcast'] = 'Podcasts publiés';
$string['privacy:path:jury_decision'] = 'Décisions du jury';
$string['privacy:path:affectation'] = 'Affectations';
$string['privacy:path:creneau'] = 'Emploi du temps';
$string['privacy:path:actions'] = 'Actions sur les dossiers';
$string['privacy:eval_anonyme'] = 'Seule la participation est enregistrée à votre nom : vos réponses sont anonymes et ne peuvent pas vous être rattachées.';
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
$string['messageprovider:demande'] = 'Demandes de documents (nouvelle demande, suivi)';
$string['messageprovider:stage'] = 'Stages et mémoires (validation, rapport, soutenance)';
