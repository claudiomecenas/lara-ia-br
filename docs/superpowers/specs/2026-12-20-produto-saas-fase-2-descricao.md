# Produto SaaS, fase 2 (WhatsApp por empresa): descrição para o `/plan` do bc-harness

Este arquivo é a entrada do `/plan` para a fase 2. O contexto do produto está em `2026-12-18-produto-saas-roteiro-design.md`, na mesma pasta (seção "WhatsApp por empresa"). As fases 0 (Fundação) e 1 (Empresas) estão concluídas e na `main`.

## Por que esta fase

Depois da fase 1 cada empresa tem o seu banco e o seu endereço, mas o WhatsApp ainda é um só: um `WHATSAPP_TOKEN` no `.env`, igual para todas, e as mensagens chegam por um webhook da Meta que aponta para o n8n, que repassa ao sistema. Com isso, duas empresas reais não conseguem usar o WhatsApp ao mesmo tempo. Esta fase dá a cada empresa a sua conta da Meta: ela informa as credenciais numa tela, a Meta passa a falar direto com o produto no endereço da empresa, e o envio da equipe sai com o token dela.

## Abordagens consideradas

- **A Meta fala direto com o produto (escolhida, decisão do roteiro).** O webhook da Meta de cada empresa aponta para o subdomínio dela; o produto confere a assinatura com o segredo do aplicativo daquela empresa e grava pela `ReceiveWhatsappMessage` de hoje.
- **Manter o n8n na frente, repassando ao produto.** O fluxo único teria de guardar o token e o segredo de cada empresa e descobrir de quem é cada mensagem. Descartada no roteiro.
- **Um aplicativo da Meta da plataforma para todas as empresas (cadastro embutido da Meta).** Dispensaria o tutorial, mas exige a plataforma aprovada como parceira da Meta. Fica fora: cada empresa cria o próprio aplicativo, guiada pelo tutorial.

## Antes do `/plan` (o dono faz)

1. Rever a seção "Chamadas minhas".
2. Estar na `dev`, com a árvore limpa.
3. Rodar `/bc-harness:plan docs/superpowers/specs/2026-12-20-produto-saas-fase-2-descricao.md`.

## Descrição (colar no `/plan`)

