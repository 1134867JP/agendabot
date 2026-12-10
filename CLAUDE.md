# Agendabot (Agendou) — guia para agentes

SaaS multi-tenant: estabelecimentos (barbearias, quadras, estéticas...) conectam o WhatsApp e os clientes
agendam por conversa com um bot de IA. O dono usa o painel web só para configurar e acompanhar.
Visão geral, rotas, banco e deploy estão no [README.md](README.md); este arquivo traz só o que um agente
precisa para mexer no código sem quebrar nada.

> `docs/historico/` guarda os prompts/specs da primeira versão (`ClaudeService`, `inicio`/`fim`, rotas
> `/configuracoes`...). **Estão defasados**: não use como referência do código atual.

## Stack

Laravel 13 (PHP 8.3) · PostgreSQL 16 · React 18 + TypeScript + Inertia · Vite + Tailwind 4 ·
filas `database` · Evolution API e Meta Cloud (WhatsApp) · Anthropic Claude (config em `config/ai.php`) ·
Asaas (cobrança). Textos de interface, mensagens e nomes de domínio são em português.

## Comandos

```bash
composer setup                 # install, .env, key, migrate, npm install, build
composer dev                   # servidor + queue + logs + vite
php artisan test               # suíte PHP (precisa de PostgreSQL, veja abaixo)
vendor/bin/pint --test         # estilo (CI); sem --test aplica a correção
npm test                       # Vitest (tests/js)
npx tsc --noEmit               # tipos do front
npm run build                  # tsc + vite build
npm run e2e                    # Playwright (job `e2e` do CI; ver tests/e2e)
```

**Testes PHP**: usam PostgreSQL de verdade (`phpunit.xml`: banco `agendou_testing`, usuário/senha
`postgres`) porque dependem de `EXCLUDE USING gist`, `pg_advisory_xact_lock` e `FILTER`. SQLite não serve.
Não precisam do `npm run build` (o `TestCase` chama `withoutVite()`).

## Arquitetura em uma tela

```
Evolution/Meta → POST /webhook/{slug}  (WebhookController / MetaWebhookController: valida token)
  → ProcessarMensagemWhatsapp (job, fila messages)
  → ProcessadorMensagemRecebida / ConfirmacaoPresencaService (SIM/NÃO, SAIR/VOLTAR: texto fixo, sem IA)
  → AgendouAgentService (tool use) → AiOrchestrator → provider (hoje só Claude; fallback via AI_FALLBACK_PROVIDERS) em app/Services/AI
  → AgendamentoService (cria/cancela/reagenda) → WhatsAppManager → provider (Evolution ou Meta Cloud)
```

- `AgendouAgentService` é o cérebro do bot; `ClaudeAgentService` é só um alias `@deprecated`.
  Os prompts ficam em `AgentPromptBuilder`. O serviço tem **travas** que descartam respostas em que a IA
  afirma uma ação (cancelei, remarquei, "tenho 14h") sem a ferramenta correspondente ter rodado no turno.
  Qualquer mudança no bot deve manter `tests/Feature/Bot*Test.php` passando.
- Modelo atual: `profissionais` + `servicos` + `recursos` (quadras), horários em `horarios_profissional` e
  `horarios_funcionamento`, agendamentos em `agendamentos`: a referência é `data_hora` + `duracao_minutos`
  (`inicio`/`fim` são colunas legadas que ainda coexistem; há consultas com `COALESCE(data_hora, inicio)`). Há pacotes, lista de espera, séries (horário fixo), bloqueios, avaliações, comissão.
- Painel do dono: rotas `/painel/*` (middleware `tenant` + `subscription`), controllers em
  `app/Http/Controllers/Tenant`. Super admin: `/superadmin/*`. Páginas públicas: `routes/publico.php`.
- Telas Inertia em `resources/js/Pages`, componentes em `resources/js/Components`.

## Regras que não podem ser quebradas

1. **Isolamento entre tenants é manual.** Não há global scope nem scoped bindings. Todo método de
   controller do painel que recebe um model por route binding precisa conferir o dono
   (`abort_unless($x->tenant_id === ...)`, `TenantAccess::assert*()` ou checar `->users()`).
   `tests/Feature/TenantIsolamentoRotasTest.php` é uma **trava de regressão**, não uma prova: lê o código
   de cada método de rota com model binding e falha se não achar `$x->tenant_id`, `TenantAccess::assert*()`
   ou `->users()`. Não pega, por exemplo, `int $id` com `find()` sem escopo, nem uma checagem presente
   mas errada. Consultas também filtram por `tenant_id` e, para o papel `profissional`, passam por
   `App\Support\TenantAccess`.
2. **Double-booking**: criar/reagendar usa `pg_advisory_xact_lock` por profissional (`AgendamentoService`)
   mais conferência de sobreposição. Não crie `Agendamento` por fora do service.
3. **Webhooks** autenticam por token com `hash_equals` e respondem 401 igual para slug inexistente e
   token errado (não revelam quais estabelecimentos existem). Nunca compare segredo com `===`.
4. **Jobs: `$tries` e `$timeout` explícitos, com `$timeout` abaixo do `retry_after` da fila onde rodam.**
   O worker `interactive` (filas `messages`, `notifications`, `default`) usa `--tries=3 --timeout=90` e
   `retry_after` de 90s; job que pode passar disso vai para `maintenance`/`sync` (worker `batch`,
   timeout 600, `retry_after` 660 no `docker-compose.yml`). Job de varredura agendada não deve
   ser reexecutado (`$tries = 1`): o scheduler o redispara. Só os quatro jobs de varredura da fila
   interativa têm teste (`JobsDeVarreduraConfigTest`); alguns jobs antigos ainda não declaram `$timeout`.
5. **Privacidade**: logs passam por `RedactSensitiveData` (telefone, e-mail, conteúdo). Não logue
   mensagem de cliente em texto puro. Credenciais de integração não são mass-assignable (`forceFill`).
6. **Fuso**: banco em UTC; exibição no fuso do estabelecimento (`America/Sao_Paulo` por padrão).
7. Segredos nunca vão para o front nem para o repositório (o CI recusa padrões de chave).

## Convenções

- Validação em `FormRequest` ou `$request->validate`; `Rule::exists(...)->where('tenant_id', ...)` para
  qualquer id vindo do cliente.
- Regra de negócio em `app/Services`, não em controller nem em model.
- Mudou comportamento? Escreva ou ajuste teste. Bug de bot: reproduza em `tests/Feature/Bot*Test.php`.
- Commits e PRs em português, no estilo `fix(bot): ...` / `feat(painel): ...`.
- Antes de abrir PR: `vendor/bin/pint --test`, `php artisan test`, `npm test`, `npx tsc --noEmit`.
