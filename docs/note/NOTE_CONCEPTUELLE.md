# Note conceptuelle — StagePass

*PFE Challenge EMC · Sujet 1 : billetterie d'une salle de spectacle · [Nom du candidat]*

## Pourquoi ce sujet

La billetterie concentre un vrai problème d'ingénierie : **une place ne doit être vendue qu'une fois, même quand le
site et le guichet vendent au même instant**. C'est une règle que l'on peut prouver par des tests, pas seulement
afficher. Le sujet couvre aussi tout le cycle d'un produit : paiement, annulation, remboursement, tableau de bord.

## Comprendre et découper le besoin

J'ai d'abord écrit un **cahier des charges** (exigences FR, règles BR, cas d'utilisation, diagrammes UML), puis
réparti le travail par niveau. Chaque ambiguïté a été tranchée et datée dans `docs/DECISIONS.md` : prix figé à la
vente, réservation de 10 minutes, remboursement à 100 % jusqu'à 48 h avant, invitations réservées à l'administrateur.

## Grands choix de conception

- **Un inventaire par représentation** (`PerformanceSeat`) : toute la concurrence se joue sur ces lignes, verrouillées
  par `SELECT … FOR UPDATE`, avec une clé unique et une version en défense en profondeur.
- **Des entités riches** qui protègent leurs invariants, et des **services** testables sans HTTP ; l'horloge est
  injectée pour tester les expirations sans attendre.
- **Ports et adaptateurs** pour l'extérieur (paiement simulé, Google Sheets) et une **outbox transactionnelle** :
  le message de synchronisation n'existe que si la vente est validée ; Google en panne ne bloque jamais une vente.
- **Un seul chemin de vente** : le guichet réutilise les services du site, donc les mêmes règles testées.

## Ordre d'avancement

Spécification → squelette et outillage qualité (CI, PHPStan, tests) → **modèle de données** → **règles critiques et
tests de concurrence** → interface (plan de salle, paiement, billets, guichet, tableau de bord) → Google Sheets →
Docker. Le cœur métier d'abord, parce que l'interface n'a de valeur que si les règles sont prouvées. Chaque
fonctionnalité a sa branche, fusionnée dans `main` seulement quand la CI est verte.

## La place de l'IA

J'ai utilisé un agent de code (Claude Code) comme **binôme** : il propose, je décide, je relis, et les tests
tranchent. Il m'a fait gagner du temps sur le code répétitif, la configuration et la documentation. Il s'est aussi
trompé : un fuseau horaire incohérent qui rendait une place réservée de nouveau vendable, un nom de colonne réservé
en MySQL, une API EasyAdmin d'une version antérieure. **Ces erreurs ont été détectées par les tests d'intégration,
PHPStan et la CI**, pas par relecture seule : c'est pourquoi les tests ont été écrits avant l'interface.

## Avec une semaine de plus

Envoi des billets par e-mail, création des représentations et édition des plans depuis le back-office, contrôle des
billets par caméra, remboursements massifs en tâche de fond, tests de bout en bout dans un navigateur et
connexion à un vrai prestataire de paiement marocain derrière l'interface existante.
