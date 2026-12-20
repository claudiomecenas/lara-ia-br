# Produto SaaS, fase 1 (Empresas): descrição para o `/plan` do bc-harness

Este arquivo é a entrada do `/plan` para a fase 1. O contexto do produto está em `2026-12-18-produto-saas-roteiro-design.md`, na mesma pasta. A fase 0 (Fundação) está concluída e na `main`.

## Por que esta fase

Hoje o sistema serve uma empresa só: um banco, um canal de tempo real, uma pasta de arquivos, um segredo de API. O produto é vendido por assinatura a várias empresas na mesma instalação, e o pior defeito possível é uma empresa ver dado de outra. Esta fase faz o sistema servir várias empresas, cada uma com o seu banco e o seu endereço, e prova por teste que uma não enxerga a outra. Não entra tela nova: as fases 2 (WhatsApp), 3 (IA) e 4 (painel do dono) dependem desta.

## Abordagens consideradas

- **Pacote `stancl/tenancy` 3.x (escolhida).** Troca de banco, arquivos e fila por empresa, identificação pelo domínio e migração de todos os bancos de uma vez. Ensaiada em 2026-12-19 na branch local `spike/tenancy` (não é para merge), com duas empresas: banco, papéis e permissões, raiz do disco `s3`, job em fila, painel do Filament pelo domínio e atualização do Livewire responderam cada um pela sua empresa, em Laravel 13, Filament 5 e Livewire 4. A suíte existente continuou passando com o pacote instalado.
- **Camada própria.** As mesmas peças escritas à mão. Era a alternativa se o pacote não convivesse com as versões daqui; o ensaio mostrou que convive, então seria reescrever o que já existe e é mantido.
- **Todas as empresas no mesmo banco, com coluna de empresa.** Descartada no roteiro: mexe em todos os models, Actions, índices únicos e travas, e um filtro esquecido vaza dado.

O que o ensaio não cobriu: o tempo real (feito à mão nesta fase) e o uso no navegador.

## Antes do `/plan` (o dono faz)

1. Estar na `dev`, com a árvore limpa.
2. Rodar `/bc-harness:plan docs/superpowers/specs/2026-12-19-produto-saas-fase-1-descricao.md`.

## Descrição (colar no `/plan`)

