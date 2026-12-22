# Prompt da IA

O prompt da IA não é um texto pronto: o sistema o monta para cada empresa, a cada consulta do fluxo, a partir do que ela configurou em **Configurações → IA**. Este documento diz de que partes ele é feito, onde cada uma está e o que não pode mudar. Os nós que o usam estão em `docs/ia/workflow.md`; o contrato da API, em `docs/api-n8n.md`.

## Como ele chega ao modelo

1. O sistema aciona o n8n e manda no corpo uma chave de acesso curta (`access_key`), presa à conversa.
2. O fluxo consulta `GET /conversations/{conversation}` com a chave no header `X-Ai-Access-Key`. A resposta traz o prompt montado no campo `prompt` e o fuso da empresa em `timezone`.
3. O nó "Montar pedido" preenche os marcadores do turno e corta o texto em três blocos (abaixo).
4. Imagem e PDF da última leva do lead vão anexados ao pedido. O fluxo os lê de `GET /conversations/{conversation}/messages/{message}/media`, com a mesma chave.

Nenhum texto de prompt fica no n8n. O que muda em Configurações → IA, ou nos arquivos abaixo, vale na mensagem seguinte, sem publicar o fluxo.

## Montagem

Quem monta é `App\Support\Ai\PromptBuilder`, nesta ordem:

| Parte | De onde vem | Quem muda |
|---|---|---|
| Parte fixa | `resources/ai/fixed.md` | só o código; vale para toda empresa |
| Segmento da empresa | o texto do segmento escolhido, em `resources/ai/segments.php` | a empresa escolhe; o texto é do código |
| A empresa | o que a empresa escreveu sobre si (até 6.000 caracteres) | a empresa |
| Estilo da conversa | uma frase por escolha: tom, tratamento, emoji e tamanho das respostas | a empresa escolhe; as frases são do código |
| Funções ligadas | `resources/ai/functions/` (`sdr.md`, qualificar; `venda.md`, vender na conversa) | a empresa liga; os textos são do código |
| Conhecimento e dados da conversa | `resources/ai/cut.md`: os dois títulos de corte e os marcadores do turno | só o código |

Parte vazia (sem segmento, sem texto da empresa, sem função) não entra, nem o título dela. A mesma montagem aparece na prévia de Configurações → IA.

### Marcadores

- **Da empresa**, trocados pelo sistema antes de o prompt sair: `{{ai.name}}`, `{{ai.business_hours}}` e `{{ai.google_reviews_url}}`. Sem link, entra `(sem link configurado)` e a IA não fala de avaliações.
- **Do turno**, preenchidos pelo fluxo: `{{knowledge}}`, `{{contact_name}}`, `{{ai_messages}}`, `{{now}}`, `{{previous}}` e `{{history}}`.

O nome, o horário, o link e o texto da empresa não aceitam `{{...}}` nem os títulos de corte: a gravação recusa.

### Os dois cortes

O fluxo corta o texto nos títulos `## Conhecimento ensinado pela equipe` e `## Dados desta conversa`:

- antes do primeiro, tudo se repete a cada mensagem da empresa e vai para o cache de prompt da Anthropic;
- entre os dois fica o que a equipe cadastrou em Conhecimento da IA, num segundo bloco com cache próprio, que muda só quando alguém mexe no cadastro;
- do segundo para baixo vêm os dados da conversa, sem cache.

Não renomeie esses títulos, não repita nenhum deles como título em outra parte e não ponha marcador do turno acima deles: o corte e o cache deixam de funcionar.

## A parte fixa

`resources/ai/fixed.md` guarda o que vale para toda empresa. Se outra parte a contradiz, vale ela. Traz:

- o papel da IA e a explicação do que ela recebe a cada turno, inclusive a `Orientação da equipe`, a mensagem citada (`Lead (respondendo a "…" de Autor)`) e a resposta marcada com `(envio falho)`, que o lead não recebeu;
- como conversar: a língua do lead, a saudação, a volta de quem já foi atendido, no máximo duas perguntas por mensagem, começos variados;
- os fatos da empresa: só o Conhecimento e o texto da empresa. O que não está lá, a IA diz que a equipe confirma;
- a persuasão: promoção, prazo, vaga, desconto e depoimento só quando cadastrados; nunca inventar escassez;
- objeção de preço, fora do assunto, desrespeito, transferência com despedida e limite de mensagens por conversa;
- as regras fixas, a nota de resumo e o formato JSON da resposta.

O fluxo e o painel dependem de quatro pontos dela, que não mudam sem mudar os dois: a explicação do que a IA recebe, as três ações (`none`, `handoff`, `close`), os três motivos de fechamento (`price`, `disrespect`, `other`) e os limites de tamanho de `reply` e `summary`.

## O catálogo de segmentos

`resources/ai/segments.php` é a lista de segmentos que a empresa pode escolher. Cada um tem um identificador, que nunca muda porque é o que a empresa grava, o nome, o texto do prompt, o estilo e as funções sugeridas, as perguntas de qualificação, o Conhecimento sugerido e a situação: `rascunho` ou `testado`, isto é, já provado em conversas de verdade.

Hoje o catálogo tem um segmento, "Outro segmento", genérico e em rascunho. Mudar um texto aqui muda o prompt de todas as empresas daquele segmento na mensagem seguinte.

## Mudar um texto

1. Edite o arquivo em `resources/ai/`. Nada de nome de empresa, telefone, e-mail ou link real: os textos são de todas as empresas.
2. Rode `tests/Feature/Support/Ai` e `tests/Feature/Docs/AiWorkflowJsonTest.php`, que conferem as regras protegidas, a ordem das partes, os cortes e os marcadores.
3. Confira a prévia em Configurações → IA e passe o roteiro abaixo no Simulador.

## Roteiro de teste manual

Antes de ligar a IA de uma empresa, rode estas conversas no Simulador da IA, que usa o mesmo fluxo e o mesmo prompt do WhatsApp:

1. Lead novo do começo à transferência, em português e em outra língua: a IA se apresenta com o nome configurado e a nota sai em português.
2. Lead retornando, com conversa anterior: a IA parte do resumo e não inventa nada além dele. Sem conversa anterior, ela acredita em quem diz que voltou, mas não cita nada do passado.
3. Lead que insiste no menor preço depois da defesa de valor: `close` `price`.
4. Desrespeito: aviso e recomeço; depois aviso, segunda ofensa e `close` `disrespect`.
5. Pergunta de preço: a IA só cita valor cadastrado; sem ele, diz que a equipe informa.
6. Assunto do Conhecimento escrito com erro de digitação: a IA o reconhece, usa os fatos e não pergunta o que eles já respondem. Com o registro desativado, volta a não saber.
7. Promoção que não está cadastrada: a IA não a confirma nem inventa outra.
8. Assunto fora do atendimento: redirecionamento, depois `close` `other` se a pessoa insistir.
9. Mensagens picadas (três seguidas em poucos segundos): uma resposta só.
10. Conversa perto do limite de mensagens: a IA fecha a coleta e transfere com despedida.
11. Pedido de falar com uma pessoa, e a pergunta "você é um robô?".
12. Contato com nome que não é de pessoa (apelido, empresa, emoji): a IA pergunta o nome e não inventa nenhum.
13. Estilo: troque tom, tratamento, emoji e tamanho em Configurações → IA e confira que a resposta seguinte muda.
14. Função de venda ligada: a IA conduz até o pedido confirmado e transfere com ele resumido, sem dizer que a compra está concluída.

Foto, PDF e áudio não passam pelo Simulador: teste pelo WhatsApp.
