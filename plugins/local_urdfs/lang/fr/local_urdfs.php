<?php
/**
 * Textes en français.
 *
 * @package    local_urdfs
 */
defined('MOODLE_INTERNAL') || die();

$string['pluginname'] = 'Outils URDFS';
$string['messageprovider:reclamation'] = 'Réclamations (notes, services)';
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
