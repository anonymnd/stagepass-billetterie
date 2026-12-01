# Data model

> Work in progress: this file is completed with the entities in level 1.
> The full UML class diagram is in [`docs/spec/img/class-diagram.png`](spec/img/class-diagram.png).

## Overview

The model separates four concerns:

| Area | Entities | Role |
|---|---|---|
| Venue | `Venue`, `Seat`, `SeatingLayout`, `Zone` | What physically exists, and reusable configurations of it. |
| Programme | `Event`, `Performance`, `TariffType`, `Price` | What is performed, when, and at what price. |
| Sales | `PerformanceSeat`, `Order`, `Ticket`, `Payment`, `Refund` | Who bought what; the seat inventory per performance. |
| Identity and integration | `User`, `SyncOutbox` | Accounts and roles; reliable delivery to Google Sheets. |

```mermaid
erDiagram
    VENUE ||--o{ SEAT : contains
    VENUE ||--o{ SEATING_LAYOUT : offers
    SEATING_LAYOUT ||--o{ ZONE : "is split into"
    ZONE }o--o{ SEAT : groups
    EVENT ||--|{ PERFORMANCE : "is played as"
    PERFORMANCE }o--|| SEATING_LAYOUT : uses
    PERFORMANCE ||--o{ PRICE : offers
    PRICE }o--|| ZONE : for
    PRICE }o--|| TARIFF_TYPE : for
    PERFORMANCE ||--o{ PERFORMANCE_SEAT : "has inventory"
    PERFORMANCE_SEAT }o--|| SEAT : "is"
    ORDER ||--|{ TICKET : contains
    TICKET }o--o| PERFORMANCE_SEAT : occupies
    ORDER ||--o{ PAYMENT : "is paid by"
    PAYMENT ||--o{ REFUND : "is refunded by"
    USER ||--o{ ORDER : places
```

## Key choice: the seat inventory

`PerformanceSeat` holds one row per seat and per performance, created when the performance is published.
Every hold and sale locks these rows inside a transaction, and a unique key `(performance_id, seat_id)` backs it up.
This is how a seat is never sold twice, even when the website and the box office sell at the same moment.
