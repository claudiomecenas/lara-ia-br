# Produto SaaS, fase 4 (IA por empresa): descrição para o `/plan` do bc-harness

Este arquivo é a entrada do `/plan` para a fase 4. O contexto do produto está em `2026-12-18-produto-saas-roteiro-design.md`, na mesma pasta: a seção "IA por empresa" e a "Revisão de 2026-12-21", que prevalece onde as duas divergem. As fases 0 a 3 estão concluídas e na `dev`.

## Por que esta fase

Hoje a IA é uma só para a instalação: o nome, o horário e o link de avaliações vêm do `.env`, o prompt fica colado no n8n e fala de uma escola inventada, e o n8n guarda o segredo da API, o token da Meta e as chaves dos modelos de **uma** empresa. Por isso, nas outras empresas, a IA precisa ficar desligada na etapa. Esta fase faz a IA atender **cada empresa do seu jeito**, com um único fluxo no n8n para todas, e sem nada por empresa guardado no n8n.

## Abordagens consideradas

- **Um fluxo só, da plataforma, que recebe do produto tudo o que precisa a cada acionamento (escolhida).** O produto monta o prompt da empresa e entrega uma chave de acesso curta junto com o acionamento; o n8n só orquestra e chama o modelo. Nada por empresa fica no n8n.
- **Um fluxo ou uma credencial por empresa no n8n, criados pelo produto pela API do n8n.** Descartada: cada empresa nova mexeria no n8n de produção, e um erro numa criação poderia afetar o fluxo das outras.
- **Tirar o n8n e chamar o modelo direto do produto.** Descartada nesta fase: o fluxo já resolve agrupamento, repetição, IA de reserva e descarte de resposta atrasada, e o dono decidiu manter o n8n.

## Antes do `/plan` (o dono faz)

1. Rever a seção "Chamadas minhas".
2. Estar na `dev`, com a árvore limpa.
3. Rodar `/bc-harness:plan docs/superpowers/specs/2026-12-22-produto-saas-fase-4-descricao.md`.

## Descrição (colar no `/plan`)

