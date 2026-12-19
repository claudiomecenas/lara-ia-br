# Novo contato na "Nova conversa" — Design

Data: 2026-11-16
Stack: a do projeto. Base: `feature/iniciar-conversa` (2026-11-11) e `feature/notas-e-times` em produção.

> **Estado:** desenho aprovado pelo dono em 2026-11-16 (na conversa). Plano em `docs/superpowers/plans/2026-11-16-novo-contato-na-nova-conversa.md`. Implementada na `feature/novo-contato-na-nova-conversa`, mergeada na `dev` e na `main` e enviada em 2026-11-16; deploy do dono pendente.

## Objetivo

Quem atende começa uma conversa com um número que ainda não está em Contatos sem sair do Chat: cadastra o contato dentro da janela "Nova conversa" e segue.

**Por quê.** Hoje a janela só busca contatos já cadastrados. Para falar com um número novo é preciso ir a Contatos, criar, e voltar ao Chat (ou usar o ícone de conversa na lista de Contatos). O dono notou o desvio em 2026-11-16.

## Fora de escopo

- Digitar só o telefone, sem nome.
- Restaurar contato da lixeira por essa janela (continua em Contatos, com a permissão de excluir).
- Escolher etapa, responsável ou número de saída ao abrir a conversa.
- Mudanças em `StartConversationWithContact`, na API do n8n ou no workflow da Bela.
- Migration.

## Abordagens

1. **Cadastrar dentro do campo "Contato" da janela (escolhida).** O `Select` do Filament já tem esse recurso (`createOptionForm`): um "+" ao lado do campo abre um formulário pequeno, o contato criado fica selecionado e o fluxo de "Abrir conversa" não muda. Pouco código, nenhuma tela nova.
2. **Digitar só o telefone e abrir a conversa.** Descartada: os modelos de retomada usam o nome do contato em `{{1}}` e a base ficaria com contatos sem nome.
3. **Botão que leva a Contatos → Novo.** Descartada: é o desvio de hoje com um atalho; a pessoa ainda sai do Chat.

## Decisões

### Do dono (2026-11-16)

1. O cadastro acontece na janela "Nova conversa" do Chat, com nome e telefone obrigatórios e e-mail opcional.
2. Pode cadastrar por ali quem já pode criar em Contatos.

### Minhas (o dono pode mudar)

1. "Quem já pode criar em Contatos" é a `ContactPolicy::create`, que hoje libera qualquer pessoa do painel. O "+" só aparece para quem passa nela; se um dia a policy restringir, a janela acompanha sem mudança.
2. Os campos são os mesmos de `ContactForm` (nome, telefone, e-mail), tirados de um método comum para as duas telas não divergirem.
3. Sem Action nova: criar contato não tem regra além das que já estão no model (`phone` canônico pelo mutator, origem "Manual" por padrão, UF pelo DDD) e na regra `CanonicalPhone`. A janela cria como a página de Contatos cria. A conversa continua nascendo só por `StartConversationWithContact`.
4. Telefone já cadastrado ou na lixeira: valem as mensagens de `CanonicalPhone` ("Já existe um contato com este telefone." / "Este telefone é de um contato na lixeira; restaure-o"). Nada é duplicado nem restaurado.
5. Achado na implementação: telefone da faixa reservada ao simulador da Bela derrubava o cadastro (índice único); `CanonicalPhone` agora recusa com "Este telefone é reservado ao simulador da Bela.", também na página de Contatos.

## Lógica

Em `App\Livewire\Chat\ConversationList::startConversationAction()`, o `Select` `contact_id` ganha:

- `createOptionForm(...)` com os campos de entrada de `ContactForm` (novo método estático `ContactForm::entryFields()`, usado também por `ContactForm::configure`);
- `createOptionUsing(...)`: confere `Gate::authorize('create', Contact::class)`, cria o contato (`name`, `phone`, `email`; origem pelo padrão do model) e devolve o id;
- `createOptionAction(...)`: título "Novo contato", botão "Cadastrar", visível só com `can('create', Contact::class)`.

O resto da ação fica como está: com o contato selecionado, "Abrir conversa" chama `StartConversationWithContact` (primeira etapa humana, com quem iniciou, fora da janela de 24 h; a primeira mensagem sai por modelo).

## Telas

```
Nova conversa
Contato  [ Digite o nome ou o telefone        ▾ ] [+]
                                    [Cancelar] [Abrir conversa]

[+] →  Novo contato
       Nome      [                ]
       Telefone  [                ]  Com DDD, ex.: 11 99999-0000…
       E-mail    [                ]
                         [Cancelar] [Cadastrar]
```

No celular é o mesmo markup do Filament (janelas empilhadas).

## Testes

Em `tests/Feature/Livewire/Chat/ConversationListTest.php`:

- cadastrar pelo "+" cria o contato com telefone canônico, e-mail em minúsculas e origem Manual, e o deixa selecionado; "Abrir conversa" abre a conversa dele com quem iniciou;
- telefone de contato existente: erro de validação, nenhum contato criado;
- telefone de contato na lixeira: erro de validação, contato continua na lixeira;
- telefone inválido e nome vazio: erro de validação;
- quem não passa em `ContactPolicy::create` não vê a opção de cadastrar e não cria.

`ContactResourceTest` continua verde (o formulário de Contatos não muda de comportamento).

## Critérios de conclusão

- Os testes acima e os três portões verdes.
- `npm run build` só se alguma classe Tailwind nova entrar (não é esperado).
- Conferido no navegador local: "+" abre o formulário, o contato criado aparece selecionado (sem clicar em "Abrir conversa" com dado que não seja de exemplo).
