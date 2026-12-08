<?php

namespace App\Http\Controllers;

use App\Exceptions\HorarioIndisponivelException;
use App\Models\HorarioFuncionamento;
use App\Models\HorarioProfissional;
use App\Models\Tenant;
use App\Services\AgendamentoPublicoService;
use App\Support\SlugsReservados;
use App\Support\TelefoneBr;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Página pública de agendamento do estabelecimento (/{slug}), sem login.
 * Nunca registra o tenant no container ('tenant'): nada do painel é
 * compartilhado com a página.
 */
class PaginaPublicaController extends Controller
{
    public function __construct(private AgendamentoPublicoService $publico) {}

    public function show(Request $request, string $slug): Response
    {
        $tenant = $this->tenantAtivo($slug);

        if (! $tenant->paginaPublicaDisponivel()) {
            return $this->indisponivel($request, $tenant);
        }

        $catalogo = $this->publico->catalogo($tenant);
        if ($catalogo['servicos'] === []) {
            return $this->indisponivel($request, $tenant);
        }

        return Inertia::render('Publico/Agendar', [
            'estabelecimento' => $this->estabelecimento($tenant),
            'servicos' => $catalogo['servicos'],
            'profissionais' => $catalogo['profissionais'],
            'politicaCancelamento' => $tenant->regrasAgendamentoConfig()['politica_cancelamento'] ?: null,
        ])->withViewData(['meta' => [
            // Prévia do link quando o estabelecimento divulga no WhatsApp ou no Instagram.
            'titulo' => 'Agende na '.$tenant->nome,
            'descricao' => 'Escolha o serviço, o dia e o horário em poucos toques'
                .($tenant->cidade ? ' · '.$tenant->cidade : '').'.',
        ]])->toResponse($request);
    }

    public function disponibilidade(Request $request, string $slug): JsonResponse
    {
        $tenant = $this->tenantAgendavel($slug);
        $dados = $request->validate([
            'servico_id' => ['required', 'integer', $this->servicoDoTenant($tenant)],
            'profissional_id' => ['nullable', 'integer', $this->profissionalDoTenant($tenant)],
        ]);

        return response()->json([
            'dias' => $this->publico->dias(
                $tenant,
                [(int) $dados['servico_id']],
                isset($dados['profissional_id']) ? (int) $dados['profissional_id'] : null,
            ),
        ]);
    }

    public function agendar(Request $request, string $slug): JsonResponse
    {
        $tenant = $this->tenantAgendavel($slug);
        $dados = $request->validate([
            'servico_id' => ['required', 'integer', $this->servicoDoTenant($tenant)],
            'profissional_id' => ['nullable', 'integer', $this->profissionalDoTenant($tenant)],
            'data' => ['required', 'date_format:Y-m-d'],
            'hora' => ['required', 'date_format:H:i'],
            'nome' => ['required', 'string', 'min:2', 'max:80', 'regex:/^[\pL][\pL\s\'.-]*$/u'],
            'telefone' => ['required', 'string', 'max:25', function (string $atributo, mixed $valor, Closure $falhar): void {
                if (! is_string($valor) || ! TelefoneBr::valido(TelefoneBr::normalizar($valor))) {
                    $falhar('Informe um WhatsApp válido com DDD, por exemplo (54) 99999-1234.');
                }
            }],
            // Campo invisível: gente não preenche, robô sim.
            'site' => ['prohibited'],
        ], [
            'servico_id.required' => 'Escolha um serviço.',
            'servico_id.exists' => 'Este serviço não está disponível. Atualize a página.',
            'profissional_id.exists' => 'Este profissional não está disponível. Atualize a página.',
            'data.required' => 'Escolha o dia.',
            'hora.required' => 'Escolha o horário.',
            'nome.required' => 'Informe seu nome.',
            'nome.min' => 'Informe seu nome.',
            'nome.regex' => 'Use só letras no nome.',
            'telefone.required' => 'Informe seu WhatsApp.',
            'site.prohibited' => 'Não foi possível concluir o agendamento. Atualize a página e tente de novo.',
        ]);

        try {
            ['token' => $token] = $this->publico->agendar($tenant, $dados);
        } catch (HorarioIndisponivelException $e) {
            return $this->conflito($e);
        }

        return response()->json([
            'redirect' => route('publico.reserva', ['slug' => $tenant->slug, 'token' => $token, 'novo' => 1]),
        ], 201);
    }

