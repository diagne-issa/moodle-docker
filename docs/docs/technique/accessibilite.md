# Accessibilité

Audit de la plateforme au 23 décembre 2026, corrections faites et suite à donner. Référence : WCAG 2.1,
niveau AA (celui que vise le RGAA).

## Méthode

1. **Contrôle automatique du HTML** de 18 pages, par profil, connecté(e) avec un vrai compte :

    | Profil | Pages |
    |---|---|
    | Visiteur | Connexion |
    | Étudiant(e) | Tableau de bord, Mes cours, Semaine, Mes examens, Demandes, Cours, Profil |
    | Enseignant(e) | Tableau de bord, Ma séance, Fiche de vacations, Mes classes |
    | Administration | Tableau de bord, Jury, Statistiques, Contrôle qualité |

    Règles vérifiées : langue et titre de la page, texte alternatif des images, nom des liens et des
    boutons, étiquette des champs de formulaire, identifiants en double, hiérarchie des titres.

2. **Contrastes** de la charte, calculés selon la formule WCAG (seuil 4,5:1 pour le texte courant).

## Résultats

### Ce qui est conforme

- Langue (`lang="fr"`) et titre sur toutes les pages.
- Images avec texte alternatif, champs de formulaire étiquetés, aucun identifiant en double, sur toutes
  les pages du thème.
- Contrastes :

    | Couleurs | Rapport | Seuil 4,5 |
    |---|---|---|
    | Marine `#143876` sur blanc | 11,3 | conforme |
    | Vert `#06843C` sur blanc | 4,8 | conforme |
    | Texte discret `#64748B` sur blanc | 4,8 | conforme |
    | Libellés du menu (blanc à 55 %) sur `#0F2B5C` | 5,2 | conforme |
    | Liens du menu (blanc à 88 %) sur `#0F2B5C` | 11,0 | conforme |

### Corrigé pendant l'audit

| Problème | Où | Correction |
|---|---|---|
| Lien « retour » du tiroir de messagerie sans nom (icône seule) | Toutes les pages (Moodle) | Nom « Retour » ajouté par le thème (`core_renderer::standard_end_of_body_html`) |
| Filtre « formation » sans étiquette | Contrôle qualité | Étiquette ajoutée (`aria-label`) |

### Reste à faire

| Problème | Gravité | Piste |
|---|---|---|
| Saut de niveau de titre (`h1` puis `h3`) sur les pages du thème | Faible (bonne pratique, pas un critère bloquant) | Passer les titres de cartes en `h2` avec le style actuel, page par page, en vérifiant les styles |
| Navigation au clavier et lecteur d'écran non testés à la main | À vérifier | Parcours complet au clavier (Tab, Entrée, Échap) et avec NVDA sur les parcours étudiant et enseignant |
| Zoom à 200 % et affichage mobile | À vérifier | Contrôler les tableaux larges (emploi du temps, jury, notes) |

## Contenus des cours : vidéos et images

C'est le point le plus important pour les étudiant(e)s, et il dépend des enseignant(e)s.

- **Sous-titres** : une vidéo insérée avec le bouton multimédia de l'éditeur accepte une piste
  `.vtt` (onglet *Sous-titres*). Le lecteur de Moodle l'affiche. Un fichier `.vtt` se produit avec
  l'outil de sous-titrage de YouTube Studio, ou avec un logiciel comme Subtitle Edit.
- **Textes alternatifs** : la description d'une image se remplit dans l'éditeur ; cocher « image
  décorative » seulement si elle n'apporte rien au contenu.
- **Contrôle** : le critère *Accessibilité* du contrôle qualité des cours compte automatiquement les
  vidéos sans sous-titres (vidéos intégrées sans piste, vidéos déposées comme fichier) et les images
  sans texte alternatif (`local_urdfs\qualite::indice_accessibilite`).

!!! note "Vidéo déposée comme ressource Fichier"

    Une vidéo déposée comme simple fichier se lit sans sous-titres possibles. Pour les ajouter,
    l'insérer plutôt dans une page ou une étiquette avec le bouton multimédia.

## Outils déjà présents dans Moodle

- **Vérificateur d'accessibilité de l'éditeur** (TinyMCE) : bouton dans la barre d'outils, signale
  les problèmes d'un texte avant l'enregistrement.
- **Boîte à outils Brickfield** (`tool_brickfield`) : analyse de tous les cours, activée mais pas encore
  utilisée. Son analyse complète demande une inscription gratuite auprès de Brickfield, à décider.
