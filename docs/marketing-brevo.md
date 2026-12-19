# Marketing: e-mails dos clientes para o Brevo

Passo a passo para o dono. Os endereços de exemplo usam `@exemplo.com`.

## O que isso faz

- O Lara Atende guarda um micro cadastro do cliente (e-mails, UF, cidade, tipo, aniversário, aceite de ofertas), editável no Chat pelo ícone do cliente.
- Ele lê as mensagens que o **cliente** escreveu e grava os e-mails que encontra: a cada transferência (Bela para a equipe, ou equipe para outra etapa ou pessoa) e toda madrugada, às 03:00, nas conversas abertas.
- E-mail que parece erro de digitação (`joao@gmial.com`) fica de fora da exportação até alguém conferir; e-mail que já é de outro contato entra, com aviso no sino e uma nota vermelha na conversa.
- O grupo **Marketing** tem a página **Público** (substitui a antiga lista "Contatos sem e-mail"): os contatos com filtros e a exportação em CSV para o Brevo, que segue o filtro.
- Todo dia, às 02:30, o Lara Atende sincroniza os clientes do LaraTransfer: marca quem é cliente, cria os que ainda não são contato e acrescenta o e-mail deles à lista.

## Deploy (na VPS, pelo dono)

```bash
php artisan migrate --force
npm run build
php artisan queue:restart
php artisan contacts:harvest-emails --dry-run   # só conta, não grava; os números são os da rodada de verdade (só "Já em outro contato" pode diferir um pouco)
php artisan contacts:harvest-emails             # varre o histórico e grava
```

- O agendador já roda `schedule:run`: a varredura noturna não pede nada além disso.
- Opcional, no `.env`: `MARKETING_IGNORED_EMAIL_DOMAINS=seutransfer.com.br,laratransfer.com.br,exemplo.com` (domínios cujos endereços nunca são gravados; quando preenchido, substitui a lista padrão).
- A varredura do histórico não gera alertas nem notas; só as varreduras novas avisam. O e-mail com cara de erro de digitação achado no histórico não toca o sino: aparece como bolinha vermelha no ícone do cliente, no Chat, e o contato continua em "sem e-mail" no Público até alguém conferir.

## Quem exporta

Quem tem a permissão `exportar_contatos`: Gerente e Administrador (e o Super Admin).

## Como exportar

Marketing → **Público** → botão **Exportar e-mails (CSV)**. O arquivo traz um endereço por linha, com as colunas `EMAIL`, `NOME`, `SOBRENOME`, `SMS`, `UF`, `CIDADE`, `CLIENTE` (SIM ou NAO), `TIPO_CLIENTE` (PF, PJ, PARCEIRO ou INTERNACIONAL, só para cliente) e `TRANSFERS`, separador `;`. O download começa na mesma aba.

## Clientes e não clientes (Público)

Antes do primeiro uso, faça a primeira sincronização (próxima seção). Depois:

- **Clientes com e-mail:** filtros **Cliente** = Clientes e **E-mail** = Com e-mail, depois **Exportar e-mails (CSV)**. O arquivo se chama `emails-lara-atende-clientes-AAAA-MM-DD.csv`.
- **Não clientes com e-mail:** **Cliente** = Não clientes e **E-mail** = Com e-mail. Arquivo `emails-lara-atende-nao-clientes-AAAA-MM-DD.csv`.
- Sem escolher Cliente, o arquivo é `emails-lara-atende-AAAA-MM-DD.csv`. Os demais filtros (Já viajou, UF, Conversou aqui, Origem) também cortam o arquivo.
- **Deixar os parceiros B2B de fora:** use o filtro **Tipo de cliente** (escolha os tipos que quer) ou, no Brevo, filtre a coluna `TIPO_CLIENTE` (`PARCEIRO`).

## Os cartões do Público

Os números seguem a busca e os filtros da tabela, como a exportação.

- **Linha 1:** Contatos e Contatos com e-mail (e-mail ativo na lista do contato).
- **Linha 2:** Clientes (têm cadastro no LaraTransfer, viajando ou não), Clientes c/ e-mail e **Clientes recorrentes** (2 ou mais transfers, sem contar os cancelados).
- **Linha 3:** o percentual de cada tipo sobre os clientes da tela, com a quantidade embaixo; os quatro somam 100%:
  - **B2C:** Pessoa Física;
  - **B2B:** Pessoa Jurídica e Parceiro B2B;
  - **Internacional;**
  - **Indeterminado:** o cliente veio do LaraTransfer sem tipo.

O tipo vem do campo "Tipo de Cliente" do cadastro no LaraTransfer. Esse campo só existe desde 12/11/2025; cadastro feito depois sempre tem tipo (o formulário exige, com Pessoa Física marcada de saída, e o cadastro automático pelo AppTransfer grava Pessoa Física). Os indeterminados são cadastros antigos. Em 2026-11-28 eram 296 no LaraTransfer: 31 tinham CPF e foram marcados como Pessoa Física pelo dono (B2C foi de 445 para 476); os outros 265 não têm documento nenhum e continuam indeterminados até alguém completar o cadastro no LaraTransfer. Corrigido o tipo lá, o Público mostra na sincronização seguinte (02:30, ou `php artisan laratransfer:sync-clients`).

