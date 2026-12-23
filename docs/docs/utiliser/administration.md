# Scolarité et administration

Les tâches de la scolarité et de l'administration de la plateforme, dans l'ordre d'une année
universitaire. Le suivi courant des formations (emploi du temps, assiduité, contrats, stages) est
décrit dans le [guide du responsable pédagogique](responsable.md).

## Le menu de l'administration

| Groupe | Contient |
|---|---|
| Pilotage | Tableau de bord |
| Gestion | Utilisateurs, Cours, Contrôle qualité des cours, Attestations |
| Scolarité | **Emploi du temps** · Cahier de texte · **Examens et notes** · **Vie étudiante** · **Intervenant(e)s** |
| Analyse | Bilan de semestre, Statistiques |
| Organisation | Calendrier, Podcasts |
| Système | Rapports, Archivage et conservation, Administration |

Les entrées en gras se déplient. Un chiffre signale des éléments à traiter (reports, signalements,
demandes de documents) ; il s'affiche sur l'entrée et sur la page concernée.

## Rentrée

1. **Comptes et classes** : import CSV des étudiant(e)s dans leur cohorte (voir le
   [guide du technopédagogue](technopedagogue.md)), avec les champs de la fiche : date et lieu de
   naissance, IPE, date d'inscription, sexe.
2. **Contrats pédagogiques** : chaque étudiant(e) choisit ses EC ; la validation l'inscrit aux cours.
3. **Emploi du temps** : créneaux par cours, envoyés aux agendas des classes.

## Examens

### Préparer une session

**Examens et notes › Examens** :

1. créer une **session** (normale ou rattrapage) pour une formation, un niveau ou un semestre ;
2. planifier ses **épreuves** : date, durée, salles ; les places sont attribuées ;
3. **publier les convocations** : étudiant(e)s et enseignant(e)s sont prévenu(e)s et les épreuves
   entrent dans leur calendrier.

### Saisie et verrouillage des notes

La page de la session indique combien de cours ont toutes leurs notes. Une fois la saisie terminée,
**verrouiller** : plus aucune modification n'est possible sans déverrouillage.

Rappel du calcul : note du cours = **40 %** contrôle continu + **60 %** examen, sur 20. Les poids se
règlent dans **Administration › Plugins › URDFS** (`poids_cc`, `poids_examen`) ; après un changement,
lancer `php local/urdfs/cli/ponderation.php` pour mettre à jour les cours existants.

### Examens en ligne

Les tests sur ordinateur peuvent exiger **Safe Exam Browser** : modèle **Examen URDFS** préparé par
`scripts/setup_examens_en_ligne.php`. Le réglage se fait test par test (voir le
[guide de l'enseignant(e)](enseignant.md#test-en-ligne-securise-safe-exam-browser)). Prévoir une
salle où SEB est installé sur les postes, ou demander aux étudiant(e)s de l'installer à l'avance.

## Jury et résultats

**Examens et notes › Jury** :

1. créer le jury du semestre ; les décisions sont **proposées** d'après les notes (moyennes d'UE,
   moyenne du semestre pondérée par les crédits) ;
2. ajuster : points de jury, décision, observation ;
3. **clore** la délibération : les notes du semestre sont verrouillées ;
4. télécharger le **procès-verbal** ;
5. **publier** : les étudiant(e)s voient leur décision sur leur relevé.

Une période de **réclamation** (Examens et notes › Réclamations) ajoute un bouton **Réclamer** à côté de
chaque matière du relevé, tant qu'elle est ouverte.

## Diplômes et documents

| Page | Usage |
|---|---|
| **Diplômes** | Choisir la formation : le nombre de semestres validés (résultats publiés) est indiqué ; le diplôme reçoit un numéro et un **QR code de vérification** |
| **Demandes de documents** (Vie étudiante) | Prendre en charge chaque demande, joindre le document s'il est numérique, le marquer prêt ou remis ; un refus doit être motivé |
| **Documents** (Intervenant(e)s) | Certificats d'inscription d'un(e) étudiant(e) ; cahiers de texte et attestations de service fait des intervenant(e)s |
| **Fiches de vacations** (Intervenant(e)s) | Fiches signées par les intervenant(e)s, par période |

### Un seul téléchargement, puis des duplicatas

Le certificat d'inscription (un par année universitaire) et chaque attestation de service fait se
téléchargent **une seule fois** par leur titulaire. Chaque délivrance est enregistrée avec un numéro
imprimé sur le PDF (`CI-2026-000001`, `ASF-2026-000003`).

Ensuite, le titulaire **demande un duplicata** depuis *Mes documents*. La demande arrive dans
**Demandes de documents** (« Duplicata du certificat d'inscription », « Duplicata d'attestation de
service fait – code du cours ») :

1. la marquer **prête** : le titulaire est prévenu et peut télécharger le duplicata, une fois ;
2. la demande passe d'elle-même à **remise** au téléchargement ;
3. le duplicata porte la mention **DUPLICATA**, sa date et le numéro de l'original suivi de `-D1`,
   `-D2`…

Un refus doit être motivé, comme pour toute demande. Depuis la gestion (*Documents*), la scolarité
peut toujours éditer un certificat ou une attestation : c'est l'original s'il n'a pas encore été
délivré, sinon un duplicata, enregistré de la même façon.

### Signature du DIC

Le certificat d'inscription et l'attestation de service fait sont signés par le **Directeur de
l'Ingénierie et de la Certification**. Dans **Administration › Plugins › Plugins locaux › URDFS ›
Signature du DIC** :

1. saisir le **nom du DIC** ;
2. déposer l'**image de la signature** (PNG à fond transparent, environ 600 × 250 pixels) et, si
   souhaité, celle du **cachet** ;
3. cocher **Signer les documents**, seulement avec l'accord écrit du DIC.

Sans ces réglages, les PDF gardent un emplacement vide, signé à la main. L'image de la signature n'est
jamais affichée en ligne : elle n'est lue que pour produire les PDF.

## Fin d'année

**Système › Archivage et conservation** :

- exporter les résultats de l'année (toutes les décisions de jury) pour l'archive de la scolarité ;
  les cours sont sauvegardés automatiquement chaque nuit ;
- les données closes depuis plus de 3 ans (justificatifs, demandes closes, alertes, places
  d'examen) sont supprimées chaque semaine : voir le [registre des traitements](../technique/rgpd-registre.md) ;
- les éléments de test (nom contenant « [TEST] ») se repèrent et se suppriment ici.

## Réglages de l'établissement

**Administration › Plugins › Plugins locaux › URDFS** :

| Réglage | Par défaut | Effet |
|---|---|---|
| Rappels de séance | 24,1 | Heures avant la séance où le rappel part |
| Délai de justification | 48 h | Durée pour déposer un justificatif après la séance |
| Seuils d'absences | 3 / 5 | Avertissement, puis alerte de l'équipe |
| Retards par absence | 3 | Nombre de retards qui comptent comme une absence |
| Réponses minimales | 5 | En dessous, les résultats d'évaluation d'un cours restent masqués |
| Compensation | non | Valide un semestre à 10/20 de moyenne même avec des UE non validées |
| Conservation | 3 ans | Délai avant suppression des données closes |
| Signataire du relevé, adresse | — | Imprimés sur le relevé de notes en PDF |

## Exploitation

La supervision, les sauvegardes, la messagerie et les mises à jour sont décrites dans `DEPLOIEMENT.md`
et dans [Scripts d'automatisation](../technique/scripts.md).
