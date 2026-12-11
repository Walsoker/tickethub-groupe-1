# Changelog

Toutes les évolutions notables du contrat de l'API TicketHub sont consignées ici.

## v2 — 2026-12-11

### Ajouté

- `GET /api/v2/events` et `GET /api/v2/events/{event}` : le catalogue en version 2.
  - Mêmes filtres, tri, recherche, pagination et format d'erreur que la v1.
  - Seul le format des prix change.

### Changement cassant : format des prix

En v2, chaque prix est un objet `{ amount, currency }` :

- `amount` est un **entier** exprimé dans la plus petite unité de la devise (norme ISO 4217) : le centime pour l'euro, le franc pour le XOF, qui n'a pas de sous-unité.
- `currency` est le code ISO 4217 de la devise (`XOF`).

Le changement concerne `price_from` dans la liste et `ticket_categories[].price` dans le détail :

| Champ                     | v1                        | v2                                             |
|---------------------------|---------------------------|------------------------------------------------|
| `price_from` (liste)      | `15000` (nombre ou null)  | `{ "amount": 15000, "currency": "XOF" }` ou null |
| `ticket_categories[].price` (détail) | `15000` (nombre) | `{ "amount": 15000, "currency": "XOF" }`       |

Les clients peuvent ainsi afficher et additionner les prix sans conversion, ni ambiguïté sur la devise.

### Migration depuis la v1

1. Remplacer le préfixe `/api/v1` par `/api/v2` pour les routes du catalogue.
2. Lire le prix dans `price.amount` (ou `price_from.amount`) et la devise dans `currency`.

Les routes d'écriture et d'authentification restent servies par la v1 :

- `POST /api/v1/auth/tokens` et `DELETE /api/v1/auth/tokens/current` ;
- `POST /api/v1/events`, `PATCH /api/v1/events/{event}` et `POST /api/v1/events/{event}/publish`.

## v1 — dépréciée

- **Dépréciée le 1er février 2027.**
- **Supprimée le 30 avril 2027 à 23:59:59 GMT.**

Depuis BIL-305, toutes les réponses `/api/v1`, erreurs comprises, portent trois en-têtes :

```
Deprecation: @1801440000
Sunset: Fri, 30 Apr 2027 23:59:59 GMT
Link: </api/v2/events>; rel="successor-version"
```

- `Deprecation` (RFC 9745) donne la date de dépréciation en timestamp Unix.
- `Sunset` (RFC 8594) donne la date de suppression.
- `Link` pointe vers l'équivalent v2 de la ressource quand il existe (`/api/v2/events/{event}` pour un détail), sinon vers `/api/v2/events`.

Ces dates se règlent dans `config/api.php` (`v1.deprecated_at` et `v1.sunset_at`).
