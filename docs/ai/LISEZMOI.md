# LISEZMOI — Traces d'usage de l'IA

## 1. Outils utilisés et à quoi

| Outil | Usage |
|---|---|
| **Claude Code** (application de bureau, agent de code, modèle Claude Opus) | Rédaction du cahier des charges et des diagrammes UML, code Symfony (entités, services, contrôleurs, templates), tests, configuration Docker et CI, documentation. Travail en session continue, fonctionnalité par fonctionnalité, avec revue de chaque étape. |

Mode de travail : je fixe l'objectif et les contraintes (sujet, stack imposée, bonnes pratiques Git), l'agent propose
et implémente sur une branche dédiée, **les tests, PHPStan et la CI décident** de la fusion dans `main`.
Les vérifications visuelles (plan de salle, billets PDF, tableau de bord) ont été faites dans un navigateur.

## 2. Contenu de l'archive

| Fichier / dossier | Contenu |
|---|---|
| `LISEZMOI.md` | Ce fichier |
| `sessions/session-principale.jsonl` | Transcription complète de la session Claude Code du projet, du sujet au rendu (format JSONL : une ligne par message, réflexion visible ou appel d'outil) |

**Où trouver les traces Claude Code sous Windows :** `C:\Users\<utilisateur>\.claude\projects\`, un dossier par
projet, contenant un fichier `.jsonl` par session (dossier `C--Users-…-stagepass-billetterie` pour ce projet, plus
le dossier de l'espace de travail temporaire du tout début de la session).

**Nettoyage effectué :** l'adresse e-mail et le prénom du candidat ont été remplacés par `[email retiré]` et
`[prénom retiré]` ; une recherche de clés d'API, jetons et clés privées n'a rien trouvé. Le projet n'utilise aucune
clé d'API ; le seul mot de passe présent (`stagepass`) est celui des comptes de démonstration.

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

- **Le sujet :** j'ai choisi le sujet 1 parmi les quatre, sur la recommandation argumentée de l'agent (règle de
  concurrence prouvable par les tests), après lecture des quatre énoncés.
- **La méthode avant le code :** j'ai exigé un cahier des charges complet en PDF (page de garde, sommaires, vrais
  diagrammes UML) avant toute ligne de code, puis un travail fonctionnalité par fonctionnalité, une branche par
  fonctionnalité, des commits explicites et les bonnes pratiques d'ingénierie.
- **L'attribution des commits :** j'ai refusé que l'IA apparaisse comme co-auteur des commits (consigne de mes
  enseignants). L'usage de l'IA est déclaré dans le README, la note conceptuelle et cette archive.
- **Les arbitrages quand l'environnement bloquait :** Docker ne démarrait pas sur ma machine (hyperviseur Windows
  désactivé). J'ai décidé de continuer sur le niveau 2 plutôt que d'attendre, puis j'ai fait corriger Docker pour
  valider le niveau 5 sur une vraie installation.
- **Ce que j'ai laissé à l'IA :** une règle métier (`Performance::isOnSale`) m'était proposée en exercice ; j'ai
  préféré avancer et l'agent l'a implémentée, avec la décision documentée (`SOLD_OUT` reste en vente).
- **Ce qui a été corrigé suite aux vérifications :** les erreurs du tableau ci-dessus, et à chaque fois une fusion
  dans `main` seulement après des tests verts — règle renforcée après la fusion fautive `f9edc05`.
