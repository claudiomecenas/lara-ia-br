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
| Fase 2 (T04 a T06) | 2.760 esperados (saldo de +70: `SettingPolicyTest.php` 8, `InitialContentTest.php` +1, `UserRoleTest.php` +2, `TenantSettingsWhatsappTest.php` 25, `WhatsappCredentialsIsolationTest.php` 3, `SaveWhatsappCredentialsTest.php` 21, `WhatsappVerifyTokenTest.php` 10) | não medida dentro da sessão (ver nota) | a anotar a partir do portão 2 do ralph |

Nota da fase 1: a suíte completa rodou uma vez nesta sessão, para a linha de base. Depois das mudanças rodaram só os arquivos tocados pela fase e os que cobrem o código alterado (`tests/Tenancy/HostRoutingTest.php`, `tests/Feature/Console/ScheduleTest.php`, `HarvestContactEmailsTest.php`, `WatchAiRepliesTest.php`, `tests/Tenancy/TimezoneIsolationTest.php`: 74 testes, todos verdes), mais PHPStan (0 erros) e Pint (sem ajuste). A instrução do orquestrador (ralph) proíbe rodar a suíte completa de novo dentro da sessão, porque o portão 2 dele a roda logo depois; a duração da suíte ao fim desta fase é a que o portão 2 informar e não está registrada aqui.

Nota da fase 2: pela mesma instrução do orquestrador, a suíte completa não rodou dentro da sessão. Rodaram juntos os arquivos criados pela fase e os que cobrem o código alterado (`tests/Feature/Policies`, `tests/Feature/Enums`, `InitialContentTest.php`, `TenantSettingsTest.php`, `TenantSettingsWhatsappTest.php`, `RoleHierarchyTest.php`, `tests/Feature/Actions/Whatsapp`, `ConsolidatedSchemaTest.php`, `RepositoryAuditTest.php`, `RoleResourceTest.php`, `WhatsappNumberResourceTest.php` e, em `tests/Tenancy`, `WhatsappCredentialsIsolationTest.php`, `SettingsIsolationTest.php`, `CreateTenantTest.php`, `CreateTenantCommandTest.php`, `TenantSettingsCommandTest.php`, `CacheIsolationTest.php`, `IsolationMatrixTest.php`): 265 testes, 1.993 afirmações, todos verdes em 43,6 s. PHPStan com 0 erros e Pint sem ajuste. Nenhum teste novo cria banco. A duração da suíte ao fim desta fase é a que o portão 2 informar.

Decisão de construção da fase 2, além do plano: os quatro `set...()` novos de `TenantSettings` recusam texto vazio com `InvalidArgumentException` (a mensagem cita só a chave, nunca o valor). Assim não existe caminho, nem por engano de quem chama, que apague ou esvazie uma credencial (RF-04). `SaveWhatsappCredentials` tira os espaços das pontas dos três valores e grava os três numa transação só.

## Testes alterados ou removidos

Todo teste existente alterado ou removido, com o comportamento que deixou de existir (RF-65).

| Tarefa | Teste | Mudança | Comportamento que deixou de existir |
|---|---|---|---|
| T02 | `tests/Tenancy/HostRoutingTest.php`, lista `pathsOfEverySurface()` (alimenta "a subdomain of no company answers 404 on every path" e "the subdomain of a company that is not ready answers 404 on every path") | a lista deixou de trazer `/up` (e o comentário dela passou a dizer que a sonda é a exceção); nenhuma afirmação mudou | `/up` respondia 404 em subdomínio desconhecido e no subdomínio de empresa não pronta; agora responde 200 em qualquer host, sem empresa iniciada (RF-63) |
| T04 | `tests/Feature/Support/InitialContentTest.php`, "creates permissions and system roles with their permissions" | a lista esperada de nomes de permissão ganhou `configurar_whatsapp` (9 nomes em vez de 8) | o conteúdo inicial instalava 8 permissões; agora instala 9 (RF-07, CT-06). Os 8 nomes antigos continuam na lista, iguais |
| T04 | `tests/Feature/Support/InitialContentTest.php`, "is idempotent" | a contagem de permissões depois de instalar duas vezes passou de 8 para 9 | o mesmo: havia 8 permissões instaladas |
| T04 | `tests/Feature/Enums/UserRoleTest.php`, "maps labels, levels and initial permissions" | a lista esperada de `UserRole::Administrator->permissions()` ganhou `Permission::ConfigureWhatsapp` no fim; as outras afirmações não mudaram | o Administrador começava com 8 permissões; agora começa com 9. Gerente e Atendente não mudaram |

Nenhum teste foi removido na fase 2.

## Passos do dono

Comandos e ajustes que só o dono roda. Nenhum deles foi executado por quem implementa. A lista completa está na seção "Passos do dono" do `PLAN.md` e é copiada para cá na tarefa T34; as fases anotam aqui o que for aparecendo.

- Fase 1 (T01 a T03): nenhum passo do dono. Não há migration nova nem variável nova no `.env`.
- Fase 2 (T04 a T06): nenhum comando para rodar agora. Não há migration nova nem variável nova no `.env`. Um ponto para o dono decidir, já previsto nas "Open Questions" do `PLAN.md`: a permissão `configurar_whatsapp` chega pelo conteúdo inicial só às empresas criadas daqui em diante. Numa empresa que já existe (as de exemplo do ambiente local, até o dono recriar o banco, e qualquer uma criada antes do deploy), o papel Administrador fica sem ela; o Super Admin continua passando pelo `Gate::before`. Nessas empresas a permissão nem aparece na tela de papéis, porque a linha dela ainda não existe no banco. `InitialContent::installConfigureWhatsappPermission()` existe e é idempotente, mas nenhum comando a chama: instalar em empresas existentes pediria um comando pequeno rodado por `tenants:each`, sem requisito nesta SPEC.
