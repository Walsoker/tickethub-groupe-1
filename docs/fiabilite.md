# Fiabilité de l'achat (BIL-406)

Ce document apporte deux preuves :

1. **La survente est impossible.** Une place ne peut pas être vendue deux fois, même quand 50 clients achètent au même instant.
2. **Un échec ne perd pas de billets.** Si l'envoi des billets échoue, il est réessayé, puis conservé et relancé une fois la panne réparée.

Les mesures ont été prises le 16 décembre 2026 sur le poste de développement de l'équipe (Windows 11, Docker Desktop, base de dev). Les « captures » ci-dessous sont les sorties des terminaux, recopiées telles quelles.

## 1. Survente impossible

### Le mécanisme

`App\Actions\PurchaseTickets` fait la vérification des places et la création des billets dans **une seule transaction** :

- La ligne de la catégorie de billets est verrouillée avec `lockForUpdate()` (`SELECT … FOR UPDATE`).
- Les achats d'une même catégorie passent donc **un par un**. Chaque achat compte les billets vendus *après* la fin de l'achat précédent.
- S'il ne reste pas assez de places, la réponse est une **409** au format Problem Details, avec le champ `remaining`.

### Le test : `k6/oversell.js`

Le script lance 50 utilisateurs virtuels qui achètent chacun 1 billet, au même moment, dans une catégorie de **10 places**. Chaque achat porte sa propre `Idempotency-Key`.

```bash
docker run --rm -i --network tickethub-groupe-1_default \
  -e BASE_URL=http://app:8080 -e TOKEN=<jeton client> -e CATEGORY_ID=<id> -e RUN_ID=avec-verrou \
  -v "$PWD":/work -w /work grafana/k6 run k6/oversell.js
```

> Avant le test, relevez `API_RATE_LIMIT` dans `.env` : les 50 utilisateurs partent de la même adresse IP. Remettez-le à 60 après le test.

### Résultat avec le verrou (le code livré)

```
    achats_refuses_complet.........: 39
    billets_vendus.................: 10
    http_req_failed................: 2.00% 1 out of 50
    iterations.....................: 50
```

```
$ php artisan tinker --execute="echo Ticket::where('ticket_category_id', 50054)->count();"
10
```

| Réponse | Nombre |
|---|---:|
| 201, billet vendu | 10 |
| 409, catégorie complète | 39 |
| 504, délai dépassé côté nginx | 1 |
| **Billets en base** | **exactement 10** |

**La seule requête en échec est une 504.** La machine de test est lente : chaque requête met environ 8 s à démarrer (voir `perf/README.md`). Les 20 workers PHP-FPM étaient tous occupés, et nginx a abandonné l'une des 50 requêtes au bout de 60 s, avant que PHP ne la traite. Ce n'est pas une erreur de l'achat : aucune place n'a été vendue en trop.

### Passage témoin : sans le verrou

Pour ce passage, on a retiré `lockForUpdate()` le temps du test, sans le committer. On a ensuite lancé le même script sur une nouvelle catégorie de 10 places.

**Premier essai, verrou seulement retiré.** Pas de survente visible, et 13 réponses 504 :

```
    achats_refuses_complet.........: 27
    billets_vendus.................: 10
    http_req_failed................: 26.00% 13 out of 50
```

Sur cette machine, une requête passe environ 8 s à démarrer Laravel, et seulement quelques millisecondes entre la vérification des places et la création des billets. Les requêtes ne se croisaient donc presque jamais dans cette fenêtre. **C'est précisément pourquoi ce bug ne se voit pas en testant à la main.**

**Deuxième essai, verrou retiré et pause d'1 s.** On a ajouté `sleep(1)` entre la vérification et la création. Cette pause imite un serveur chargé ou une vérification plus longue, comme un paiement. Elle élargit la fenêtre où deux achats peuvent lire le même nombre de places :

```
    achats_refuses_complet.........: 36
    billets_vendus.................: 14
    http_req_failed................: 0.00% 0 out of 50
```

```
$ php artisan tinker --execute="echo Ticket::where('ticket_category_id', 50056)->count();"
14
```

**14 billets vendus pour 10 places : 4 places ont été vendues deux fois.** Sans verrou, plusieurs requêtes lisent « il reste 1 place » avant que l'une d'elles n'ait enregistré son billet.

Le verrou et l'absence de pause ont ensuite été rétablis. `git diff app/Actions/PurchaseTickets.php` est vide : le code livré est celui du premier passage, celui qui vend exactement 10 billets.

| Passage | Billets vendus pour 10 places |
|---|---:|
| Avec verrou (code livré) | **10** |
| Sans verrou | 10 (la course ne se produit pas sur cette machine lente) |
| Sans verrou, avec pause d'1 s | **14 : survente** |

