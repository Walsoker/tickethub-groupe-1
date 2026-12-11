<?php

return [
    'rate_limit' => (int) env('API_RATE_LIMIT', 60),

    // BIL-305 : calendrier de fin de vie de la v1 (en-têtes Deprecation et Sunset, voir CHANGELOG.md).
    'v1' => [
        'deprecated_at' => '2027-02-01T00:00:00Z',
        'sunset_at' => '2027-04-30T23:59:59Z',
    ],
];
