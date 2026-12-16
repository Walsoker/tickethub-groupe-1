<?php

use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/*
| Les tests de fonctionnalité utilisent la base MySQL « billetterie_testing »
| (voir phpunit.xml), remise à zéro à chaque test.
*/
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    // BIL-405 : en test, le job GenerateTickets s'exécute aussitôt (QUEUE_CONNECTION=sync) ;
    // ses PDF vont sur un disque factice, jamais dans storage/app/tickets.
    ->beforeEach(fn () => Storage::fake('tickets'))
    ->in('Feature');

pest()->extend(TestCase::class)
    ->use(DatabaseTruncation::class)
    ->in('Integration');
