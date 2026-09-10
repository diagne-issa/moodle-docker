---
icon: material/clipboard-account
---

<div class="page-head" markdown="1">
<p class="crumb">Utiliser · 10</p>

# Guide du responsable pédagogique

Le responsable pédagogique assure le suivi opérationnel d'une ou plusieurs formations. Il observe,
alerte et rend compte. Il ne construit pas les cours et ne modifie pas les notes.
</div>

## Son espace

À la connexion, il arrive sur un tableau de bord centré sur son périmètre : formations suivies, cours
concernés, étudiants inscrits, et un accès direct à chacune de ses formations.

| Groupe de menu | Contient |
|---|---|
| Pilotage | Tableau de bord |
| Suivi pédagogique | Mes formations, Tous les cours |
| Organisation | Calendrier, Messages |

<div class="note" markdown="1">
<b>Son périmètre est structurel, pas cosmétique</b>
Le rôle est attribué sur une **catégorie**, jamais au niveau du site. Il ne voit donc que les
formations qui lui sont confiées, y compris en saisissant l'adresse d'un autre cours. Voir
[Rôles & permissions](../technique/roles.md#le-role-responsable-pedagogique).
</div>

## Plusieurs formations à la fois

C'est le cas courant. Le périmètre se règle par le niveau auquel le rôle lui est attribué.

| Situation | Conséquence |
|---|---|
| Attribué sur un **cycle** ou un **niveau** | Il suit toutes les formations qu'il contient, y compris celles créées plus tard |
| Attribué sur **deux formations** distinctes | Deux attributions, les périmètres s'additionnent |
| Attribué sur une **année** | Il ne suit que cette promotion |

Ses formations apparaissent dans *Mes formations* et sur son tableau de bord.

## Suivre les classes et les étudiants

<ol class="steps" markdown="1">
<li markdown="1"><b>Ouvrir une formation</b>
*Mes formations*, puis la catégorie voulue. Les cours de la formation s'affichent.</li>
<li markdown="1"><b>Consulter les participants d'un cours</b>
Dans le cours, *Participants*. La colonne des méthodes d'inscription indique si l'étudiant vient de
la cohorte de sa classe ou d'une inscription manuelle.</li>
<li markdown="1"><b>Voir la composition d'une promotion</b>
Les cohortes sont consultables : elles donnent la liste complète de la classe, indépendamment des
cours.</li>
</ol>

## Suivre la progression et l'assiduité

Les indicateurs se consultent cours par cours, depuis le cours concerné.

| Ce qu'on cherche | Où le trouver |
|---|---|
| Qui a terminé quoi | *Rapports → Achèvement d'activité* |
| Qui ne s'est pas connecté | *Rapports → Participation* |
| Détail des accès | *Rapports → Journaux d'activité* |
| Présences et absences | Activité **Présence** → onglet *Rapport* |
| Notes de la classe | *Notes* → rapport de l'évaluateur |

<div class="tip" markdown="1">
<b>Repérer les étudiants en difficulté</b>
Deux signaux se recoupent utilement : le rapport de **participation**, qui montre qui n'a rien
consulté depuis plusieurs jours, et le rapport d'**assiduité**, qui montre les absences répétées. Un
étudiant présent dans les deux listes mérite une prise de contact avant l'évaluation.
</div>

## Établir un bilan de formation

<ol class="steps" markdown="1">
<li markdown="1"><b>Exporter les notes</b>
Dans le cours, *Notes → Exporter*. Les formats tableur, texte et XML sont disponibles.</li>
<li markdown="1"><b>Exporter l'assiduité</b>
Activité **Présence** → *Rapport* → export en tableur.</li>
<li markdown="1"><b>Consolider</b>
Les exports se regroupent hors de Moodle, par cours puis par promotion.</li>
</ol>

## Communiquer

| Besoin | Moyen |
|---|---|
| Écrire à un étudiant ou à un enseignant | *Messages* |
| Informer toute une classe | *Participants* → sélectionner → **Envoyer un message** |
| Publier une information durable dans un cours | Forum **Annonces** |

## Ce que le responsable pédagogique ne peut pas faire

Et c'est volontaire :

- **Modifier une note.** Il consulte le carnet de notes, aucun champ n'y est modifiable. La
  correction reste la responsabilité de l'enseignant.
- Créer, modifier ou supprimer un cours
- Créer des comptes utilisateurs ou importer des listes
- Attribuer des rôles
- Accéder aux réglages du site

<div class="note" markdown="1">
<b>Distinguer du technopédagogue</b>
Le technopédagogue pilote la plateforme entière et construit l'offre de formation. Le responsable
pédagogique suit ce qui s'y passe, sur son périmètre. Le tableau comparatif complet figure dans
[Rôles & permissions](../technique/roles.md#le-role-responsable-pedagogique).
</div>
