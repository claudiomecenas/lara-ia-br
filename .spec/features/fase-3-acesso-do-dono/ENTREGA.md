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
| Fase 2 (T04 a T06) | 3.150 (44 novos: `PlatformUserTest.php`, `CreatePlatformUserTest.php`, `ResetPlatformUserAccessTest.php`, `PlatformUserCommandTest.php` e +2 em `CentralSchemaTest.php`) | 514,35 s no portão 2 do ralph, verde | −4,9 s |
| Fase 3 (T07 a T10) | 3.189 (39 novos: `PlatformAuthConfigTest.php` 5, `PlatformPanelTest.php` 11, `PlatformTwoFactorTest.php` 11, `PlatformIsolationTest.php` 10, +1 em `UserTest.php` e +1 no dataset de `SessionIsolationTest.php`) | 531,33 s no portão 2 do ralph, verde | +12,1 s |
| Fase 4 (T11 a T13) | 3.237 (48 novos: `CreateCompanyActionTest.php` 7, `CreateCompanyPageTest.php` 27, `CreateCompanyDeliveryTest.php` 5, `TenantPolicyTest.php` 9) | 536,98 s no portão 2 do ralph, verde | +17,8 s |
| Fase 5 (T14) | 3.249 (12 novos: `CompanyListTest.php` 11 e +1 no dataset do visitante em `PlatformPanelTest.php`) | 539,85 s no portão 2 do ralph, verde | +20,7 s |
| Fase 6 (T15) | 3.269 esperados (20 novos: `PlatformIsolationMatrixTest.php` 9 e `PlatformAuditTest.php` 11) | a anotar depois do portão 2 do ralph (ver nota da fase 6) | — |

Nota da fase 1: a suíte inteira rodou uma vez na sessão, para a linha de base. Depois das mudanças ela não rodou de novo: a instrução do orquestrador (ralph) proíbe, porque o portão 2 dele a roda logo depois da sessão, antes do commit da fase. Rodaram juntos os arquivos da fase e os que cobrem o código alterado: em `tests/Tenancy`, `CentralRoutesTest`, `CentralSchemaTest`, `DataIsolationTest`, `TestTenantsGuardTest`, `HostRoutingTest`, `FilesIsolationTest`, `SessionIsolationTest`, `RealtimeIsolationTest`, `IsolationMatrixTest`, `WhatsappIsolationMatrixTest`, `WhatsappWebhookIsolationTest` e `IntegrationsApiIsolationTest`; e `tests/Feature/Http`, `Broadcasting`, `Config`, `Docs`, `Database` e `Tenancy` (485 testes, 4.028 afirmações, todos verdes em 74,8 s). PHPStan com 0 erros e Pint sem ajuste.

Correção depois do portão 2: a única falha foi `tests/Tenancy/MigrateTenantsTest.php`, que também lista as tabelas do banco central e não tinha sido rodado na sessão. A lista ganhou `sessions`. A suíte inteira depois desta correção fica para a nova passada do portão 2.

Decisões de construção da fase 1, além do plano:

- As APIs do Laravel 13, do Livewire 4 e do Filament 5 foram conferidas no código instalado em `vendor/`, porque o MCP do Boost (`search-docs`) não estava conectado nesta sessão.
- O guarda das rotas dos pacotes está em `AppServiceProvider::guardPackageRoutesByCompany()`. O middleware do upload mantém o que estiver configurado ou, sem configuração, o limite padrão do Livewire (`throttle:60,1`). O Livewire e o Filament leem esses valores ao montar os middlewares da rota, então `boot()` basta.
- O produto não tem tabela `exports`. O teste de que o download ainda chega ao controller no host de `a` entrega à rota uma exportação sem dono: visitante recebe 401 e pessoa autenticada recebe 403, que só o controller devolve.

Nota da fase 2: a suíte inteira **não** rodou na sessão, pela mesma instrução do orquestrador; o portão 2 dele a roda antes do commit da fase, e a duração sai de lá. Rodaram juntos os arquivos da fase e os que cobrem o código alterado (`tests/Feature/Console`, `Config`, `Docs`, `Support/TenantUrlTest`; em `tests/Tenancy`, `CentralSchemaTest`, `MigrateTenantsTest`, `TestTenantsGuardTest`, `DataIsolationTest` e `CreateTenantCommandTest`): 314 testes, 2.743 afirmações, todos verdes em 34,5 s. PHPStan com 0 erros e Pint sem ajuste.

Decisões de construção da fase 2, além do plano:

