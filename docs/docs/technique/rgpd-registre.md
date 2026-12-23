# Registre des traitements et durées de conservation

Ce document décrit les traitements de données personnelles de la plateforme
d'apprentissage (Moodle) de l'Université Rose Dieng France-Sénégal (URDFS).
Il sert à trois choses :

1. tenir le **registre des traitements** de l'université ;
2. préparer la **déclaration à la CDP** (Commission de protection des Données
   Personnelles, loi n° 2008-12 du 25 janvier 2008) ;
3. faire **valider par la direction** les durées de conservation (tableau en fin
   de document, à signer).

!!! warning "Statut : proposition"
    Les durées et les textes sont des propositions de l'équipe technique. Ils
    s'appliquent sur la plateforme de développement, mais doivent être validés
    par la direction et le ou la délégué(e) à la protection des données avant la
    mise en production. Les mentions « À compléter » sont à remplir.

## Ce qui est en place sur la plateforme

| Élément | Où | Comment |
|---|---|---|
| Politique de confidentialité | Affichée à la première connexion, à accepter | `scripts/setup_rgpd.php` |
| Conditions d'utilisation et mentions légales | Affichées à la première connexion, à accepter | `scripts/setup_rgpd.php` |
| Historique des acceptations | Administration > Utilisateurs > Politiques > Accords | Moodle (tool_policy) |
| Registre des données (finalités, durées) | Administration > Utilisateurs > Confidentialité et politiques > Registre des données | `scripts/setup_rgpd.php` |
| Export et effacement de ses données | Profil > Données personnelles | Moodle (tool_dataprivacy) et `local_urdfs` (déclaration RGPD du plugin) |
| Contact du ou de la délégué(e) | Profil > Données personnelles > Contacter le délégué | Demandes reçues par le rôle Gestionnaire |
| Purge des données échues | Tâche hebdomadaire (dimanche 3 h 30) et page Archivage | `local_urdfs` (réglage `conserv_ans`) |
| Journaux d'activité | Supprimés après 365 jours | Réglage `logstore_standard/loglifetime` |