> Este sistema é um atendimento ao cliente por WhatsApp (quadro de conversas, Chat, contatos, IA de pré-atendimento, Marketing) que hoje serve **uma empresa só**. Ele vai ser um produto por assinatura. Nesta fase, **o sistema passa a servir várias empresas na mesma instalação, cada uma com o seu banco de dados e o seu subdomínio, sem que uma enxergue a outra**. Nenhuma tela nova e nenhuma mudança no que a equipe de uma empresa vê ou faz. Painel do dono da plataforma, planos, cadastro público, cobrança, Configurações → WhatsApp e Configurações → IA são fases posteriores e não entram aqui.
>
> **Decisão já tomada:** usar o pacote `stancl/tenancy` 3.x, com um banco PostgreSQL por empresa e identificação pelo domínio. Foi ensaiado neste código (branch local `spike/tenancy`, só para consulta, nunca para merge) e convive com Laravel 13, Filament 5 e Livewire 4.
>
> **Construir:**
>
> 1. **Banco central e banco por empresa.** O banco central guarda só o que é da plataforma: as empresas, os domínios delas e as filas (`jobs`, `job_batches`, `failed_jobs`). Nenhuma conversa, contato, mensagem ou usuário de empresa fica nele. Cada empresa tem um banco próprio com o esquema de hoje. As migrations se separam em duas pastas (centrais e de empresa); `migrate` cuida do banco central e o comando do pacote aplica as de empresa em todos os bancos, seguindo adiante quando uma empresa falha.
> 2. **Empresa.** Nome, subdomínio (único, minúsculas, letras, números e hífen, de 3 a 40 caracteres, sem começar nem terminar com hífen) e uma lista de subdomínios reservados que ninguém pode usar (pelo menos `www`, `app`, `admin`, `api`, `suporte`, `painel`). O nome usado no código para "empresa" é escolha de quem constrói; na tela e nos textos é sempre "empresa".
> 3. **Endereço.** Cada empresa entra pelo próprio subdomínio (`empresa.dominio-do-produto`). O domínio do produto vem de configuração, nunca escrito à mão. Todo o painel, o login, as rotas de arquivo (`media.show`, `media.preview`, `quick-messages.image`, `marketing.export-emails`), a atualização do Livewire, a autorização do tempo real e a API `integrations/*` respondem dentro da empresa do subdomínio. No domínio central não existe painel nesta fase: `/` mostra uma página simples com o nome do produto, e `/admin` responde 404. Subdomínio que não é de nenhuma empresa responde 404.
> 4. **Sessão e login por empresa.** O usuário pertence a uma empresa e só entra pelo subdomínio dela. O cookie de sessão vale só para o subdomínio (nunca para o domínio inteiro), de modo que a sessão de uma empresa não abre o painel de outra, mesmo que as duas tenham um usuário com o mesmo id ou o mesmo e-mail.
> 5. **Comando que cria uma empresa.** Um comando artisan recebe nome da empresa, subdomínio, nome e e-mail da primeira pessoa; cria o banco, aplica as migrations de empresa, instala o modelo padrão (`InitialContent`: etapas, motivos, permissões e papéis de sistema) e cria essa pessoa como Super Admin daquela empresa. A senha é gerada pelo comando e mostrada uma única vez no terminal. Recusa subdomínio inválido, reservado ou já usado, e e-mail inválido. Se um passo falhar, não fica empresa pela metade: o que foi criado é desfeito ou a empresa fica marcada como não pronta e inacessível, e o comando diz o que aconteceu.
> 6. **Filas.** Um worker só atende todas as empresas. Todo job despachado dentro de uma empresa (`DeliverWhatsappMessage`, `ProcessInboundMedia`, e-mails em fila, avisos) carrega a empresa e roda no banco, nos arquivos e nas configurações dela. A tabela de jobs fica no banco central, senão o worker não enxerga o job.
> 7. **Agenda.** `ai:close-silent`, `ai:abandon-simulations`, `ai:watch-replies` e `contacts:harvest-emails --open` rodam para cada empresa. A falha numa empresa não impede as outras e fica registrada no log com a empresa. O horário de `contacts:harvest-emails` (03:00) segue o fuso da empresa.
> 8. **Arquivos.** No disco `s3`, cada empresa tem a própria raiz, abaixo da raiz do produto. Uma empresa não lê, não lista e não apaga arquivo de outra, nem por caminho forjado. Os arquivos temporários de upload também são separados.
> 9. **Cache.** Nenhuma chave de cache de uma empresa é lida por outra: o cache de permissões e papéis, os avisos com intervalo (`AiFallbackAlerter`, `RefusedWhatsappNumberAlerter`) e o limitador de requisições da API. O ensaio mostrou que o isolamento de cache do pacote exige um armazenamento com etiquetas (Redis); o armazenamento em banco de dados usado hoje não serve. O cache passa para o Redis, que já existe no Sail.
> 10. **Tempo real.** O canal privado único `atendimento` vira um canal por empresa. Os cinco eventos (`ConversationChanged`, `StagesChanged`, `MessageReceived`, `ConversationHandedOff`, `ConversationClosedByAi`) saem no canal da empresa em que aconteceram; a autorização do canal confere que o usuário é daquela empresa; as duas telas que escutam (`atendimento.blade.php` e `realtime-alerts.blade.php`) escutam o canal da própria empresa. Continua valendo: um evento por conversa por transação, depois do commit, e falha do Reverb nunca quebra a operação.
> 11. **Configurações da empresa.** Um lugar no banco de cada empresa para as configurações dela, com os segredos cifrados. Nesta fase entram só duas, e as duas deixam de ser lidas do `.env`:
>     - **Segredo da API `integrations/*`** (hoje `N8N_INTEGRATION_SECRET`): gerado na criação da empresa, mostrado uma única vez pelo comando, e conferido por empresa. Sem segredo, as rotas daquela empresa respondem 404, como hoje.
>     - **Fuso de exibição** (hoje `APP_DISPLAY_TIMEZONE`): padrão `America/Sao_Paulo`; `LocalTime`, o fuso do Filament e o fuso da IA passam a ler da empresa.
>
>     Todas as outras chaves (`WHATSAPP_TOKEN`, as chaves de IA, `N8N_AI_NAME`, `AI_*`, `N8N_SIMULATION_WEBHOOK_URL`) **continuam no `.env`, iguais para todas as empresas**, até as fases 2 e 3. Não há tela de configurações nesta fase.
> 12. **API `integrations/*` por empresa.** As seis rotas são chamadas no subdomínio da empresa, com o segredo daquela empresa. O segredo de uma empresa é recusado no subdomínio de outra. O id de uma conversa de outra empresa responde 404. O formato das respostas não muda.
> 13. **Chamada do sistema ao n8n** (`N8nClient::triggerReply`, usada pelo Simulador e por "Fazer a IA responder"). Hoje ela manda no cabeçalho o mesmo segredo que protege a API. Os dois segredos se separam:
>     - **O que o sistema manda ao n8n** é um segredo da plataforma, um só, que continua no `.env` com nome próprio (deixa de ser `N8N_INTEGRATION_SECRET`).
>     - **O corpo da chamada ganha o endereço da empresa** (a base da URL do subdomínio), além de `conversation_id` e `message_id`, para o fluxo saber a qual empresa responder.
>     - `docs/api-n8n.md`, `docs/ia/workflow.md` e `docs/ia/workflow.json` são atualizados para esse contrato; o teste que exige o `prompt.md` idêntico ao nó do `workflow.json` continua valendo. **Nada é publicado no n8n por esta fase**: publicar o fluxo é do dono.
>     - O fluxo do n8n ainda guarda um segredo de API só, então, até a fase 3, o Simulador e "Fazer a IA responder" funcionam para a empresa cujo segredo o dono colocou no n8n. Para as outras, a chamada é recusada pela API e a tela mostra o erro que já mostra hoje quando o n8n não responde.
> 14. **Comando para mudar as configurações de uma empresa.** Como não há tela, um comando artisan gera um segredo novo da API para uma empresa (mostrado uma única vez; o antigo deixa de valer na hora) e muda o fuso de exibição dela, recusando fuso que não existe.
> 15. **Desenvolvimento local e CI.** No Sail, as empresas respondem em `subdominio.localhost`. O `DemoSeeder` (só em `APP_ENV=local`) cria uma empresa de exemplo com o conteúdo de hoje (`admin@example.com`, atendentes, contatos e conversas inventados) e uma segunda empresa de exemplo, menor, para ver a separação a olho. `composer setup`, o workflow do GitHub e o `.env.example` são ajustados para o banco central, os bancos de empresa e o Redis.
> 16. **Testes.** A suíte de hoje continua provando o mesmo comportamento, rodando dentro de uma empresa. Entram testes novos, cada um com **duas empresas**, provando que uma não enxerga a outra. O PostgreSQL recusa `CREATE DATABASE` dentro de transação, e os testes de hoje rodam numa (`RefreshDatabase`): os testes de duas empresas precisam de outro arranjo, à escolha de quem constrói, sem deixar a suíte lenta a ponto de inviabilizar os portões.
>
> 17. **`CLAUDE.md`, `AGENTS.md` e `docs/agents/`.** Na última tarefa, quem executa atualiza à mão o que deixou de ser verdade ("uma empresa só", canal único `atendimento`, cache, chaves do `.env`, seeder, os comandos novos). As quatro regras absolutas do dono ficam como estão; só a frase sobre o banco de teste ganha a menção aos bancos de empresa criados pelos testes.
>
> **Não mudar:** quadro por etapas e por time, Chat, transferência e fechamento, contatos, papéis e permissões (Super Admin continua sendo um papel dentro da empresa), números e modelos do WhatsApp, envio e recebimento, IA de pré-atendimento, Conhecimento, Simulador, vigia e sinos, Marketing, layout de celular. As regras de negócio continuam nas Actions e nenhuma Action ganha parâmetro de empresa: dentro de um banco continua existindo "uma empresa só". O formato da API `integrations/*` não muda.
>
> **Ponto de partida:** não existe instalação deste repositório com dados. Não há conversão do banco único de hoje para banco de empresa; o banco local do dono é recriado por ele depois da fase.
>
> **Fora desta fase:** painel do dono da plataforma e usuário de plataforma; planos, limites e situações da empresa (teste, suspensa, cancelada); cadastro público e cobrança; telas de Configurações; token do WhatsApp e chaves de IA por empresa; webhook da Meta direto no produto; acesso de suporte; apagar, exportar ou renomear empresa; trocar o subdomínio; backup por empresa; certificado e DNS curinga do servidor (são do dono). Enquanto as fases 2 e 3 não chegam, duas empresas reais não podem usar WhatsApp e IA ao mesmo tempo, porque o token e as chaves ainda são um só.
>
> **Critérios de aceite:**
>
> - A suíte de testes passa inteira; PHPStan nível 7 sem erros, sem ignores nem baseline; Pint limpo; `npm run build` conclui.
> - Há testes com duas empresas, todos verdes, provando o isolamento em cada um destes pontos: consulta (contato, conversa, mensagem, usuário, papel), arquivo no disco `s3`, job em fila, comando da agenda, cache (inclusive o de permissões), canal de tempo real (evento e autorização) e API `integrations/*` (segredo e id de conversa).
> - Num banco central novo, `migrate` cria só as tabelas centrais; o comando de criar empresa deixa uma empresa pronta, e a primeira pessoa entra no painel pelo subdomínio, vê o quadro, abre o Chat e a página Marketing → Público sem erro.
> - A sessão de uma empresa não abre o painel de outra; o subdomínio de nenhuma empresa responde 404; o domínio central não tem painel.
> - `N8N_INTEGRATION_SECRET` e `APP_DISPLAY_TIMEZONE` não são mais lidos pelo código da aplicação; o segredo da API fica cifrado no banco da empresa, e a chamada ao n8n usa o segredo da plataforma e leva o endereço da empresa.
> - Nenhum teste foi apagado só para a suíte passar, e nenhum dado real entra no repositório.
>
> **Regras do repositório que valem para quem executa:** as regras absolutas do `CLAUDE.md` (banco, produção, git, n8n). Em especial: nunca `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe` nem `DROP` fora do banco de teste; recriar o banco local é do dono, e o plano entrega o comando para ele. Criar bancos novos de empresa no ambiente de teste é permitido, e os testes limpam os bancos que criaram.