> Este sistema é um atendimento ao cliente por WhatsApp que serve várias empresas na mesma instalação, cada uma com o seu banco e o seu subdomínio (fase 1), o seu WhatsApp (fase 2), criada pelo dono no painel da plataforma (fase 3). A primeira etapa do quadro é atendida por uma IA orquestrada por um fluxo do n8n (`docs/ia/workflow.md`, `docs/ia/prompt.md`, `docs/api-n8n.md`). Hoje essa IA é uma só para a instalação: configuração no `.env`, prompt colado no n8n, e o n8n guarda o segredo da API e o token da Meta de uma única empresa. Nesta fase, **cada empresa configura a sua IA, e um único fluxo do n8n atende todas, sem guardar nada de nenhuma empresa**.
>
> **Construir:**
>
> 1. **Configurações → IA (por empresa).** Tela nova, com permissão nova `configurar_ia`, gravada nas configurações da empresa (`TenantSettings`) por Actions próprias. Campos: IA ligada ou desligada; nome da IA; segmento (do catálogo, item 3); estilo de conversa (item 4); funções ligadas (item 5); o texto da empresa no prompt (quem é a empresa, o que vende, o que perguntar, quando transferir), com um rascunho vindo do segmento; horário do atendimento humano; link de avaliações; horas de silêncio para fechar; minutos até o aviso de "IA sem responder"; quem recebe esse e-mail. Saem do `.env` e passam a ser da empresa: `N8N_AI_NAME`, `AI_BUSINESS_HOURS`, `AI_GOOGLE_REVIEWS_URL`, `AI_SILENCE_HOURS`, `AI_REPLY_ALERT_MINUTES`, `AI_REPLY_ALERT_EMAILS` (os comandos agendados passam a ler da empresa). Desligar a IA transfere à equipe as conversas abertas que estão com ela (item 9). A tela mostra uma prévia do prompt final montado e leva ao Simulador para testar antes de ligar.
> 2. **O prompt é montado pelo produto.** O produto monta o prompt completo e o entrega ao fluxo pela API (`GET /conversations/{id}`), no lugar do prompt colado no n8n. Ele tem partes: a **parte fixa e protegida** do produto (formato da resposta, ações `none`/`handoff`/`close`, regras de transferência, limite de mensagens, desrespeito, nota de resumo, e as regras de persuasão e de segmento sensível das "Chamadas minhas"), que a empresa não edita; a **parte do segmento**; a **parte da empresa**; o **estilo**; as **funções ligadas**. Os títulos de corte de hoje (`## Conhecimento ensinado pela equipe`, `## Dados desta conversa`) continuam, para o cache de prompt. Limites de tamanho fixos no código para o texto da empresa. O fluxo deixa de ter o nó "Modelo: prompt da IA (colar aqui)".
> 3. **Catálogo de segmentos.** Lista fixa no código (versionada no repositório; o dono vai editá-la por tela numa fase futura), com todos os segmentos da lista do dono e das sugestões do roteiro ("Revisão de 2026-12-21"). Cada segmento traz: nome; prompt do segmento; estilo sugerido; funções sugeridas; perguntas de qualificação; itens iniciais de Conhecimento sugeridos para a empresa completar; e a situação **"rascunho"** ou **"testado"**. **Todos saem como "rascunho"**, menos **Delivery de comida**, que é o primeiro modelo construído com cuidado e testado (pedido: itens, quantidade, observações, endereço ou retirada, forma de pagamento; transfere à equipe com o pedido resumido para conferência e preparo). A tela mostra "rascunho" ao lado do nome e avisa para testar no Simulador. Escolher um segmento preenche estilo, funções e o rascunho do texto da empresa, tudo editável; trocar de segmento pergunta antes de substituir o texto já escrito. Há também "Outro segmento", genérico.
> 4. **Estilo de conversa.** Tom (formal; profissional e cordial; descontraído), tratamento ("você" ou "senhor/senhora"), uso de emoji (nunca, pouco, à vontade) e tamanho das respostas (curtas, médias). Sugerido pelo segmento (advocacia e saúde: formal, sem emoji) e editável. Vira um trecho do prompt.
> 5. **Funções da IA nesta fase: SDR e venda na conversa.** **SDR**: qualifica e transfere à equipe, na **etapa de destino** que a empresa escolher (hoje a transferência vai sempre à primeira etapa da equipe). **Venda na conversa**: apresenta, tira dúvida, contorna objeção e conduz ao fechamento, usando só o que está no Conhecimento da empresa (o catálogo de produtos é da fase 5); ao fechar, transfere com o pedido resumido. As outras funções da decisão do dono (agendamento, follow-up, fechamento de vendas com gatilhos, pós-venda) aparecem na tela como "em breve", desligadas e sem efeito. No começo toda empresa tem todas as funções disponíveis (plano completo).
> 6. **Chave de acesso por acionamento.** Ao acionar o fluxo (`TriggerAiReply`, Simulador, "Fazer a IA responder"), o produto gera uma chave de acesso curta (vence em poucos minutos), presa àquela empresa e àquela conversa, guardada só como hash, e a manda no corpo do acionamento. O fluxo usa essa chave (cabeçalho próprio) nas chamadas a `/api/integrations/*` daquela execução, no lugar do segredo da API. Uma chave não vale em outra empresa, em outra conversa nem depois de vencida. O segredo da API da empresa (`X-Integration-Secret`) continua valendo para outros usos da API, mas o fluxo da IA deixa de usá-lo, e a credencial `Atendimento (X-Integration-Secret)` sai do n8n.
> 7. **A resposta da IA é enviada pelo produto.** O fluxo grava a resposta em `POST /conversations/{id}/ai-messages`, e o produto a envia ao cliente pelo `DeliverWhatsappMessage`, com o token da empresa, como faz com a equipe (situação de entrega e reenvio inclusos). A credencial `Meta WhatsApp (Bearer)` sai do n8n, com os nós "Enviar WhatsApp" e de mídia da Meta. Conversa do Simulador não envia nada. A vigia `ai:watch-replies` e o "Fazer a IA responder" passam a considerar também a resposta gravada cujo envio falhou.
> 8. **Mídia entregue ao fluxo pela API.** Rota nova na API da empresa, autenticada pela chave do item 6, que entrega ao fluxo a imagem ou o PDF de uma mensagem daquela conversa (o arquivo que o produto já guardou no `s3`), com os limites de tamanho de hoje. O fluxo lê a mídia dali, não da Meta.
> 9. **Medidor de uso e teto mensal.** Cada resposta da IA gravada soma no uso do mês da empresa, numa tabela do banco central (empresa, mês, mensagens, e os tokens que o fluxo informar). Teto mensal de mensagens com valor padrão da plataforma (config) e, por empresa, um valor que o dono pode trocar no painel da plataforma, na lista de empresas (que até aqui era só leitura). A 80% e a 100%, aviso aos administradores da empresa (sino e e-mail). A 100%, a IA para: um job transfere à equipe, pela `HandOffFromAi`, as conversas abertas com a IA, com um aviso só ao administrador, e as novas entram direto na primeira etapa da equipe. **O teto nunca bloqueia o atendimento humano.** A tela da IA mostra o uso do mês. O teto de mensagens **por conversa** (`N8N_AI_MESSAGE_LIMIT`) continua como está.
> 10. **Fluxo do n8n atualizado (só o arquivo).** `docs/ia/workflow.json` e `docs/ia/workflow.md` passam a: receber a chave de acesso e usá-la nas chamadas; ler o prompt montado da API; ler a mídia pela API; não enviar nada pela Meta; informar os tokens gastos ao gravar a resposta; formatar datas no fuso da empresa (fim da "Limitação do fuso"). Credenciais que ficam no n8n: `Plataforma (X-Platform-Secret)`, `Anthropic` e `OpenAI` (as chaves da plataforma). **Publicar no n8n não faz parte da execução:** o arquivo é atualizado no repositório, e a publicação é feita depois, a pedido do dono.
> 11. **Tutorial da IA**, dentro do produto, como o da Meta: escolher o segmento, ajustar o estilo, escrever o texto da empresa, cadastrar o Conhecimento, testar no Simulador, ligar.
> 12. **Documentos.** `CLAUDE.md` (o item "Limites até as próximas fases" e o que mais falar de IA única) e `docs/` (`api-n8n.md`, `ia/workflow.md`, `ia/prompt.md`, que passa a descrever a parte fixa e o catálogo) atualizados, sem tocar nas regras absolutas.
> 13. **Testes com duas empresas.** `a` e `b` com segmentos, nomes e textos diferentes recebem prompts diferentes pela API; a chave de acesso de `a` não vale em `b` nem em outra conversa de `a`, nem depois de vencida; o uso de `a` não soma em `b`; o teto de `a` para só a IA de `a`; a mídia de `a` não sai pela chave de `b`; desligar a IA em `a` não mexe em `b`.
>
> **Não mudar:** o recebimento pelo webhook da empresa e o `TriggerAiReply` (só o corpo do acionamento ganha a chave); as ações `handoff` e `close` e as suas rotas; Conhecimento da IA, Simulador, sino, "Fazer a IA responder"; o resumo ao fechar e a transcrição de áudio (continuam com as chaves da plataforma no `.env`); a separação por empresa das fases 1 a 3; o painel da plataforma, salvo o campo de teto na lista.
>
> **Ponto de partida:** não há empresa real. Nenhuma conversão de dados.
>
> **Fora desta fase:** "Minha própria chave" e escolha de provedor e modelo (fase 8); catálogo de produtos (fase 5); agendamento (fase 6); follow-up e pós-venda (fase 7); planos e cobrança; edição do catálogo de segmentos por tela; publicar o fluxo no n8n durante a execução.
>
> **Critérios de aceite:**
>
> - A suíte passa inteira; PHPStan nível 7 sem erros, sem ignores nem baseline; Pint limpo; `npm run build` conclui.
> - Duas empresas com segmentos e textos diferentes recebem, pela API, prompts diferentes, e o Simulador de cada uma responde com o seu nome e o seu jeito (provado pela API e pelo conteúdo do prompt; o modelo de verdade é conferido pelo dono depois da publicação).
> - O fluxo do repositório não usa o segredo da API, nem o token da Meta, nem prompt colado; o produto envia a resposta da IA.
> - A chave de acesso não vale fora da sua empresa, da sua conversa nem depois de vencer.
> - O teto mensal para a IA da empresa sem parar a equipe, e o uso de uma empresa não soma na outra.
> - O Delivery de comida aparece como "testado"; todos os outros segmentos, como "rascunho".
> - Nenhum teste foi apagado só para a suíte passar, e nenhum dado real entra no repositório.
>
> **Regras do repositório que valem para quem executa:** as regras absolutas do `CLAUDE.md` (banco, produção, git, n8n). Em especial: nada é lido, publicado ou alterado no n8n; nenhum comando `tenants:*` ou `platform:*` no ambiente local; as migrations centrais novas são aplicadas pelo dono.

