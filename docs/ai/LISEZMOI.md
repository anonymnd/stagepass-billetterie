# LISEZMOI — Traces d'usage de l'IA

> **Modèle à compléter avant l'envoi.** Les passages entre crochets `[…]` sont à remplir par le candidat.
> Ce fichier est à placer à la racine de l'archive ZIP des traces.

## 1. Outils utilisés et à quoi

| Outil | Usage |
|---|---|
| **Claude Code** (application de bureau, agent de code, modèle Claude Opus) | Rédaction du cahier des charges et des diagrammes UML, code Symfony (entités, services, contrôleurs, templates), tests, configuration Docker et CI, documentation. Travail en session continue, fonctionnalité par fonctionnalité, avec revue de chaque étape. |
| [Autre outil éventuel] | [Usage] |

Mode de travail : je fixe l'objectif et les contraintes (sujet, stack imposée, bonnes pratiques Git), l'agent propose
et implémente sur une branche dédiée, **les tests, PHPStan et la CI décident** de la fusion dans `main`.
Les vérifications visuelles (plan de salle, billets PDF, tableau de bord) ont été faites dans un navigateur.

## 2. Contenu de l'archive

| Fichier / dossier | Contenu |
|---|---|
| `LISEZMOI.md` | Ce fichier |
| `sessions/` | Transcriptions complètes des sessions Claude Code (format JSONL, une ligne par message ou appel d'outil) |
| `[export-session.md]` | [Export lisible de la session principale, si produit] |
| `config/` | Fichiers de configuration de l'agent utilisés pendant le projet [CLAUDE.md, réglages] |

**Où trouver les traces Claude Code sous Windows :** `C:\Users\<utilisateur>\.claude\projects\`, un dossier par
projet, contenant un fichier `.jsonl` par session (dossier `C--Users-…-stagepass-billetterie` pour ce projet, plus
le dossier de l'espace de travail temporaire du tout début de la session).

**Avant l'envoi :** retirer toute donnée personnelle (adresse e-mail, nom de compte) et vérifier l'absence de secret.
Le projet n'utilise aucune clé d'API ; le seul mot de passe présent (`stagepass`) est celui des comptes de démonstration.

## 3. Trois enseignements

### Où l'IA m'a fait gagner du temps

Sur tout ce qui est **structurant mais répétitif** : squelette Symfony et outillage qualité (PHPUnit, PHPStan niveau 6,
PHP-CS-Fixer, GitHub Actions) en une étape, 14 entités avec leurs invariants, données de démonstration réalistes,
pile Docker complète, cahier des charges de 44 pages avec 16 diagrammes UML. Le gain le plus net : **les tests**.
Écrits en même temps que le code (144 au final, dont un vrai test de concurrence à deux connexions MySQL), ils ont
ensuite servi de filet pour chaque modification.

### Où l'IA s'est trompée

Erreurs réelles du code produit avec l'IA, toutes visibles dans l'historique Git :

| Erreur | Conséquence | Correctif |
|---|---|---|
| Horloge de test en UTC, PHP en Europe/Berlin, colonnes `DATETIME` sans fuseau | Une place **réservée** était relue comme expirée : un second client pouvait la prendre | `0d44d01` — un fuseau unique `Africa/Casablanca` pour tous les processus |
| Colonne `seat.accessible` | `ACCESSIBLE` est un mot réservé MySQL : l'insertion d'un siège échouait | `485c79e` — colonne renommée `is_accessible` |
| `wrapInTransaction()` de Doctrine | Ferme l'EntityManager à toute exception, y compris un refus normal (« place déjà prise ») | `bf6af40` — transactions explicites, règles vérifiées avant toute modification |
| API EasyAdmin d'une version antérieure (`MenuItem::linkToCrud`) | Le back-office ne compilait pas avec la version installée | Détecté par PHPStan avant le commit, corrigé avec l'API réelle |
| Script de fusion qui ne vérifiait pas le code de retour de la qualité | Une fusion dans `main` avec 2 erreurs PHPStan (`f9edc05`) : CI rouge | `3924813` — correctif sur une branche `fix/`, puis fusion conditionnée au succès de `composer qa` |
| Tarif réduit pré-sélectionné, débordement horizontal sur mobile | Problèmes d'ergonomie invisibles dans les tests | Détectés en navigateur, corrigés dans `67d7dcd` |

### Comment je l'ai repéré

1. **Tests d'intégration sur une vraie base de données** : le bug de fuseau et le mot réservé n'apparaissaient pas
   dans les tests unitaires (objets en mémoire), seulement quand les données passaient réellement par MySQL.
2. **PHPStan et la CI** : appels d'API inexistants et fusion fautive bloqués ou signalés automatiquement.
3. **Vérification en navigateur** de chaque écran avec les données de démonstration, y compris en largeur mobile.

**Leçon retenue :** ne pas juger le code de l'IA à sa lisibilité. Il « avait l'air juste » dans chacun de ces cas ;
seuls les tests, l'analyse statique et l'usage réel l'ont contredit. C'est pour cela que les règles critiques ont
été testées avant de construire l'interface.

## 4. Ce que j'ai décidé, refusé ou corrigé

[À compléter par le candidat : choix du sujet, arbitrages sur les « Questions à trancher », propositions de l'IA
acceptées ou refusées, points où vous avez demandé une autre approche.]
