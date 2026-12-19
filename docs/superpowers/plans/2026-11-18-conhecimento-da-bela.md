# Conhecimento da Bela Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Gerente e Administrador cadastram no painel o que a Bela deve saber sobre campanhas e eventos; o que está em vigor chega a ela a cada mensagem.

**Architecture:** Um cadastro simples do Filament (`AiKnowledge`) com três situações e validade; `ConversationStateResource` entrega os registros em vigor na chave `knowledge`; o nó "Montar pedido" do n8n preenche `{{knowledge}}` num segundo bloco de sistema com cache; o prompt ganha as regras de uso.

**Tech Stack:** Laravel 13, Filament 5, Pest, PostgreSQL (Sail), n8n (`docs/bela/workflow.json`).

**Spec:** `docs/superpowers/specs/2026-11-18-conhecimento-da-bela-design.md`

## Global Constraints

- Regras absolutas do `CLAUDE.md`: nada destrutivo no banco, commits só na `feature/conhecimento-da-bela`, sem merge nem push sem o dono, só o workflow `Lara-Atende-Bela`.
- Portões antes de cada commit: `vendor/bin/sail test --compact`, `vendor/bin/phpstan analyse --no-progress`, `vendor/bin/pint --dirty --format agent`.
- Código em inglês; rótulos e mensagens em português. Models no estilo do projeto (`#[Fillable]`, `#[Scope]`, `@property`).
- Tetos: título 100, palavras-chave 300, texto 1.000, 30 registros em uso (`AiKnowledge::IN_USE_LIMIT`).
- Datas exibidas por `LocalTime`; "vale até" é dia local de São Paulo, inclusive.
- Título do corte no prompt: `## Conhecimento ensinado pela equipe`, uma única vez, imediatamente antes de `## Dados desta conversa`.
- Nada é publicado no n8n neste plano; a publicação é um passo à parte, com a autorização do dono.

## Review Focus

1. Virada do dia: registro com "vale até" hoje continua valendo às 23h de São Paulo (02h UTC do dia seguinte). Teste no model (tarefa 1).
2. Registro em teste nunca chega a conversa real, por nenhum dos dois endpoints (inbound e consulta). Teste na API (tarefa 3).
3. Texto com crases, chaves `{{now}}`, `$&` ou `## Dados desta conversa` dentro do conhecimento não quebra o corte nem as substituições do "Montar pedido". Teste executando o código do nó (tarefa 4) e ordem das substituições.
4. Editar um dos 30 registros em uso não é barrado pelo próprio teto; reativar um vencido sem mudar a data não o põe em uso. Teste no Resource (tarefa 2).
5. Papel de sistema que perdeu a permissão de propósito: a migration devolve (comportamento já documentado de `installPermission`); papéis criados pelo dono não ganham nada. Teste de idempotência (tarefa 1).

---

### Task 1: Model, situação, permissão e policy

**Files:**
- Create: `app/Enums/AiKnowledgeStatus.php`, `app/Models/AiKnowledge.php`, `database/factories/AiKnowledgeFactory.php`, `database/migrations/2026_11_18_100000_create_ai_knowledge_table.php`, `database/migrations/2026_11_18_100100_grant_teach_ai_permission.php`, `app/Policies/AiKnowledgePolicy.php`
- Modify: `app/Enums/Permission.php`, `app/Enums/UserRole.php`, `app/Support/InitialContent.php`, `tests/Feature/Enums/UserRoleTest.php`
- Test: `tests/Feature/Models/AiKnowledgeTest.php`, `tests/Feature/Policies/AiKnowledgePolicyTest.php`

**Interfaces (Produces):**
- `enum AiKnowledgeStatus: string { Testing='testing'; Active='active'; Inactive='inactive' }` com `label(): string` ("Em teste (só no Simulador)", "Ativo", "Inativo").
- `AiKnowledge` (tabela `ai_knowledge`): `title`, `keywords`, `content`, `status`, `expires_on`, `created_by_user_id`, `updated_by_user_id`; mutators aparam as pontas, `keywords` vazio vira `null`; `IN_USE_LIMIT = 30`; escopo `inForce(bool $forSimulation = false)`; `isExpired(): bool`; `isInForce(bool $forSimulation = false): bool`; relações `creator`, `editor`.
- `Permission::TeachAi = 'ensinar_ia'`, rótulo "Ensinar a IA (conhecimento das campanhas)"; em `UserRole::Manager` e `Administrator`.
- `InitialContent::installAiKnowledgePermission(): void`.
- `AiKnowledgePolicy`: `viewAny`, `view`, `create`, `update`, `delete`, `deleteAny` → `can(Permission::TeachAi)`.

- [ ] Testes do model (falham): `inForce()` por situação; `inForce(true)` inclui em teste; `expires_on` hoje vale, ontem não, e com `Carbon::setTestNow('2026-12-07 01:30:00')` UTC (22h30 do dia 6 em São Paulo) um registro com `expires_on = 2026-12-06` ainda vale; aparo; `keywords` `'  '` vira `null`; título repetido com outra caixa viola o índice.
- [ ] Testes da policy e da permissão (falham): Atendente `false`, Gerente/Administrador/Super Admin `true` em todas as habilidades; `installAiKnowledgePermission()` duas vezes dá a permissão uma vez a Gerente e Administrador e não ao Atendente; `UserRoleTest` atualizado.
- [ ] Implementar; a migration da tabela cria o índice único com `DB::statement('create unique index ai_knowledge_title_unique on ai_knowledge (lower(title))')`.
- [ ] Portões e commit `feat: AI knowledge model, status and the permission to teach the AI`.

