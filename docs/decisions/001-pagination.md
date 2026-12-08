# 001 — Stratégie de pagination

- **Statut :** acceptée
- **Date :** 2026-12-08
- **Ticket :** BIL-106

## Contexte

L'API doit paginer deux types de listes très différents :

- le **catalogue public** des événements (`GET /api/v1/events`, BIL-103), parcouru par des humains depuis l'application mobile et le site web ;
- de futurs **exports de billets**, qui parcourent toute la table `tickets` (plus de 500 000 lignes) de façon automatique.

Laravel propose deux stratégies :

- `paginate()` (offset) : `LIMIT 15 OFFSET n`, plus un `COUNT(*)` pour connaître le total ;
- `cursorPaginate()` (cursor) : `WHERE id > :dernier_id ORDER BY id LIMIT 16`, sans `COUNT(*)`.

## Mesures

**Protocole**

- Base `full` : `SEED_SCALE=full php artisan migrate:fresh --seed`, soit **513 883 billets**.
- Table `tickets`, tri par `id` (clé primaire), 15 éléments par page.
- MySQL 8.4.13 dans Docker (Docker Desktop sous Windows).
- Chaque mesure est la **médiane de 7 exécutions**, après une exécution d'échauffement.
- La « page 20 000 » en cursor part du curseur de la fin de la page 19 999 (`id` du 299 985ᵉ billet). Ce curseur est calculé hors chronométrage, comme si le client renvoyait celui qu'il a reçu.
- On a vérifié que les deux stratégies renvoient exactement les mêmes billets pour cette page.
- Les mesures ont été faites dans Tinker, avec un script temporaire non versionné.

**Les 4 mesures demandées**

| Stratégie          | Page 1   | Page 20 000 |
|--------------------|---------:|------------:|
| `paginate()`       |  66,2 ms |    165,3 ms |
| `cursorPaginate()` |   2,5 ms |      5,8 ms |

**Décomposition du coût de `paginate()`**

| Requête seule                            | Médiane  |
|------------------------------------------|---------:|
| `COUNT(*)` sur `tickets`                 |  71,9 ms |
| `LIMIT 15 OFFSET 0`                      |   3,5 ms |
| `LIMIT 15 OFFSET 299 985` (page 20 000)  | 178,9 ms |
| `LIMIT 15 OFFSET 499 980` (page 33 333)  | 226,5 ms |
| `simplePaginate()` page 20 000 (sans `COUNT`) | 134,2 ms |

Un `EXPLAIN` de la requête offset de la page 20 000 annonce **300 000 lignes lues** pour en renvoyer 15.

Les temps absolus dépendent de la machine. Ce sont les ordres de grandeur et leur évolution qui comptent.

## Analyse

- **L'offset se dégrade avec la profondeur.** MySQL lit puis jette toutes les lignes précédentes : 3,5 ms à l'offset 0, 179 ms à l'offset 300 000, 226 ms à l'offset 500 000. Le coût est linéaire en nombre de lignes sautées.
- **`paginate()` paie un `COUNT(*)` à chaque page**, même la première. Sur 500 000 lignes, ce comptage coûte à lui seul environ 70 ms. Il représente l'essentiel de la page 1 (66 ms contre 3,5 ms sans lui).
- **Le cursor reste quasi constant** : 2,5 ms en page 1, 5,8 ms en page 20 000. Il s'appuie sur l'index de la clé primaire (`id > ?`) et ne lit que les 16 lignes utiles, quelle que soit la position. Il est **environ 28 fois plus rapide** que l'offset en page 20 000.
- **Le cursor a des limites fonctionnelles** :
  - pas de numéro de page ni de total ;
  - impossible de sauter directement à la page 20 000 ;
  - le tri doit porter sur une ou plusieurs colonnes uniques et indexées.

## Décision

### Catalogue public des événements : `paginate()` (offset)

- Les utilisateurs veulent voir « page 2 sur 12 », un total d'événements et pouvoir sauter à une page précise. Seule la pagination offset fournit `meta.total`, `meta.last_page` et des liens numérotés.
- Le catalogue ne contient que les événements **publiés et à venir**, soit quelques milliers de lignes au maximum. Personne ne consulte la page 20 000 d'un catalogue, donc la dégradation avec la profondeur n'a pas d'effet en pratique.
- C'est la stratégie déjà en place dans BIL-103 (`ListPublishedEvents`), avec une taille de page bornée entre 1 et 100.
- Le `COUNT(*)` se fait sur un sous-ensemble filtré (`status = 'published' AND starts_at > now()`). Il faudra un index composite `(status, starts_at)` sur `events` pour qu'il reste rapide quand le volume grandira.

### Export de billets : `cursorPaginate()` (cursor)

- Un export parcourt **toute** la table de façon séquentielle, sans jamais sauter de page. Avec l'offset, chaque page serait plus lente que la précédente, et la totalité de l'export coûterait un temps quadratique.
- Le cursor garde un temps constant (environ 6 ms par page ici) jusqu'à la dernière ligne. Il ne paie pas de `COUNT(*)` à chaque requête.
- Il est **stable si des billets sont ajoutés pendant l'export**. Avec l'offset, une insertion décale les pages : on obtient des doublons ou des billets manqués. Le cursor reprend toujours après le dernier `id` vu.
- Le tri se fera par `id` (unique et indexé), une condition du cursor.

## Conséquences

- Le contrat garde les mêmes clés `data`, `links` et `meta` pour les deux stratégies. Le client d'un export suit `links.next` (ou `meta.next_cursor`) au lieu d'un numéro de page.
- Tout nouvel endpoint de liste doit choisir explicitement sa stratégie :
  - **offset** pour une liste consultée par un humain et de taille raisonnable ;
  - **cursor** pour un parcours complet, un flux infini ou une très grosse table.
- La pagination cursor est un mauvais choix quand l'utilisateur a besoin d'un total, d'un numéro de page ou d'un accès direct à une page donnée.