## Chamadas minhas neste documento (o dono pode corrigir)

- **O produto monta o prompt**, não o n8n. Assim a parte fixa e protegida fica no repositório, com teste, e cada empresa recebe a sua sem tocar no n8n.
- **Chave de acesso por acionamento, curta e presa à conversa**, guardada só como hash. Ela fica no histórico de execuções do n8n, mas vence em minutos e só abre aquela conversa.
- **A ordem da resposta muda: gravar, depois enviar.** Hoje o n8n envia e depois grava; com o produto enviando, a resposta é gravada e o envio sai pela fila, com situação de entrega e reenvio, como as mensagens da equipe. A vigia passa a olhar também o envio que falhou.
- **Persuasão só com fatos que a empresa cadastrou** (promoção real com prazo, vagas reais, depoimentos reais). A IA nunca inventa escassez, desconto nem depoimento. A regra fica na parte fixa, por causa do Código de Defesa do Consumidor e das denúncias que bloqueiam o número na Meta.
- **Segmentos de saúde e advocacia** ganham restrições fixas: sem diagnóstico, orientação clínica nem parecer jurídico; regras de publicidade dos conselhos (CFM, CFO, OAB); dado de saúde tratado como sensível (LGPD).
- **Teto mensal**: valor padrão da plataforma, trocável por empresa pelo dono no painel da plataforma. Planos vêm depois; o campo de teto vira o do plano quando os planos existirem.
- **O texto de cada segmento em "rascunho" é escrito por quem implementa**, de forma genérica e segura, e revisto pelo dono depois. Só o Delivery de comida é trabalhado a fundo nesta fase.
- **Se o `/plan` achar a fase grande demais**, ela pode ser dividida em duas: 4a (motor: chave de acesso, envio pelo produto, mídia pela API, prompt montado pelo produto, Configurações → IA, medidor e teto) e 4b (catálogo de segmentos, estilo, funções e tutorial).

## Depois do `/plan`

O `/plan` gera `SPEC.md`, `PLAN.md` e `PHASES.md` em `.spec/features/<slug>/`, com as aprovações do dono no caminho. A execução é pelo `ralph.sh`, numa branch `feature/<slug>` criada a partir da `dev`. Depois do merge, a publicação do fluxo no n8n e a troca das credenciais são feitas a pedido do dono.
