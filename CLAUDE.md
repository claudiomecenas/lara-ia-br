# Guia para o Claude Code

Sistema de atendimento ao cliente por WhatsApp, para uma empresa só. O núcleo é um Kanban de conversas com um Chat; a primeira etapa é atendida por uma IA de pré-atendimento, orquestrada no n8n, que qualifica o lead e entrega à equipe. O nome do produto vem de `config('app.name')` (padrão `Lara.IA`) e o nome visível da IA de `config('services.n8n.ai_name')` (padrão `IA`): nenhum dos dois é escrito à mão em código, view ou teste.

`AGENTS.md` e `docs/agents/` descrevem o código como ele está (comandos, camadas, modelo de dados, contratos, regras de domínio); são gerados pelo `/ai-context`. Este arquivo guarda as regras do dono e os padrões que não podem ser quebrados. Visão do domínio em `docs/dominio.md`; contrato da API em `docs/api-n8n.md`; envio pelo WhatsApp em `docs/envio-whatsapp.md`; notas e times em `docs/notas-e-times.md`; prompt e fluxo da IA em `docs/ia/`.

## ⛔ Regras absolutas (precedência máxima, definidas pelo dono)

Estas regras não admitem exceção, justificativa técnica, "só para verificar" nem autorização implícita. Ao dispatchar subagentes, **repassar estas regras no prompt**: eles não leem este arquivo por conta própria.

### 1. Banco de dados

- **NUNCA rodar comando que apague, recrie ou altere dados em massa**, em nenhum ambiente, inclusive o banco local do Sail. Isso inclui, sem se limitar a: `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed` fora do banco de teste, `DELETE`/`UPDATE`/`TRUNCATE`/`DROP` via tinker, MCP ou SQL direto, e `docker compose down -v` ou qualquer remoção de volume (`sail-pgsql`, `sail-redis`).
- Recriar o banco local (`migrate:fresh --seed`) é **para o dono rodar**. Se for preciso, escrever o comando e entregá-lo a ele.
- **Permitido:** leitura (`SELECT`, tinker só leitura), `migrate` para frente quando a tarefa pede uma migration nova, e a suíte de testes. O Pest usa `RefreshDatabase` no banco `testing` do `phpunit.xml`; esse é o **único** lugar onde o esquema é recriado.

### 2. Servidores de produção

- **NUNCA acessar servidor de produção.** Só o dono roda comandos lá. Comandos de deploy, caches e filas em produção são escritos e entregues, nunca executados.

### 3. Git

- **Todo commit vai na `dev` ou numa `feature/*` criada a partir da `dev`. JAMAIS commitar na `main`**: nem código, nem docs, nem spec. Antes de qualquer `git commit`, conferir `git branch --show-current`; se for `main`, trocar primeiro.
- **NUNCA `git merge` e NUNCA `git push` (de nenhuma branch, para nenhum remote) sem autorização explícita e por escrito do dono no turno atual.** Autorizações de turnos anteriores não se acumulam; pedir de novo a cada rodada. Ao terminar uma implementação, **parar no último commit local e perguntar**.
- **A `main` só muda após o dono aprovar o merge por escrito.** Fluxo: `feature/* → dev → main`, com mensagem `Merge branch 'dev' into main: ...`. Nunca `feature/*` direto na `main`.
- **NUNCA comandos destrutivos de git:** `reset --hard`, `checkout --`/`restore` em arquivo que não foi você quem alterou, `clean -fd`, `branch -D`, `stash drop`, `push --force`, `rebase` ou `commit --amend` de commit já enviado ao remote.
- Leitura é livre: `status`, `log`, `diff`, `branch -vv`, `fetch`.
- Commits em inglês no estilo `feat:`, `fix:`, `docs:`, `chore:`, terminando com o trailer `Co-Authored-By` do modelo em uso. O `gh` não está autenticado nesta máquina; PRs são abertos pelo link do GitHub, pelo dono.

### 4. n8n

- **Só um workflow pode ser lido ou alterado: o que tem o nome guardado em `N8N_WORKFLOW_NAME`.** Nunca listar, ler, editar nem ativar outro workflow do n8n. O comando `ai:publish-workflow` recusa sem essa variável e recusa quando o nome do workflow remoto é outro; essa trava não se contorna.
- `N8N_API_URL`, `N8N_API_KEY`, `N8N_WORKFLOW_ID` e `N8N_WORKFLOW_NAME` ficam só no `.env` local, nunca no repositório, nunca ecoados na saída.
- As credenciais (provedores de IA, Meta, segredo da integração) são criadas pelo dono na tela do n8n; o Claude Code não cria nem lê segredos.

## Ambiente