- O `search-docs` do Boost não estava conectado; o contrato `HasAppAuthentication` do Filament e o `Authenticatable` do Laravel foram conferidos em `vendor/`.
- `CreatePlatformUser` também recusa, com a mesma mensagem, o e-mail que outra execução grava entre a conferência e a inserção (o índice único decide).
- `platform:user-reset` escreve a senha nova assim que ela existe, antes de zerar o segundo fator: se o segundo passo falhar, a senha não se perde. Também mostra o e-mail e o endereço do painel.
- A troca de senha ou do segundo fator e o encerramento das sessões ficam na mesma transação central.

Nota da fase 3: a suíte inteira **não** rodou na sessão, pela mesma instrução do orquestrador; o portão 2 dele a roda antes do commit da fase, e a duração sai de lá. Rodaram juntos os arquivos da fase e os que cobrem o código alterado (`tests/Feature/Config`, `Docs`, `Policies`, `Http`, `Models`, `Broadcasting`, `Actions/Platform`, os testes de painel e de acesso de `Filament` e, em `tests/Tenancy`, os de sessão, rotas, arquivos, tempo real e as duas matrizes de isolamento): 777 testes, 5.258 afirmações, todos verdes em 109,7 s. PHPStan com 0 erros, Pint sem ajuste e `npm run build` com código 0.

Decisões de construção da fase 3, além do plano:

- O `search-docs` do Boost não estava conectado. O segundo fator obrigatório, os middlewares persistentes e o guarda do painel foram conferidos na documentação do Filament 5 pelo Context7 e no código em `vendor/`. A configuração obrigatória funciona sem `->profile()`.
- **`BindSessionToTenant` mudou também entre duas empresas.** A sessão com a marca de outro lado continua recusada, mas deixa de ser apagada de onde está guardada: a requisição segue com uma sessão nova e vazia. Com `invalidate()`, o caso do driver `array` (um armazenamento só para todos os hosts) apagava a sessão original, e o RF-36 pede que ela continue valendo no próprio host. Com o driver `database`, o do produto, cada lado tem a sua tabela e nada muda na prática.
- O campo de e-mail do login da plataforma tira os espaços das pontas antes da validação (`trim()` do Filament); sem isso, ` Ana@Example.COM ` era recusado como e-mail inválido antes de `getCredentialsFromFormData`.
- `PreventResponseCaching` é o último middleware, como no plano. O redirecionamento do visitante para o login sai antes dele, sem `no-store`; ele não tem conteúdo. Todas as páginas saem com `no-store`.
- O início do painel responde na raiz, `/plataforma`.
- `tests/Support/HostBrowser.php` (novo, fora da lista do plano) faz requisições reais com os cookies separados por host e esquece, entre duas requisições, o que o processo de teste guardaria em memória (guarda, sessão e a memória de middlewares do Livewire). `tests/Pest.php` ganhou também `enterPlatform()` e `platformCode()`.

Nota da fase 4: a suíte inteira **não** rodou na sessão, pela mesma instrução do orquestrador; o portão 2 dele a roda antes do commit da fase, e a duração sai de lá. Rodaram juntos os arquivos da fase e os que cobrem o código alterado (`tests/Feature/Config`, `Docs`, `Policies`, `Actions/Platform`, `Models/PlatformUserTest` e, em `tests/Tenancy`, os da plataforma, os de `CreateTenant`, cache, rotas e esquema central e a guarda da suíte): 390 testes, 3.696 afirmações, todos verdes em 61,7 s. PHPStan com 0 erros, Pint sem ajuste e `npm run build` concluído.

Decisões de construção da fase 4, além do plano:

- **Na resposta da criação o formulário não aparece junto da entrega.** Ele é esvaziado, como no plano, e volta na atualização seguinte ou ao reabrir a página. Com o formulário ao lado, um segundo clique em "Criar empresa" apagaria da tela a senha e o segredo, que não voltam.
- A página não valida nenhum campo: o vazio, o formato e o tamanho são recusados por `CreateTenant`, um campo por vez.
- Sem acesso à área de transferência (página sem HTTPS, por exemplo), o botão de copiar deixa o valor selecionado para copiar à mão.
- `tests/Support/FakeCreateTenant.php` (novo, fora da lista do plano) é o dublê de `CreateTenant` usado em T11 e T12.
- A tela não foi aberta num navegador: o banco central local ainda não tem as migrations da fase nem uma pessoa da plataforma, que são passos do dono. O HTML, as recusas e a entrega foram conferidos por requisições na suíte; a cópia no navegador e a aparência no celular e no computador ficam para a conferência do dono.

Nota da fase 5: a suíte inteira **não** rodou na sessão, pela mesma instrução do orquestrador; o portão 2 dele a roda antes do commit da fase, e a duração sai de lá. Rodaram juntos os arquivos da fase e os que cobrem o código alterado (`tests/Feature/Config`, `Docs`, `Policies` e, em `tests/Tenancy`, `CompanyListTest`, os de `CreateCompany`, os da plataforma, `CentralRoutesTest`, `HostRoutingTest` e `SessionIsolationTest`): 362 testes, 3.599 afirmações, todos verdes em 58,3 s. PHPStan com 0 erros, Pint sem ajuste e `npm run build` com código 0.

