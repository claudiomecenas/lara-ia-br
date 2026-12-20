# Entrega — Fase 1 (empresas)

Registro de quem executa o plano: a linha de base da suíte, a duração ao fim de cada fase, os testes existentes que mudaram e os passos que ficam para o dono.

## Linha de base

Medida em 2026-12-19, na branch `feature/fase-1-empresas`, commit `9551c48`, antes de qualquer mudança de código, com `vendor/bin/sail test --compact`.

| Medida | Valor |
| --- | --- |
| Resultado | passou (0 falhas) |
| Testes | 2.239 |
| Asserções | 8.337 |
| Duração informada pelo Pest | 335,1 s (5 min 35 s) |
| Duração de relógio do comando | 336,9 s (5 min 37 s) |
| **Teto (2 vezes a duração do Pest)** | **670,1 s (11 min 10 s)** |

A comparação de cada fase usa a duração informada pelo Pest (`duration_ms`), na mesma máquina. Passar do teto reprova a fase (RNF-04).

## Duração por fase

| Fase | Data | Testes | Duração (Pest) | Dentro do teto? |
| --- | --- | --- | --- | --- |
| Linha de base | 2026-12-19 | 2.239 | 335,1 s | — |
| 1 — Linha de base e cache no Redis | 2026-12-19 | 2.250 | 361,6 s (6 min 2 s) | Sim (1,08 vez a linha de base) |

Fase 1: 0 falhas, 8.366 asserções. Os 11 testes a mais são `CacheStoreTest` (7) e `CiWorkflowTest` (4). Depois da rodada, os bancos 0 e 1 do Redis (desenvolvimento) seguiam com as mesmas chaves de antes e o banco 15 (cache de teste) ficou vazio.

## Testes alterados ou removidos

Nenhum teste removido até aqui.

| Fase | Arquivo | O que mudou | Comportamento que deixou de existir |
| --- | --- | --- | --- |
| 1 | `tests/Feature/Actions/ReceiveWhatsappMessageTest.php` | No teste "e-mails the administrators, once per window, when a message is refused for an unknown number", `Cache::flush()` virou `TestCache::flush()` (e saiu o `use` de `Cache`). | Nenhum: o teste afirma o mesmo; só a limpeza de cache passou pelo helper com guarda. |
| 1 | `tests/TestCase.php` | Ganhou `setUp()`, que esvazia o cache de teste antes de cada teste. | Nenhum: com `CACHE_STORE=array` cada teste já começava com o cache vazio. |

## Passos do dono

A lista completa é copiada do `PLAN.md` na última tarefa do plano (T38). Quem executa não roda nenhum destes comandos.
