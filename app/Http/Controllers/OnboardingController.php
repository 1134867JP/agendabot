<?php

namespace App\Http\Controllers;

use App\Http\Requests\Onboarding\Step1Request;
use App\Http\Requests\Onboarding\Step3Request;
use App\Models\Tenant;
use App\Models\User;
use App\Services\OnboardingPresetService;
use App\Support\PlanoCatalogo;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class OnboardingController extends Controller
{
    public function step1(Request $request): Response
    {
        // Quem chega de uma página de ramo (/para/clinicas) já vem com o tipo marcado.
        $tipo = $request->query('tipo');
        $tipoValido = is_string($tipo) && in_array($tipo, Tenant::TIPOS_SERVICO, true) && $tipo !== 'personalizado';

        return Inertia::render('Onboarding/Step1', [
            'tipoSugerido' => $tipoValido ? $tipo : null,
        ]);
    }

    public function step1Store(Step1Request $request): RedirectResponse
    {
        $validated = $request->validated();

        $slugInterno = Tenant::gerarSlug($validated['nome_estabelecimento']);

        [$user, $tenant] = DB::transaction(function () use ($validated, $slugInterno): array {
            $user = User::create([
                'name' => $validated['nome_usuario'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['senha']),
                'telefone' => $validated['telefone'],
                'terms_accepted_at' => now(),
                'privacy_accepted_at' => now(),
                'legal_version' => config('legal.version'),
            ]);

            $tenant = Tenant::create([
                'nome' => $validated['nome_estabelecimento'],
                'slug' => $slugInterno,
                'tipo_servico' => $validated['tipo_servico'],
                'tipo_servico_personalizado' => $validated['tipo_servico_personalizado'] ?? null,
                'telefone_whatsapp' => $validated['telefone'],
                'evolution_instance' => $slugInterno,
                'webhook_token' => Str::random(64),
                ...PlanoCatalogo::atributosDoPlano(PlanoCatalogo::PADRAO),
                'subscription_status' => 'trial',
                'trial_ends_at' => now()->addDays(PlanoCatalogo::diasTrial()),
                'ativo' => true,
            ]);

            $tenant->users()->attach($user->id, ['papel' => 'admin']);

            return [$user, $tenant];
        });

        Auth::login($user);
        $request->session()->regenerate();
        session(['tenant_id' => $tenant->id]);
        event(new Registered($user));
        $request->session()->put('url.intended', route('onboarding.step3'));

        return redirect()->route('verification.notice');
    }

    public function step2(): Response
    {
        return Inertia::render('Onboarding/Step2', [
            'planos' => PlanoCatalogo::publico(),
            'trialDias' => PlanoCatalogo::diasTrial(),
            'valorMinimoCobranca' => (float) config('services.asaas.valor_minimo_cobranca', 5.00),
        ]);
    }

    public function checkout(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'plano' => ['required', Rule::in(PlanoCatalogo::slugs())],
        ]);

        $tenant = $this->tenantAtualDoUsuario($request);

        if (! $tenant) {
            return redirect()->route('dashboard')->with('erro', 'Complete o cadastro do seu estabelecimento antes de escolher um plano.');
        }

        // O trial não exige cartão. O método de pagamento será escolhido apenas
        // quando o cliente decidir ativar ou renovar a assinatura.
        $tenant->update(PlanoCatalogo::atributosDoPlano($validated['plano']));

        return redirect()->route('onboarding.step3');
    }

    public function step3(Request $request, OnboardingPresetService $presets): Response|RedirectResponse
    {
        $tenant = $this->tenantAtualDoUsuario($request);

        if (! $tenant) {
            return redirect()->route('dashboard')->with('erro', 'Complete o cadastro do seu estabelecimento antes de continuar.');
        }

        return Inertia::render('Onboarding/Step3', [
            'tenant' => [
                'nome' => $tenant->nome,
                'tipo_servico' => $tenant->tipo_servico,
                'nome_agente' => $tenant->nome_agente,
                'tom_voz' => $tenant->tom_voz,
                'bot_saudacao' => $tenant->bot_saudacao,
            ],
            'defaults' => $presets->defaults($tenant, auth()->user()->name),
        ]);
    }

    public function step3Store(Step3Request $request, OnboardingPresetService $presets): RedirectResponse
    {
        $validated = $request->validated();

        $tenant = $this->tenantAtualDoUsuario($request);

        if (! $tenant) {
            return redirect()->route('dashboard')->with('erro', 'Complete o cadastro do seu estabelecimento antes de continuar.');
        }

        $presets->aplicar($tenant, $validated);

        return redirect()->route('onboarding.sucesso');
    }

    public function sucesso(Request $request): Response
    {
        $tenant = $this->tenantAtualDoUsuario($request);

        return Inertia::render('Onboarding/Sucesso', [
            'user' => auth()->user(),
            'tenant' => $tenant ? $tenant->only(['nome', 'tipo_servico']) : null,
        ]);
    }

    public function pularPagamento(): RedirectResponse
    {
        return redirect()->route('onboarding.step3');
    }

    private function tenantAtualDoUsuario(Request $request): ?Tenant
    {
        $tenantId = (int) $request->session()->get('tenant_id');

        if (! $tenantId || ! $request->user()) {
            return null;
        }

        return $request->user()
            ->tenants()
            ->where('tenants.id', $tenantId)
            ->first();
    }
}
