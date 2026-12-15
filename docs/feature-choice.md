# Fonctionnalité au choix — Codes promo

**Objectif :** Permettre aux organisateurs de créer des codes promotionnels sur leurs événements et aux clients de les appliquer lors d'une commande.

- **Endpoints prévus :** `POST /api/v1/events/{event}/promo-codes` (création par l'organisateur ou un admin), `GET /api/v1/events/{event}/promo-codes` (liste des codes de l'événement) et `POST /api/v1/promo-codes/validate` (vérification d'un code et calcul de la remise avant commande).
- **Règles métier :** Un code est unique par événement, définit un type de réduction (`percent` entre 1 et 100 ou `fixed` en XOF), une date d'expiration optionnelle et un quota maximal d'utilisations ; la remise finale ne peut jamais rendre le total négatif.
- **Autorisations :** Création et consultation réservées à l'organisateur propriétaire (jeton avec ability `events:write` + Policy) ou à un admin ; validation accessible à tout utilisateur authentifié.
- **Cas d'erreur (Problem Details) :** `401` sans jeton, `403` si non propriétaire ou sans ability, `404` si code ou événement introuvable, `409` si code déjà existant sur l'événement, `422` si code expiré, quota atteint ou paramètres de réduction invalides.
