# Produto SaaS, fase 3 (Acesso do dono e Nova empresa): descrição para o `/plan` do bc-harness

Este arquivo é a entrada do `/plan` para a fase 3. O contexto do produto está em `2026-12-18-produto-saas-roteiro-design.md`, na mesma pasta; a nova ordem das fases, decidida pelo dono em 2026-12-21, está na seção "Revisão de 2026-12-21" de lá. As fases 0 (Fundação), 1 (Empresas) e 2 (WhatsApp por empresa) estão concluídas e na `dev`.

## Por que esta fase

Hoje uma empresa só nasce pelo terminal (`tenants:create`), e o domínio central mostra só uma página simples. O dono quer criar empresas por uma tela, sem terminal, enquanto os planos e a página pública não existem. Esta fase traz um pedaço pequeno do painel da plataforma (que no roteiro era todo da fase 4): o login do dono no domínio central e a tela "Nova empresa". O cadastro público continua para quando houver planos e landing page.

## Abordagens consideradas

- **Um segundo painel Filament no domínio central, com login próprio (escolhida).** O roteiro já previa o painel do dono assim ("outro painel Filament, com outro login"). Esta fase cria o painel com o mínimo; a fase do painel da plataforma o completa.
- **Cadastro na home, aberto ao público, com aprovação do dono.** Descartada pelo dono por enquanto: o público só se cadastra quando os planos e a landing page existirem.
- **Continuar só com o `tenants:create`.** Descartada: o dono não quer depender do terminal para criar empresa.

## Antes do `/plan` (o dono faz)

1. Rever a seção "Chamadas minhas".
2. Estar na `dev`, com a árvore limpa.
3. Rodar `/bc-harness:plan docs/superpowers/specs/2026-12-21-produto-saas-fase-3-descricao.md`.

## Descrição (colar no `/plan`)