> Este sistema é um atendimento ao cliente por WhatsApp que serve várias empresas na mesma instalação, cada uma com o seu banco e o seu subdomínio (fase 1, concluída). Nesta fase, **o WhatsApp passa a ser de cada empresa**: cada uma informa as credenciais da própria conta da Meta numa tela de configurações, recebe as mensagens direto da Meta no seu subdomínio e envia com o seu token. Configurações → IA, o envio das respostas da IA pelo produto, o painel do dono da plataforma, planos, cadastro público e cobrança são fases posteriores e não entram aqui.
>
> **Construir:**
>
> 1. **Configurações → WhatsApp.** Primeira tela de configurações da empresa, no painel dela. Campos: identificador da conta do WhatsApp na Meta, token de acesso e segredo do aplicativo. O token e o segredo ficam cifrados na tabela `settings` do banco da empresa (`TenantSettings`), nunca voltam à tela em texto (a tela mostra só se estão preenchidos e permite trocar) e nunca vão a log. A tela é guardada por uma permissão nova da lista fixa (`App\Enums\Permission`), dada por padrão aos papéis de sistema de nível Administrador ou acima; a regra fica em Actions e policies, não na página.
> 2. **Endereço de webhook e código de verificação.** A tela mostra, para copiar e colar na Meta, o endereço de webhook da empresa (no subdomínio dela) e um código de verificação gerado pelo produto, que pode ser trocado por um novo.
> 3. **Webhook da Meta direto no produto.** Uma rota pública no subdomínio da empresa, fora do grupo `integrations/*`:
>     - a verificação da Meta (`GET` com `hub.mode`, `hub.verify_token` e `hub.challenge`) responde o desafio só quando o código confere com o da empresa;
>     - o recebimento (`POST`) confere a assinatura `X-Hub-Signature-256` do corpo bruto com o segredo do aplicativo daquela empresa. Assinatura ausente, errada ou de outra empresa é recusada e nada é gravado. Empresa sem segredo configurado responde 404;
>     - mensagens e avisos de entrega são gravados pelas Actions de hoje (`ReceiveWhatsappMessage`, `RecordWhatsappStatuses`), com as mesmas regras: idempotência pelo id da Meta, número desconhecido recusado com aviso (`RefusedWhatsappNumberAlerter`), mídia baixada por `ProcessInboundMedia`;
>     - a resposta à Meta sai em tempo curto e sempre 200 quando a assinatura confere, mesmo que um item do lote seja recusado, para a Meta não reenviar o lote inteiro.
> 4. **Acionar a IA depois de receber.** Como o n8n deixa de receber o webhook da Meta, quando uma mensagem recebida é gravada numa conversa que está com a IA o produto aciona o fluxo (`N8nClient::triggerReply`, o mesmo caminho do Simulador e de "Fazer a IA responder"), depois do commit e sem atrasar a resposta à Meta. Mensagem duplicada não aciona de novo. O agrupamento de mensagens picadas, o teto de mensagens e o descarte de resposta atrasada continuam no fluxo.
> 5. **Envio com o token da empresa.** `WhatsappCloudApi` passa a usar o token da empresa iniciada, em toda chamada: envio de texto, modelo e mídia (`DeliverWhatsappMessage`), envio e baixa de mídia (`ProcessInboundMedia`). O `WHATSAPP_TOKEN` deixa de ser lido do `.env`. Empresa sem token se comporta como o ambiente sem token de hoje: a mensagem fica gravada com a marca de "WhatsApp desligado" e nada sai. Um job em fila usa sempre o token da empresa que o despachou.
> 6. **"Testar conexão".** Botão na tela que chama a Meta com as credenciais salvas e diz, em português, se o token vale, se enxerga a conta informada e quais números ela tem. Erro da Meta aparece com o motivo, sem expor o token.
> 7. **"Buscar da Meta" em Números e em Modelos de mensagens.** Os cadastros de hoje (`WhatsappNumber`, `WhatsappTemplate`) continuam; cada um ganha uma ação que lista o que existe na conta da Meta (números; modelos aprovados, com idioma, categoria e corpo) e deixa a pessoa escolher o que cadastrar, sem digitar identificadores. O cadastro à mão continua possível.
> 8. **Número da Meta → empresa, no banco central.** Uma tabela central guarda de qual empresa é cada número (`phone_number_id`). Cadastrar numa empresa um número que já é de outra é recusado com uma mensagem clara, sem dizer de quem é. A tabela acompanha criar, trocar e apagar número, e serve de diagnóstico para o dono. Nenhuma Action de `app/Actions/Atendimento` ou `app/Actions/Contacts` passa a receber empresa.
> 9. **Tutorial da Meta dentro do produto.** Uma página do painel, ligada à tela de configurações, com o passo a passo: criar a conta de desenvolvedor, verificar a empresa, criar o aplicativo, gerar o token permanente do usuário de sistema, registrar o número, colar o webhook e o código de verificação, assinar os eventos de mensagens, criar o modelo de retomada. Texto em português, com lugar marcado para as imagens de cada passo.
> 10. **Documentos e fluxo.** `docs/envio-whatsapp.md`, `docs/api-n8n.md`, `docs/ia/workflow.md` e `docs/ia/workflow.json` são atualizados: o n8n deixa de ter o webhook da Meta como entrada e passa a ser acionado só pelo produto. **Nada é publicado no n8n por esta fase**: publicar o fluxo é do dono. `CLAUDE.md` é atualizado nos fatos que mudam, sem tocar nas regras absolutas.
> 11. **Testes.** A suíte de hoje continua provando o mesmo comportamento. Entram testes com **duas empresas** para cada separação nova: webhook assinado com o segredo de `a` é recusado no host de `b`; o código de verificação de `a` não vale em `b`; mensagem recebida em `a` não aparece em `b`; o envio de cada empresa usa o token dela; um número de `a` não pode ser cadastrado em `b`. Nenhum teste chama a Meta de verdade: valem o `FakeWhatsappCloudApi` e respostas HTTP falsas.
>
> **Não mudar:** as Actions de envio e de recebimento e as suas regras (janela de 24 horas por número, retomada, troca de número, situação de entrega, nome de quem atende na mensagem), o Chat, o quadro, contatos, papéis e permissões existentes, a IA de pré-atendimento, o Simulador, a separação por empresa da fase 1. O formato da API `integrations/*` não muda.
>
> **Ponto de partida:** não existe instalação com dados nem empresa com WhatsApp ligado. Não há conversão: cada empresa informa as credenciais na tela.
>
> **Fora desta fase:** Configurações → IA e nome da IA por empresa; envio das respostas da IA pelo produto e entrega de mídia ao fluxo pela API (fase 3); situação de entrega das mensagens da IA; painel do dono da plataforma e tela para ele ver a tabela de números; limites de números por plano; cadastro embutido da Meta; criar ou editar modelos na Meta pelo produto (só buscar os aprovados); mudar o fuso ou o segredo da API por tela; as imagens do tutorial (são do dono).
>
> **Critérios de aceite:**
>
> - A suíte passa inteira; PHPStan nível 7 sem erros, sem ignores nem baseline; Pint limpo; `npm run build` conclui.
> - Com duas empresas de teste, cada uma com o seu número, o seu token e o seu segredo: cada uma recebe pelo próprio webhook e envia com o próprio token, e nenhuma mensagem, aviso de entrega ou mídia cruza de uma para a outra.
> - Assinatura errada, ausente ou de outra empresa não grava nada; a verificação da Meta só responde ao código da empresa do host.
> - O token e o segredo do aplicativo estão cifrados no banco da empresa e não aparecem em tela, log nem resposta; `WHATSAPP_TOKEN` não é mais lido pelo código da aplicação.
> - Uma mensagem recebida numa conversa que está com a IA aciona o fluxo uma vez, com o endereço da empresa; uma duplicada não aciona.
> - O mesmo número da Meta não pode ser cadastrado em duas empresas.
> - Nenhum teste foi apagado só para a suíte passar, e nenhum dado real entra no repositório.
>
> **Regras do repositório que valem para quem executa:** as regras absolutas do `CLAUDE.md` (banco, produção, git, n8n). Em especial: nenhum comando que apague ou recrie banco fora dos bancos de teste; `tenants:create`, `tenants:settings` e `tenants:migrate` não são rodados no ambiente local, só exercitados pela suíte; nada é lido nem publicado no n8n; nenhuma chamada à Meta de verdade.

