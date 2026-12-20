<?php

namespace Alyta\Vientisumas\Tests;

use Alyta\Vientisumas\VientisumasServiceProvider;
use Orchestra\Testbench\TestCase as Base;

abstract class TestCase extends Base
{
    protected function getPackageProviders($app): array
    {
        return [VientisumasServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        // Testai patys nurodo šaknis ir manifestą, bet konfigūracija turi
        // egzistuoti – antraip tikrintume numatytuosius Testbench kelius.
        $app['config']->set('vientisumas.riba_sekundemis', 60);
        $app['config']->set('vientisumas.ignoruoti', []);
    }
}
