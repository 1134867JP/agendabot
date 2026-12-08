<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ConviteEquipeService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class TenantController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('SuperAdmin/Tenants/Index', [
            'tenants' => Tenant::withCount('recursos')
                ->with('users')
                ->latest()
                ->paginate(20),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('SuperAdmin/Tenants/Create');
    }

    public function store(Request $request, ConviteEquipeService $convites): RedirectResponse
    {
        $validated = $request->validate([
            'nome' => ['required', 'string', 'max:255'],
            'tipo_servico' => ['required', 'in:barbeiro,quadra,estetica,clinica,studio,personalizado'],
            'tipo_servico_personalizado' => ['nullable', 'required_if:tipo_servico,personalizado', 'string', 'max:100'],
            'email_dono' => ['required', 'email', 'unique:users,email'],
            // Sem senha, o dono recebe um convite por e-mail para criar a própria.
            'senha_dono' => ['nullable', 'min:8'],
        ]);
        $porConvite = blank($validated['senha_dono'] ?? null);

        $tenant = DB::transaction(function () use ($validated, $porConvite): Tenant {
            $slug = Tenant::gerarSlug($validated['nome'], 4);

            $webhookToken = Str::random(64);

            $tenant = Tenant::create([
                'nome' => $validated['nome'],
                'slug' => $slug,
                'tipo_servico' => $validated['tipo_servico'],
                'tipo_servico_personalizado' => $validated['tipo_servico_personalizado'] ?? null,
                'evolution_instance' => $slug,
                'webhook_token' => $webhookToken,
            ]);

            $dono = User::create([
                'name' => $validated['nome'],
                'email' => $validated['email_dono'],
                'password' => Hash::make($porConvite ? Str::password(40) : $validated['senha_dono']),
            ]);

            $tenant->users()->attach($dono->id, ['papel' => 'admin']);

            return $tenant;
        });

        $dono = $tenant->users()->firstOrFail();

        if ($porConvite) {
            $convites->enviar($dono, $tenant->nome);

            return redirect()->route('superadmin.tenants.index')
                ->with('success', "Tenant criado. Convite enviado para {$dono->email} criar a senha (vale 7 dias).");
        }

        event(new Registered($dono));

        return redirect()->route('superadmin.tenants.index')
            ->with('success', 'Tenant criado. O proprietário deve verificar o e-mail antes de preparar o WhatsApp.');
    }

    public function edit(Tenant $tenant): Response
    {
        return Inertia::render('SuperAdmin/Tenants/Edit', [
            'tenant' => $tenant->load('users'),
        ]);
    }

    public function update(Request $request, Tenant $tenant): RedirectResponse
    {
        $validated = $request->validate([
            'nome' => ['required', 'string', 'max:255'],
            'tipo_servico' => ['required', 'in:barbeiro,quadra,estetica,clinica,studio,personalizado'],
            'tipo_servico_personalizado' => ['nullable', 'required_if:tipo_servico,personalizado', 'string', 'max:100'],
        ]);

        $tenant->update($validated);

        return redirect()->route('superadmin.tenants.index')
            ->with('success', 'Tenant atualizado.');
    }

    /**
     * Remove o estabelecimento e tudo dele. Agendamentos e conversas não caem
     * em cascata no banco (de propósito, para nada sumir por engano), então
     * saem primeiro, na mesma transação. Logins que só pertenciam a este
     * estabelecimento também saem: sem isso o e-mail do dono fica preso e não
     * dá para recriar a conta com ele.
     */
    public function destroy(Tenant $tenant): RedirectResponse
    {
        $nome = $tenant->nome;

        DB::transaction(function () use ($tenant): void {
            $usuarios = $tenant->users()->where('is_super_admin', false)->pluck('users.id');

            DB::table('agendamentos')->where('tenant_id', $tenant->id)->delete();
            DB::table('conversas')->where('tenant_id', $tenant->id)->delete();
            $tenant->delete();

            User::whereIn('id', $usuarios)
                ->whereDoesntHave('tenants')
                ->delete();
        });

        return redirect()->route('superadmin.tenants.index')
            ->with('success', "\"{$nome}\" foi excluído com todos os dados.");
    }

    public function toggleAtivo(Tenant $tenant): RedirectResponse
    {
        $tenant->update(['ativo' => ! $tenant->ativo]);

        return back()->with('success', $tenant->ativo ? 'Tenant ativado.' : 'Tenant desativado.');
    }

    public function toggleIsento(Tenant $tenant): RedirectResponse
    {
        $tenant->update(['isento_cobranca' => ! $tenant->isento_cobranca]);

        return back()->with('success', $tenant->isento_cobranca ? 'Tenant marcado como isento de cobrança.' : 'Isenção removida.');
    }

    public function impersonar(Request $request, Tenant $tenant): RedirectResponse
    {
        session([
            'impersonando_tenant_id' => $tenant->id,
            'tenant_id' => $tenant->id,
        ]);

        return redirect()->route('tenant.dashboard');
    }

    public function pararImpersonar(): RedirectResponse
    {
        session()->forget(['impersonando_tenant_id', 'tenant_id']);

        return redirect()->route('superadmin.dashboard');
    }
}