## Chamadas minhas neste documento (o dono pode corrigir)

- **As respostas da IA continuam saindo pelo n8n nesta fase**, com a credencial da Meta que o dono põe lá, como hoje. O roteiro lista "resposta enviada pelo produto" na fase 3. Consequência: até a fase 3, a IA só responde de verdade para a empresa cujo token está no n8n; para as outras, a equipe atende normalmente. A alternativa é trazer o envio da IA pelo produto para esta fase, o que tira o token da Meta do n8n de uma vez, mas obriga a trazer junto a entrega de mídia à IA pela API e deixa a fase bem maior.
- **A rota `POST /api/integrations/whatsapp/inbound` continua existindo**, sem mudança, embora o fluxo deixe de usá-la. Retirar a rota fica para quando a fase 3 fechar o contrato novo com o n8n.
- **O webhook grava dentro da requisição**, como a rota de hoje, em vez de pôr o lote numa fila. É o que já funciona; se a Meta reclamar de demora no piloto, vira fila depois.
- **Cada empresa cria o próprio aplicativo na Meta.** Por isso o segredo do aplicativo e o código de verificação são por empresa.
- **A tela de configurações é guardada por uma permissão nova**, dada a Administrador e Super Admin por padrão.
- **"Buscar da Meta" só lê.** Criar modelo continua sendo feito na Meta; o produto cadastra os aprovados.
- **O tutorial sai com o texto e o lugar das imagens**; as capturas de tela são do dono, feitas na conta de verdade.
- **A tabela central de números não tem tela nesta fase**; o painel do dono é a fase 4.
- **Dois pontos da revisão da fase 1 entram no plano desta fase**, por serem pequenos e do mesmo assunto de operação: liberar `/up` antes da decisão por host (ou documentar o `Host` da sonda) e dar validade curta à trava da colheita das 03:00. O terceiro (`tenants:create` apagar o banco de uma empresa não pronta) fica para a fase 4, que é quem traz a suspensão.

## Depois do `/plan`

O `/plan` gera `SPEC.md`, `PLAN.md` e `PHASES.md` em `.spec/features/<slug>/`, com as aprovações do dono no caminho. A execução é pelo `ralph.sh`, numa branch `feature/<slug>` criada a partir da `dev`.
