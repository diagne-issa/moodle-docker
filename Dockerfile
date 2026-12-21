FROM moodlehq/moodle-php-apache:8.3-bookworm

# Version Moodle FIGEE sur un tag git precis (pas une branche mouvante).
ARG MOODLE_BRANCH=v5.1.10

ENV COMPOSER_ALLOW_SUPERUSER=1

USER root

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        git \
        ca-certificates \
    && rm -rf /var/lib/apt/lists/*

RUN php -m | grep -i '^sodium$'

WORKDIR /var/www/html

RUN rm -rf /var/www/html/* \
    && git clone --branch ${MOODLE_BRANCH} --depth 1 https://github.com/moodle/moodle.git /var/www/html

# -----------------------------------------------------------------------------
# PLUGINS TIERS
#
# Installés ici, à la construction de l'image, et non depuis l'interface web.
# Trois raisons : l'installation est reproductible à l'identique chez tous les
# collègues, elle survit à toute reconstruction de l'image, et la version est
# figée sur une branche précise plutôt que de suivre une branche mouvante.
#
# Chaque plugin est cloné sans historique, puis son dossier .git est supprimé :
# il ne doit pas devenir un dépôt imbriqué dans le nôtre.
#
# Après ajout ou changement de version, il faut reconstruire l'image puis
# lancer la mise à jour Moodle, qui crée les tables du plugin :
#   docker compose build
#   docker compose up -d
#   docker compose exec -u www-data moodle php /var/www/html/admin/cli/upgrade.php --non-interactive
# -----------------------------------------------------------------------------

# Attendance : feuilles de présence par séance, export, auto-déclaration.
ARG ATTENDANCE_BRANCH=MOODLE_501_STABLE

RUN git clone --branch ${ATTENDANCE_BRANCH} --depth 1 \
        https://github.com/danmarsden/moodle-mod_attendance.git \
        /var/www/html/public/mod/attendance \
    && rm -rf /var/www/html/public/mod/attendance/.git

# Custom certificate : attestations de suivi personnalisables.
#
# Branche 5.0 volontairement, alors que nous sommes en 5.1 : ce plugin n'a pas
# publié de branche 5.1. Ce n'est pas gênant, car `$plugin->requires` déclare
# une version MINIMALE de Moodle. Une branche 5.0 s'installe donc sur 5.1.
# C'est l'inverse qui échouerait : MOODLE_502_STABLE exigerait Moodle 5.2.
ARG CUSTOMCERT_BRANCH=MOODLE_500_STABLE

RUN git clone --branch ${CUSTOMCERT_BRANCH} --depth 1 \
        https://github.com/mdjnelson/moodle-mod_customcert.git \
        /var/www/html/public/mod/customcert \
    && rm -rf /var/www/html/public/mod/customcert/.git

# Completion Progress : barre de progression de l'étudiant, vue d'ensemble des
# retards pour l'enseignant. Une seule branche publiée (Moodle 4.5 et plus).
ARG COMPLETION_PROGRESS_BRANCH=master

RUN git clone --branch ${COMPLETION_PROGRESS_BRANCH} --depth 1 \
        https://github.com/deraadt/moodle-block_completion_progress.git \
        /var/www/html/public/blocks/completion_progress \
    && rm -rf /var/www/html/public/blocks/completion_progress/.git

# Questionnaire : enquêtes, évaluation des enseignements. Branche 5.3 : elle
# exige Moodle 5.0 et annonce la prise en charge de 5.0 à 5.3.
ARG QUESTIONNAIRE_BRANCH=MOODLE_503_STABLE

RUN git clone --branch ${QUESTIONNAIRE_BRANCH} --depth 1 \
        https://github.com/PoetOS/moodle-mod_questionnaire.git \
        /var/www/html/public/mod/questionnaire \
    && rm -rf /var/www/html/public/mod/questionnaire/.git

# Scheduler : prise de rendez-vous sur créneaux (oraux, soutenances, tutorat).
# Branche main (version 5.2-r1, exige Moodle 4.5) : MOODLE_502_STABLE exigerait 5.2.
ARG SCHEDULER_BRANCH=main

RUN git clone --branch ${SCHEDULER_BRANCH} --depth 1 \
        https://github.com/bostelm/moodle-mod_scheduler.git \
        /var/www/html/public/mod/scheduler \
    && rm -rf /var/www/html/public/mod/scheduler/.git

# Checklist : listes de tâches à cocher, cochables automatiquement (Moodle 4.1 et plus).
ARG CHECKLIST_BRANCH=MOODLE_500_STABLE

RUN git clone --branch ${CHECKLIST_BRANCH} --depth 1 \
        https://github.com/davosmith/moodle-checklist.git \
        /var/www/html/public/mod/checklist \
    && rm -rf /var/www/html/public/mod/checklist/.git

# --- Lot 1 (novembre 2026) : pédagogie et exploitation ----------------------
# Compatibilité vérifiée sur le version.php de chaque branche : « requires »
# (version minimale) et « supported » (plage annoncée) couvrent Moodle 5.1.

# CodeRunner : exercices de programmation corrigés automatiquement. Le code
# des étudiants s'exécute dans le serveur Jobe (service « jobe » du compose).
RUN git clone --branch master --depth 1 \
        https://github.com/trampgeek/moodle-qtype_coderunner.git \
        /var/www/html/public/question/type/coderunner \
    && git clone --branch master --depth 1 \
        https://github.com/trampgeek/moodle-qbehaviour_adaptive_adapted_for_coderunner.git \
        /var/www/html/public/question/behaviour/adaptive_adapted_for_coderunner \
    && rm -rf /var/www/html/public/question/type/coderunner/.git \
        /var/www/html/public/question/behaviour/adaptive_adapted_for_coderunner/.git

# Types de questions : textes à trous (Gap fill) et mots à sélectionner (Word select).
RUN git clone --branch main --depth 1 \
        https://github.com/marcusgreen/moodle-qtype_gapfill.git \
        /var/www/html/public/question/type/gapfill \
    && git clone --branch main --depth 1 \
        https://github.com/marcusgreen/moodle-qtype_wordselect.git \
        /var/www/html/public/question/type/wordselect \
    && rm -rf /var/www/html/public/question/type/gapfill/.git /var/www/html/public/question/type/wordselect/.git

# Board : mur collaboratif de post-it (Moodle 4.5 à 5.3).
RUN git clone --branch MOODLE_405_STABLE --depth 1 \
        https://github.com/brickfield/moodle-mod_board.git \
        /var/www/html/public/mod/board \
    && rm -rf /var/www/html/public/mod/board/.git

# PDF Annotator : annotation et discussion collaboratives sur un PDF.
RUN git clone --branch main --depth 1 \
        https://github.com/rwthmoodle/moodle-mod_pdfannotator.git \
        /var/www/html/public/mod/pdfannotator \
    && rm -rf /var/www/html/public/mod/pdfannotator/.git

# Level Up! : points et niveaux d'expérience pour motiver les étudiants.
RUN git clone --branch master --depth 1 \
        https://github.com/FMCorz/moodle-block_xp.git \
        /var/www/html/public/blocks/xp \
    && rm -rf /var/www/html/public/blocks/xp/.git

# Merge user accounts : fusion de deux comptes d'une même personne.
RUN git clone --branch MOODLE_405_STABLE --depth 1 \
        https://github.com/jpahullo/moodle-tool_mergeusers.git \
        /var/www/html/public/admin/tool/mergeusers \
    && rm -rf /var/www/html/public/admin/tool/mergeusers/.git

# --- Lot 2 (novembre 2026) : intelligence artificielle -------------------------
# L'IA native de Moodle (fournisseur Ollama, placements éditeur et assistant
# de cours) est configurée par theme/urdfs/cli/setup_ia.php. Compatibilité
# vérifiée sur le version.php de chaque branche (Moodle 5.0 à 5.2/5.3).

# AI Text : questions à réponse rédigée, pré-corrigées par l'IA (via l'IA native
# de Moodle), avec ses deux comportements de question.
RUN git clone --branch main --depth 1 \
        https://github.com/marcusgreen/moodle-qtype_aitext.git \
        /var/www/html/public/question/type/aitext \
    && git clone --branch main --depth 1 \
        https://github.com/marcusgreen/moodle-qbehaviour_deferred_for_aitext.git \
        /var/www/html/public/question/behaviour/deferred_for_aitext \
    && git clone --branch main --depth 1 \
        https://github.com/marcusgreen/moodle-qbehaviour_immediate_for_aitext.git \
        /var/www/html/public/question/behaviour/immediate_for_aitext \
    && rm -rf /var/www/html/public/question/type/aitext/.git \
        /var/www/html/public/question/behaviour/deferred_for_aitext/.git \
        /var/www/html/public/question/behaviour/immediate_for_aitext/.git

# AI Manager (quotas par rôle, outils dont Ollama), Tiny AI (IA dans l'éditeur)
# et AI Chat (bloc de discussion avec l'IA dans les cours), par mebis (Bavière).
RUN git clone --branch main --depth 1 \
        https://github.com/mebis-lp/moodle-local_ai_manager.git \
        /var/www/html/public/local/ai_manager \
    && git clone --branch main --depth 1 \
        https://github.com/mebis-lp/moodle-tiny_ai.git \
        /var/www/html/public/lib/editor/tiny/plugins/ai \
    && git clone --branch main --depth 1 \
        https://github.com/mebis-lp/moodle-block_ai_chat.git \
        /var/www/html/public/blocks/ai_chat \
    && rm -rf /var/www/html/public/local/ai_manager/.git \
        /var/www/html/public/lib/editor/tiny/plugins/ai/.git /var/www/html/public/blocks/ai_chat/.git

# --- Visioconférence en attendant un serveur BigBlueButton dédié ------------
# Zoom (ncstate-delta, maintenu, v5.5) : réunions Zoom créées depuis le cours.
# Exige une application « Server-to-Server OAuth » Zoom (identifiants saisis par
# un administrateur dans les réglages du plugin).
RUN git clone --branch main --depth 1 \
        https://github.com/ncstate-delta/moodle-mod_zoom.git \
        /var/www/html/public/mod/zoom \
    && rm -rf /var/www/html/public/mod/zoom/.git

# Google Meet (ronefel, v2.1.1, juillet 2024) : salles Meet liées à Google
# Workspace. Testé sur Moodle 5.1 (installation, réglages, formulaire d'ajout).
# Exige un service OAuth 2 Google configuré dans Moodle (identifiants Google
# Cloud de l'université).
RUN git clone --branch master --depth 1 \
        https://github.com/ronefel/moodle-mod_googlemeet.git \
        /var/www/html/public/mod/googlemeet \
    && rm -rf /var/www/html/public/mod/googlemeet/.git

# Enrollment Application : candidature a un cours (texte, pieces jointes,
# places, liste d'attente), validee par l'enseignant (Moodle 4.1 a 5.3).
# Pas de depot public : le zip vient du Moodle Marketplace (telechargement
# avec un compte connecte) et est versionne dans plugins-zip/.
COPY plugins-zip/enrol_gapply_2026121700.zip /tmp/enrol_gapply.zip
RUN unzip -q /tmp/enrol_gapply.zip -d /tmp/enrol_gapply \
    && mv /tmp/enrol_gapply/gapply /var/www/html/public/enrol/gapply \
    && rm -rf /tmp/enrol_gapply /tmp/enrol_gapply.zip

RUN composer install --no-dev --classmap-authoritative --no-cache

RUN mkdir -p /var/www/moodledata \
    && chown -R www-data:www-data /var/www/moodledata \
    && chmod -R 775 /var/www/moodledata \
    && chown -R www-data:www-data /var/www/html

COPY php.ini /usr/local/etc/php/conf.d/custom.ini

EXPOSE 80

# We intentionally keep the container user as root here.
# Apache starts as root in order to bind to port 80, then drops privileges
# to the web server user defined by the base image, typically www-data.