- O PostgreSQL roda só no Docker (Sail). O host não resolve `pgsql`. Tudo que toca o banco vai com `vendor/bin/sail`: `sail artisan migrate`, `sail artisan make:*`, `sail test --compact`, `sail artisan tinker`.
- Pint, PHPStan, npm e git rodam no host.
- O painel usa um tema Tailwind customizado (`resources/css/filament/admin/theme.css`). Mudou view Blade ou classe Tailwind em `app/`, `resources/views/filament/`, `resources/views/livewire/` ou `resources/views/components/`? Rode `npm run build`.
- As migrations são um esquema inicial consolidado (um arquivo por tabela); a última chama `App\Support\InitialContent::install()`, que instala etapas, motivos de fechamento, permissões e papéis de sistema e **não cria usuário**. O `DemoSeeder` (só em `APP_ENV=local`) cria `admin@example.com` (Super Admin, senha `password`), atendentes de exemplo em `example.com` e contatos e conversas inventados.
- O MCP `laravel-boost` roda `php artisan boost:mcp` no host; ferramentas que tocam o banco (`database-query`, `tinker`) só funcionam se o host enxergar o `pgsql` (hoje não). Para consultar dados, use `sail artisan tinker --execute '...'` só com leitura.
- Fila local: `vendor/bin/sail artisan queue:work --queue=whatsapp,media,default` (envio pela equipe e mídia do WhatsApp). O `.env` local fica sem `WHATSAPP_TOKEN`: nada é enviado de verdade daqui.
- Agenda (`routes/console.php`): `ai:close-silent` e `ai:abandon-simulations` de hora em hora, `ai:watch-replies` a cada minuto e `contacts:harvest-emails --open` todo dia às 03:00 no fuso de exibição.

## Portões antes de todo commit

```bash
vendor/bin/sail test --compact
vendor/bin/phpstan analyse --no-progress   # nível 7, zero erros, sem ignores nem baseline
vendor/bin/pint --dirty --format agent
```

## Como trabalhamos (fluxo de uma fase)

1. **Brainstorm** com o dono: entender o que ele quer, levantar opções, registrar as decisões.
2. **Spec** aprovada pelo dono antes de qualquer feature nova (`.spec/features/<nome>/SPEC.md`), com escopo, fora de escopo, requisitos e critérios de aceite. Correções pequenas (`fix:`) podem ir direto.
3. **Plano** (`.spec/features/<nome>/PLAN.md`), tarefa por tarefa, cada uma com os testes que a provam.
4. **Branch** `feature/<nome>` a partir da `dev`, uma por vez.
5. **TDD** por tarefa: o teste falha antes da implementação. Cada tarefa termina com os três portões verdes.
6. **Revisão**: ao terminar o plano, pedir uma revisão fresca do código (subagente sem o contexto da implementação) antes de declarar pronto.
7. **Parar** no último commit local, relatar o estado e perguntar ao dono sobre merge e push.

Dados de exemplo são sempre inventados: nenhum CPF, telefone, e-mail, endereço ou link real entra no repositório. O que é segredo (tokens da Meta, chaves de IA, segredo do n8n) fica só no `.env`; o `.env.example` traz as chaves de integração sem valor.

## Padrões técnicos

Convenções gerais (código em inglês e textos em português, models estritos com `#[Fillable]` e `@property`, Resources do Filament, testes Feature com Pest e factories, integrações atrás de interface em `app/Services/<Nome>/`) estão em `AGENTS.md` e `docs/agents/coding_guidelines.md`. Os oito padrões abaixo são os que mais quebram quando esquecidos.

### 1. As Actions são o contrato

Regra de negócio fica em `app/Actions/`, uma classe por operação, método `handle()`. Operação que muda o estado de uma conversa trava a linha com o trait `LocksConversation` dentro de `DB::transaction` e lança `ConversationActionNotAllowed` quando não se aplica; contato segue o mesmo desenho com `LocksContact` e `ContactActionNotAllowed`. A interface converte a exceção em notificação e a API em 409. **As Actions são o contrato que a API do n8n e a IA chamam**: não as reescreva para isso, e não coloque regra de negócio em componente Livewire, página Filament ou controller. Mensagem da equipe só nasce pelas Actions de envio (`SendAgentMessage`, `SendAgentMedia`, `SendTemplateMessage`, `RetryMessageDelivery`), que despacham `DeliverWhatsappMessage` depois do commit; nunca chamar `WhatsappCloudApi` de tela, controller ou Action de outro assunto. Nenhum model em propriedade pública de componente Livewire: handlers recebem ids e consultam com `findOrFail`. Toda Action tem uma suíte cobrindo o efeito, o evento gravado e cada pré-condição violada.

### 2. Policies por permissão