    public function reserva(Request $request, string $slug, string $token): Response
    {
        $tenant = $this->tenantAtivo($slug);
        $agendamento = $this->publico->buscarPorToken($tenant, $token) ?? abort(404);

        $resposta = Inertia::render('Publico/Reserva', [
            'estabelecimento' => $this->estabelecimento($tenant),
            'reserva' => $this->publico->resumo($agendamento),
            'token' => $token,
            'novo' => $request->boolean('novo'),
            'politicaCancelamento' => $tenant->regrasAgendamentoConfig()['politica_cancelamento'] ?: null,
        ])->toResponse($request);

        // O link é pessoal: não guardar em cache nem indexar.
        $resposta->headers->set('Cache-Control', 'no-store, private');
        $resposta->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $resposta;
    }

    public function calendario(string $slug, string $token): Response
    {
        $tenant = $this->tenantAtivo($slug);
        $agendamento = $this->publico->buscarPorToken($tenant, $token) ?? abort(404);
        $link = route('publico.reserva', ['slug' => $tenant->slug, 'token' => $token]);

        return response($this->publico->ics($agendamento, $link), 200, [
            'Content-Type' => 'text/calendar; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="agendamento.ics"',
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    public function diasRemarcar(string $slug, string $token): JsonResponse
    {
        $tenant = $this->tenantAgendavel($slug);
        $agendamento = $this->publico->buscarPorToken($tenant, $token) ?? abort(404);
        abort_unless($this->publico->podeRemarcar($agendamento), 409, 'Este agendamento não pode ser remarcado por aqui.');

        return response()->json(['dias' => $this->publico->diasParaRemarcar($agendamento)]);
    }

    public function cancelar(string $slug, string $token): JsonResponse
    {
        $tenant = $this->tenantAtivo($slug);
        $agendamento = $this->publico->buscarPorToken($tenant, $token) ?? abort(404);

        try {
            $this->publico->cancelar($agendamento);
        } catch (HorarioIndisponivelException $e) {
            return $this->conflito($e);
        }

        return response()->json(['ok' => true]);
    }

    public function remarcar(Request $request, string $slug, string $token): JsonResponse
    {
        $tenant = $this->tenantAgendavel($slug);
        $agendamento = $this->publico->buscarPorToken($tenant, $token) ?? abort(404);
        $dados = $request->validate([
            'data' => ['required', 'date_format:Y-m-d'],
            'hora' => ['required', 'date_format:H:i'],
        ], [
            'data.required' => 'Escolha o dia.',
            'hora.required' => 'Escolha o horário.',
        ]);

        try {
            $this->publico->remarcar($agendamento, $dados['data'], $dados['hora'], $token);
        } catch (HorarioIndisponivelException $e) {
            return $this->conflito($e);
        }

        return response()->json(['ok' => true]);
    }

    /** Estabelecimento existente e ativo; slug reservado ou desconhecido é 404. */
    private function tenantAtivo(string $slug): Tenant
    {
        abort_if(SlugsReservados::contem($slug), 404);

        return Tenant::where('slug', $slug)->where('ativo', true)->first() ?? abort(404);
    }

    /** Para ações que marcam horário: além de ativo, precisa aceitar agendamento online. */
    private function tenantAgendavel(string $slug): Tenant
    {
        $tenant = $this->tenantAtivo($slug);
        abort_unless($tenant->paginaPublicaDisponivel(), 404);

        return $tenant;
    }

    private function indisponivel(Request $request, Tenant $tenant): Response
    {
        return Inertia::render('Publico/Indisponivel', [
            'estabelecimento' => $this->estabelecimento($tenant),
        ])->toResponse($request);
    }

    /** @return array<string, mixed> só o que a vitrine pública precisa mostrar */
    private function estabelecimento(Tenant $tenant): array
    {
        $agenda = $tenant->agendaConfig();

        return [
            'nome' => $tenant->nome,
            'slug' => $tenant->slug,
            'cidade' => $tenant->cidade,
            'endereco' => $tenant->endereco,
            'rotulo_profissional' => $agenda['profissional'],
            'hoje' => $this->situacaoHoje($tenant),
            'whatsapp' => $this->whatsappPublico($tenant),
        ];
    }

    /**
     * "Aberto agora · até 19:00", "Abre hoje às 14:00" ou "Fechado hoje", no
     * fuso do estabelecimento. Usa o horário de funcionamento do negócio; sem
     * ele, o expediente da equipe (ou dos espaços) de hoje.
     */
    private function situacaoHoje(Tenant $tenant): array
    {
        $agora = Carbon::now($tenant->resolvedTimezone());
        $hhmm = static fn (?string $h): ?string => $h ? substr($h, 0, 5) : null;

        $semana = ($tenant->configuracoes ?? [])['horarios_funcionamento_semana'] ?? null;
        if (is_array($semana) && isset($semana[$agora->dayOfWeek])) {
            $dia = $semana[$agora->dayOfWeek];
            $periodos = ! empty($dia['ativo']) ? array_map(fn ($p) => [$hhmm($p['abertura'] ?? null), $hhmm($p['fechamento'] ?? null)], $dia['periodos'] ?? []) : [];
        } elseif ($tenant->agendaConfig()['modo'] === 'recurso') {
            $periodos = HorarioFuncionamento::query()
                ->whereIn('recurso_id', $tenant->recursos()->where('ativo', true)->select('id'))
                ->where('dia_semana', $agora->dayOfWeek)->get()
                ->map(fn ($h) => [$hhmm($h->abertura), $hhmm($h->fechamento)])->all();
        } else {
            $periodos = HorarioProfissional::query()
                ->whereIn('profissional_id', $tenant->profissionais()->where('ativo', true)->select('id'))
                ->where('dia_semana', $agora->dayOfWeek)->get()
                ->map(fn ($h) => [$hhmm($h->hora_inicio), $hhmm($h->hora_fim)])->all();
        }

        $periodos = array_values(array_filter($periodos, fn ($p) => $p[0] && $p[1]));
        if ($periodos === []) {
            return ['status' => 'fechado', 'texto' => 'Fechado hoje'];
        }

        // Fechar à meia-noite vem como 00:00.
        $periodos = array_map(fn ($p) => [$p[0], $p[1] <= $p[0] ? '24:00' : $p[1]], $periodos);
        $abre = min(array_column($periodos, 0));
        $fecha = max(array_column($periodos, 1));
        $hora = $agora->format('H:i');
        $mostrar = static fn (string $h): string => $h === '24:00' ? '00:00' : $h;

        foreach ($periodos as [$ini, $fim]) {
            if ($hora >= $ini && $hora < $fim) {
                return ['status' => 'aberto', 'texto' => 'Aberto agora · até '.$mostrar($fim)];
            }
        }
        foreach (collect($periodos)->sortBy(0) as [$ini]) {
            if ($hora < $ini) {
                return ['status' => 'abre', 'texto' => ($hora < $abre ? 'Abre hoje às ' : 'Volta às ').$ini];
            }
        }

        return ['status' => 'fechado', 'texto' => 'Fechado agora · abriu hoje das '.$abre.' às '.$mostrar($fecha)];
    }

    /** Número do WhatsApp do estabelecimento para o cliente tirar dúvidas, só com o número conectado. */
    private function whatsappPublico(Tenant $tenant): ?string
    {
        if (! $tenant->whatsapp_conectado || ! $tenant->telefone_whatsapp) {
            return null;
        }
        $numero = TelefoneBr::normalizar($tenant->telefone_whatsapp);

        return TelefoneBr::valido($numero) ? $numero : null;
    }

    private function servicoDoTenant(Tenant $tenant): Exists
    {
        return Rule::exists('servicos', 'id')->where('tenant_id', $tenant->id)->where('ativo', true);
    }

    private function profissionalDoTenant(Tenant $tenant): Exists
    {
        return Rule::exists('profissionais', 'id')->where('tenant_id', $tenant->id)->where('ativo', true);
    }

    private function conflito(HorarioIndisponivelException $e): JsonResponse
    {
        return response()->json([
            'message' => $e->getMessage(),
            'codigo' => 'horario_indisponivel',
        ], 409);
    }
}
