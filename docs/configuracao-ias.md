# Configuração da IA do Agendou

O Agendou usa **somente o Claude (Anthropic)**, contratado em plano pago, que não
usa os dados enviados para treinar modelos (LGPD). Não existe mais suporte a
provedores de plano gratuito (Gemini, OpenRouter, Cloudflare Workers AI, Groq).

O Laravel é o único orquestrador. O provider apenas recebe o prompt, devolve
texto ou solicitações de ferramentas e nunca acessa diretamente banco, agenda ou
Evolution API.

## Configuração

```env
AI_PROVIDER=claude
AI_FALLBACK_PROVIDERS=
AI_TIMEOUT_SECONDS=30

CLAUDE_API_KEY=sk-ant-...
CLAUDE_MODEL=claude-haiku-4-5-20251001
CLAUDE_BOT_EFFORT=low
```

Valores diferentes de `claude` em `AI_PROVIDER`, `AI_FALLBACK_PROVIDERS` ou em
`tenants.configuracoes.ai` (por exemplo `gemini`, `groq`, `openrouter`) são
ignorados com um `Log::warning` (`AI_PROVIDER_REMOVIDO_IGNORADO`, uma vez por
processo) e o Claude é usado. A lista fechada fica em
`App\Services\AI\ProvedoresPermitidos`. A migration
`limpar_providers_antigos_de_ia_dos_tenants` remove esses valores antigos de
`configuracoes.ai` dos tenants.

Áudios de clientes não são transcritos (a voz do cliente não é enviada a nenhum
serviço de IA): o bot responde com um pedido para escrever a mensagem, sem chamar a
IA, e o atendente ouve o áudio na tela de Conversas.

## Limites globais

Os limites são mensais e opcionais:

```env
AI_MONTHLY_TOKEN_LIMIT=2000000
AI_MONTHLY_COST_LIMIT_USD=20
```

Quando qualquer limite é atingido, o bot não chama outra IA e transfere a conversa
para atendimento humano.

## Configuração por tenant

As chaves nunca são gravadas por tenant. Apenas preferências e limites podem ser
salvos em `tenants.configuracoes.ai`:

```json
{
  "ai": {
    "provider": "claude",
    "models": { "claude": "claude-haiku-4-5-20251001" },
    "monthly_token_limit": 500000,
    "monthly_cost_limit_usd": 5
  }
}
```

Configurações do tenant têm precedência sobre os defaults do `.env`.

## Quando ocorre nova tentativa

O orquestrador tenta o próximo provider da lista (hoje só existe o Claude) para
falhas de conexão e HTTP `400`, `404`, `408`, `409`, `425`, `429`, `500`, `502`,
`503`, `504` e `529`. Erros de autenticação e permissão não têm nova tentativa.

## Custos

Cada chamada registra provider, modelo, tokens, custo estimado, latência e request
ID em `token_usages`. Os preços dos modelos ficam em `config/ai.php`, em dólares
por milhão de tokens. Registros antigos de provedores removidos continuam nos
relatórios do super admin, rotulados como "(histórico)".

Depois de alterar o `.env`:

```bash
php artisan config:clear
php artisan queue:restart
```
