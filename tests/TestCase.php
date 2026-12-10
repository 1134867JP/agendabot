<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // As páginas Inertia renderizam @vite() no layout; sem isso a suíte exige
        // `npm run build` antes (ViteManifestNotFoundException → 500 em ~75 testes).
        $this->withoutVite();
    }
}