> Este sistema é um atendimento ao cliente por WhatsApp que serve várias empresas na mesma instalação, cada uma com o seu banco e o seu subdomínio (fase 1) e o seu WhatsApp (fase 2). Hoje uma empresa só é criada pelo comando `tenants:create`, e o domínio central não tem painel nem login. Nesta fase, **o dono da plataforma ganha um login no domínio central e uma tela para criar empresas**. Lista completa de empresas com uso, planos, suspensão, acesso de suporte, cadastro público, landing page e cobrança são fases posteriores e não entram aqui.
>
> **Construir:**
>
> 1. **Pessoas da plataforma, no banco central.** Uma tabela central nova para quem opera a plataforma (nome, e-mail único, senha), com o seu model, separada dos usuários das empresas. Não é papel dentro de empresa: a pessoa da plataforma não entra em nenhum painel de empresa, e ninguém de empresa entra no painel da plataforma. Os papéis e permissões das empresas (Super Admin e os outros) não mudam.
> 2. **Comando que cria a pessoa da plataforma.** Um comando artisan recebe nome e e-mail, gera a senha e a mostra uma única vez, como o `tenants:create` faz. Recusa e-mail repetido. É rodado pelo dono, nunca por quem implementa.
> 3. **Painel da plataforma no domínio central.** Um segundo painel Filament, num caminho do domínio central (por exemplo `/plataforma`), com login por e-mail e senha, guarda e sessão próprios e a sessão gravada no banco central. Ele não responde em subdomínio de empresa (404), e o painel das empresas continua não respondendo no domínio central. A página simples do domínio central continua em `/`. Login com limite de tentativas, como o das empresas.
> 4. **Dois fatores no login do dono.** A pessoa da plataforma configura um aplicativo autenticador no primeiro acesso, e o painel exige o código a cada login (recurso de dois fatores do próprio Filament).
> 5. **Tela "Nova empresa".** Formulário com nome da empresa, subdomínio, nome e e-mail da primeira pessoa. Usa a mesma Action do comando (`App\Actions\Tenants\CreateTenant`), sem duplicar regra. Mesmas validações do comando (subdomínio válido, livre, fora da lista de reservados), com as mensagens em português no próprio campo. Ao terminar, mostra **uma única vez**, numa tela que não volta a abrir, o endereço da empresa, a senha gerada da primeira pessoa e o segredo da API, com botão de copiar e o aviso de que não serão mostrados de novo. Nada disso vai a log, à sessão depois de mostrado, nem a e-mail. Uma falha mostra em português o passo que falhou, como o comando mostra.
> 6. **Lista simples de empresas.** Só leitura: nome, subdomínio com link para o endereço, se está pronta e quando foi criada. Sem editar, suspender nem apagar nesta fase.
> 7. **Documentos.** `CLAUDE.md` (a frase "Não existe usuário de plataforma" e a descrição do domínio central) e os documentos de `docs/` que descrevem como criar empresa passam a falar do painel da plataforma, sem tocar nas regras absolutas. O passo a passo para o dono criar a sua pessoa da plataforma, entrar e criar a primeira empresa fica em `docs/`.
> 8. **Testes.** Entram testes de separação com **duas empresas** e o domínio central: o painel da plataforma responde 404 no host de `a` e de `b`; quem é de `a` não entra no painel da plataforma, nem com o mesmo e-mail e senha; a pessoa da plataforma não entra no painel de `a`; a sessão do painel da plataforma não vale em `a` e a de `a` não vale no domínio central; criar uma empresa pela tela cria só ela, pronta, com a primeira pessoa como Super Admin, e não toca no banco de `a` nem de `b`. A senha e o segredo mostrados não aparecem em log nem ficam na sessão depois da tela de entrega.
>
> **Não mudar:** a Action `CreateTenant` e as suas regras (passos, desfazer em caso de falha, subdomínios reservados), os comandos `tenants:*`, o painel das empresas, papéis e permissões das empresas, o WhatsApp por empresa da fase 2, a IA de pré-atendimento, a separação por empresa da fase 1.
>
> **Ponto de partida:** não existe nenhuma empresa real nem pessoa da plataforma. Não há conversão.
>
> **Fora desta fase:** editar, suspender, reativar ou apagar empresa; planos, limites e uso do mês; acesso de suporte autorizado pela empresa; mais de um tipo de pessoa da plataforma ou permissões entre elas; recuperar senha por e-mail no painel da plataforma (o dono troca pelo comando); cadastro público, landing page e cobrança; e-mail de boas-vindas à empresa criada.
>
> **Critérios de aceite:**
>
> - A suíte passa inteira; PHPStan nível 7 sem erros, sem ignores nem baseline; Pint limpo; `npm run build` conclui.
> - O dono entra no painel da plataforma, no domínio central, com e-mail, senha e código do autenticador, e cria uma empresa pela tela; a empresa abre no subdomínio dela com a primeira pessoa como Super Admin.
> - A senha gerada e o segredo da API aparecem uma única vez e não estão em log, sessão nem resposta posterior.
> - O painel da plataforma responde 404 em subdomínio de empresa, e nenhum login cruza entre plataforma e empresa.
> - Nenhum teste foi apagado só para a suíte passar, e nenhum dado real entra no repositório.
>
> **Regras do repositório que valem para quem executa:** as regras absolutas do `CLAUDE.md` (banco, produção, git, n8n). Em especial: nenhum comando que apague ou recrie banco fora dos bancos de teste; nem o comando novo nem os `tenants:*` são rodados no ambiente local, só exercitados pela suíte; a migration central nova é aplicada pelo dono.

## Chamadas minhas neste documento (o dono pode corrigir)

- **Dois fatores obrigatórios** para a pessoa da plataforma: essa conta cria empresas e, na fase do painel da plataforma, vai suspender e entrar com acesso de suporte. Se o dono preferir, vira opcional.
- **A empresa é criada dentro da requisição**, como o comando faz (alguns segundos: criar banco, aplicar migrations, instalar o conteúdo). Se ficar lento quando houver muitas migrations, vira fila com tela de acompanhamento.
- **A pessoa da plataforma é criada só pelo comando**, e a senha é trocada só por ele. Não há tela de "esqueci a senha" nem de gerenciar pessoas da plataforma.
- **O caminho do painel é `/plataforma`** no domínio central. O endereço final depende do domínio do produto, que o dono ainda vai escolher.
- **O ponto da revisão da fase 1** (`CreateTenant` refaz do zero uma empresa não pronta com o mesmo subdomínio, apagando o banco dela) continua como está: com a tela, a mensagem de falha deixa claro que tentar de novo com o mesmo subdomínio recomeça do zero.

## Depois do `/plan`

O `/plan` gera `SPEC.md`, `PLAN.md` e `PHASES.md` em `.spec/features/<slug>/`, com as aprovações do dono no caminho. A execução é pelo `ralph.sh`, numa branch `feature/<slug>` criada a partir da `dev`.
