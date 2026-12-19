# Respostas do dono às dúvidas da SPEC (2026-12-19)

Respostas dadas pelo dono aos cinco marcadores `[NEEDS CLARIFICATION]` da SPEC v1. Valem como decisão.

## 1. RF-01 — `contact_context`

**Saem.** O campo `contact_context` da resposta da API de integrações e a coluna `conversations.contact_context` são removidos, junto com a consulta ao LaraTransfer. Esta é uma exceção declarada ao "não mudar a API `integrations/*`".

## 2. RF-10 — nome padrão do produto

O valor padrão de `config('app.name')` / `APP_NAME` passa a ser **`Lara.IA`**.

## 3. RF-13 — administrador de exemplo

E-mail **`claudio@penseon.com.br`**, senha **`password`**, criado só pelo seeder em `APP_ENV=local`.

Pendências desta resposta, a confirmar com o dono:
- O papel não foi dito (Administrador ou Super Admin).
- O endereço é um e-mail real, e o critério de aceite 5 diz "nenhum dado real (… e-mail …) no repositório". Ou o critério ganha esta exceção declarada, ou o e-mail passa a ser inventado.

## 4. RF-14 — "passo de reserva"

**Mantém.** O provedor de IA de reserva e a rota `POST /api/integrations/ai-fallback` continuam. Onde o texto visível ou a documentação dizem "Reserva" para esse provedor, passa a ser **"IA de Fallback"**. O item da descrição "sem o passo de reserva no fluxo" não se aplica a ele.

## 5. CT-01 — chave `bela` na API

O dono delegou: "resolva da melhor forma para atender a nova realidade do projeto". Decisão do roteador:

- A chave de topo `bela` da resposta de `GET /api/integrations/conversations/{conversation}` é renomeada para **`ai`**, com os mesmos campos; o prompt e o workflow em `docs/` passam a usar `{{ai.name}}` etc. É exceção declarada ao "não mudar a API", justificada por não haver produção nem workflow publicado para este repositório, e é o que permite o critério do grep fechar.
- `google_reviews_url` **continua** nesse bloco: é um dado genérico de qualquer empresa, vindo da configuração e vazio por padrão.
- O restante do contrato `integrations/*` (rotas, demais campos, códigos de resposta) fica igual.

# Respostas às perguntas da análise do clarifier (2026-12-19)

## Q-01 — e-mail do administrador de exemplo

**E-mail inventado fixo:** `admin@example.com`, senha `password`, escrito no seeder. Substitui a resposta 3 acima: `claudio@penseon.com.br` não entra no repositório; nenhum critério ganha exceção.

## Q-02 — papel e time de exemplo

**Super Admin mais 2 ou 3 atendentes inventados** em `example.com`, para as conversas de exemplo continuarem distribuídas. Todos só pelo seeder em `APP_ENV=local`.

## Q-03 — domínio dos e-mails de exemplo

**Afrouxar o critério:** nenhum e-mail nos domínios da empresa removida (`seutransfer`, `penseon`) nem de pessoa real; ficam os `exemplo.*` já inventados e os domínios de provedor de que o detector de erro de digitação precisa, com parte local inventada.

## Q-04 — nome da IA e frases com artigo

- O padrão de `services.n8n.ai_name` passa a ser **`IA`** (substitui "Agente de IA" e "Assistente").
- Na Fase 0 o nome continua vindo só da configuração. A tela para o Super Admin escolher o nome é **fase posterior**: registrar em Scope → Out, como pedido do dono para a fase de configurações.
- Decisão do roteador para as frases com artigo (consequência do padrão "IA"): o nome da configuração aparece onde fica sozinho (autor da mensagem, menu, coluna do quadro, assunto do e-mail); as frases dizem "a IA" / "da IA" ("Simulador da IA", "Fazer a IA responder"). Ajustar o AC 2 do RF-08 para os pontos em que o nome aparece.

## Q-05 — "transfer" como serviço de transporte

**Grep em tudo:** novo AC `grep -riwE "transfers|um transfer|o transfer|de transfer"` com 0 linhas em `app`, `config`, `database`, `resources`, `routes`, `tests` e `docs` (fora dos dois documentos do produto SaaS). Textos de teste e do seeder passam a um negócio fictício neutro.

## Q-06 — logo e ícone

**Nome em texto:** sai o `brandLogo`; o painel mostra o nome de `app.name`; as duas imagens `lara-atende-*` são apagadas e o favicon vira um ícone neutro.

## Q-07 — CLAUDE.md, AGENTS.md e docs/agents

**O executor edita os três à mão na última tarefa**, mantendo as regras absolutas do dono (banco, git, produção, n8n, com o nome do workflow neutro) mais os 8 padrões técnicos. O dono pode rodar o `/ai-context` depois.

## Q-08 — trava do comando de publicação do workflow (decisão do roteador, opção recomendada)

O nome esperado do workflow vem de uma variável de ambiente como as outras `N8N_*` (`N8N_WORKFLOW_NAME`, só o nome da chave no `.env.example`); a trava fica, e sem a variável o comando recusa.

## Ajustes que as respostas obrigam (lista do clarifier, aceita inteira)

Aplicar os cinco itens de "O que as respostas já dadas obrigam a ajustar no resolve" do relatório de análise: exceção declarada da API em Scope Out, RF-18, CT-01 e "Distribution by Repo"; todos os usos de `contact_context` no RF-01 (inclusive `kind` e `previous_conversations`); reescrita do RF-14 com "IA de Fallback" ("reserva" da transcrição de áudio e do polling do Reverb ficam); `feature: bela` no teste e no workflow; raiz do `s3` derivada de `Lara.IA`.