Après une modification des textes dans le script, publier une nouvelle version
(tous les comptes devront l'accepter de nouveau) :

```bash
cat scripts/setup_rgpd.php | docker compose exec -T -e MAJ_TEXTES=1 -u www-data moodle php
```

## Responsable du traitement

| | |
|---|---|
| Organisme | Université Rose Dieng France-Sénégal (URDFS) |
| Adresse | À compléter |
| Représentant(e) | À compléter (nom, fonction) |
| Délégué(e) à la protection des données | À compléter (nom, adresse électronique dédiée) |
| Déclaration CDP | À compléter (numéro du récépissé ou de l'autorisation) |
| Hébergement | À compléter (hébergeur, pays) |

## Les traitements

### 1. Comptes et connexion

| | |
|---|---|
| Finalité | Créer les comptes, authentifier les utilisateurs, gérer les rôles |
| Base légale | Mission de service public d'enseignement supérieur |
| Personnes | Étudiant(e)s, enseignant(e)s, tuteur(rice)s, personnels |
| Données | Nom, prénom, adresse électronique, matricule, photo (facultative), rôles, dates de connexion |
| Destinataires | Administration de la plateforme ; Hub URDFS (connexion unique Keycloak) |
| Transfert hors du Sénégal | Oui si l'utilisateur choisit la connexion par compte Google |
| Conservation | 3 ans après la dernière connexion ou la fin de la scolarité (proposé) |

### 2. Enseignement et activités pédagogiques

| | |
|---|---|
| Finalité | Cours, devoirs, tests, forums, classes virtuelles, podcasts, cahier de texte |
| Base légale | Mission de service public |
| Personnes | Étudiant(e)s, enseignant(e)s |
| Données | Travaux rendus, réponses aux tests, messages, notes d'activité, écoutes de podcasts |
| Destinataires | Enseignant(e)s et tuteur(rice)s du cours, responsable pédagogique |
| Transfert hors du Sénégal | BigBlueButton : à compléter (le serveur de test actuel est hors de l'université, à remplacer, LMS-041) |
| Conservation | 3 ans après la fin du cours (proposé) |

### 3. Assiduité et justificatifs d'absence

| | |
|---|---|
| Finalité | Relever les présences, traiter les justificatifs, alerter en cas d'absences répétées |
| Base légale | Mission de service public ; règlement des études |
| Personnes | Étudiant(e)s |
| Données | Présences, absences, retards, motif, justificatif déposé. **Donnée sensible possible : certificat médical** |
| Destinataires | Enseignant(e)s du cours, responsable pédagogique, administration |
| Conservation | 3 ans après la décision, puis suppression automatique avec les fichiers |

### 4. Examens, notes, jurys et diplômes

| | |
|---|---|
| Finalité | Organiser les examens, saisir et valider les notes, délibérer, éditer relevés et diplômes |
| Base légale | Obligation légale et mission de service public |
| Personnes | Étudiant(e)s, membres de jury |
| Données | Convocations et places, notes, moyennes, décisions, mentions, relevés, diplômes |
| Destinataires | Enseignant(e)s, responsable pédagogique, jury, scolarité |
| Publication | Page publique de vérification d'un diplôme (code QR) : nom, intitulé, mention, date et numéro, visibles seulement avec le code du diplôme |
| Conservation | Sans limite (archives de la scolarité). Places d'examen : 3 ans |

### 5. Démarches administratives

| | |
|---|---|
| Finalité | Demandes de documents, réclamations de notes, contrat pédagogique, stages et mémoires, signalements des responsables de classe, reports de séance |
| Base légale | Mission de service public |
| Personnes | Étudiant(e)s, enseignant(e)s, encadrant(e)s de stage |
| Données | Contenu des demandes, pièces jointes, conventions et rapports de stage, réponses |
| Destinataires | Scolarité, responsable pédagogique, encadrant(e) |
| Conservation | Demandes de documents et de report : 3 ans après clôture, suppression automatique. Autres : à valider |

### 6. Suivi tutoral

| | |
|---|---|
| Finalité | Accompagner les étudiant(e)s (comptes rendus d'entretien) |
| Base légale | Mission de service public |
| Données | Comptes rendus, niveau de vigilance, actions décidées |
| Destinataires | Tuteur(rice), responsable pédagogique, administration ; l'étudiant(e) voit les comptes rendus partagés |
| Conservation | À valider (proposé : fin de la scolarité + 1 an) |

### 7. Personnel enseignant

| | |
|---|---|
| Finalité | Heures assurées, fiches de vacations et paiement, disponibilités, évaluation de la qualité des cours |
| Base légale | Exécution du contrat ; obligations comptables |
| Données | Séances, heures, fiche signée (signature manuscrite numérisée), disponibilités |
| Destinataires | Responsable pédagogique, administration, service financier, technopédagogue (consultation) |
| Conservation | À valider (proposé : 10 ans pour les pièces comptables) |

### 8. Évaluation des enseignements

| | |
|---|---|
| Finalité | Recueillir l'avis des étudiant(e)s sur les cours |
| Base légale | Mission de service public |
| Données | Réponses **anonymes** ; seule la participation est enregistrée, sans lien avec les réponses |
| Destinataires | Enseignant(e)s (résultats agrégés), responsable pédagogique |
| Conservation | À valider |

### 9. Assistant IA

| | |
|---|---|
| Finalité | Aide aux étudiant(e)s et enseignant(e)s (questions, traduction, rétroaction) |
| Base légale | Usage facultatif |
| Données | Questions posées, journal des requêtes |
| Traitement | Modèle exécuté sur les serveurs de l'université (Ollama) : aucun envoi à un service extérieur. Une connexion Gemini (Google) est configurée mais n'est utilisée par aucun usage ; l'activer imposerait de mettre à jour ce registre et la politique |
| Conservation | À valider |

### 10. Emploi du temps et Google Agenda

| | |
|---|---|
| Finalité | Publier les séances et créer les réunions Google Meet |
| Données | Intitulé du cours, horaires, adresses des participant(e)s invité(e)s |
| Transfert hors du Sénégal | Oui (Google). Vérifier auprès de la CDP si une autorisation de transfert est nécessaire |
| Conservation | Durée de l'année universitaire |

### 11. Journaux et sécurité

| | |
|---|---|
| Finalité | Sécurité, diagnostic, statistiques d'usage internes |
| Données | Actions sur la plateforme, date, adresse IP |
| Destinataires | Administration technique |
| Conservation | 365 jours (réglé) |

## Mesures de sécurité

- Connexion chiffrée (HTTPS) ; sessions en mémoire (Redis).
- Accès par rôles ; écrans d'administration et de scolarité limités au rôle
  Gestionnaire (capacité `local/urdfs:administration`).
- Sujets d'examen et pièces jointes servis seulement aux personnes autorisées.
- Antivirus sur les fichiers déposés (ClamAV, LMS-045).
- Sauvegardes de la base et des fichiers (`scripts/sauvegarde.sh`, LMS-039).
- Pas d'approbation automatique des exports et effacements : chaque demande
  est vérifiée par un(e) gestionnaire.

## Durées de conservation à valider

| Données | Durée proposée | Appliquée par | Durée validée |
|---|---|---|---|
| Justificatifs d'absence (dont certificats médicaux) | 3 ans après décision | Purge automatique | |
| Demandes de documents, demandes de report | 3 ans après clôture | Purge automatique | |
| Alertes d'absence, places d'examen | 3 ans | Purge automatique | |
| Activité dans les cours | 3 ans après la fin du cours | Registre des données (suppression proposée, approuvée à la main) | |
| Comptes utilisateurs | 3 ans après la dernière connexion | Registre des données (approuvée à la main) | |
| Journaux d'activité (adresses IP) | 1 an | Suppression automatique | |
| Notes, décisions de jury, relevés, diplômes | Sans limite | Jamais supprimés | |
| Comptes rendus de suivi tutoral | Fin de scolarité + 1 an | À mettre en place après validation | |
| Fiches de vacations | 10 ans | À mettre en place après validation | |
| Réclamations de notes, signalements, évaluations des cours | À définir | À mettre en place après validation | |

Le délai de 3 ans se change dans **Administration > Plugins > URDFS >
Conservation** (`conserv_ans`) ; les autres durées dans le registre des données.

**Validé par** : ............................................

**Fonction** : ............................................

**Date et signature** : ............................................
