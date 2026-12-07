# Inscriptions : promotions et branchement du Hub

## Principe

Chaque niveau d'une formation de la maquette a sa **promotion** : une cohorte
Moodle reliée à **tous les cours de l'année** (méthode d'inscription
« Synchronisation des cohortes », rôle étudiant).

- Ajouter un étudiant à sa promotion l'inscrit à tous ses cours.
- L'en retirer le désinscrit de tous.

| Promotion | Identifiant (idnumber) | Cours |
|---|---|---|
| BUT 1 MLT 2026-2027 | `PROMO-2627-MLT-BUT1` | 42 |
| BUT 2 MLT 2026-2027 | `PROMO-2627-MLT-BUT2` | 45 |
| BUT 1 GIM 2026-2027 | `PROMO-2627-GIM-BUT1` | 36 |
| BUT 2 GIM 2026-2027 | `PROMO-2627-GIM-BUT2` | 34 |
| BUT 1 GB-BMB 2026-2027 | `PROMO-2627-GB-BMB-BUT1` | 45 |
| M1 MISRC 2026-2027 | `PROMO-2627-MISRC-M1` | 53 |
| L1 LDIA 2026-2027 | `PROMO-2627-LDIA-L1` | 33 |
| L2 LDIA 2026-2027 | `PROMO-2627-LDIA-L2` | 35 |
| L3 LDIA 2026-2027 | `PROMO-2627-LDIA-L3` | 12 |

Les promotions sont créées dans la catégorie de leur formation : le responsable
pédagogique et le technopédagogue les gèrent depuis **Classes / Cohortes**.
Elles se recréent avec `theme/urdfs/cli/setup_promotions.php` (idempotent).

## Branchement du Hub (à faire)

Le service `academics` ne gère aujourd'hui que le catalogue (départements,
programmes, cours). Quand il gérera les inscriptions administratives, il
remplira les promotions par les services web standard de Moodle :

| Besoin | Fonction Moodle |
|---|---|
| Trouver la promotion | `core_cohort_search_cohorts` (ou idnumber connu ci-dessus) |
| Trouver ou créer l'étudiant | `core_user_get_users_by_field` (champ `email`), `core_user_create_users` (auth `oauth2`) |
| Inscrire | `core_cohort_add_cohort_members` (`cohorttype` = idnumber, `usertype` = email) |
| Désinscrire | `core_cohort_delete_cohort_members` |

Prérequis côté Moodle (non activés à ce jour) :

1. activer les services web et le protocole REST ;
2. créer un service externe « URDFS Hub » limité à ces fonctions ;
3. créer un compte technique et son jeton, à ranger dans le `.env` du Hub
   (jamais dans le dépôt).

Les comptes étudiants sont créés à la première connexion par Keycloak : le
Hub peut aussi les créer à l'avance avec le même e-mail, pour que l'inscription
précède la première connexion.

## Relevé de notes

`/local/urdfs/releve.php` calcule les moyennes à partir des notes finales des
cours et de la maquette (`theme/urdfs/presets/maquettes/<année>.json`) :

- **moyenne d'UE** : EC pondérés par leur coefficient dans cette UE. Une
  ressource partagée (BUT) compte dans chacune de ses UE ;
- **moyenne de semestre** : UE pondérées par leurs crédits ;
- une UE est validée à 10/20, et ses crédits sont alors acquis.

Chaque étudiant voit son relevé. Le relevé des autres est réservé à qui a le
droit « voir toutes les notes » sur la formation : administration,
technopédagogue, responsable pédagogique.
