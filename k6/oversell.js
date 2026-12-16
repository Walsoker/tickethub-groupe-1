// BIL-406 — preuve qu'une place ne peut pas être vendue deux fois.
//
// 50 utilisateurs virtuels achètent chacun 1 billet, au même moment, dans une catégorie de 10 places.
// Attendu : 10 réponses 201, 40 réponses 409, et exactement 10 billets en base (voir docs/fiabilite.md).
//
// Lancement (depuis la racine du projet) :
//   docker run --rm -i --network tickethub-groupe-1_default \
//     -e BASE_URL=http://app:8080 -e TOKEN=<jeton client> -e CATEGORY_ID=<id> \
//     -v "$PWD":/work -w /work grafana/k6 run k6/oversell.js

import http from 'k6/http';
import { check } from 'k6';
import { Counter } from 'k6/metrics';

export const options = { vus: 50, iterations: 50 };

// 409 (complet) est une réponse attendue, pas un échec.
http.setResponseCallback(http.expectedStatuses(201, 409));

// Identifiant d'exécution : sans lui, un deuxième passage rejoue les clés du premier
// (même clé, corps différent : 422).
const RUN = __ENV.RUN_ID || Date.now();

const sold = new Counter('billets_vendus');
const refused = new Counter('achats_refuses_complet');

export default function () {
    const res = http.post(
        `${__ENV.BASE_URL}/api/v1/orders`,
        JSON.stringify({ ticket_category_id: Number(__ENV.CATEGORY_ID), quantity: 1, holders: ['Test'] }),
        {
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                Authorization: `Bearer ${__ENV.TOKEN}`,
                'Idempotency-Key': `oversell-${RUN}-${__VU}-${__ITER}`,
            },
            timeout: '300s',
        },
    );

    if (res.status === 201) sold.add(1);
    if (res.status === 409) refused.add(1);

    check(res, { '201 ou 409': (r) => r.status === 201 || r.status === 409 });
}