Autorização só em policies (`app/Policies/`) e no `Gate::before` do Super Admin em `AppServiceProvider`. As policies checam permissões (`App\Enums\Permission`, lista fixa no código) e a hierarquia por nível (`App\Support\RoleHierarchy`); **nunca decidir por nome de papel**. Os papéis são dados (`App\Models\Role`, colunas `label`, `level`, `is_system`); `App\Enums\UserRole` lista só os papéis de sistema e suas permissões iniciais. Do mesmo jeito, a etapa atendida pela IA é marcada por `stages.handled_by_ai`, nunca pelo nome da etapa. Nos testes, `loginAs(UserRole)` e os helpers `loginAsAttendant/Manager/Administrator/SuperAdmin()` de `tests/Pest.php` instalam papéis e permissões.

### 3. Telefone canônico

Telefone de contato é sempre canônico (E.164 com `+`, 9º dígito aplicado): o mutator de `Contact::phone` normaliza qualquer entrada e lança `InvalidArgumentException` quando não dá; formulários validam com `App\Rules\CanonicalPhone` (formato e unicidade pelo canônico). Nunca gravar telefone sem passar por `App\Support\PhoneNormalizer`. O principal fica em `contacts.phone`; os outros números em `contact_phones`, que mudam só pelas Actions de `app/Actions/Contacts/` sobre `App\Support\ContactPhones`.

### 4. Horário por `LocalTime`

O banco e a aplicação ficam em UTC (`app.timezone`); o que a pessoa lê é o fuso de exibição (`app.display_timezone`, `APP_DISPLAY_TIMEZONE`, padrão `America/Sao_Paulo`). Toda data mostrada em Blade, model ou texto passa por `App\Support\LocalTime` (`of`, `format`, `now`); nunca `->format()` direto numa coluna de data para exibir. O Filament segue o mesmo fuso por `FilamentTimezone::set` no `AppServiceProvider`, mas coluna só de data (`->date()`) precisa do fuso passado à mão. Filtro por dia e contador por mês usam o dia local convertido para UTC (`LocalTime::dayStart`/`dayEnd`, `->utc()` antes de ir para a consulta). Não mudar `app.timezone`: deslocaria os dados já gravados.

### 5. Tempo real pelos observers

Toda gravação de `Conversation` e `Stage` avisa as telas pelos observers (`ConversationChanged`, `StagesChanged`), um evento por conversa por transação, depois do commit, via `App\Support\Realtime`. Avisos à equipe (som, notificação, contador) saem só de `MessageReceived` e `ConversationHandedOff`, enviados nas Actions por `Realtime::send`. Gravação que não passa pelo model (update em massa, job que só mexe na mensagem) chama `Realtime::conversationChanged()`/`stagesChanged()` à mão. Falha do Reverb nunca quebra a operação. Canal privado único: `atendimento`.

### 6. Um corte de layout em `lg`

Um corte só, `lg` (1024px). Abaixo dele vale o layout de celular; de `lg` para cima, o de computador. É sempre o mesmo markup com classes `lg:`, nunca duas versões da tela. Páginas de tela cheia no celular levam a classe `lara-fullbleed` na raiz e medem a altura com `--lara-chrome-h` em `dvh`. Abaixo de `lg` nada se arrasta: mover de etapa é por menu. Alvo de toque de 44px e campo de texto com 16px (regra global no tema). Ao conferir no navegador, nunca clicar em botão de ação de conversa: muda o banco local.

### 7. Upload com `preventFilePathTampering`

Todo `FileUpload` do Filament leva `preventFilePathTampering()` (sem ele, um caminho forjado no Livewire entra no registro e o sistema passa a servir ou apagar qualquer arquivo do bucket); quem serve ou apaga o arquivo confere também a pasta (como `QuickMessage::isImagePath`). Imagem passa pelo `ImageCompressor` no `saveUploadedFileUsing` antes de ir ao S3. A prévia de arquivo já salvo aponta para uma rota da própria aplicação (`getUploadedFileUsing`), nunca para o endereço assinado do S3. Arquivo que sai do registro é apagado por observer depois do commit. Tudo vai pelo disco `s3` com caminho relativo: a raiz do disco é derivada do nome do produto (`Str::slug(config('app.name'))` em `config/filesystems.php`), nunca escrita à mão nem gravada por outro disco.

### 8. Aspas duplas no `x-data` do campo

**Dentro do `x-data` do campo do Chat (`x-chat.composer`) e do parcial de emoji (`x-chat.emoji-picker`), que são atributos HTML entre aspas duplas, nunca usar aspas duplas, nem em comentário**: cortam o atributo e quebram o campo inteiro. Os testes `QuickMessagesViewTest` e `EmojiPickerViewTest` conferem. As bibliotecas do campo (emoji, PDF, gravador) saem sempre do nosso build, nunca de CDN.

## Fora de escopo até nova fase

Qualquer funcionalidade nova sem spec aprovada. Separação por empresa, configurações por empresa (inclusive a tela para escolher o nome da IA), cadastro e cobrança são fases futuras do produto, descritas em `docs/superpowers/specs/`.