## Chamadas minhas neste documento (o dono pode corrigir)

- **A primeira pessoa da empresa é Super Admin.** O roteiro diz "Administrador" num ponto e "Super Admin, dado a quem a cadastrou" em outro; segui o segundo.
- **A senha da primeira pessoa é gerada e mostrada uma vez no terminal.** O envio de e-mail de boas-vindas fica para o cadastro público (fase 5).
- **O cache passa para o Redis.** É o que o pacote exige para separar o cache por empresa.
- **O `DemoSeeder` cria duas empresas de exemplo**, para a separação ser visível no navegador.
- **O domínio central mostra uma página simples** e `/admin` responde 404 nele, até a fase 4 trazer o painel do dono.
- **Os testes podem apagar os bancos de empresa que criaram**, só no ambiente de teste. Sem isso, cada rodada da suíte deixaria bancos acumulados no PostgreSQL local.
- **A chamada ao n8n passa a usar um segredo da plataforma, separado do segredo da API de cada empresa**, e leva o endereço da empresa no corpo. Até a fase 3, o Simulador e "Fazer a IA responder" só funcionam para a empresa cujo segredo estiver no n8n.
- **Um comando artisan troca o segredo da API e o fuso de uma empresa**, porque o segredo é mostrado uma vez só e não há tela.
- **Quem executa atualiza o `CLAUDE.md` nos fatos que mudam e não toca nas regras absolutas**, como você decidiu na fase 0.

## Depois do `/plan`

O `/plan` gera `SPEC.md`, `PLAN.md` e `PHASES.md` em `.spec/features/<slug>/`, com as aprovações do dono no caminho. A execução é pelo `ralph.sh`, numa branch `feature/empresas` criada a partir da `dev`.