Decisões de construção da fase 5, além do plano:

- O link do subdomínio é escrito em `CompaniesTable`, com os valores escapados, porque o `->url()` da coluna do Filament não põe `rel`.
- A lista abre com a empresa mais nova primeiro; nome, subdomínio e data podem ser ordenados. Não há busca nem filtro.
- `homeUrl` é o destino do nome do produto no cabeçalho. Depois do login, a pessoa continua chegando em `/plataforma` (`Home`), que o Filament usa por ter a página na raiz do painel.
- `create-company.blade.php`, citado no plano, não precisou mudar: o endereço do link vem da página (`exitUrl`).
- A lista não foi aberta num navegador, pelo mesmo motivo da fase 4; a aparência no celular e no computador fica para a conferência do dono.

Nota da fase 6: a suíte inteira **não** rodou na sessão, pela mesma instrução do orquestrador; o portão 2 dele a roda antes do commit da fase, e a duração sai de lá. As durações das fases 2 a 5 na tabela acima foram copiadas dos registros desse portão. Rodaram juntos `tests/Feature/Config` e, em `tests/Tenancy`, as três matrizes de isolamento, `PlatformIsolationTest`, `CreateCompanyDeliveryTest`, `CreateTenantTest`, `CreateTenantCommandTest`, `TenantSettingsCommandTest`, `MigrateTenantsTest` e `RefusedPackageCommandsTest`: 185 testes, 2.164 afirmações, todos verdes em 36,7 s. PHPStan com 0 erros e Pint sem ajuste. Nenhum código da aplicação mudou nesta fase.

Decisões de construção da fase 6, além do plano:

- A matriz da plataforma exige que o corpo de cada teste passe por `a`, por `b` e pela plataforma, como a do WhatsApp. Os testes dos pontos 4 e 6 não passavam pelas duas empresas e ganharam acréscimos (ver a tabela de testes alterados).
- A auditoria de textos olha só as strings das classes, sem nomes de classe nem comentários, e as views inteiras. Além dos dois termos do plano, recusa "usuário de plataforma" (UI-04).
- A auditoria confere também que página e comando da plataforma não gravam em banco nem decidem por papel (RNF-08).
- A auditoria foi provada com violações plantadas e apagadas em seguida: uma página que chamava `CreateTenant`, usava o termo proibido e consultava o banco, uma view com script de outro domínio e uma migration de empresa a mais. Os cinco testes correspondentes falharam.

## Duração de uma criação pela tela

Medida na tarefa T13 (RNF-05), em 2026-12-21, na mesma máquina da linha de base, dentro da suíte: tempo da requisição que envia o formulário, com o `CreateTenant` real. As quatro criações levaram 0,58 s, 0,63 s, 0,58 s e 0,57 s (**cerca de 0,6 s**). A suíte usa `BCRYPT_ROUNDS=4`; em produção soma-se o custo normal do hash de uma senha.

## Testes alterados ou removidos