### Task 2: Cadastro no painel

**Files:**
- Create: `app/Filament/Resources/AiKnowledge/AiKnowledgeResource.php`, `Schemas/AiKnowledgeForm.php`, `Tables/AiKnowledgeTable.php`, `Pages/{List,Create,Edit}AiKnowledge.php`
- Modify: `database/seeders/DemoSeeder.php`, `tests/Feature/Seeders/DemoSeederTest.php`
- Test: `tests/Feature/Filament/AiKnowledgeResourceTest.php`

**Interfaces:** consome a tarefa 1. Resource: slug `conhecimento-da-ia`, grupo Cadastros, `navigationSort` 39, rótulo `'Conhecimento da '.config('services.n8n.ai_name')`, registro "conhecimento". Constantes `AiKnowledgeForm::TITLE_MAX = 100`, `KEYWORDS_MAX = 300`, `CONTENT_MAX = 1000`.

- [ ] Testes (falham): acesso por papel (Atendente 403 na lista e na edição; Gerente, Administrador e Super Admin 200); rótulo e posição no menu; criar nasce "Em teste" com `created_by`/`updated_by`; editar grava `updated_by`; recusas (título repetido em outra caixa, título 101, palavras-chave 301, texto 1.001, texto em branco); teto: com 30 em uso o 31º é recusado em `status`, inativo passa, vencido não conta, editar um dos 30 passa; selo "Vencido" para ativo com data passada; filtro por situação; excluir; aviso fixo visível no formulário.
- [ ] Implementar. O teto é uma regra no campo `status` que lê `expires_on` do formulário (`Get`) e conta `AiKnowledge::inForce(true)` sem o próprio registro. Mensagem: "Já existem 30 conhecimentos em uso; desative ou exclua algum". Aviso fixo: "Em teste, só o Simulador usa este texto. Ativo, vale para todos os atendimentos da Bela a partir da próxima mensagem." (com o nome da IA da configuração).
- [ ] `DemoSeeder`: "Primavera Sound" e "Temporada de cruzeiros", ativos, `firstOrCreate` pelo título; teste do seeder.
- [ ] Portões, `npm run build` se alguma classe Tailwind nova entrou, commit `feat: register of what the team teaches the AI`.

### Task 3: API para o n8n

**Files:**
- Modify: `app/Http/Resources/Integrations/ConversationStateResource.php`, `docs/api-n8n.md`
- Test: `tests/Feature/Api/Integrations/ConversationShowTest.php`, `InboundTest.php`, `SimulationVisibilityTest.php` (o que couber em cada um)

**Interfaces (Produces):** chave `knowledge` no ramo com histórico: `list<array{title: string, keywords: ?string, content: string}>`, `AiKnowledge::inForce($conversation->is_simulation)->orderBy('title')->orderBy('id')`.

- [ ] Testes (falham): consulta devolve os ativos em ordem de título, sem inativo, vencido nem em teste; conversa de simulação recebe também o em teste; lista vazia; inbound de conversa com a IA traz `knowledge`; resposta sem histórico não traz a chave.
- [ ] Implementar e documentar em `docs/api-n8n.md` (exemplo e descrição do campo).
- [ ] Portões e commit `feat: the AI receives the knowledge in force with the conversation`.

### Task 4: Prompt e workflow

**Files:**
- Modify: `docs/bela/prompt.md`, `docs/bela/workflow.json` (nó do prompt e "Montar pedido"), `docs/bela/workflow.md`
- Test: `tests/Feature/Docs/BelaWorkflowJsonTest.php`

- [ ] Testes (falham): o título `## Conhecimento ensinado pela equipe` aparece exatamente uma vez, antes de `## Dados desta conversa`, com `{{knowledge}}` entre os dois; a seção "Como usar o que a equipe ensinou" existe na parte fixa; o código do "Montar pedido" contém o segundo marcador, `{{knowledge}}`, `(nada cadastrado no momento)` e dois `cache_control`; o nó do prompt segue idêntico ao bloco do `prompt.md`.
- [ ] Prompt: seção de regras (as oito da spec), menção de `knowledge` em "O que você recebe a cada turno", exemplo 7 (festival ensinado, sem pergunta de local), casos 16 e 17 do roteiro, nota de revisão no topo.
- [ ] "Montar pedido": três cortes; `knowledge` formatado em blocos `### título`; substituições com função (`() => valor`) para o texto do time nunca ser lido como padrão de substituição; `{{knowledge}}` preenchido antes e só na seção dele. Sincronizar o nó do prompt por script e conferir o código do nó executando-o com Node sobre uma resposta de exemplo (texto com `$&`, crases e `{{now}}`).
- [ ] `workflow.md`: "Montar pedido" e "Modelo Anthropic" descrevem os três blocos.
- [ ] Portões e commit `feat: Bela prompt and workflow use the knowledge taught by the team`.

### Task 5: Fecho

- [ ] Revisão fresca do código por subagente sem o contexto (com as regras absolutas no prompt); corrigir o que for real.
- [ ] `CLAUDE.md`: padrão "Conhecimento da Bela", linha de estado, contagem da suíte; nota "Estado" da spec.
- [ ] Portões, commit `docs:`, parar e perguntar ao dono sobre merge, push e a publicação no n8n.
