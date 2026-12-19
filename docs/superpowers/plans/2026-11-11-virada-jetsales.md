# Virada do JetSales — Plano de implementação

**Spec:** `docs/superpowers/specs/2026-11-11-virada-jetsales-design.md`. Fase pequena: uma Action, um comando e um roteiro. Execução direta, com TDD, os três portões antes de cada commit e revisão fresca no fim. Regras absolutas do `CLAUDE.md` valem (nada de produção, nada de dados em massa, merge e push só com o ok do dono).

Branch `feature/virada-jetsales`, a partir da `dev`.

### Tarefa 1: `PromoteLegacyConversations` e `legacy:promote-open`

- `App\Actions\Legacy\PromoteLegacyConversations::handle(bool $dryRun = false): LegacyPromotionReport`
- `App\Support\JetSales\LegacyPromotionReport`: `candidates`, `promoted`, `byStage`, `byAssignee`, `awaitingReply`, `outsideWindow`, `kept` (motivos `has_open_conversation`, `contact_trashed`, `older_ticket`), `inactiveStage`.
- `App\Console\Commands\PromoteLegacyConversations`: `legacy:promote-open {--dry-run}`.
- Testes: `tests/Feature/Actions/PromoteLegacyConversationsTest.php` e `tests/Feature/Console/PromoteLegacyConversationsCommandTest.php`, cobrindo a lista "Testes" da spec.
- Sem observers por conversa: um único `Realtime::stagesChanged()` no fim.

### Tarefa 2: roteiro e docs

- `docs/virada-jetsales.md` (roteiro do dono, com os comandos da Meta marcados como "conferir na hora"), `docs/importacao-jetsales.md` (aponta para o roteiro), `docs/dominio.md`, `CLAUDE.md`, estado da spec.

### Tarefa 3: revisão fresca e correções

- Subagente sem o contexto da implementação, com as regras absolutas no prompt; corrigir Critical e Important com teste que falha antes.
