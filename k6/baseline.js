// BIL-306 — mesure de référence de l'API, avant toute optimisation (séances 4 à 7).
//
// Lancement (depuis la racine du projet, base en jeu « full », API_RATE_LIMIT relevé : voir perf/README.md) :
//   docker run --rm -i --network tickethub-groupe-1_default -e BASE_URL=http://app:8080 \
//     -v "$PWD":/work -w /work grafana/k6 run --summary-export=perf/baseline.json k6/baseline.js

import http from 'k6/http';
import { check, sleep } from 'k6';

export const options = {
    vus: 20,
    duration: '1m',
    thresholds: {
        http_req_duration: ['p(95)<500'],
        http_req_failed: ['rate<0.01'],
        // Aucune réponse 429 : sinon le limiteur de débit fausse la mesure.
        'checks{check:pas de 429}': ['rate==1'],
    },
};

const BASE = __ENV.BASE_URL || 'http://localhost:8000';
const HEADERS = { headers: { Accept: 'application/json' } };

// Identifiants d'événements publiés à venir, récupérés une seule fois avant le test.
export function setup() {
    const res = http.get(`${BASE}/api/v1/events?per_page=100`, HEADERS);
    const ids = res.json('data').map((event) => event.id);

    if (ids.length === 0) {
        throw new Error('Aucun événement publié à venir : lancez le seeder en jeu full.');
    }

    return { ids };
}

export default function (data) {
    // 1. Liste filtrée et triée (requête représentative de l'écran « Explorer »).
    const list = http.get(
        `${BASE}/api/v1/events?filter[city]=Abidjan&filter[category]=concert&sort=price&per_page=20`,
        Object.assign({ tags: { name: 'liste filtrée' } }, HEADERS),
    );
    check(list, {
        'liste : statut 200': (r) => r.status === 200,
        'pas de 429': (r) => r.status !== 429,
    });

    sleep(1);

    // 2. Détail d'un événement (catégories de billets et places restantes).
    const id = data.ids[Math.floor(Math.random() * data.ids.length)];
    const detail = http.get(`${BASE}/api/v1/events/${id}`, Object.assign({ tags: { name: 'détail' } }, HEADERS));
    check(detail, {
        'détail : statut 200': (r) => r.status === 200,
        'pas de 429': (r) => r.status !== 429,
    });

    sleep(1);
}