## Sincronização com o LaraTransfer (primeira vez)

Ordem do deploy, pelo dono: **primeiro o LaraTransfer-V2** (rota nova `GET /api/lara-atende/clients`), depois o Lara Atende. A rota já está na `main` do LaraTransfer-V2 desde 2026-11-27 (5dde78c); falta só o deploy dela na VPS. Para conferir que ela está no ar antes de rodar a sincronização: `php artisan route:list --path=lara-atende` no LaraTransfer-V2 mostra a rota.

```bash
php artisan migrate --force
npm run build
php artisan laratransfer:sync-clients --dry-run   # conta tudo, não grava nada
php artisan laratransfer:sync-clients             # grava
```

O `--dry-run` imprime uma tabela. Cada linha:

- **Clientes lidos:** quantos clientes o LaraTransfer entregou.
- **Contatos marcados:** contatos que já existiam e agora têm a marca de cliente.
- **Contatos criados:** clientes que ainda não eram contato (nascem com origem "LaraTransfer").
- **E-mails acrescentados:** endereços novos na lista dos contatos.
- **E-mails em outro contato:** o endereço já está ativo em outro contato; não foi acrescentado.
- **Telefone inválido:** o telefone do cliente não vira número canônico; ele não é marcado nem criado.
- **Telefone repetido:** mais de um cliente com o mesmo telefone; fica um só (o com mais transfers).
- **Marcas retiradas:** contatos que estavam marcados e não vieram mais na lista.
- **Mesmo contato:** cliente não ligado porque o contato já ficou com outro cliente nesta rodada (caso esperado: o cliente recadastrado no LaraTransfer com o número novo de quem foi unido aqui).
- **Telefone diferente no LaraTransfer:** a marca ficou com o contato, mas lá o telefone é um dos outros números dele ou há correção pendente daqui; nada muda.
- **Telefones trocados:** contatos que passaram a ter como principal o telefone trocado no LaraTransfer, com o antigo guardado como "Número antigo".
- **Trocas aguardando conversa fechar:** a mesma troca, adiada porque o contato tem conversa aberta; acontece numa rodada seguinte.
- **Possíveis duplicados:** o telefone novo do cliente já é o principal de outro contato; nada é unido, e os dois aparecem no painel do cliente e no filtro "Possível duplicado" de Contatos para a gerência decidir.

Se os números fizerem sentido, rode sem `--dry-run`. Depois disso a sincronização roda sozinha todo dia às 02:30 (horário de São Paulo), pelo agendador.

## Como importar no Brevo

Os nomes de menu podem variar na tela do Brevo.

1. Contatos → **Importar contatos** → **Upload de arquivo** (CSV).
2. Separador: ponto e vírgula (`;`).
3. Escolha ou crie a lista **Clientes Lara Atende**.
4. Mapeie as colunas: `EMAIL` → EMAIL, `NOME` → FIRSTNAME, `SOBRENOME` → LASTNAME, `SMS` → SMS. Crie `UF`, `CIDADE`, `CLIENTE` e `TIPO_CLIENTE` como atributos novos do tipo texto e `TRANSFERS` como atributo do tipo número, e mapeie `CLIENTE` → CLIENTE, `TIPO_CLIENTE` → TIPO_CLIENTE e `TRANSFERS` → TRANSFERS.
5. Confirme que os contatos foram obtidos de forma legítima, como o Brevo pede, e conclua.

## Observações

- Quem disse "Não quer receber" nunca é exportado; contatos de simulação e da lixeira também não.
- Endereço repetido em dois contatos sai uma vez só.
- Contato com mais de um e-mail sai em mais de uma linha, mas o telefone (`SMS`) vai só na primeira: o Brevo exige SMS único e recusaria as linhas seguintes.
- Nome, sobrenome e cidade saem sem `=`, `+`, `-` ou `@` no começo, para a planilha não ler o texto como fórmula.
- Descadastros feitos no Brevo **ainda não voltam** para o Lara Atende: é a fase 2. Até lá, quem se descadastrar deve ser marcado à mão como "Não quer receber" no cadastro.
- Importar de novo atualiza os contatos que já existem, pelo e-mail.
- E-mails que vêm do LaraTransfer não passam pela checagem de erro de digitação: entram ativos na hora.
- Cliente cujo telefone deixou de normalizar perde a marca de cliente na sincronização seguinte.
- E-mail que a equipe removeu de um contato não volta pela sincronização.
- O `--dry-run` segura trava nos contatos que toca até terminar: rode fora do horário de pico.
- Se o LaraTransfer falhar ou devolver lista vazia, a sincronização não altera nada e registra o erro no log.
