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
| Segmento da empresa | o texto do segmento escolhido, em `resources/ai/segments.php`, e as restrições fixas dele, quando tem | a empresa escolhe; o texto é do código |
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

`resources/ai/segments.php` é a lista de 41 segmentos que a empresa pode escolher. Cada um traz um identificador, que nunca muda porque é o que a empresa grava, o nome, o texto do prompt, o estilo e as funções sugeridas, as perguntas de qualificação, o Conhecimento sugerido e a situação:

- `testado`: tem texto próprio, em `resources/ai/segments/`. Hoje é só o Delivery de comida, que conduz o pedido (itens, quantidade, observações, endereço ou retirada, forma de pagamento) e o passa resumido à equipe;
- `rascunho`: os outros 40, montados do molde `resources/ai/segments/_rascunho.md` ou, em "Outro segmento", de um texto genérico. A tela mostra "rascunho" ao lado do nome e avisa para testar no Simulador antes de ligar.

| Grupo | Segmentos |
|---|---|
| Alimentação | Delivery de comida; Restaurante com mesa; Restaurante com mesa e delivery |
| Hospedagem, viagem e eventos | Hospedagem por temporada; Pousadas, hotéis e resorts; Agência de turismo; Buffet e eventos; Fotografia |
| Ensino | Escolas; Escolas de artes marciais, de música e de artes; Curso de idiomas; Autoescola |
| Veículos | Oficina mecânica; Revenda de carros e motos; Estética automotiva; Funilaria; Autopeças e equipadora de veículos |
| Saúde, com restrições | Consultório médico; Consultório odontológico; Psicologia; Nutrição; Farmácia e drogaria; Clínica de estética; Pet shop e clínica veterinária |
| Beleza e bem-estar | Barbearia; Cabeleireiro; Salão de beleza e manicure; Estúdio de massagens e cuidados; Estúdio de tatuagem; Academia e personal trainer |
| Comércio | Loja de roupas (atacado e varejo); Floricultura; Ótica; Materiais de construção |
| Serviços | Contabilidade; Imobiliária; Corretora de seguros; Energia solar; Assistência técnica de celular |
| Advocacia, com restrições | Advocacia |
| Genérico | Outro segmento |

Os grupos são só deste documento: a tela mostra uma lista única. Mudar um texto do catálogo muda o prompt de todas as empresas daquele segmento na mensagem seguinte.

### O que a escolha preenche

Escolher um segmento em Configurações → IA preenche o estilo, as funções e o rascunho do texto da empresa (`resources/ai/company.md`). Nada é salvo até a pessoa clicar em Salvar, e um texto já escrito só é trocado com confirmação. O botão "Criar o Conhecimento sugerido" cria os itens do segmento em Conhecimento da IA, em teste: só o Simulador os usa até alguém os ativar.

"[completar]" marca, no rascunho e nos itens, o que só a empresa sabe. O prompt manda a IA tratar esse ponto como informação que ela não tem.

### Restrições fixas

Alguns ramos têm regras que a empresa não edita. Ficam em `resources/ai/restrictions/` e entram logo depois do texto do segmento, com a frase de que valem sempre:

- **Saúde** (`saude.md`, os sete segmentos do grupo): sem diagnóstico nem orientação de tratamento, sem promessa de resultado, sem antes e depois, e dado de saúde tratado como dado sensível (LGPD).
- **Farmácia e drogaria** (`farmacia.md`, além das de saúde): sem indicar remédio, dose nem substituição; a IA encaminha ao farmacêutico ou ao médico.
- **Advocacia** (`advocacia.md`): sem opinião sobre o caso, sem promessa de resultado, sem preço nem gratuidade como isca.

Os textos são curtos e gerais e **não passaram por revisão jurídica**. Antes de vender para esses segmentos, o dono do produto deve pedi-la.

## O estilo

A empresa escolhe um valor de cada lista, e cada valor vira uma frase da parte "Estilo da conversa":

| Escolha | Valores |
|---|---|
| Tom | formal; profissional e cordial; descontraído |
| Tratamento | você; senhor/senhora |
| Emoji | nunca; pouco; à vontade |
| Tamanho das respostas | curtas; médias |

O segmento sugere uma combinação. Advocacia, consultório médico, consultório odontológico, psicologia e nutrição sugerem tom formal e nenhum emoji.

## As funções

| Função | Situação |
|---|---|
| SDR (qualificar o lead) | pode ser ligada; texto em `resources/ai/functions/sdr.md` |
| Venda na conversa | pode ser ligada; texto em `resources/ai/functions/venda.md`. Usa só o que está cadastrado e, ao fechar, transfere com o pedido resumido |
| Agendamento | "em breve" |
| Follow-up | "em breve" |
| Fechamento de vendas com gatilhos | "em breve" |
| Pós-venda | "em breve" |

As duas primeiras podem estar ligadas juntas. As "em breve" aparecem na tela desabilitadas, não podem ser ligadas e não mudam o prompt.

## O tutorial da empresa

**Configurações → Tutorial da IA** leva a empresa pelos seis passos, cada um com link para o lugar certo: escolher o segmento, ajustar o estilo, escrever o texto da empresa, cadastrar o Conhecimento, testar no Simulador e ligar. Abre com a mesma permissão da tela da IA (`configurar_ia`).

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