## 2. Reprise après échec de l'envoi des billets

### Le mécanisme

Après l'achat, le job `App\Jobs\GenerateTickets` est déposé dans la file Redis avec `afterCommit()`. Le worker (service `queue`) génère alors un PDF par billet, puis envoie l'e-mail `OrderConfirmed`.

- **`$tries = 3`** : trois essais au maximum.
- **`backoff()` = `[10, 60, 300]`** : secondes d'attente avant chaque nouvel essai.
- **`failed()`** : écrit l'erreur dans le journal (`Billets non envoyés…`, avec l'identifiant de la commande). Laravel range ensuite le job dans `failed_jobs`.

Un nouvel essai ne régénère pas les PDF déjà produits.

### Le scénario

**1. On arrête le serveur d'e-mails, puis on passe une commande.**

```
$ docker compose stop mailpit
 Container tickethub-groupe-1-mailpit-1 Stopped

$ curl -X POST http://localhost:8000/api/v1/orders -H "Authorization: Bearer <jeton>" \
    -H "Idempotency-Key: echec-…" -H "Content-Type: application/json" \
    -d '{"ticket_category_id": 50057, "quantity": 1, "holders": ["Client Echec"]}'
POST /api/v1/orders -> 201
```

Le client reçoit sa confirmation (201) : la commande est enregistrée, même si l'envoi des billets va échouer.

**2. On observe les trois essais du worker** (`docker compose logs queue`) :

```
  2026-12-16 23:26:11 App\Jobs\GenerateTickets ....................... RUNNING
  2026-12-16 23:26:21 App\Jobs\GenerateTickets ...................... 9 s FAIL
  2026-12-16 23:27:01 App\Jobs\GenerateTickets ....................... RUNNING
  2026-12-16 23:27:18 App\Jobs\GenerateTickets ..................... 16 s FAIL
  2026-12-16 23:28:19 App\Jobs\GenerateTickets ....................... RUNNING
  2026-12-16 23:28:39 App\Jobs\GenerateTickets ..................... 19 s FAIL
```

Les essais sont bien espacés. Le deuxième part environ 40 s après le premier échec : le délai de 10 s, plus le temps que le worker, ralenti par la machine, reprenne le job. Le troisième part 60 s après le deuxième échec.

**3. Le job est rangé dans `failed_jobs` et l'équipe est alertée.**

```
$ php artisan queue:failed
  2026-12-16 23:28:39 995054c1-f4ad-49f5-8ad7-ff884f462a65  redis@default App\Jobs\GenerateTickets
```

L'exception enregistrée :

```
Symfony\Component\Mailer\Exception\TransportException: Connection could not be established with host "mailpit:1025": … getaddrinfo for mailpit failed
```

Le journal `storage/logs/laravel.log`, écrit par `failed()` :

```
local.ERROR: Billets non envoyés : le job GenerateTickets a échoué après tous ses essais. {"order_id":240534,"user_id":200005,"error":"Connection could not be established with host \"mailpit:1025\": …"}
```

**4. On redémarre Mailpit et on relance le job.**

```
$ docker compose start mailpit
$ php artisan queue:retry all
   INFO  Pushing failed queue jobs back onto the queue.
  995054c1-f4ad-49f5-8ad7-ff884f462a65 .............................. 1 s DONE

  2026-12-16 23:31:10 App\Jobs\GenerateTickets ....................... RUNNING
  2026-12-16 23:31:18 App\Jobs\GenerateTickets ...................... 8 s DONE
```

**5. Le client reçoit ses billets.** L'e-mail apparaît dans Mailpit (http://localhost:8025) :

```
Mailpit : Vos billets — commande n° 240534 | à preuve-5355@tickethub.test | pièces jointes : 1
$ php artisan queue:failed
   INFO  No failed jobs found.
```

Le job n'a jamais été perdu. Il a attendu dans `failed_jobs` que la panne soit réparée, puis il a envoyé les billets.

## Ce que voient le client et l'équipe

| | Client | Équipe |
|---|---|---|
| Achat accepté | Une **201** immédiate, puis ses billets par e-mail quelques secondes plus tard | — |
| Catégorie complète | Une **409** avec le nombre de places restantes | — |
| Envoi des billets en échec | Sa commande reste valide. Ses billets arrivent après la relance du job | Le message `Billets non envoyés…` dans le journal, et le job dans `php artisan queue:failed`, à relancer avec `queue:retry` |
| Même achat renvoyé (réseau coupé) | La **même commande** (200, `Idempotent-Replayed: true`), sans nouveau débit | — |
