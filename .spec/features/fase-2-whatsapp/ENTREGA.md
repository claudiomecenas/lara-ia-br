# Registro de entrega — fase 2 (WhatsApp por empresa)

Diário de quem executa o plano (`PLAN.md`). Cada fase do `PHASES.md` acrescenta a sua parte; a tarefa T34 fecha o arquivo.

## Linha de base

Medida na tarefa T01, em 2026-12-20, antes de qualquer mudança de código, na branch `feature/fase-2-whatsapp` (commit `c2cb592`, árvore limpa), com `vendor/bin/sail test --compact`.

| Medida | Valor |
|---|---|
| Resultado | verde: 2.682 passaram, 0 falharam |
| Testes | 2.682 |
| Afirmações | 11.871 |
| Duração informada pelo Pest | 706,2 s |
| Duração de relógio do comando | 11 min 49 s (709 s) |
| Arquivos PHP em `tests/` | 243 |

Referência conhecida antes desta medição: 2.682 testes em 733 s, já acima do teto de 670 s da fase 1. Nesta fase não há teto que reprove: a duração de cada fase é só comparada com esta linha de base (RNF-09).

## Duração por fase

| Fase | Testes | Duração da suíte | Diferença contra a linha de base |
|---|---|---|---|
| Linha de base (T01) | 2.682 | 706,2 s | — |
| Fase 1 (T01 a T03) | 2.690 esperados (saldo de +8: em `HostRoutingTest.php` os 2 testes novos somam 9 casos e `pathsOfEverySurface()` sem `/up` tira 2 casos de dataset; `ScheduleTest.php` ganha 1) | não medida dentro da sessão (ver nota) | a anotar a partir do portão 2 do ralph |

Nota da fase 1: a suíte completa rodou uma vez nesta sessão, para a linha de base. Depois das mudanças rodaram só os arquivos tocados pela fase e os que cobrem o código alterado (`tests/Tenancy/HostRoutingTest.php`, `tests/Feature/Console/ScheduleTest.php`, `HarvestContactEmailsTest.php`, `WatchAiRepliesTest.php`, `tests/Tenancy/TimezoneIsolationTest.php`: 74 testes, todos verdes), mais PHPStan (0 erros) e Pint (sem ajuste). A instrução do orquestrador (ralph) proíbe rodar a suíte completa de novo dentro da sessão, porque o portão 2 dele a roda logo depois; a duração da suíte ao fim desta fase é a que o portão 2 informar e não está registrada aqui.

## Testes alterados ou removidos

Todo teste existente alterado ou removido, com o comportamento que deixou de existir (RF-65).

| Tarefa | Teste | Mudança | Comportamento que deixou de existir |
|---|---|---|---|
| T02 | `tests/Tenancy/HostRoutingTest.php`, lista `pathsOfEverySurface()` (alimenta "a subdomain of no company answers 404 on every path" e "the subdomain of a company that is not ready answers 404 on every path") | a lista deixou de trazer `/up` (e o comentário dela passou a dizer que a sonda é a exceção); nenhuma afirmação mudou | `/up` respondia 404 em subdomínio desconhecido e no subdomínio de empresa não pronta; agora responde 200 em qualquer host, sem empresa iniciada (RF-63) |

## Passos do dono

Comandos e ajustes que só o dono roda. Nenhum deles foi executado por quem implementa. A lista completa está na seção "Passos do dono" do `PLAN.md` e é copiada para cá na tarefa T34; as fases anotam aqui o que for aparecendo.

- Fase 1 (T01 a T03): nenhum passo do dono. Não há migration nova nem variável nova no `.env`.
