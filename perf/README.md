# Mesures de performance

## Mesure de référence (BIL-306)

Cette mesure est prise **avant toute optimisation**. Les séances 4 à 7 (cache, files, réplication, profilage) seront comparées à elle.

- Script : [`k6/baseline.js`](../k6/baseline.js)
- Résultat brut : [`baseline.json`](baseline.json)

### Conditions du test

| Élément | Valeur |
|---|---|
| Date | 11 décembre 2026, 08:31 UTC |
| Machine | Intel Core i5-1335U (13ᵉ gén., 10 cœurs / 12 threads), 15,6 Go de RAM, Windows 11 Professionnel |
| Docker | Docker Desktop 29.10.1, 12 CPU et 7,6 Go alloués ; projet dans un dossier Windows monté dans le conteneur |
| PHP | PHP 8.4 FPM (`pm = ondemand`, 20 workers maximum), **OPcache désactivé** (`PHP_OPCACHE_ENABLE=0`) |
| Jeu de données | **full** : 20 000 événements (7 897 publiés et à venir), 513 883 billets |
| `API_RATE_LIMIT` | **100000** pendant le test (relevé dans `.env`), puis remis à **60** |
| Charge | 20 utilisateurs virtuels pendant 1 minute, 1 s de pause entre deux requêtes |
| Requêtes | 1. Liste filtrée et triée : `GET /api/v1/events?filter[city]=Abidjan&filter[category]=concert&sort=price&per_page=20`<br>2. Détail : `GET /api/v1/events/{id}`, `id` tiré au hasard parmi 100 événements publiés |

> **Condition du test :** tous les utilisateurs virtuels de k6 partent de la même adresse IP. Avec la limite par défaut de 60 requêtes par minute, le test ne mesurerait que des 429. On relève donc `API_RATE_LIMIT` à 100000 dans `.env` pendant la mesure, puis on le remet à 60. Le script vérifie qu'aucune réponse 429 n'est reçue.

### Résultats

| Indicateur | Valeur |
|---|---:|
| Requêtes HTTP | 62 |
| Débit | **0,54 requête/s** |
| Temps de réponse p50 (médiane) | **20,4 s** |
| Temps de réponse p95 | **49,8 s** |
| Temps de réponse min / max | 10,6 s / 54,4 s |
| Requêtes en échec | 0 % |
| Réponses 429 | **0** |
| Seuil `p(95) < 500 ms` | **non atteint** |

### Analyse

Les temps sont très élevés. Ils viennent surtout de l'environnement, pas seulement de l'API. Un diagnostic fait juste après le test, requête par requête et sans charge, le montre :

| Mesure isolée | Temps |
|---|---:|
| `GET /up` (route de santé, sans base de données) | ~8,2 s |
| Requête SQL de la liste filtrée (Action `ListPublishedEvents`, jeu full) | 1,6 s |
| Requête SQL du détail (Action `GetPublishedEvent`) | 49 ms |

1. **Démarrage de Laravel : environ 8 s par requête.**
   - Le code est lu depuis un dossier Windows monté dans le conteneur, ce qui rend chaque lecture de fichier lente.
   - OPcache est désactivé : PHP relit et recompile des centaines de fichiers à chaque requête.
2. **File d'attente.** Avec 20 utilisateurs simultanés et des requêtes de plusieurs secondes, les requêtes attendent un worker PHP-FPM libre, et les temps s'additionnent.
3. **Côté base**, la liste filtrée est la requête la plus coûteuse : 1,6 s sur le jeu full. Elle combine un `whereHas` sur la ville du lieu et un tri sur le prix minimum (`withMin`). C'est la première piste pour les séances 4 et 6 (cache, index, profilage).

Ces valeurs restent la référence de cette machine. Pour comparer les optimisations, il faudra refaire les mesures **dans les mêmes conditions** : même machine, même configuration Docker, jeu full et `API_RATE_LIMIT` relevé.

### Relancer la mesure

```bash
# 1. Base en jeu full
docker compose exec -e SEED_SCALE=full app php artisan migrate:fresh --seed

# 2. Relever la limite de débit dans .env : API_RATE_LIMIT=100000
docker compose exec app php artisan config:clear

# 3. Lancer k6 dans Docker, sur le réseau du projet (nommé d'après le dossier : tickethub-groupe-1_default)
docker run --rm -i --network tickethub-groupe-1_default -e BASE_URL=http://app:8080 \
  -v "$PWD":/work -w /work grafana/k6 run --summary-export=perf/baseline.json k6/baseline.js

# 4. Remettre API_RATE_LIMIT=60 dans .env
docker compose exec app php artisan config:clear
```

> Sous Windows (Git Bash), préfixez la commande k6 par `MSYS_NO_PATHCONV=1` et remplacez `$PWD` par `$(pwd -W)`.

---

## Mesure avec cache Redis (BIL-402)

Relance du même script [`k6/baseline.js`](../k6/baseline.js) après mise en cache Redis du catalogue (liste v1/v2 en cache 10 min par clé canonique triée, détail v1/v2 en cache 30 s, invalidation par tag `events` sur modification/suppression d'un événement ou d'une catégorie).

### Conditions du test

| Élément | Valeur |
|---|---|
| Date | 16 décembre 2026, 07:09 UTC |
| Environnement | Linux natif + Docker Compose (`app`, `queue`, `mysql`, `redis`, `mailpit`), `CACHE_STORE=redis`, `PHP_OPCACHE_ENABLE=0` |
| Jeu de données | **small** (200 événements) |
| `API_RATE_LIMIT` | **100000** pendant le test, puis remis à **60** |
| Charge | 20 utilisateurs virtuels pendant 1 minute, 1 s de pause entre deux requêtes |

### Résultats comparés

| Indicateur | Référence BIL-306 (sans cache, Windows / `full`) | Avec cache Redis BIL-402 (Linux / `small`) |
|---|---:|---:|
| Requêtes HTTP | 62 | **1 003** |
| Débit | 0,54 requête/s | **16,09 requêtes/s** |
| Temps de réponse p50 (médiane) | 20,4 s | **225,55 ms** |
| Temps de réponse p95 | 49,8 s | **353,11 ms** |
| Temps de réponse min / max | 10,6 s / 54,4 s | **62,31 ms / 637,94 ms** |
| Requêtes en échec | 0 % | **0 %** |
| Réponses 429 | 0 | **0** |
| Seuil `p(95) < 500 ms` | non atteint | **atteint** |

### Analyse du gain

- Après la première requête, la liste filtrée et les fiches détail sont servies directement depuis Redis (`0` requête SQL par hit cache, vérifié par `CatalogueCacheTest`).
- Le seuil cible `p(95) < 500 ms` est respecté (`353,11 ms`) avec `100 %` de succès et `0` réponse `429` sur 1 003 requêtes.
- *Note de comparabilité :* cette mesure ayant été réalisée sur Linux natif avec le jeu `small`, une partie de l'écart par rapport à BIL-306 provient aussi de l'absence de surcoût filesystem Windows ; toutefois, le cache Redis élimine complètement la requête SQL coûteuse de la liste filtrée (`whereHas` + `withMin`) quel que soit le volume en base.
