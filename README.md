<div align="center">

# 🎭 StagePass

**Billetterie en ligne et guichet pour une salle de spectacle de 400 places**

![Symfony](https://img.shields.io/badge/Symfony-7.4-000000?logo=symfony&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-8-4479A1?logo=mysql&logoColor=white)
![Doctrine](https://img.shields.io/badge/Doctrine-ORM-FC6A31)
![Docker](https://img.shields.io/badge/Docker-Compose-2496ED?logo=docker&logoColor=white)
![Status](https://img.shields.io/badge/statut-en%20cours-orange)

*Projet réalisé dans le cadre du PFE Challenge EMC — Sujet 1 : Billetterie d'une salle de spectacle.*

</div>

---

## 📌 Le problème

Une salle de 400 places accueille concerts, pièces de théâtre et conférences.
Aujourd'hui, les billets se vendent au guichet et par téléphone, avec un suivi papier.

Conséquences :

- des **places vendues deux fois** ;
- **aucune vision** du remplissage ni des recettes ;
- aucun canal de vente en ligne.

## 🎯 La solution

**StagePass** est une billetterie unique, utilisée à la fois par le public (en ligne) et par le guichet (sur place).
Une seule source de vérité : chaque place n'existe qu'une fois par représentation, quel que soit le canal de vente.

| Pour qui | Ce que StagePass apporte |
|---|---|
| **Client** | Choisir ses places sur un plan de salle, payer, télécharger son billet avec QR code. |
| **Guichetier** | Vendre sur place avec le même plan, aux tarifs autorisés (réduit, groupe, invitation…). |
| **Administrateur** | Décrire la salle, programmer les événements, suivre ventes, recettes et remplissage. |
| **Direction** | Consulter les ventes dans une feuille Google Sheets mise à jour automatiquement. |

---

## 🧭 Périmètre fonctionnel

### Niveau 1 — Modéliser
- Description de la salle : places numérotées, regroupées en zones et catégories.
- Configurations de salle **réutilisables** d'un événement à l'autre.
- Événements avec une ou plusieurs **représentations**.
- Grilles de **tarifs** : plein, réduit, groupe, invitation.
- Migrations Doctrine, données de démonstration réalistes, back-office.

### Niveau 2 — Faire respecter les règles
- **Une place = une vente par représentation**, même quand deux clients achètent à la même seconde.
- **Réservation temporaire** d'une place pendant la finalisation de l'achat, avec expiration.
- **Annulation** de commande et **remboursement**.
- Tests automatisés sur chacune de ces règles, concurrence comprise.

### Niveau 3 — En faire un produit
- Comptes et rôles : `ROLE_CUSTOMER`, `ROLE_CASHIER`, `ROLE_ADMIN`.
- Parcours d'achat complet avec **plan de salle interactif**.
- **Billet PDF** téléchargeable avec QR code.
- **Tableau de bord** : remplissage par représentation et par zone, recettes par tarif.

### Niveau 4 — S'ouvrir au monde
- Synchronisation des ventes vers **Google Sheets** (API officielle, compte de service), sans intervention manuelle.

### Niveau 5 — Livrer
- `docker compose up` lance l'application complète : PHP/Symfony, serveur web, MySQL.
- Migrations et données de démonstration appliquées en une commande.
- Guide pas à pas dans `INSTALL.md`.

---

## 🏗️ Architecture envisagée

```mermaid
flowchart LR
    Client([Client web]) --> App
    Guichet([Guichetier]) --> App
    Admin([Administrateur]) --> App

    subgraph App[Application Symfony 7.4]
        UI[Twig + Stimulus/Turbo] --> Ctrl[Contrôleurs]
        Ctrl --> Svc[Services métier<br/>Réservation · Commande · Remboursement]
        Svc --> Repo[Repositories Doctrine]
        Svc --> Msg[Messenger<br/>tâches asynchrones]
    end

    Repo --> DB[(MySQL 8)]
    Msg --> Sheets[[Google Sheets API]]
```

**Principes directeurs**

- **Logique métier dans des services**, pas dans les contrôleurs : les règles se testent sans HTTP.
- **L'intégrité est garantie par la base**, pas seulement par le code : contrainte d'unicité `(représentation, place)` sur les billets et transactions MySQL. Un double achat simultané échoue proprement au lieu de créer un doublon.
- **Prix figé à la vente** : un billet conserve le prix payé, même si le tarif change ensuite.
- **Intégrations externes découplées** : la synchronisation Google Sheets passe par Symfony Messenger. Une panne de l'API ne bloque jamais une vente.

## 🗂️ Aperçu du domaine

Premier jet, affiné dans `docs/MODELE.md` au fil du projet.

```mermaid
erDiagram
    VENUE ||--o{ SEAT : contient
    VENUE ||--o{ LAYOUT : "propose"
    LAYOUT ||--o{ ZONE : "découpe en"
    ZONE ||--o{ SEAT : regroupe
    EVENT ||--|{ PERFORMANCE : "se joue en"
    PERFORMANCE }o--|| LAYOUT : utilise
    PERFORMANCE ||--o{ PRICE : "propose"
    ORDER ||--|{ TICKET : contient
    TICKET }o--|| SEAT : occupe
    TICKET }o--|| PERFORMANCE : "pour"
    USER ||--o{ ORDER : passe
```

---

## 🛠️ Stack technique

| Couche | Choix |
|---|---|
| Backend | Symfony 7.4, PHP 8.2+ |
| Base de données | MySQL 8, Doctrine ORM, Doctrine Migrations |
| Front | Twig, Stimulus, Turbo |
| Données de démo | DoctrineFixturesBundle |
| Tests | PHPUnit |
| Asynchrone | Symfony Messenger |
| Billets | Génération PDF + QR code |
| Intégration | Google Sheets API |
| Livraison | Docker Compose |

---

## 📁 Structure du dépôt

```text
stagepass-billetterie/
├── README.md          # Ce document
├── INSTALL.md         # Guide d'installation (niveau 5)
├── .env.example       # Variables nécessaires, sans secret
├── docs/
│   ├── MODELE.md      # Modèle de données et choix de conception
│   └── DECISIONS.md   # Journal daté des décisions et « Questions à trancher »
├── src/               # Code Symfony
├── migrations/        # Migrations Doctrine
└── tests/             # Tests automatisés
```

---

## 🚦 Avancement

| Niveau | Thème | Statut |
|---|---|---|
| 1 | Modéliser | ⏳ À venir |
| 2 | Faire respecter les règles | ⏳ À venir |
| 3 | En faire un produit | ⏳ À venir |
| 4 | S'ouvrir au monde | ⏳ À venir |
| 5 | Livrer | ⏳ À venir |

**Ce qui fonctionne :** rien encore. Le dépôt vient d'être créé.
**Prochaine étape :** squelette Symfony 7.4 et modèle de données.

---

## 🚀 Lancer le projet

Les instructions arrivent avec le niveau 5. Cible :

```bash
git clone https://github.com/anonymnd/stagepass-billetterie.git
cd stagepass-billetterie
docker compose up -d
```

---

## 🤖 Usage de l'IA

Ce projet est développé avec l'aide d'outils d'IA.
Chaque proposition est relue, testée et corrigée si besoin avant d'être commitée.
Les traces d'usage sont conservées pour être partagées avec le rendu.
