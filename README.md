# Agendou

Plataforma SaaS multi-tenant de agendamento via WhatsApp com bot de IA. Estabelecimentos conectam seu WhatsApp Business e passam a receber agendamentos automaticamente — sem que o cliente precise instalar nada.

## Sumário

- [Visão geral](#visão-geral)
- [Stack](#stack)
- [Arquitetura](#arquitetura)
- [Banco de dados](#banco-de-dados)
- [Services](#services)
- [Jobs e filas](#jobs-e-filas)
- [Rotas](#rotas)
- [Middleware](#middleware)
- [Bot de IA](#bot-de-ia)
- [Planos e cobrança](#planos-e-cobrança)
- [Frontend](#frontend)
- [Configuração](#configuração)
- [Deploy](#deploy)
- [Testes](#testes)

---

## Visão geral

- **Cliente final** agenda pelo WhatsApp do estabelecimento em linguagem natural — sem instalar nada
- **Dono do estabelecimento** configura profissionais, serviços e horários pelo painel web
- **Bot** usa Claude API (Haiku 4.5) com tool use para conduzir a conversa e criar o agendamento
- **Atendente humano** pode assumir qualquer conversa a qualquer momento; ao enviar uma mensagem pelo painel, o takeover acontece automaticamente
- **Super admin** gerencia todos os tenants, visualiza logs em tempo real e monitora custo de IA por empresa

---

## Stack

| Camada | Tecnologia |
|--------|------------|
| Backend | Laravel 13 (PHP 8.3) |
| Frontend | React 18 + TypeScript + Inertia.js |
| Banco | PostgreSQL 16 |
| Fila | Laravel Queue por prioridade (database; Redis/Horizon compatível) |
| WhatsApp | Evolution API (WHATSAPP-BAILEYS) |
| IA | Anthropic Claude API — `claude-haiku-4-5-20251001` |
| Build | Vite + Tailwind CSS |
| Deploy | Docker Compose + GitHub Actions |
| Pagamentos | Asaas (gateway brasileiro) |

---

## Arquitetura

```
Cliente WhatsApp
      │  mensagem
      ▼
Evolution API ──── webhook ────► POST /webhook/{tenant-slug}
                                          │
                                          ▼
                                WebhookController
                                (identifica tenant, filtra fromMe)
                                          │
                                          ▼
                               ProcessarMensagemWhatsapp (Job)
                               tries=3, backoff=30/60/120s
                                          │
                     ┌────────────────────┼──────────────────────┐
                     ▼                    ▼                       ▼
             AgendouAgentService   AgendamentoService    WhatsAppManager
             (tool use + caching)  (criar/cancelar/      (enviar resposta
                     │              reagendar)             WhatsApp)
                     ▼
               TokenUsage
             (log de custo por chamada)
```

**Fluxo de uma mensagem:**

1. Evolution API recebe mensagem e envia ao webhook `/webhook/{slug}`
2. `WebhookController` identifica o tenant pelo slug, filtra mensagens `fromMe`, e despacha `ProcessarMensagemWhatsapp`
3. O job verifica duplicatas por `evolution_message_id`, cria/atualiza `Cliente` e `Conversa`
   - Antes de despachar o job, o webhook verifica se a mensagem é só **SAIR** (ou parar/stop/cancelar lembretes) ou **VOLTAR**: nesse caso o `PreferenciaMensagensService` liga/desliga as mensagens automáticas do cliente, responde com texto fixo e a mensagem não vai para o bot. Lembretes e confirmações automáticas passam por `OutboundMessageService::podeEnviarAutomatica()` (propósitos em `OutboundMessage::PROPOSITOS_AUTOMATICOS`).
   - Em seguida, se a mensagem é só a resposta ao pedido de confirmação do lembrete (SIM, ok, 👍, NÃO, "não vou", cancela…) e o cliente tem horário futuro aguardando resposta, o `ConfirmacaoPresencaService` confirma (`confirmed_by_client_at`) ou cancela pelo `AgendamentoService` (`recusado_pelo_cliente_em`) e responde com texto fixo. Mensagens ambíguas seguem para o bot.
4. Se a conversa está em atendimento humano, salva a mensagem e não aciona o Claude
5. O job verifica o limite de agendamentos via bot do plano e envia aviso ao dono caso necessário
6. Monta histórico das últimas 12 mensagens (ajustado para garantir que começa com `role=user`)
7. `AgendouAgentService` processa via tool use (até 6 rodadas de agentic loop)
8. Registra `TokenUsage` e envia a resposta ao cliente via Evolution API

---

## Banco de dados

### Tabelas principais

| Tabela | Descrição |
|--------|-----------|
| `tenants` | Estabelecimentos (donos da conta SaaS) |
| `tenant_users` | Relação usuário ↔ tenant com papel (admin/operador) |
| `profissionais` | Barbeiros, fisioterapeutas, professores, etc. |
| `horarios_profissional` | Expediente por dia da semana (hora_inicio/hora_fim) |
| `servicos` | Corte, massagem, aula, etc. — com duração e faixa de preço |
| `opcoes_extras` | Convênios, formas de pagamento, produtos adicionais |
| `clientes` | Clientes finais (identificados pelo telefone WhatsApp) |
| `agendamentos` | Registros de agendamento com status e origem |
| `conversas` | Estado da conversa WhatsApp por cliente |
| `mensagens` | Histórico de mensagens por conversa |
| `token_usages` | Custo da Claude API por chamada e por tenant |
| `cobrancas_bot` | Registro de cobranças variáveis por agendamento via bot |
| `subscription_events` | Eventos de assinatura vindos do Asaas |
| `recursos` | Legado v1 — slots de tempo agendáveis genéricos |
| `horarios_funcionamento` | Legado v1 — horários de funcionamento por recurso |

### Campos relevantes de `tenants`

```
nome, slug, tipo_servico, evolution_instance, whatsapp_conectado
subscription_status, trial_ends_at, subscription_ends_at, plano
ramo_negocio, descricao_negocio, cidade, endereco, horarios_funcionamento
nome_agente, tom_voz, instrucoes_extras, bot_ativo
taxa_agendamento_bot, isento_cobranca
```

### Anti double-booking

Cada profissional usa `pg_advisory_xact_lock` na transação de criação/reagendamento para serializar escritas concorrentes. O conflito é verificado via range overlap:

```sql
-- Detecta agendamentos sobrepostos ao slot [inicio, fim)
WHERE profissional_id = ?
  AND status != 'cancelado'
  AND data_hora < :fim
  AND (data_hora + (duracao_minutos * INTERVAL '1 minute')) > :inicio
```

Em produção também existe uma constraint PostgreSQL `btree_gist` herdada da v1:
```sql
EXCLUDE USING gist (
    recurso_id WITH =,
    tstzrange(inicio, fim) WITH &&
) WHERE (status != 'cancelado')
```

---

## Services

### `ClaudeAgentService`

Cérebro do bot. Constrói o system prompt com dados reais do tenant (profissionais, serviços, opções extras, horários, tom de voz, instruções específicas) e executa um loop agentic de até 6 rodadas com as ferramentas abaixo.

**Ferramentas (tool use):**

| Ferramenta | O que faz |
|-----------|-----------|
| `buscar_slots` | Retorna horários disponíveis nos próximos N dias (máx 7) por profissional |
| `criar_agendamento` | Registra o agendamento — obrigatório antes de confirmar ao cliente |
| `confirmar_agendamento` | Confirma agendamento no status `agendado` → `confirmado` |
| `cancelar_agendamento` | Cancela o agendamento pendente do cliente |
| `listar_agendamentos_cliente` | Lista os próximos agendamentos ativos do cliente |
| `reagendar_agendamento` | Altera data/hora (e opcionalmente profissional/serviço) de um agendamento existente |
| `transferir_para_humano` | Muda `status_v2` da conversa para `aguardando_humano` |

**Prompt caching:** o bloco estático do system prompt (profissionais, serviços, regras) é marcado com `cache_control: ephemeral`, gerando ~70% de economia em cache hits.

**Regras críticas do prompt:**
- Jamais invente horários — use apenas os retornados por `buscar_slots`
- Nunca confirme agendamento sem chamar `criar_agendamento` com sucesso
- Mensagens curtas (máx 3 linhas)
- Após 2 tentativas sem entender ou cliente irritado → `transferir_para_humano`

### `AgendamentoService`

Responsável por criar, cancelar e reagendar agendamentos com isolamento de tenant e proteção de concorrência.

- `criarAgendamentoV2`: valida pertencimento do profissional e serviço ao tenant, verifica expediente do profissional no dia da semana, trava advisory, verifica conflito por range overlap e persiste
- `reagendar`: mesma lógica de lock e overlap, exclui o próprio agendamento da verificação
- `buscarHorariosDisponiveis`: itera profissionais ativos do tenant e agrega slots livres dos próximos N dias

### `EvolutionApiService`

Wrapper da Evolution API v2:

| Método | Endpoint |
|--------|----------|
| `enviarMensagem` | `POST /message/sendText/{instance}` |
| `criarInstancia` | `POST /instance/create` |
| `obterQrCode` | `GET /instance/connect/{instance}` |
| `statusInstancia` | `GET /instance/fetchInstances` |
| `configurarWebhook` | `POST /webhook/set/{instance}` |
| `desconectarInstancia` | `DELETE /instance/logout/{instance}` |

### `IntencaoService`

Pré-filtro leve que detecta respostas simples de confirmação ("sim", "ok", "confirma") ou cancelamento ("não", "cancela", "desisto") antes de chamar o Claude, reduzindo custo de API para casos triviais.

### `AsaasService`

Integração com gateway de pagamentos Asaas para criar clientes, cobranças e assinaturas.

---

## Jobs e filas

| Job | Responsabilidade |
|----|-----------------|
| `ProcessarMensagemWhatsapp` | Orquestra todo o fluxo do bot (tries=3, backoff 30/60/120s, timeout 90s) |
| `CreateEvolutionInstanceJob` | Cria instância na Evolution API após onboarding |
| `ExpirarConversasInativasJob` | Reseta conversas sem atividade há mais de 30 min para evitar estados corrompidos |
| `EnviarLembretesJob` | Envia lembrete de agendamento via WhatsApp (2h antes na barbearia, 24h nos demais), pedindo SIM ou NÃO |
| `AlertarSemConfirmacaoJob` | A cada 5 min, marca `alerta_sem_confirmacao_em` em quem não respondeu ao lembrete até X horas antes (Regras da agenda, padrão 3h); aparece na tela Hoje e no sino |
| `BackupELimparHistoricoJob` | Aplica a retenção de mensagens do plano: 30 dias no Starter, 90 no Pro e ilimitada no Business |
| `SincronizarConversasWhatsappJob` | Sincroniza conversas e nomes via API do Evolution (com lock para evitar duplicatas) |
| `VerificarTrialExpiradoJob` | Verifica trials vencidos e envia e-mail de aviso |
| `GerarCobrancaBotJob` | Gera cobranças variáveis mensais por agendamento via bot |

Fila configurada com `QUEUE_CONNECTION=database`. As prioridades são `messages`, `notifications`,
`financial`, `sync`, `maintenance` e `default`. O worker de produção consome nessa ordem. Para
escalar, altere `QUEUE_CONNECTION=redis`, configure o Redis e adicione Horizon sem mudar os jobs.

## Confiabilidade, privacidade e integrações

- `/health` verifica banco e falhas recentes da fila; o deploy usa esse endpoint e restaura a imagem anterior em caso de falha.
- Pushes na branch `develop` podem publicar em homologação usando os secrets `STAGING_HOST`, `STAGING_USER` e `STAGING_SSH_KEY`.
- Contextos de log passam por mascaramento central de telefone, e-mail, nomes e conteúdo de mensagens.
- Clientes podem ter seus dados exportados e anonimizados, preservando somente registros financeiros sem identificação pessoal.
- O cadastro registra a versão e o horário de aceite dos Termos de Uso e da Política de Privacidade.
- O provisionamento das integrações só começa depois da verificação do e-mail do titular.
- Eventos operacionais medem tempo de resposta, falhas de Claude/Evolution/Google e receita originada pelo bot.
- Lista de espera, cobrança de sinal PIX, confirmação antecipada, no-show e sincronização Google Calendar fazem parte do domínio comercial.

### Google Calendar

Configure `GOOGLE_CLIENT_ID` e `GOOGLE_CLIENT_SECRET` e cadastre a URL de callback
`/painel/integracoes/google-calendar/callback` no Google Cloud. Tokens são criptografados no banco.

---

## Rotas

### Site público

```
GET  /          Landing page
GET  /precos    Página de preços
GET  /termos    Termos de Uso
GET  /privacidade Política de Privacidade
```

### Página pública de agendamento (sem login, `routes/publico.php`, carregado por último)

```
GET  /{slug}                                   Cliente escolhe serviço → profissional ou "qualquer um" → dia → horário → nome e WhatsApp
GET  /{slug}/disponibilidade                   Horários livres (mesmo cálculo do bot: AgendamentoService::buscarHorariosDisponiveis)
POST /{slug}/agendar                           Cria o agendamento (origem `pagina_publica`) e envia a confirmação por WhatsApp
GET  /{slug}/reserva/{token}                   Link pessoal para ver, cancelar ou remarcar (token guardado só como SHA-256)
GET  /{slug}/reserva/{token}/disponibilidade
POST /{slug}/reserva/{token}/cancelar
POST /{slug}/reserva/{token}/remarcar
```

Só abre para estabelecimento ativo, com assinatura em dia, no modo agendamento e com agenda por profissional.
Gravações limitadas a 5/min e 20/h por IP; até 3 reservas futuras por telefone pela página.
Caminhos do sistema não podem virar slug: a lista fica em `App\Support\SlugsReservados` e um teste garante
que toda rota nova de primeiro nível entre nela.

### Onboarding

```
GET  /cadastro              Passo 1: criar conta
POST /cadastro
GET  /email/verify          Solicitar/confirmar verificação do e-mail
GET  /cadastro/plano        Passo 2: escolher plano (após verificação)
POST /cadastro/checkout     Iniciar pagamento Asaas
GET  /cadastro/personalizar Passo 3: configurar tenant
POST /cadastro/personalizar
GET  /cadastro/sucesso      Tela de boas-vindas
POST /cadastro/pular        Pular pagamento (trial)
```

### Painel do estabelecimento (`/painel/*`, middleware: `auth`, `verified`, `tenant`, `subscription`)

```
GET    /painel                       Dashboard (agendamentos do dia)
GET    /painel/agenda                Agenda visual por profissional
GET    /painel/agenda/disponibilidade Disponibilidade em JSON
GET    /painel/agendamentos          Lista com filtros
POST   /painel/agendamentos          Criar manual
PUT    /painel/agendamentos/{id}     Editar
PATCH  /painel/agendamentos/{id}/cancelar
PATCH  /painel/agendamentos/{id}/concluir
DELETE /painel/agendamentos/{id}
GET    /painel/agendamentos/exportar  CSV
GET    /painel/analytics             Relatórios
GET    /painel/profissionais         CRUD profissionais
POST   /painel/profissionais/{id}/horarios  Sincronizar expediente
GET    /painel/servicos              CRUD serviços
GET    /painel/opcoes-extras         CRUD opções extras
GET    /painel/clientes              Lista de clientes
GET    /painel/clientes/{id}         Perfil + histórico
GET    /painel/conversas             Chat (estilo WhatsApp Web)
POST   /painel/conversas/{id}/assumir       Atendente assume
POST   /painel/conversas/{id}/devolver      Devolver ao bot
POST   /painel/conversas/{id}/enviar        Enviar mensagem
GET    /painel/conversas/notificacoes       Notificações não lidas
GET    /painel/whatsapp              Status da conexão WhatsApp
GET    /painel/whatsapp/qrcode       QR Code em base64
GET    /painel/whatsapp/status       Status em JSON
POST   /painel/whatsapp/desconectar  Logout da instância
GET    /painel/configuracoes         Dados do negócio
PUT    /painel/configuracoes
PUT    /painel/configuracoes/bot     Configurar bot (nome, tom, instruções)
GET    /painel/cobranca/resumo       Custo variável do bot no mês
GET    /painel/equipe                Gerenciar membros da equipe
```

### Super admin (`/superadmin/*`, middleware: `auth`, `superadmin`)

```
GET  /superadmin              Dashboard geral
GET  /superadmin/tenants      Lista tenants (CRUD)
POST /superadmin/tenants/{id}/impersonar   Assumir conta para suporte
DELETE /superadmin/impersonar              Parar impersonar
PATCH  /superadmin/tenants/{id}/toggle-ativo
PATCH  /superadmin/tenants/{id}/toggle-isento
GET  /superadmin/agendamentos  Todos os agendamentos
GET  /superadmin/financeiro    Visão financeira
GET  /superadmin/logs          Logs em tempo real
GET  /superadmin/logs/json     Logs em JSON (paginado, filtro por nível)
GET  /superadmin/jobs          Fila de jobs (falhos)
POST /superadmin/jobs/{id}/retry
POST /superadmin/jobs/retry-all
GET  /superadmin/tokens        Custo Claude API por empresa
```

### Webhooks

```
POST /webhook/{tenantSlug}         WhatsApp (Evolution API)
POST /webhook/asaas                Asaas (pagamentos)
```

---

## Middleware

| Middleware | Função |
|-----------|--------|
| `EnsureHasTenant` | Verifica se há `tenant_id` na sessão, injeta `app('tenant')` e compartilha `$currentTenant` com todas as views |
| `CheckSubscription` | Bloqueia acesso ao painel se a assinatura está vencida — redireciona para `/renovar` |
| `EnsureSuperAdmin` | Verifica flag `is_super_admin` no usuário |
| `HandleInertiaRequests` | Compartilha dados globais com o frontend via Inertia (usuário, tenant, plano, notificações) |

---

## Bot de IA

### Fluxo para novo agendamento

```
Cliente: "quero marcar um horário"
Bot: chama buscar_slots → apresenta opções reais
Cliente: "quarta às 10h com o João"
Bot: "Ok! Corte com João em 01/07 às 10:00, certo?"
Cliente: "sim"
Bot: chama criar_agendamento → sucesso → "Agendado! ✅"
```

### Fluxo para reagendamento

```
Cliente: "preciso mudar meu horário"
Bot: chama listar_agendamentos_cliente → exibe lista
Cliente: "quero mudar o de quarta"
Bot: chama buscar_slots → exibe novos horários disponíveis
Cliente: "pode ser sexta às 14h"
Bot: chama reagendar_agendamento com agendamento_id + nova data/hora → sucesso
```

### Fluxo de transferência para humano

```
Cliente: [mensagem incompreensível x2] ou "quero falar com atendente"
Bot: chama transferir_para_humano
     → conversa.status_v2 = 'aguardando_humano'
     → próximas mensagens do cliente são salvas sem acionamento do Claude
Atendente: abre conversa no painel, envia mensagem
     → conversa.status_v2 = 'em_atendimento_humano'
Atendente: clica "Devolver ao bot"
     → conversa.status_v2 = 'ativa'
```

### Configuração do bot por tenant

No painel em `/painel/configuracoes/bot`:

| Campo | Descrição |
|-------|-----------|
| `nome_agente` | Nome do assistente (ex: "Assistente da Barbearia do João") |
| `tom_voz` | `neutro` \| `formal` \| `descontraido` |
| `instrucoes_extras` | Texto livre com regras específicas do negócio |
| `bot_ativo` | Liga/desliga o bot (se desligado, mensagens são ignoradas) |

---

## Planos e cobrança

### Planos disponíveis

| Plano | Mensalidade | Profissionais | Limite bot/mês | Taxa/agendamento bot |
|-------|------------|---------------|---------------|---------------------|
| Starter | R$ 49,90 | 3 | 100 | R$ 0,40 |
| Pro | R$ 99,90 | 10 | 350 | R$ 0,30 |
| Business | R$ 179,90 | Ilimitado | Ilimitado | R$ 0,20 |

- **Trial:** novos tenants entram em trial por N dias (configurável)
- **Aviso de 80%:** quando o tenant atinge 80% do limite mensal, o dono recebe aviso via WhatsApp
- **Pausa do bot:** ao atingir o limite, o bot responde que o sistema está pausado e pede contato direto
- **Isentos:** tenants com `isento_cobranca=true` não têm limite e não são cobrados pela taxa variável

### Custo da Claude API

Preços em `config/ai.php` (`pricing.claude`), em US$ por milhão de tokens:

| Modelo | Entrada | Saída | Cache write | Cache read |
|--------|---------|-------|-------------|------------|
| Haiku 4.5 (`claude-haiku-4-5-20251001`, padrão) | 1,00 | 5,00 | 1,25 | 0,10 |
| Haiku mais novo (`claude-haiku-5-5`), prompt até 100 mil tokens | 0,10 | 0,50 | 0,125 | 0,01 |
| Haiku mais novo, prompt acima de 100 mil tokens | 0,50 | 2,50 | 0,625 | 0,05 |

O modelo é escolhido por `CLAUDE_MODEL`; o código funciona com os dois (o `ClaudeProvider`
não envia ao modelo novo o que ele recusa e lê a resposta mesmo com blocos de raciocínio).
`CLAUDE_BOT_EFFORT` (padrão `low`) controla o quanto o modelo novo pensa antes de responder.
O modelo novo conta cerca de 30% mais tokens para o mesmo texto; o custo registrado já usa os
tokens reais de cada chamada. Para comparar os modelos em conversas reais (precisa de chave):

```bash
php artisan bot:avaliar-modelo --modelo=claude-haiku-4-5-20251001,claude-haiku-5-5 -v
```

O painel `/superadmin/tokens` exibe custo real por empresa e por modelo, input/output tokens, cache hits, economia gerada pelo cache e quanto o consumo Claude do mês custaria em cada modelo.

---

## Frontend

> Onde mexer em cada coisa (textos, cores, peças): [docs/frontend-onde-mexer.md](docs/frontend-onde-mexer.md).

### Páginas públicas

Mobile first. Textos em `resources/js/conteudo/landing/`, peças em
`resources/js/Components/Landing/`, cores em `resources/css/site.css`.

- `Home.tsx` — página inicial: topo com conversa de exemplo, como funciona, ramos, funcionalidades e chamada final
- `Segmento.tsx` — página de venda por ramo (`/para/{ramo}`)
- `Precos.tsx` — planos (o destaque aparece primeiro no celular) e perguntas
- `Legal.tsx` — Termos de Uso e Privacidade

### Onboarding

- Fluxo de 3 passos: criar conta → escolher plano → personalizar tenant

### Painel do estabelecimento (`resources/js/Pages/Tenant/`)

| Página | Descrição |
|--------|-----------|
| `Dashboard.tsx` | Agendamentos do dia + métricas rápidas |
| `Agenda.tsx` | Calendário semanal por profissional |
| `Agendamentos/Index.tsx` | Tabela com filtros de data/status, cancelar, concluir, criar manual |
| `Analytics.tsx` | Relatórios de volume e receita |
| `Profissionais/` | CRUD com expediente por dia da semana |
| `Servicos/` | CRUD com duração, faixa de preço, flag de avaliação prévia |
| `OpcaoExtra/` | CRUD de convênios/pagamentos |
| `Clientes/` | Lista e perfil com histórico |
| `Conversas/Index.tsx` | Chat estilo WhatsApp Web com busca, badge de não lidas, assumir/devolver |
| `WhatsApp.tsx` | QR Code com polling de status, botão desconectar |
| `Configuracoes/Index.tsx` | Dados do negócio + configurações do bot |

### Painel super admin (`resources/js/Pages/SuperAdmin/`)

| Página | Descrição |
|--------|-----------|
| `Dashboard.tsx` | Visão geral de tenants e agendamentos |
| `Logs.tsx` | Logs em tempo real com filtro por nível (ERROR/WARNING/INFO/DEBUG) |
| `TokenUsage.tsx` | Custo da IA por empresa: tokens, cache hit rate e economia |
| `Tenants/` | CRUD completo + toggle ativo/isento + impersonar |
| `Jobs/Index.tsx` | Fila de jobs falhos com retry individual ou em massa |

### Componentes reutilizáveis

| Componente | Função |
|-----------|--------|
| `WhatsAppConector.tsx` | Badge de status + QR Code com polling automático |
| `AgendamentosTable.tsx` | Tabela responsiva com filtros, badges de status e ações |
| `RecursoForm.tsx` | Formulário de recurso legado v1 com horários de funcionamento |
| `NotificacoesBell.tsx` | Sino com dropdown das últimas 5 mensagens não lidas |
| `ToastNovaMensagem.tsx` | Toast quando chega mensagem nova em conversa ativa |
| `TipoServicoSelector.tsx` | Selector visual de tipo de serviço no onboarding |
| `ConfirmModal.tsx` | Modal de confirmação genérico |
| `ThemeProvider.tsx` | Suporte a tema dark/light |

---

## Barbearia

Recursos pensados para a rotina de barbearia:

| Recurso | Onde configurar |
|---------|-----------------|
| Preço e duração por barbeiro (ex.: barbeiro sênior mais caro) | Profissionais → **Serviços** |
| Vários serviços no mesmo horário (corte + barba), com duração e valor somados | Bot e formulários de agendamento |
| Intervalo de almoço por dia; o bot não oferece horários na pausa | Profissionais → **Horários** |
| Lembrete relativo ao horário (padrão 2h antes; sem envios entre 21h e 8h) | Configurações → Bot |
| Áudio do cliente: o bot pede para escrever (sem transcrição externa, LGPD); o atendente ouve o áudio em Conversas | — |
| Bot pausa quando a equipe responde pelo celular e volta após inatividade | `BOT_RETOMAR_APOS_HUMANO_MINUTOS` |
| Sinal via PIX com 100% do valor na carteira Asaas da barbearia | Configurações → **Pagamentos** |

### Barbearia de demonstração

Cria a "Barbearia do João" (dados fictícios) com três barbeiros, serviços, combo,
almoço, agenda de hoje e dos próximos dias e conversas de exemplo. Pode ser rodado
de novo para restaurar a demonstração:

```bash
DEMO_BARBEARIA_EMAIL=demo@suabarbearia.com DEMO_BARBEARIA_PASSWORD='senha-com-12+' \
  php artisan db:seed --class='Database\Seeders\BarbeariaDemoSeeder'
```

---

## Configuração

### Pré-requisitos

- Docker e Docker Compose
- Instância da [Evolution API](https://github.com/EvolutionAPI/evolution-api) acessível
- Chave da [Anthropic API](https://console.anthropic.com/)
- Conta no [Asaas](https://asaas.com/) (opcional — apenas para cobrança)

### Variáveis de ambiente

Copie `.env.example` para `.env` e preencha:

```env
APP_NAME=Agendou
APP_URL=https://seu-dominio.com

DB_CONNECTION=pgsql
DB_HOST=db
DB_PORT=5432
DB_DATABASE=agendou
DB_USERNAME=postgres
DB_PASSWORD=senha-segura

QUEUE_CONNECTION=database

EVOLUTION_API_URL=http://evolution-api:8080
EVOLUTION_API_KEY=sua-chave-global

CLAUDE_API_KEY=sk-ant-...
CLAUDE_MODEL=claude-haiku-4-5-20251001
CLAUDE_BOT_EFFORT=low

ASAAS_API_KEY=
ASAAS_SANDBOX=true

# E-mail transacional: domínio validado com SPF, DKIM e DMARC configurados.
MAIL_MAILER=smtp
MAIL_SCHEME=smtps
MAIL_HOST=smtp.resend.com
MAIL_PORT=465
MAIL_USERNAME=resend
MAIL_FROM_ADDRESS=contato@seu-dominio.com

Defina `MAIL_PASSWORD` diretamente no ambiente de produção. Não a inclua em
arquivos versionados, documentação ou mensagens.

LEGAL_ENTITY_NAME="Razão social do controlador"
LEGAL_ENTITY_DOCUMENT="CNPJ do controlador"
LEGAL_CONTACT_EMAIL=privacidade@seu-dominio.com
LEGAL_VERSION=2026-08-28
```

O e-mail transacional precisa entregar e-mails antes de abrir o cadastro ao público:
usuários não verificados não acessam o onboarding nem o painel. Atualize `LEGAL_VERSION` sempre que
os documentos legais mudarem; novos aceites ficam vinculados à versão publicada.

### Subir com Docker

```bash
docker compose up -d

# Primeira vez: migrar banco e criar o super admin configurado no .env
docker exec -it agendou-app php artisan migrate --seed
```

O seeder padrão só cria o super admin quando `SUPERADMIN_EMAIL` e
`SUPERADMIN_PASSWORD` (mínimo de 12 caracteres) estiverem configurados. O tenant de
demonstração da Odonto Excellence deve ser criado apenas manualmente, com as variáveis
`ODONTO_SEEDER_EMAIL`, `ODONTO_SEEDER_PASSWORD` e `ODONTO_SEEDER_WHATSAPP` preenchidas.

### Desenvolvimento local

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate
php artisan migrate --seed

# Inicia Laravel, queue worker, log viewer e Vite simultaneamente
composer run dev
```

---

## Deploy

O arquivo `.github/workflows/deploy.yml` faz deploy automático via SSH no push para `master`.

**Secrets necessários no GitHub:** `VPS_HOST`, `VPS_USER`, `VPS_SSH_KEY`

O script `deploy.sh` executa no servidor:
1. `git pull`
2. Build da imagem Docker sem cache
3. Recria o container `app` com `--force-recreate`
4. Aguarda o app subir (health check com `php artisan --version`)
5. Roda migrações pendentes
6. Recria worker e scheduler com a nova imagem
7. Limpa imagens antigas

---

## Estrutura de arquivos

```
app/
├── Console/Commands/
│   └── ReconfigureWebhooks.php      # Reconfigura webhooks de todos os tenants
├── Exceptions/
│   └── HorarioIndisponivelException.php
├── Http/
│   ├── Controllers/
│   │   ├── Tenant/                  # Todos os controllers do painel do dono
│   │   │   ├── AgendaController.php
│   │   │   ├── AgendamentoController.php
│   │   │   ├── AnalyticsController.php
│   │   │   ├── ClienteController.php
│   │   │   ├── CobrancaController.php
│   │   │   ├── ConfiguracaoController.php
│   │   │   ├── ConversaController.php
│   │   │   ├── EquipeController.php
│   │   │   ├── HorarioController.php
│   │   │   ├── HorarioProfissionalController.php
│   │   │   ├── OpcaoExtraController.php
│   │   │   ├── ProfissionalController.php
│   │   │   ├── RecursoController.php
│   │   │   ├── ServicoController.php
│   │   │   └── WhatsAppController.php
│   │   ├── SuperAdmin/              # Painel super admin
│   │   │   ├── AgendamentoController.php
│   │   │   ├── DashboardController.php
│   │   │   ├── FinanceiroController.php
│   │   │   ├── JobsController.php
│   │   │   ├── LogController.php
│   │   │   ├── TenantController.php
│   │   │   └── TokenUsageController.php
│   │   ├── AsaasWebhookController.php
│   │   ├── DashboardController.php
│   │   ├── LandingController.php
│   │   ├── OnboardingController.php
│   │   ├── SubscriptionController.php
│   │   ├── TenantController.php
│   │   └── WebhookController.php    # Entrada do bot WhatsApp
│   └── Middleware/
│       ├── CheckSubscription.php
│       ├── EnsureHasTenant.php
│       └── EnsureSuperAdmin.php
├── Jobs/
│   ├── ProcessarMensagemWhatsapp.php
│   ├── CreateEvolutionInstanceJob.php
│   ├── ExpirarConversasInativasJob.php
│   ├── EnviarLembretesJob.php
│   ├── BackupELimparHistoricoJob.php
│   ├── SincronizarConversasWhatsappJob.php
│   ├── VerificarTrialExpiradoJob.php
│   └── GerarCobrancaBotJob.php
├── Models/
│   ├── Tenant.php
│   ├── Profissional.php
│   ├── HorarioProfissional.php
│   ├── Servico.php
│   ├── OpcaoExtra.php
│   ├── Cliente.php
│   ├── Agendamento.php
│   ├── Conversa.php
│   ├── Mensagem.php
│   ├── TokenUsage.php
│   ├── CobrancaBot.php
│   ├── SubscriptionEvent.php
│   └── Recurso.php (legado v1)
└── Services/
    ├── ClaudeAgentService.php       # IA + tool use + prompt caching
    ├── AgendamentoService.php       # Criar/cancelar/reagendar com anti double-booking
    ├── EvolutionApiService.php      # WhatsApp via Evolution API
    ├── IntencaoService.php          # Pré-filtro de confirmações simples
    └── AsaasService.php             # Gateway de pagamentos

resources/js/
├── Pages/
│   ├── Home.tsx, Precos.tsx         # Site público
│   ├── Onboarding/                  # Fluxo de cadastro
│   ├── Tenant/                      # Painel do estabelecimento
│   │   ├── Dashboard.tsx
│   │   ├── Agenda.tsx
│   │   ├── Conversas/Index.tsx
│   │   ├── Profissionais/, Servicos/, Agendamentos/
│   │   └── WhatsApp.tsx
│   └── SuperAdmin/
│       ├── Dashboard.tsx
│       ├── Logs.tsx
│       ├── TokenUsage.tsx
│       └── Jobs/Index.tsx
└── Components/
    ├── WhatsAppConector.tsx
    ├── AgendamentosTable.tsx
    ├── NotificacoesBell.tsx
    └── ToastNovaMensagem.tsx

config/
├── plans.php     # Definição de planos Starter/Pro/Business
└── services.php  # Chaves Claude API e Evolution API

routes/
├── web.php       # Todas as rotas web
├── webhooks.php  # Webhooks WhatsApp e Asaas
└── auth.php      # Rotas de autenticação (Breeze)
```

---

## Testes

```bash
php artisan test        # ~800 testes; exige PostgreSQL (banco agendou_testing), não exige npm run build
vendor/bin/pint --test  # estilo
npm test                # Vitest (tests/js)
npx tsc --noEmit        # tipos do front
npm run e2e             # Playwright (tests/e2e)
```

Os testes PHP usam PostgreSQL de verdade porque dependem de `EXCLUDE USING gist`, `pg_advisory_xact_lock`
e `FILTER`. Em `tests/Feature` ficam os fluxos (bot, agenda, webhooks, cobrança, painel); destaques:
`TenantIsolamentoRotasTest` (trava de regressão: toda rota do painel com model binding precisa conter uma checagem de dono do tenant),
`WebhookTest`, `Bot*Test` e `Agendamento*Test` (double-booking). `tests/Unit` cobre regras puras e
`tests/Unit/JobsDeVarreduraConfigTest` trava `$tries`/`$timeout` de quatro jobs de varredura da fila interativa.
