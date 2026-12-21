# Registro de entrega — fase 3 (acesso do dono e nova empresa)

Diário de quem executa o plano (`PLAN.md`). Cada fase do `PHASES.md` acrescenta a sua parte.

## Linha de base

Medida na tarefa T01, em 2026-12-21, antes de qualquer mudança de código, na branch `feature/fase-3-acesso-do-dono` (commit `2958dab`, árvore limpa), com `vendor/bin/sail test --compact`.

| Medida | Valor |
|---|---|
| Resultado | verde: 3.093 passaram, 0 falharam |
| Testes | 3.093 |
| Afirmações | 14.109 |
| Duração informada pelo Pest | 519,2 s (8 min 39 s) |
| Duração de relógio do comando | 8 min 41 s (520,8 s) |
| Arquivos PHP em `tests/` | 275 (igual à contagem da SPEC) |

## Duração por fase

| Fase | Testes | Duração da suíte | Diferença contra a linha de base |
|---|---|---|---|
| Linha de base (T01) | 3.093 | 519,2 s | — |
| Fase 1 (T01 a T03) | 3.106 (saldo de +13: `CentralSchemaTest.php` +3, `CentralRoutesTest.php` 7, `EnsureCentralTest.php` 3) | 526,97 s na primeira passada do portão 2 do ralph (3.105 passaram, 1 falhou; ver nota) | +7,8 s |

Nota da fase 1: a suíte inteira rodou uma vez na sessão, para a linha de base. Depois das mudanças ela não rodou de novo: a instrução do orquestrador (ralph) proíbe, porque o portão 2 dele a roda logo depois da sessão, antes do commit da fase. Rodaram juntos os arquivos da fase e os que cobrem o código alterado: em `tests/Tenancy`, `CentralRoutesTest`, `CentralSchemaTest`, `DataIsolationTest`, `TestTenantsGuardTest`, `HostRoutingTest`, `FilesIsolationTest`, `SessionIsolationTest`, `RealtimeIsolationTest`, `IsolationMatrixTest`, `WhatsappIsolationMatrixTest`, `WhatsappWebhookIsolationTest` e `IntegrationsApiIsolationTest`; e `tests/Feature/Http`, `Broadcasting`, `Config`, `Docs`, `Database` e `Tenancy` (485 testes, 4.028 afirmações, todos verdes em 74,8 s). PHPStan com 0 erros e Pint sem ajuste.

Correção depois do portão 2: a única falha foi `tests/Tenancy/MigrateTenantsTest.php`, que também lista as tabelas do banco central e não tinha sido rodado na sessão. A lista ganhou `sessions`. A suíte inteira depois desta correção fica para a nova passada do portão 2.

Decisões de construção da fase 1, além do plano:

- As APIs do Laravel 13, do Livewire 4 e do Filament 5 foram conferidas no código instalado em `vendor/`, porque o MCP do Boost (`search-docs`) não estava conectado nesta sessão.
- O guarda das rotas dos pacotes está em `AppServiceProvider::guardPackageRoutesByCompany()`. O middleware do upload mantém o que estiver configurado ou, sem configuração, o limite padrão do Livewire (`throttle:60,1`). O Livewire e o Filament leem esses valores ao montar os middlewares da rota, então `boot()` basta.
- O produto não tem tabela `exports`. O teste de que o download ainda chega ao controller no host de `a` entrega à rota uma exportação sem dono: visitante recebe 401 e pessoa autenticada recebe 403, que só o controller devolve.

## Duração de uma criação pela tela

A medir na tarefa T13 (RNF-05).

## Testes alterados ou removidos

| Tarefa | Teste | O que mudou | Comportamento que deixou de existir |
|---|---|---|---|
| T02 | `tests/Tenancy/CentralSchemaTest.php`, "the central folder holds only the four central migrations" (agora "five") | a lista ganhou `2026_12_22_000100_create_sessions_table.php` | o banco central ter só quatro migrations |
| T02 | `tests/Tenancy/CentralSchemaTest.php`, "the central database holds only what belongs to the platform" | a lista ganhou `sessions` | o banco central não ter tabela de sessões |
| T02 | `tests/Tenancy/DataIsolationTest.php`, "there is no table of users, roles or permissions in the central database" | saiu a afirmação de que `sessions` não existe no banco central; as outras três ficam | o mesmo da linha acima. **Fora da lista esperada do RF-42:** a SPEC e o plano não citam este arquivo, mas a afirmação contradiz o RF-04 e o CT-02 |
| T02 | `tests/Tenancy/MigrateTenantsTest.php`, "migrate on the central database creates no business table" | a lista de tabelas centrais ganhou `sessions` | o banco central não ter tabela de sessões. **Fora da lista esperada do RF-42**, e o plano (tarefa da matriz de isolamento) previa este arquivo sem mudança: a lista exata contradiz o RF-04 e o CT-02. A migration de `platform_users` (T04) vai mudar a mesma linha |
| T03 | `tests/Tenancy/HostRoutingTest.php`, "the company routes answer 404 on the central domain, without starting a company" | saiu a afirmação do `POST` na atualização do Livewire com `components` vazio | a rota de atualização do Livewire, sozinha, não responde mais 404 no domínio central; a recusa é por componente ("a Livewire update of a company is refused on the central domain" passa sem mudança) |

Nenhum teste foi removido.

## Passos do dono

1. Aplicar a migration central nova (`2026_12_22_000100_create_sessions_table`), no ambiente local e em produção: `vendor/bin/sail artisan migrate` (em produção, `php artisan migrate`), junto com a publicação do código. Ela só cria a tabela `sessions` no banco central; nenhum banco de empresa muda. Não foi rodada no ambiente local. Sem ela, uma atualização do Livewire enviada ao domínio central responde erro 500 em vez de 404 quando a sessão fica em banco; os endereços das empresas não são afetados.
