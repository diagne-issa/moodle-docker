# Plateforme d'apprentissage de l'Université Rose Dieng France-Sénégal

Moodle 5.1.10 conteneurisé, entièrement re-habillé aux couleurs de l'URDFS, avec un espace de
travail par profil, une vitrine publique de l'offre de formation, une connexion unique par le Hub
URDFS et un modèle de permissions à moindre privilège.

| Repère | Valeur |
|---|---|
| Version de Moodle | **5.1.10**, figée |
| Adresse de développement | `https://moodle.urdfs.dev` |
| Emplacement | `urdfs-hub/integrations/moodle`, logiciel externe intégré au Hub |
| Connexion | Hub URDFS (Keycloak), voir [Connexion unique](technique/sso.md) |
| Profils | **6** : étudiant, enseignant, tuteur, responsable pédagogique, technopédagogue, administrateur |

## De quoi s'agit-il

Cette plateforme est une instance **Moodle 5.1.10** exécutée dans Docker et personnalisée pour
l'Université Rose Dieng France-Sénégal. L'objectif du projet est double : offrir un LMS complet et
fonctionnel, et le rendre visuellement méconnaissable d'un Moodle standard, avec une identité URDFS
de bout en bout, du formulaire de connexion aux tableaux de notes.

#### Identité visuelle
Charte marine + vert appliquée par un thème enfant, jamais par les réglages d'administration.
#### Un espace par profil
Étudiant, enseignant, tuteur, responsable pédagogique et technopédagogue voient chacun une navigation
et un tableau de bord dédiés.
#### Vitrine publique
Un visiteur non connecté découvre l'offre de formation, les programmes et les actualités.
#### Connexion unique
Un seul compte pour toutes les plateformes URDFS : la connexion passe par la page du Hub.
#### Sécurité réelle
Les restrictions passent par les *capabilities* Moodle, pas par du masquage CSS.

## Les trois principes du projet

1. **Tout vit dans le code.** Aucune personnalisation n'est faite via *Administration du site →
   Apparence*. Ces réglages sont stockés en base de données et disparaissent à la moindre
   réinstallation. Tout est dans `theme/urdfs/`, versionnable avec git.
2. **Thème enfant, pas de patch du cœur.** `theme_urdfs` hérite de `boost` et se contente de
   surcharger ce qui doit l'être. Les fichiers de Moodle ne sont jamais modifiés, ce qui rend les
   montées de version possibles.
3. **Sécurité par les permissions.** Masquer un bouton ne protège rien : un utilisateur peut
   toujours taper l'URL. Chaque restriction est donc doublée d'un *Prevent* sur la capability
   correspondante.

## Les profils

| Profil | Rôle Moodle | Périmètre |
|---|---|---|
| **Étudiant** | `student` | Ses cours, ses notes, son calendrier, ses messages. Rien d'autre. |
| **Enseignant** | `editingteacher` | Ses propres cours : contenus, activités, corrections, notes de ses étudiants. |
| **Tuteur** | `tuteur` | Accompagnement dans un cours : forums, correction et notation, suivi des étudiants. Ne modifie pas le cours. |
| **Responsable pédagogique** | `responsablepedagogique` | Suivi des formations qui lui sont confiées, attribué sur une catégorie. Consulte les notes sans les modifier. |
| **Technopédagogue** | `technopedagogue` | Pilotage pédagogique de toute la plateforme : cours, catégories, comptes, classes, rapports. <span class="badge no">Aucun accès technique</span> |
| **Super administrateur** | `siteadmin` | Tout, y compris les réglages serveur, les plugins et la sécurité. |

## Par où commencer

- **[Lancer la plateforme](demarrer/demarrage.md)** - les commandes du quotidien et le réflexe qui évite de perdre une heure.
- **[Créer une classe](utiliser/technopedagogue.md)** - cohorte, import CSV, cours, inscription automatique des étudiants.
- **[Quelque chose ne marche pas](reference/depannage.md)** - les pannes déjà rencontrées, leur cause réelle et leur correctif.

Le reste de la documentation est accessible dans le menu de gauche.

!!! note "Comment travailler sur le projet"

    Tout le projet vit dans un dépôt Git et s'exécute dans Docker : il fonctionne à l'identique sous
    **Windows, macOS et Linux**. Il est rangé dans le Hub URDFS, sous `integrations` ; toutes
    les commandes de cette documentation se lancent depuis ce dossier. Une seule règle : travailler
    dans le dossier **cloné et versionné**, jamais dans une copie manuelle, sans quoi les
    modifications ne sont ni prises en compte par Docker ni partagées avec l'équipe.

