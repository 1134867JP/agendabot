<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\PlanoCatalogo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HomeLogadoTest extends TestCase
{
    use RefreshDatabase;

    public function test_visitante_ve_a_pagina_de_venda(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Home')
                ->where('trialDias', PlanoCatalogo::diasTrial()));
    }

    public function test_logado_com_estabelecimento_escolhido_vai_para_o_painel(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->withSession(['tenant_id' => 123])
            ->get('/')
            ->assertRedirect(route('tenant.dashboard'));
    }

    public function test_logado_sem_estabelecimento_escolhido_vai_para_a_escolha(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/')->assertRedirect(route('dashboard'));
    }
}
