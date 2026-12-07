# Documentation Plateforme LMS URDFS (Moodle)

Documentation de la plateforme d'apprentissage Moodle de l'Université Rose Dieng France-Sénégal.
C'est un site **MkDocs Material** propre au projet Moodle, avec le même thème, les mêmes
polices et le même `custom.css` que la documentation du Hub.

## Lancer la documentation

Depuis la racine du projet, avec Docker (rien à installer) :

```bash
docker run --rm -d --name urdfs-moodle-docs -p 8011:8000 \
  -v "$PWD/docs:/docs" squidfunk/mkdocs-material:9.7.0 \
  serve --dev-addr=0.0.0.0:8000 --livereload
```

Puis ouvrir <http://localhost:8011>. La page se recharge à chaque modification d'un fichier
Markdown. Pour arrêter : `docker stop urdfs-moodle-docs`.

## Vérifier avant de livrer

```bash
docker run --rm -v "$PWD/docs:/docs" squidfunk/mkdocs-material:9.7.0 build --strict -d /tmp/site
```

`--strict` fait échouer la compilation au moindre lien cassé.

## Organisation

```text
docs/
├── mkdocs.yml        Configuration et navigation
└── docs/
    ├── index.md      Accueil
    ├── demarrer/     Lancer la plateforme
    ├── technique/    Architecture, thème, rôles, scripts, connexion unique, relevé de notes
    ├── utiliser/     Modes d'emploi par profil
    ├── reference/    Planning, décisions, dépannage, reste à faire
    └── assets/       Styles (custom.css du Hub + moodle.css), logos, Mermaid
```

`assets/css/custom.css`, `assets/js/mermaid-init.js` et les logos sont des copies de ceux de la
documentation du Hub : en cas de changement de charte, les recopier ici.
