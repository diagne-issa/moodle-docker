"""Licence en Data & Intelligence Artificielle : maquette 2026-2027.

Retranscrite à la main depuis « MAQUETTE DE PROGRAMME LDIA V0 » (PDF, tableau
non exploitable automatiquement). Par UE : (code, intitulé, crédits, EC) ; par EC :
(code, intitulé, CM, TD, TP, TPE, volume total). Le stage de S6 : CM = 'stage'.
"""

LDIA_NAME = 'Licence professionnelle Data & IA'
LDIA_RENAME = 'Licence en Data & Intelligence Artificielle'

LDIA = {
    ('L1', 'S1'): [
        ('DIA0111', 'Bases de données & Réglementation', 8, [
            ('DIA01111', 'Système de Gestion de Base de Données (SGBD)', 6, 4, 4, 6, 20),
            ('DIA01112', 'Conception de Base de Données I', 18, 12, 12, 18, 60),
            ('DIA01113', 'Réglementation I', 6, 4, 4, 6, 20),
            ('DIA01114', 'Administration de Base de Données I', 18, 12, 12, 18, 60)]),
        ('DIA0112', 'Programmation', 10, [
            ('DIA01121', 'Algorithme et structure de données I', 12, 8, 8, 12, 40),
            ('DIA01122', 'Programmation C et gestion mémoire I', 18, 12, 12, 18, 60),
            ('DIA01123', 'Programmation Python I', 18, 12, 12, 18, 60),
            ('DIA01124', 'Développement Web I', 12, 8, 8, 12, 40)]),
        ('DIA0113', 'Informatique', 4, [
            ('DIA01131', 'Architecture et fondamentaux numériques I', 6, 4, 4, 6, 20),
            ('DIA01132', 'Système Windows et Outils de Commandes', 12, 8, 8, 12, 40),
            ('DIA01133', 'Contrôle de Version avec Git', 6, 4, 4, 6, 20)]),
        ('DIA0114', 'Mathématiques & Statistiques', 4, [
            ('DIA01141', 'Analyse et Algèbre Linéaire avec Numpy I', 12, 8, 8, 12, 40),
            ('DIA01142', 'Statistiques et Probabilités I', 12, 8, 8, 12, 40)]),
        ('DIA0115', 'Communication', 2, [
            ('DIA01151', "Techniques d'Expression et de Communication I", 6, 4, 4, 6, 20),
            ('DIA01152', 'Anglais I', 6, 4, 4, 6, 20)]),
        ('DIA0116', 'Management & Entrepreneuriat', 1, [
            ('DIA01161', 'Développement Personnel et Leadership I', 6, 4, 4, 6, 20)]),
        ('DIA0117', 'Projet Tutoré', 1, [
            ('DIA01171', 'Open Data Camp I', None, 5, 5, 10, 20)]),
    ],
    ('L1', 'S2'): [
        ('DIA0121', 'Production jeu de données exploitables', 3, [
            ('DIA01211', 'Collecte de Données, APIs & Web Scraping', 12, 8, 8, 12, 40),
            ('DIA01212', 'Introduction au NoSQL (MongoDB)', 6, 4, 4, 6, 20)]),
        ('DIA0122', 'Bases de données & Réglementation', 4, [
            ('DIA01221', 'Conception de Base de Données II', 12, 8, 8, 12, 40),
            ('DIA01222', 'Administration de Base de Données II', 12, 8, 8, 12, 40)]),
        ('DIA0123', 'Programmation', 5, [
            ('DIA01231', 'Programmation Python II', 12, 8, 8, 12, 40),
            ('DIA01232', 'Algorithme et structure de données II', 12, 8, 8, 12, 40),
            ('DIA01233', 'Développement Web Backend avec FastAPI', 6, 4, 4, 6, 20)]),
        ('DIA0124', 'Informatique', 5, [
            ('DIA01241', 'Outils Bureautiques I (Word & Excel)', 6, 4, 4, 6, 20),
            ('DIA01242', "Systèmes d'exploitation Linux et Outils de Commandes", 18, 12, 12, 18, 60),
            ('DIA01243', 'Contrôle de Version Avancé avec Git (CI/CD)', 6, 4, 4, 6, 20)]),
        ('DIA0125', 'Mathématiques & Statistiques', 10, [
            ('DIA01251', 'Analyse et Algèbre Linéaire avec Numpy II', 18, 12, 12, 18, 60),
            ('DIA01252', "Optimisation pour la Data et l'IA", 24, 16, 16, 24, 80),
            ('DIA01253', 'Statistiques et Probabilités II', 18, 12, 12, 18, 60)]),
        ('DIA0126', 'Communication', 1, [
            ('DIA01261', 'Anglais II', 6, 4, 4, 6, 20)]),
        ('DIA0127', 'Management & Entrepreneuriat', 1, [
            ('DIA01271', "Introduction au management de l'innovation I", 6, 4, 4, 6, 20)]),
        ('DIA0128', 'Projet Tutoré', 1, [
            ('DIA01281', 'Open Data Camp II', None, 5, 5, 10, 20)]),
    ],
    ('L2', 'S3'): [
        ('DIA0231', 'Construction de pipeline de données', 9, [
            ('DIA02311', 'Architecture Data & ETL Classiques (Talend/SSIS)', 12, 8, 8, 12, 40),
            ('DIA02312', 'Traitement Big Data Distribué (Apache Spark)', 18, 12, 12, 18, 60),
            ('DIA02313', 'Ingestion & Orchestration (NiFi & Airflow)', 12, 8, 8, 12, 40),
            ('DIA02314', 'Indexation & Destinations (ElasticSearch/SQL)', 12, 8, 8, 12, 40)]),
        ('DIA0232', 'Production jeu de données exploitables', 3, [
            ('DIA02321', 'Analyse Exploratoire (EDA) & Visualisation', 12, 8, 8, 12, 40),
            ('DIA02322', 'Nettoyage de Données (Data Cleaning)', 6, 4, 4, 6, 20)]),
        ('DIA0233', 'Bases de données & Réglementation', 4, [
            ('DIA02331', 'Conception de Base de Données III', 6, 4, 4, 6, 20),
            ('DIA02332', 'Réglementation II', 6, 4, 4, 6, 20),
            ('DIA02333', 'Administration de Base de Données III', 12, 8, 8, 12, 40)]),
        ('DIA0234', 'Programmation', 6, [
            ('DIA02341', 'Programmation Fonctionnelle avec Scala', 12, 8, 8, 12, 40),
            ('DIA02342', 'Algorithmique Avancée & Théorie des Graphes', 12, 8, 8, 12, 40),
            ('DIA02343', 'Haute Performance : Optimisation Python & C', 12, 8, 8, 12, 40)]),
        ('DIA0235', 'Informatique', 3, [
            ('DIA02351', 'Linux Avancé & Scripting Bash', 12, 8, 8, 12, 40),
            ('DIA02352', "Gestion d'Environnements & Conteneurisation (Docker/Poetry)", 6, 4, 4, 6, 20)]),
        ('DIA0236', 'Mathématiques & Statistiques', 3, [
            ('DIA02361', 'Modélisation Statistique & Inférence (ANOVA/Régression)', 12, 8, 8, 12, 40),
            ('DIA02362', 'Mathématiques pour le Deep Learning', 6, 4, 4, 6, 20)]),
        ('DIA0237', 'Communication', 1, [
            ('DIA02371', "Techniques d'Expression et de Communication II", 6, 4, 4, 6, 20)]),
        ('DIA0238', 'Projet Tutoré', 1, [
            ('DIA02381', 'Open Data Camp III', None, 5, 5, 10, 20)]),
    ],
    ('L2', 'S4'): [
        ('DIA0241', 'Machine Learning', 9, [
            ('DIA02411', 'Apprentissage Supervisé : Algorithmes Fondamentaux', 12, 8, 8, 12, 40),
            ('DIA02412', 'ML Avancé : Non-Supervisé, Ensemblistes & Time Series', 18, 12, 12, 18, 60),
            ('DIA02413', 'Deep Learning : NLP & Architectures Transformers', 12, 8, 8, 12, 40),
            ('DIA02414', 'Model Engineering & Introduction au MLOps', 12, 8, 8, 12, 40)]),
        ('DIA0242', 'Reporting', 4, [
            ('DIA02421', 'Business Intelligence & Data Storytelling (Power BI)', 12, 8, 8, 12, 40),
            ('DIA02422', 'Dashboards Full Stack : React, Tailwind & Python', 12, 8, 8, 12, 40)]),
        ('DIA0243', 'Construction de pipeline de données', 8, [
            ('DIA02431', 'Streaming & Ingestion Temps Réel (Kafka/Spark Streaming)', 18, 12, 12, 18, 60),
            ('DIA02432', 'Ecosystème Hadoop & NoSQL Columnar (Hive/HBase)', 12, 8, 8, 12, 40),
            ('DIA02433', 'Modern Data Stack & Transformation (dbt/Cloud DW)', 12, 8, 8, 12, 40),
            ('DIA02434', "Stratégies d'Intégration & Qualité (Sqoop/Mapping)", 6, 4, 4, 6, 20)]),
        ('DIA0244', 'Bases de données & Réglementation', 2, [
            ('DIA02441', 'Conception de Base de Données IV', 6, 4, 4, 6, 20),
            ('DIA02442', 'Administration de Base de Données IV', 6, 4, 4, 6, 20)]),
        ('DIA0245', 'Programmation', 4, [
            ('DIA02451', 'Développement Web avec Django & DRF', 12, 8, 8, 12, 40),
            ('DIA02452', 'Architecture Frontend avec React', 12, 8, 8, 12, 40)]),
        ('DIA0246', 'Communication', 2, [
            ('DIA02461', 'Techniques de Présentation & Design Visuel (Canva/PPT)', 6, 4, 4, 6, 20),
            ('DIA02462', 'Anglais III', 6, 4, 4, 6, 20)]),
        ('DIA0247', 'Projet Tutoré', 1, [
            ('DIA02471', 'Open Data Camp IV', None, 5, 5, 10, 20)]),
    ],
    ('L3', 'S5'): [
        ('DIA0351', 'Machine Learning', 23, [
            ('DIA03511', "Computer Vision : CNN & Détection d'Objets", 30, 20, 20, 30, 100),
            ('DIA03512', 'Advanced MLOps : Kubernetes, Monitoring & CI/CD', 30, 20, 20, 30, 100),
            ('DIA03513', 'IA Générative Avancée : Fine-tuning & LLM Agents', 24, 16, 16, 24, 80),
            ('DIA03514', 'Apprentissage Distribué & Big Data (Spark ML)', 18, 12, 12, 18, 60),
            ('DIA03515', 'IA Explicable (XAI), Éthique & Gouvernance des Modèles', 18, 12, 12, 18, 60),
            ('DIA03516', 'Apprentissage par Renforcement & Systèmes Autonomes', 18, 12, 12, 18, 60)]),
        ('DIA0352', 'Reporting', 4, [
            ('DIA03521', 'Rédaction Technique & Scientifique (LaTeX / Markdown)', 12, 8, 8, 12, 40),
            ('DIA03522', 'Dashboarding MLOps & Visualisation Temps Réel', 12, 8, 8, 12, 40)]),
        ('DIA0353', 'Management & Entrepreneuriat', 2, [
            ('DIA03531', "Introduction au management de l'innovation II", 6, 4, 4, 6, 20),
            ('DIA03532', "Financement de l'Innovation & Venture Capital", 6, 4, 4, 6, 20)]),
        ('DIA0354', 'Projet Tutoré', 1, [
            ('DIA03541', 'Open Data Camp V', None, 5, 5, 10, 20)]),
    ],
    ('L3', 'S6'): [
        ('DIA0361', "Stage d'application en entreprise", 30, [
            ('DIA03611', "Stage d'application en entreprise et présentation projet professionnel",
             'stage', None, None, None, 600)]),
    ],
}
