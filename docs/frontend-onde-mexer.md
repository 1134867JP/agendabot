# Frontend: onde mexer

Guia rápido para achar o arquivo certo. Tudo em `resources/`.

## Site público (página inicial, preços, /para/{ramo}, termos)

| Quero mudar…                                   | Arquivo                                          |
|------------------------------------------------|--------------------------------------------------|
| Um texto da página inicial                     | `js/conteudo/landing/home.ts`                    |
| Texto de um ramo (clínicas, barbearias…)       | `js/conteudo/landing/segmentos.ts`               |
| Textos e perguntas da página de preços         | `js/conteudo/landing/precos.ts`                  |
| Termos de Uso / Privacidade                    | `js/conteudo/landing/legal.ts`                   |
| Links do menu e do rodapé, nome da marca       | `js/conteudo/landing/geral.ts`                   |
| Cores do site                                  | `css/site.css` (vira classe: `text-site-texto`)  |
| Espaçamento entre seções                       | `js/Components/Landing/Secao.tsx` (`PADDING_*`)  |
| Ordem das seções de uma página                 | `js/Pages/Home.tsx`, `Precos.tsx`, `Segmento.tsx`|

Peças reaproveitáveis em `js/Components/Landing/`: `Navbar` (menu ☰ no celular),
`Rodape`, `Secao`/`TituloSecao`/`Cartao`, `Botao`, `CelularWhatsApp`,
`Perguntas`, `Garantias`, `BarraCtaCelular` (botão fixo no celular) e `Icone`.

Regras do site:

- **Mobile first.** Classe sem prefixo vale para o celular; `sm:` (≥640px),
  `md:` (≥768px) e `lg:` (≥1024px) só ajustam telas maiores.
- Alvos de toque com pelo menos 44px (`min-h-11`).
- `{dias}` nos textos vira os dias de teste grátis vindos do servidor.
- Preços e limites dos planos **não** ficam no front: vêm de
  `app/Support/PlanoCatalogo.php` / `config/plans.php`.

### Ramo novo (/para/{ramo})

1. Bloco novo em `js/conteudo/landing/segmentos.ts`.
2. Mesma chave em `app/Support/SegmentosLanding.php` — ele libera o endereço
   e tem o título/descrição da prévia do link (WhatsApp e Google não rodam
   JavaScript). **Título e descrição ficam duplicados aqui: mantenha os dois iguais.**
3. Opcional: adicionar à lista "Para quem" em `js/conteudo/landing/home.ts`
   (o teste `tests/js/landing.test.tsx` avisa se o ramo não existir).

## Painel do estabelecimento

- Casca (menu lateral, navegação de baixo no celular): `js/Layouts/AppLayout.tsx`
  e `js/Components/Layout/`.
- Peças de tela (cartão, título de página, estado vazio, selo de status):
  `js/Components/UI/`.
- Cores e fontes do painel (tema claro e escuro): `css/marca.css`.

### Agenda (`js/Pages/Tenant/Agenda.tsx`)

A página só guarda o dia, a semana e o filtro, e junta as partes de
`js/Components/Agenda/`:

| Quero mexer em… | Arquivo |
| --- | --- |
| Topo no celular (‹ dia ›, cadeado, filtros) | `CabecalhoCelular.tsx` |
| Lista do dia no celular | `DayTimeline.tsx` |
| Coluna da esquerda no computador (calendário, legenda) | `PainelLateral.tsx` |
| Barra de cima no computador (Hoje, Dia/Semana, botões) | `BarraFerramentas.tsx` |
| Grade do dia/semana no computador | `Grades.tsx` |
| Agenda sem ninguém cadastrado | `AgendaVazia.tsx` |
| Janela "Novo agendamento": campos / regras e envio | `NovoAgendamentoModal.tsx` / `useNovoAgendamento.ts` |
| Janela "Bloquear horário" e detalhe do bloqueio | `BloqueioModais.tsx` / `useBloqueio.ts` |
| Janela de um agendamento (concluir, faltou, cancelar) | `DetalheModal.tsx` |
| Título com "×" e caixa de erro das janelas | `ModalPartes.tsx` |

`tests/e2e/agenda.spec.ts` cria um agendamento e um bloqueio pela agenda no
computador e no celular.

## Página de agendamento do cliente (/{slug})

`js/Layouts/PublicoLayout.tsx` e `js/Pages/Publico/`.

## Testes

- `npm test` — Vitest (lógica e componentes, `tests/js/`).
- `npm run e2e` — Playwright no computador e num Pixel 7 (`tests/e2e/`);
  `site.spec.ts` falha se alguma página pública rolar para o lado no celular.