| Tarefa | Teste | O que mudou | Comportamento que deixou de existir |
|---|---|---|---|
| T02 | `tests/Tenancy/CentralSchemaTest.php`, "the central folder holds only the four central migrations" (agora "five") | a lista ganhou `2026_12_22_000100_create_sessions_table.php` | o banco central ter só quatro migrations |
| T02 | `tests/Tenancy/CentralSchemaTest.php`, "the central database holds only what belongs to the platform" | a lista ganhou `sessions` | o banco central não ter tabela de sessões |
| T02 | `tests/Tenancy/DataIsolationTest.php`, "there is no table of users, roles or permissions in the central database" | saiu a afirmação de que `sessions` não existe no banco central; as outras três ficam | o mesmo da linha acima. **Fora da lista esperada do RF-42:** a SPEC e o plano não citam este arquivo, mas a afirmação contradiz o RF-04 e o CT-02 |
| T02 | `tests/Tenancy/MigrateTenantsTest.php`, "migrate on the central database creates no business table" | a lista de tabelas centrais ganhou `sessions` | o banco central não ter tabela de sessões. **Fora da lista esperada do RF-42**, e o plano (tarefa da matriz de isolamento) previa este arquivo sem mudança: a lista exata contradiz o RF-04 e o CT-02. A migration de `platform_users` (T04) vai mudar a mesma linha |
| T03 | `tests/Tenancy/HostRoutingTest.php`, "the company routes answer 404 on the central domain, without starting a company" | saiu a afirmação do `POST` na atualização do Livewire com `components` vazio | a rota de atualização do Livewire, sozinha, não responde mais 404 no domínio central; a recusa é por componente ("a Livewire update of a company is refused on the central domain" passa sem mudança) |
| T04 | `tests/Tenancy/CentralSchemaTest.php`, "the central folder holds only the five central migrations" (agora "six") | a lista ganhou `2026_12_22_000200_create_platform_users_table.php` | o banco central ter só cinco migrations |
| T04 | `tests/Tenancy/CentralSchemaTest.php`, "the central database holds only what belongs to the platform" | a lista ganhou `platform_users` | o banco central não ter pessoas da plataforma |
| T04 | `tests/Tenancy/CentralSchemaTest.php`, "the two companies have the same company tables, none of them central" | acréscimo: `platform_users` não existe em `a` nem em `b` | nenhum |
| T04 | `tests/Tenancy/MigrateTenantsTest.php`, "migrate on the central database creates no business table" | a lista ganhou `platform_users` | o mesmo da segunda linha de T04. **Fora da lista esperada do RF-42**, já previsto na linha de T02 deste arquivo |
| T08 | `tests/Feature/Config/RepositoryAuditTest.php`, "no folder of pages or Resources was added to the panel" (nome acrescido de "and the only other panel is the one of the platform") | a lista de pastas de `app/Filament` ganhou `Platform`; os painéis passam a ser exatamente `admin` e `platform` | existir um painel só |
| T08 | `tests/Tenancy/SessionIsolationTest.php`, "the session is bound to the company right after it starts, on the panel and on the web group" | acréscimo ao dataset: `filament.platform.auth.login` (decisão 3 do dono) | nenhum |
| T12 | `tests/Tenancy/PlatformPanelTest.php`, "there is no sign up, no password recovery, no profile and no e-mail verification" | a lista de páginas do painel ganhou `CreateCompany` | o painel da plataforma ter só a página de início. **Fora da lista esperada do RF-42**: o teste nasceu na fase 3 desta entrega |
| T14 | `tests/Tenancy/PlatformPanelTest.php`, "a visitor is taken to the login of the platform on the central domain" | acréscimo: o caso passa a usar também `/plataforma/empresas` | nenhum |
| T14 | `tests/Tenancy/PlatformPanelTest.php`, "there is no sign up, no password recovery, no profile and no e-mail verification" | a lista de Resources do painel passou de vazia a `CompanyResource` | o painel da plataforma não ter Resource. **Fora da lista esperada do RF-42**: o teste nasceu na fase 3 desta entrega |
| T14 | `tests/Tenancy/CreateCompanyPageTest.php`, "the answer of the creation shows the four values, each with a copy button that stays in the browser" | o link de saída esperado passou de `Home` para a lista | a entrega levar ao início. O plano pedia este arquivo sem mudança, mas a afirmação fixava o destino provisório, que a T14 manda trocar |
| T14 | `tests/Tenancy/CreateCompanyDeliveryTest.php`, "creating a company on the screen creates only it, ready, with the first person as Super Admin, and touches neither a nor b" | o mesmo link, agora `/plataforma/empresas` | o mesmo da linha acima |
| T15 | `tests/Tenancy/PlatformIsolationTest.php`, "the platform session is worth nothing on a and the session of a is worth nothing on the central domain" | acréscimo no fim: a mesma prova entre a plataforma e `b` | nenhum |
| T15 | `tests/Tenancy/CreateCompanyDeliveryTest.php`, "the password and the secret of the delivery stay out of the log and of the session" | acréscimo no fim: a senha e o segredo também não aparecem na página nem na sessão gravada em `a` e em `b` | nenhum |

Nenhum teste foi removido.

## Passos do dono

1. Aplicar a migration central nova (`2026_12_22_000100_create_sessions_table`), no ambiente local e em produção: `vendor/bin/sail artisan migrate` (em produção, `php artisan migrate`), junto com a publicação do código. Ela só cria a tabela `sessions` no banco central; nenhum banco de empresa muda. Não foi rodada no ambiente local. Sem ela, uma atualização do Livewire enviada ao domínio central responde erro 500 em vez de 404 quando a sessão fica em banco; os endereços das empresas não são afetados.
2. Aplicar também a migration central `2026_12_22_000200_create_platform_users_table`, com o mesmo `migrate` do passo 1. Ela só cria a tabela `platform_users` no banco central. Não foi rodada no ambiente local.
3. Os comandos `platform:user {name} {email}` e `platform:user-reset {email} {--new-password} {--reset-2fa}` já existem, e o endereço que eles mostram (`/plataforma`) responde desde a fase 3 do `PHASES.md`. Sem as duas migrations acima, o login da plataforma responde erro 500.
