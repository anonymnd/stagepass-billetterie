<div align="center">

# 🎭 StagePass

**Billetterie en ligne et guichet pour une salle de spectacle de 400 places**

![Symfony](https://img.shields.io/badge/Symfony-7.4_LTS-000000?logo=symfony&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-8-4479A1?logo=mysql&logoColor=white)
![Docker](https://img.shields.io/badge/Docker-Compose-2496ED?logo=docker&logoColor=white)
![CI](https://github.com/anonymnd/stagepass-billetterie/actions/workflows/ci.yaml/badge.svg)

*PFE Challenge EMC — **Sujet 1 : Billetterie d'une salle de spectacle***

</div>

---

## En bref

Une salle de 400 places vendait ses billets au guichet et par téléphone, sur papier : des places vendues deux fois et
aucune vision des recettes. **StagePass** est une billetterie unique, utilisée par le public (en ligne) et par le
guichet, avec **un seul inventaire de places** : une place ne peut être vendue qu'une fois, même quand deux personnes
cliquent au même instant.

```bash
git clone https://github.com/anonymnd/stagepass-billetterie.git
cd stagepass-billetterie
docker compose up -d          # puis http://localhost:8080 — mot de passe des comptes de démo : stagepass
```

Guide complet : **[INSTALL.md](INSTALL.md)** (prérequis, comptes de démo, visite guidée, dépannage).

## Niveaux atteints

| Niveau | Thème | Statut | Ce qui le prouve |
|---|---|---|---|
| 1 | Modéliser | ✅ | 14 entités, migrations, ~270 commandes de démo réalistes, back-office EasyAdmin |
| 2 | Faire respecter les règles | ✅ | Verrous de lignes MySQL, réservation temporaire, paiement, annulation et remboursement, test de concurrence réel |
| 3 | En faire un produit | ✅ | Comptes et rôles, plan de salle interactif, billets PDF avec QR code, guichet, contrôle à l'entrée, tableau de bord |
| 4 | S'ouvrir au monde | ✅ | Synchronisation Google Sheets asynchrone et idempotente (désactivée par défaut, voir [docs/GOOGLE_SHEETS.md](docs/GOOGLE_SHEETS.md)) |
| 5 | Livrer | ✅ | `docker compose up -d` installe tout ; la CI reconstruit et teste la pile complète à chaque push |

## Ce qui fonctionne

**Public et clients**
- Programme, page de représentation avec **plan de salle interactif** (accessible au clavier, utilisable sur mobile), zones debout.
- Réservation des places **10 minutes**, compte à rebours, paiement simulé (accepté, refusé, provision insuffisante).
- Billets **PDF**, un par page, avec **QR code** ; espace « Mes commandes » ; **annulation en libre-service** jusqu'à 48 h avant (remboursement à 100 %).

**Guichet** (`/guichet`)
- Vente sur le même plan et le même inventaire, espèces ou terminal, tarif groupe (10 billets minimum), rattachement à un compte client.
- **Contrôle à l'entrée** : un billet n'est accepté qu'une fois, pour sa représentation uniquement.

**Administration** (`/admin`)
- **Tableau de bord** : billets vendus, recettes nettes, remplissage par représentation et par zone, recettes par tarif et par canal.
- Événements, utilisateurs et rôles ; **publication** d'une représentation (génère son inventaire) ; **annulation** qui rembourse automatiquement tous les acheteurs.

**Règles métier garanties** (extraits, liste complète dans la [spécification](docs/spec/StagePass-Specification.pdf))
- Une place est vendue une seule fois par représentation, même en concurrence (`SELECT … FOR UPDATE` + clé unique + version).
- Le prix d'un billet vendu ne change jamais (prix copié à la vente).
- Un paiement refusé libère les places immédiatement ; une réservation expirée n'est jamais encaissée.
- Le total remboursé ne dépasse jamais le montant payé ; un billet utilisé n'est jamais remboursé.
- Invitations réservées aux administrateurs ; tarif groupe réservé au guichet.

## Ce qui reste à faire

- Envoi des billets et des notifications d'annulation **par e-mail** (les billets sont aujourd'hui téléchargés).
- Création d'une représentation et édition des plans de salle **depuis le back-office** (aujourd'hui par les données de démo).
- Lecteur de QR code par **caméra** au contrôle (aujourd'hui un lecteur « clavier » ou la saisie du code).
- Remboursement d'une représentation annulée en **tâche de fond** (aujourd'hui synchrone, suffisant pour 400 places).
- Connexion réelle à un projet Google Cloud : le code et les tests sont prêts, il manque une clé de compte de service.

## Architecture

```mermaid
flowchart LR
    Visitor([Client / guichetier / admin]) --> Web[nginx]
    Web --> App[Symfony 7.4<br/>PHP-FPM]
    App --> DB[(MySQL 8)]
    App -- message dans la même transaction --> Queue[(messenger_messages)]
    Queue --> Worker[Worker Messenger] --> Sheets[[Google Sheets API]]
    Scheduler[Scheduler] -- libère les réservations expirées --> DB
```

- **Monolithe Symfony en couches** : contrôleurs minces, règles dans les **entités** (invariants) et des **services**
  testables sans HTTP (`SeatHoldService`, `CheckoutService`, `RefundService`, `CancellationPolicy`…).
- **Inventaire par représentation** (`PerformanceSeat`) : toute la concurrence se joue sur ces lignes.
- **Ports et adaptateurs** pour l'extérieur : `PaymentGatewayInterface` (paiement simulé), `SpreadsheetClientInterface` (Google Sheets).
- **Outbox transactionnelle** : le message de synchronisation est écrit dans la transaction de la vente.

Détails : [docs/MODELE.md](docs/MODELE.md) (modèle de données) · [docs/DECISIONS.md](docs/DECISIONS.md) (journal daté des décisions,
réponses aux « Questions à trancher ») · [docs/spec/StagePass-Specification.pdf](docs/spec/StagePass-Specification.pdf) (cahier des charges, diagrammes UML).

## Qualité

| Outil | Résultat |
|---|---|
| PHPUnit | **144 tests** : unitaires (entités, politiques), intégration sur base réelle (dont un test de concurrence à deux connexions), fonctionnels HTTP |
| PHPStan | niveau 6, extensions Symfony et Doctrine, 0 erreur |
| PHP-CS-Fixer | `@Symfony` + `declare(strict_types=1)` partout |
| GitHub Actions | qualité + tests sur MySQL 8, puis construction et test de fumée de la pile Docker complète |

```bash
composer qa      # coding standard, PHPStan, PHPUnit
```

## Organisation du travail

- Une branche par fonctionnalité, fusionnée dans `main` avec `--no-ff` : l'historique se lit fonctionnalité par fonctionnalité.
- Messages de commit au format *Conventional Commits*, référencés aux exigences (`BR-01`, `FR-30`…) de la spécification.
- Aucune réécriture d'historique sur `main`.

## Stack

Symfony 7.4 LTS · PHP 8.3 (8.2+) · MySQL 8 · Doctrine ORM 3 et Migrations · Twig + AssetMapper (sans build front) ·
EasyAdmin · Messenger · dompdf + endroid/qr-code · Docker Compose (nginx, PHP-FPM, MySQL, worker, scheduler).

## Usage de l'IA

Ce projet a été développé avec l'assistance d'un agent de code IA (Claude Code). Chaque proposition a été relue,
testée et corrigée avant d'être commitée ; plusieurs erreurs de l'IA ont été détectées par les tests et la CI
(voir [docs/ai/LISEZMOI.md](docs/ai/LISEZMOI.md)). Les traces d'usage sont jointes au rendu.
