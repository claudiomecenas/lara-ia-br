# Produto SaaS a partir do Lara Atende: roteiro

Estado: desenho escrito em 2026-12-18, aguardando aprovação do dono. Nenhum código. Este documento é um roteiro: cada fase abaixo é especificada e planejada pelo `/plan` do bc-harness **no repositório do produto novo**, não neste.

## Objetivo

O Lara Atende foi feito sob medida para a Seu Transfer e está validado em produção desde 2026-10-17. O dono quer transformar o que foi validado num produto por assinatura, para qualquer empresa de qualquer segmento que atenda clientes pelo WhatsApp, como fonte de renda extra. Os primeiros clientes já existem: um cliente de consultoria que hoje usa o JetSales e colegas de estudo que querem usar nas próprias empresas.

O produto novo:

1. É **outro projeto**, com outro repositório, outro servidor e outro nome (a definir). O Lara Atende da Seu Transfer não é tocado.
2. **Aproveita tudo que é genérico** e já foi aprovado aqui: quadro, Chat, contatos, papéis, envio pelo WhatsApp, IA de pré-atendimento, Marketing.
3. **Deixa de fora o que é particular da Seu Transfer**: LaraTransfer, JetSales e legado, regras de transfer da Bela.
4. Atende **várias empresas numa instalação só**, com os dados de cada uma separados.
5. Deixa a empresa **se cadastrar, configurar e pagar sozinha**, e deixa o dono vender a implantação como serviço a quem preferir.

## Sucesso, e o que seria fracasso

Sucesso: o cliente de consultoria atende pelo produto novo no dia a dia; uma empresa desconhecida consegue se cadastrar, ligar o número e a IA seguindo só o tutorial, e pagar; o dono ajusta planos e preços sem programação.

Fracasso, mesmo que tudo funcione:

- Dado de uma empresa aparecer para outra (conversa, contato, arquivo, notificação em tempo real).
- O Lara Atende da Seu Transfer parar, mudar ou perder dado por causa deste projeto.
- Um cliente com muito volume de IA custar ao dono mais do que paga.
- O atendimento humano de uma empresa parar por causa de limite de plano da IA.
- Cada cliente novo exigir trabalho manual do dono para entrar (fora da implantação contratada).

## Fora de escopo

- Importação do JetSales ou de sistemas parecidos: **será um produto à parte** (decisão do dono), que usa a API de entrada da fase 6. Nada de `jetsales:*`, menu Legado nem conversa `is_legacy` no produto novo.
- Tudo do LaraTransfer: marca de cliente, tipo, transfers, sincronização diária, correção de telefone lá, consulta de contexto pela IA.
- O produto como provedor aprovado pela Meta (cadastro embutido do WhatsApp). Cada empresa usa o próprio aplicativo na Meta.
- A IA rodando dentro do produto, sem n8n. Fica como fase futura, se o produto pegar.
- Outros canais (Instagram, e-mail, chat de site) e outros países. Telefone, DDD e UF continuam brasileiros.
- Migrar a Seu Transfer para o produto novo. **O dono ainda não decidiu**; pode haver dois sistemas para sempre. Nada neste roteiro depende dessa decisão.
- Os itens já fora de escopo no Lara Atende (vídeo, reações, presença, permissões por etapa etc.) continuam fora.

## Decisões já tomadas (dono, 2026-12-18)

1. **Projeto novo, sem mexer no atual**, podendo ter outro nome.
2. **Começa como cópia do código atual, limpa** (não do zero), **com um banco de dados por empresa**. É o modelo definitivo, não provisório.
3. **WhatsApp:** cada empresa usa a própria conta e o próprio número na Meta e informa as chaves num menu de Configurações, com tutorial passo a passo. Pode fazer sozinha ou contratar o dono para fazer. A conta das conversas na Meta é da empresa, direto com a Meta.
4. **IA:** fica no n8n do dono, num fluxo da plataforma; a empresa escreve nome, prompt e conhecimento na tela.
5. **Custo do modelo de IA: as duas opções.** "IA da plataforma" (chave do dono, com limite por plano) ou "Minha própria chave". **Com chave própria, a empresa escolhe o provedor e o modelo de IA e informa a chave** (decisão do dono, 2026-12-18), e todo o custo de IA dela (respostas, resumo ao fechar, transcrição) é dela.
6. **A empresa se cadastra e paga sozinha** já na primeira versão.
7. **Cobrança em planos fechados**, na linha de tetos de usuários, de números de WhatsApp e de mensagens da IA, com período de teste e implantação vendida por fora. Valores e formato final ficam para depois; por isso os planos são dados que o dono edita.
8. **Importação do JetSales fica de fora** (produto à parte). **Marketing fica** (Público e exportação de e-mails), sem os filtros do LaraTransfer.
9. **O piloto começa com a base vazia.** Os contatos do cliente de consultoria nascem conforme os clientes dele escrevem; o histórico antigo continua consultável no JetSales. A API de entrada fica na fase 6, depois do piloto.
10. **O dono da plataforma só entra no painel de uma empresa com autorização dela.** O administrador da empresa liga "Permitir acesso do suporte", com prazo; enquanto vale, o dono entra a partir do painel da plataforma, cada entrada fica registrada e a empresa vê o registro. Sem a chave ligada, o dono não vê conversa, contato nem arquivo de ninguém. É assim que a implantação contratada é feita. Entra na fase 4, e os termos de uso descrevem esse acesso.

## Abordagens consideradas

- **Cópia limpa, um banco por empresa (escolhida).** Dentro de um banco continua existindo "uma empresa só", então models, Actions, regras de unicidade, travas e testes quase não mudam. O isolamento é do banco: uma consulta esquecida não vaza dado. Apagar ou exportar uma empresa é apagar ou exportar um banco. Custo: cada migration roda em todos os bancos, tarefas agendadas rodam por empresa, e visão do conjunto exige um resumo central. Nada disso impõe teto; são ferramentas de operação que crescem com o número de empresas (fila de migrations, concentrador de conexões, mais de um servidor de banco).
- **Cópia limpa, todas as empresas no mesmo banco.** Coluna de empresa em toda tabela e filtro em toda consulta. Mexe nos 16 models, nas 64 Actions, nos índices únicos (telefone, título), nas travas e no tempo real; um filtro esquecido expõe dados. A obra mais longa antes do primeiro cliente. Só compensa com dezenas de milhares de contas pequenas, o que não é o caso.
- **Do zero, trazendo peça por peça.** Base limpa, mas o que foi validado aqui são centenas de detalhes pequenos cobertos por testes; reescrever reabre erros já resolvidos e leva meses para chegar onde a cópia começa.
- **Uma instalação por cliente.** Nenhuma obra de separação, mas cada cliente vira um deploy; inviável com cadastro sozinho.

## Desenho geral

### Dois lados: a plataforma e a empresa

```
plataforma (domínio central)            empresa (subdomínio próprio)
─────────────────────────────           ────────────────────────────────
site e cadastro público                 painel de hoje: Atendimento, Chat,
painel do dono da plataforma            Contatos, Cadastros, Marketing,
  empresas, planos, uso, cobrança       Simulador, Configurações (novo)
banco central                           um banco por empresa
  empresas, domínios, planos,             tudo que hoje está no banco
  assinaturas, uso do mês,                do Lara Atende, menos o que saiu
  número da Meta → empresa
```

- **Banco central**: só o que é da plataforma. Nenhuma conversa, contato ou mensagem.
- **Banco da empresa**: o esquema de hoje, sem as colunas e tabelas do LaraTransfer e do legado, mais a tabela de configurações da empresa.
- **Endereço**: cada empresa entra por um subdomínio (`empresa.dominio-do-produto`). O painel do dono da plataforma fica no domínio central e é outro painel Filament, com outro login. *Chamada minha: subdomínio em vez de escolher a empresa depois do login, porque separa sessão, tempo real e endereço de webhook sem código extra em cada tela.*

### O que precisa saber de qual empresa se trata

Tudo que hoje é único vira "por empresa". A lista que a fase 1 precisa cobrir, levantada no código atual:

| Hoje (único) | No produto |
|---|---|
| Conexão `pgsql` | Trocada para o banco da empresa a cada requisição, job e comando |
| Canal de tempo real `atendimento` | Um canal por empresa; a autorização confere a empresa |
| Disco `s3` com raiz `lara-atende/` | Bucket próprio do produto; raiz por empresa |
| Cache, sessão, cache de permissões | Prefixo por empresa |
| Jobs das filas `whatsapp`, `media`, `default` | Carregam a empresa e rodam no banco dela |
| Agenda (`bela:watch-replies` a cada minuto, `bela:close-silent`, `bela:abandon-simulations`, `contacts:harvest-emails`) | Rodam para cada empresa ativa; a vigia da IA vira um job por empresa |
| `InitialContent` (etapas, motivos, papéis, usuários da Seu Transfer) | Modelo padrão criado no cadastro da empresa, sem usuários fixos; o primeiro usuário é quem se cadastrou, como Administrador |
| Chaves em `.env` (`WHATSAPP_TOKEN`, segredo do n8n, e-mails de alerta, horário comercial, nome da IA) | Configurações da empresa, no banco dela, os segredos cifrados |
| `app.display_timezone` fixo em São Paulo | Configuração da empresa (padrão São Paulo); `LocalTime` passa a ler dela |
| API `integrations/*` com um segredo só | Chamada no subdomínio da empresa, com o segredo daquela empresa |
| Super Admin (`Gate::before`) | Continua sendo um papel dentro da empresa, dado a quem a cadastrou; o dono da plataforma é outro tipo de usuário, no banco central, e só entra na empresa pelo acesso de suporte autorizado (decisão 10) |

*Chamada minha: usar o pacote Tenancy for Laravel (`stancl/tenancy`) para a troca de banco, cache, arquivos e filas, a identificação por subdomínio e o `tenants:migrate` (que já roda em paralelo e segue adiante quando uma empresa falha). A fase 1 começa com um ensaio curto para confirmar que ele convive com Laravel 13, Filament 5, Livewire 4 e Reverb; se não conviver, a alternativa é uma camada própria e pequena com as mesmas peças. O canal de tempo real por empresa é feito à mão nos dois casos.*

### WhatsApp por empresa

Hoje o webhook da Meta chega no n8n, que repassa ao Lara Atende, e é o n8n que envia a resposta da Bela com a credencial da Meta. Com um fluxo só para todas as empresas isso não serve: o n8n teria de guardar o token de cada empresa.

*Chamada minha:* no produto, **a Meta fala direto com o produto**.

- **Recebimento:** o webhook da Meta de cada empresa aponta para o subdomínio dela. O produto confere a assinatura com o segredo do aplicativo daquela empresa, grava pela `ReceiveWhatsappMessage` de hoje e, se a conversa está na etapa da IA, aciona o n8n.
- **Envio:** tudo sai pelo `DeliverWhatsappMessage`, com o token da empresa, inclusive as respostas da IA. De brinde, as mensagens da IA passam a ter situação de entrega (hoje fora de escopo no Lara Atende).
- **Configurações → WhatsApp:** identificador da conta, token, segredo do aplicativo; o produto mostra o endereço de webhook e o código de verificação para colar na Meta; botão "Testar conexão"; números e modelos continuam sendo os cadastros de hoje (`WhatsappNumber`, `WhatsappTemplate`), agora com "Buscar da Meta". A regra do prefixo de telefone no nome do modelo sai (era por dividir a conta com o AppTransfer).
- **Tabela central** número da Meta → empresa, para impedir o mesmo número em duas empresas e para diagnóstico.
- **Tutorial** dentro do produto, passo a passo com imagens: criar a conta de desenvolvedor, verificar a empresa, criar o aplicativo, gerar o token permanente, registrar o número, colar o webhook, criar o modelo de retomada.

### IA por empresa

- **Configurações → IA:** ligada ou desligada; nome da IA (hoje "Bela"); prompt; horário de atendimento; horas de silêncio para fechar; quem recebe o e-mail de "IA sem responder"; e a escolha **"IA da plataforma"** ou **"Minha própria chave"**.
- **Prompt:** nasce de um modelo genérico do produto (qualificar o lead e entregar à equipe), com os marcadores de corte de hoje (`## Dados desta conversa`, `## Conhecimento ensinado pela equipe`) fixos e protegidos; a empresa escreve a parte dela (quem é a empresa, o que vende, o que perguntar, quando transferir). As regras fixas de preço, vaga e reserva de transfer saem.
- **Conhecimento, Simulador, vigia de "sem resposta", sino, "Fazer a IA responder"** vêm como estão, por empresa.
- **Fluxo no n8n: um só, da plataforma.** O produto aciona o fluxo com o endereço da empresa e o id da conversa (como o `triggerReply` de hoje); o fluxo lê o estado pela API da empresa (que passa a entregar também nome da IA e prompt), chama o modelo e devolve a resposta em `ai-messages`; o produto envia ao cliente. As ações de transferir e fechar continuam pelas rotas de hoje. O nó "Reserva" (LaraTransfer) sai; agrupamento de mensagens picadas, teto de mensagens e descarte de resposta atrasada ficam.
- **Imagens, áudios e PDFs para a IA:** o n8n não tem mais o token da Meta, então o produto entrega a mídia ao fluxo pela API da empresa.
- **Chave do modelo:** com "IA da plataforma", a chave e o modelo são os do dono, escolhidos no painel da plataforma. Com "Minha própria chave", a empresa escolhe **provedor e modelo** e informa a chave, guardada cifrada e entregue ao fluxo só na chamada (o detalhe de como o fluxo a recebe fica para a spec da fase 3). *Chamadas minhas sobre essa escolha:*
  - *Provedores da primeira versão: Anthropic, OpenAI e Google (Gemini), os três que o Lara Atende já usa. Outros entram depois, sem mudar o desenho.*
  - *O modelo é escolhido numa lista mantida pelo dono no painel da plataforma (provedor, modelo, se lê imagem e PDF), não digitado à mão: o fluxo depende de resposta estruturada e de leitura de anexos, que nem todo modelo oferece. Modelo novo entra na lista sem programação.*
  - *O fluxo do n8n ganha uma camada de provedores: o mesmo pedido (prompt, conhecimento, histórico, anexos) é montado no formato de cada um e a resposta volta num formato só. O cache do prompt, que hoje barateia a Anthropic, vale onde o provedor oferece.*
  - *"Testar chave" na tela, com o provedor e o modelo escolhidos.*
  - *O prompt modelo foi validado com a Anthropic. A tela avisa que outro modelo pode se comportar diferente e manda testar no Simulador antes de ligar; conhecimento "Em teste" já serve a isso.*
  - *A reserva em outro provedor, paga pelo dono, vale só para a "IA da plataforma": com chave própria, a falha do modelo transfere a conversa para a equipe, como hoje.*
- **Medidor de uso:** cada resposta da IA gravada soma no uso do mês da empresa, no banco central. Com "IA da plataforma", aviso ao administrador a 80% e a 100% do teto do plano; a 100%, a IA para. Com chave própria, o medidor é só informativo. **Limite de IA nunca bloqueia o atendimento humano.** *Chamada minha: o teto conta mensagens, que é o que o cliente entende, e o custo por mensagem é contido por limites fixos de tamanho (prompt da empresa, os 30 conhecimentos de até 1.000 caracteres, teto do histórico, tamanho e quantidade de anexos). O fluxo devolve também os tokens gastos, guardados no uso do mês só para o dono acompanhar a margem e calibrar os planos; se um dia a cobrança for por consumo, o dado já existe.*
- **Quando a IA para** (teto atingido, IA desligada pela empresa ou empresa suspensa): *chamada minha:* as conversas abertas que estão com a IA são transferidas à equipe de uma vez, por um job que chama a `HandOffFromAi` em cada uma, com um aviso só ao administrador; as novas já entram na primeira etapa da equipe. Assim a vigia de "sem resposta" não dispara em massa. Empresa suspensa não usa a IA.
- **Resumo ao fechar e transcrição de áudio** (chamadas que o próprio sistema faz hoje) **seguem a escolha da empresa** (decisão do dono, 2026-12-18): com "IA da plataforma", usam as chaves do dono, inclusos no plano e medidos; com "Minha própria chave", o custo é da empresa e nenhuma chave do dono é usada. *Chamada minha para o segundo caso: o resumo usa o provedor e o modelo que a empresa escolheu. A transcrição usa a mesma chave quando o provedor escolhido transcreve áudio (hoje OpenAI e Gemini); quando não transcreve (Anthropic), a tela tem um campo opcional "Chave de transcrição", e sem ele o áudio fica marcado como não transcrito, como o Lara Atende já faz quando não há chave, e a IA não lê o áudio.*

### Planos, limites e cobrança

- **Planos são dados** no painel do dono: nome, preço, dias de teste, teto de usuários ativos, de números de WhatsApp e de mensagens da IA por mês, e se inclui IA da plataforma.
- **Limites** são conferidos num lugar só (uma classe de plataforma consultada pelas Actions de criar usuário e de cadastrar número, e pelo medidor da IA), nunca espalhados em telas.
- **Situações da empresa:** em teste, ativa, em atraso, suspensa, cancelada. Suspensa: ninguém da equipe entra (tela explicando), mensagens que chegam continuam sendo gravadas, nada é apagado. *Chamada minha: gravar o que chega mesmo suspensa, para a empresa não perder cliente por um boleto atrasado; apagar os dados só depois de um prazo após o cancelamento, a definir com os termos de uso.*
- **Cadastro público:** nome da empresa, subdomínio, nome, e-mail e senha de quem cadastra; cria o banco, aplica o modelo padrão e entra no painel com uma lista de primeiros passos (ligar o WhatsApp, convidar a equipe, configurar a IA).
- **Cobrança recorrente** por um serviço de pagamento brasileiro com Pix e cartão; o produto guarda só a referência da assinatura e reage aos avisos do serviço (pago, atrasado, cancelado). *A escolha do serviço fica para a spec da fase 5, com comparação de taxas e de API; decisão do dono.*
- **Painel do dono da plataforma:** lista de empresas com situação, plano e uso do mês; trocar plano, estender teste, suspender e reativar à mão; criar empresa sem passar pelo cadastro público (para o cliente de consultoria e para implantações contratadas).

### O que vem, o que muda, o que sai

**Vem como está:** quadro por etapas e por time, ordenação, cartão fixado, pessoas nas etapas; Chat completo (notas, mensagens rápidas com imagem, emoji, responder citando, contato de agenda, preview de PDF, áudio, anexos); transferência, fechamento com motivo e resumo; contatos com outros números, união, e-mails com alertas, lixeira; papéis e permissões; tempo real; celular; números, modelos, janela por número e retomada; Conhecimento, Simulador, vigia e sino da IA; Marketing (Público e exportação em CSV).

**Vem generalizado:** a Bela vira "a IA da empresa"; conteúdo inicial vira modelo padrão; fuso por empresa; rótulos e textos que citam "Bela", "Seu Transfer" ou "transfer" passam a ler o nome configurado ou ficam neutros.

**Sai:** `app/Services/LaraTransfer`, `SyncLaraTransferClients`, colunas `contacts.laratransfer_*`, `PushContactPhoneToLaraTransfer` e a pendência de telefone, `ContactContext` pelo LaraTransfer, filtros Cliente/Tipo/Já viajou/recorrente e o widget com percentuais por tipo em Marketing; importação do JetSales, origem `jetsales`, `jetsales_data`, escopo `NotLegacy`, `LegacyConversations`, `legacy:promote-open`. Na união de contatos, a regra "fica o cliente do LaraTransfer" vira "fica o de menor id". A troca de telefone e os outros números continuam.

### Encaixes para o que vem depois

- **API de entrada** (fase 6): criar contatos e conversas com histórico por chamadas autenticadas com o segredo da empresa, documentada. É a porta do futuro produto de importação.
- **Integrações particulares:** as integrações já seguem o padrão interface + implementação real + "não configurada" + fake. O produto mantém o padrão e um ponto único onde uma integração da empresa pode fornecer contexto à IA (o lugar que o `ContactContext` ocupa hoje), vazio por padrão. Serve a integrações sob encomenda e, se um dia o dono decidir, à Seu Transfer.

## Fases

Cada fase termina utilizável e com a suíte verde. A ordem é a de dependência.

| Fase | Entrega | Pronta quando |
|---|---|---|
| **0. Fundação** | Repositório novo a partir da cópia, com nome provisório; sai tudo de LaraTransfer, JetSales e legado; textos neutros; migrations consolidadas num esquema limpo | Suíte verde sem nenhuma menção a LaraTransfer, JetSales ou Seu Transfer; o sistema roda local como "uma empresa só" |
| **1. Empresas** | Banco central e um banco por empresa; subdomínio; filas, agenda, cache, arquivos e tempo real por empresa; comando que cria uma empresa com o modelo padrão | Testes provam que duas empresas não se enxergam em consulta, arquivo, job, canal e API |
| **2. WhatsApp por empresa** | Configurações → WhatsApp; webhook da Meta direto no produto, com assinatura; envio com o token da empresa; "Testar conexão"; tutorial da Meta | Duas empresas de teste, cada uma com seu número, recebem e enviam sem cruzar |
| **3. IA por empresa** | Configurações → IA; prompt modelo; fluxo único no n8n; resposta enviada pelo produto; medidor de uso; as duas opções de chave, com provedor e modelo à escolha na chave própria; tutorial da IA | Duas empresas com prompts diferentes respondem cada uma do seu jeito; o teto para a IA sem parar a equipe |
| **4. Plataforma** | Painel do dono: empresas, planos, uso, situação; limites de usuários e de números aplicados; suspensão; acesso de suporte autorizado pela empresa, com registro | O dono cria uma empresa, troca o plano e suspende sem tocar no código; sem a autorização ligada, não entra na empresa |
| **Piloto** | O cliente de consultoria entra, criado pelo painel do dono, com implantação feita pelo dono | Uso real por algumas semanas; ajustes viram correções |
| **5. Cadastro e cobrança** | Site público, cadastro, período de teste, cobrança recorrente, suspensão automática, e-mails, termos de uso e política de privacidade | Uma pessoa de fora se cadastra, paga e usa sem falar com o dono |
| **6. Porta de entrada** | API de entrada de contatos e conversas, documentada | Um programa de fora cria contatos e conversas com histórico numa empresa de teste |

Os tutoriais não são uma fase: o da Meta é entregue com a fase 2 e o da IA com a fase 3, junto das telas que explicam, e são revistos com o que o piloto mostrar antes da abertura ao público.

*Chamada minha: o piloto entra antes da fase 5. O dono pediu cadastro e pagamento na primeira versão, e eles estão nela; mas o painel do dono (fase 4) já permite criar a empresa do cliente de consultoria, e semanas de uso real antes de abrir ao público valem mais do que esperar a cobrança ficar pronta. Se o dono preferir, a fase 5 passa à frente do piloto sem mudar o resto.*

## Revisão de 2026-12-21 (dono)

Feitas as fases 0, 1 e 2, o dono revisou o que vem depois. **Esta seção prevalece sobre a tabela de fases acima e sobre a seção "IA por empresa" onde as duas divergirem.**

### Nova ordem das fases

| Fase | Entrega |
|---|---|
| **3. Acesso do dono e Nova empresa** | Login do dono no domínio central, com dois fatores, e tela para criar empresa e ver a lista delas (descrição em `2026-12-21-produto-saas-fase-3-descricao.md`). Só o dono cria empresa até existirem planos e landing page |
| **4. IA por empresa** | Configurações → IA; catálogo de segmentos; estilo de conversa; funções SDR e venda na conversa; fluxo único do n8n com chave de acesso por acionamento; resposta enviada pelo produto; mídia entregue ao fluxo pela API; medidor e teto; tutorial da IA |
| **5. Catálogo de produtos** | Produtos e serviços da empresa, cadastrados pela IA a partir de uma foto (cardápio, tabela de preços) ou de uma loja virtual, conferidos pela empresa antes de valer; usados pela IA na venda |
| **6. Agendamento** | A IA marca, remarca e cancela horários (agenda interna ou ligada a um calendário externo, a decidir na descrição da fase) |
| **7. Follow-up e pós-venda** | Mensagens da IA ao cliente que parou de responder, dentro da janela de 24 horas; pós-venda |
| **8. Chave própria** | "Minha própria chave", com provedor e modelo à escolha; camada de provedores no fluxo; resumo e transcrição pela chave da empresa |
| **Depois** | Painel completo da plataforma (planos, uso, suspensão, acesso de suporte), piloto, cadastro público com landing page e cobrança, API de entrada |

*Chamada minha: o piloto do cliente de consultoria pode começar logo depois da fase 4, com a empresa criada pela tela da fase 3; as fases 5 a 8 enriquecem a IA sem impedir o uso.*

### Decisões do dono sobre a IA (2026-12-21)

- **Funções da IA, que a empresa liga ou desliga:** SDR (qualifica e transfere ao atendimento humano, no departamento que a empresa escolher: etapa ou time de destino); venda na conversa (apresenta, tira dúvida, contorna objeção, conduz ao fechamento, usando técnicas de persuasão); agendamento; follow-up; fechamento de vendas; pós-venda. **No começo toda empresa tem todas as funções (plano completo)**; o que cada plano limita será decidido depois.
- **Mais rico e flexível possível.** Cada segmento do catálogo traz prompt, estilo sugerido, funções sugeridas e itens iniciais de Conhecimento para a empresa completar.
- **Estilo de conversa** escolhido pela empresa (tom formal, profissional e cordial ou descontraído; tratamento por "você" ou "senhor(a)"; uso de emoji; tamanho das respostas), **sugerido pelo segmento** (advocacia: formal) e editável.
- **Cadastro de produtos pela IA**: ler a foto de um cardápio, ler os produtos de uma loja virtual etc. A empresa confere antes de a IA usar.
- **Follow-up dentro da janela de 24 horas**, sem modelo da Meta: o primeiro faltando 2 horas para a janela fechar e o último faltando 60 minutos. A empresa escolhe os textos na configuração da IA, a partir de modelos de sugestão do produto. *Pergunta em aberto: quantos follow-ups são (o dono citou "o primeiro" e "o terceiro") e quando sai o do meio.* Depois que a janela fecha, só modelo aprovado da Meta, pago pela empresa; por isso pós-venda de dias depois depende de modelo.
- **Segmentos do catálogo** (lista do dono, a completar): delivery de comida; restaurante com mesa; restaurante com mesa e delivery; hospedagem por temporada (Airbnb); pousadas, hotéis e resorts; escolas; escolas de artes marciais, de música e de artes; oficina mecânica; revenda de carros e motos; farmácia e drogaria; estética automotiva; funilaria; autopeças e equipadora de veículos; loja de roupas (atacado e varejo); consultório médico; consultório odontológico; agência de turismo; barbearia; cabeleireiro; estúdio de massagens e cuidados; estúdio de tatuagem; e outros estabelecimentos em potencial. *Sugestões minhas para completar: advocacia, contabilidade, imobiliária, academia e personal trainer, pet shop e clínica veterinária, psicologia, nutrição, clínica de estética, salão de beleza e manicure, fotografia, buffet e eventos, floricultura, ótica, autoescola, curso de idiomas, assistência técnica de celular, materiais de construção, energia solar, corretora de seguros.*

*Chamadas minhas sobre essas decisões, para as descrições das fases:*
- *A persuasão usa só fatos que a empresa cadastrou (promoção real com prazo, vagas reais, depoimentos reais). A IA nunca inventa escassez, desconto ou depoimento. A regra fica na parte fixa e protegida do prompt, por causa do Código de Defesa do Consumidor e das denúncias que bloqueiam o número na Meta.*
- *Segmentos de saúde e de advocacia ganham restrições fixas no modelo: a IA não dá diagnóstico, orientação clínica nem parecer jurídico, segue as regras de publicidade dos conselhos (CFM, CFO, OAB) e trata dado de saúde como dado sensível (LGPD).*
- *Follow-up só sai quando a última mensagem é da IA e o cliente não respondeu, e para assim que ele responde ou a conversa sai da IA.*

## Infraestrutura

- **Servidor separado do da Seu Transfer** (outra VPS), com PostgreSQL, Redis, Reverb, workers de fila e agenda. Domínio próprio com subdomínio curinga e certificado curinga.
- **Bucket S3 próprio** do produto. As rotas que servem arquivos pela própria aplicação continuam (o painel não depende de CORS do bucket).
- **n8n:** a instância do dono, com um fluxo novo da plataforma. O fluxo `Lara-Atende-Bela` da Seu Transfer não é lido nem alterado por este projeto.
- **Backup** por banco de empresa mais o central; restauração de uma empresa sem tocar nas outras.
- **Só o dono faz deploy**, como hoje.

## Responsabilidades fora do código (do dono)

- Nome e domínio do produto.
- Valores e formato final dos planos; preço da implantação.
- Escolha do serviço de pagamento (com a comparação da fase 5) e conta nele.
- Termos de uso, política de privacidade e papel na LGPD: o produto guarda conversas de clientes dos clientes, então a plataforma é operadora desses dados. Convém revisão jurídica antes de abrir ao público.
- Canal de suporte aos clientes.

## Como o projeto novo é construído

**Pelo bc-harness, como a documentação dele recomenda** (decisão do dono, 2026-12-18): https://github.com/beerandcodeteam/beer-and-code-harness. As regras absolutas e o fluxo de fase deste repositório (spec e plano em `docs/superpowers/`, portões, "parar e perguntar") **não são levados para o projeto novo**; continuam valendo aqui, no Lara Atende.

- O `/init` do harness não é usado: ele leva um projeto do zero a um plano, e o ponto de partida aqui é a cópia. Este roteiro faz esse papel.
- Depois da cópia, `/ai-context` documenta o código e dá ao `/plan` a referência de arquitetura.
- **Cada fase deste roteiro entra como uma descrição no `/plan`**, que gera `SPEC.md`, `PLAN.md` e `PHASES.md` em `.spec/features/<slug>/`, com as aprovações do dono. A descrição da fase 0 está em `2026-12-18-produto-saas-fase-0-descricao.md`.
- A execução é pelo `ralph.sh`, sem acompanhamento, com a suíte de testes entre as fases e um commit por fase. A documentação do harness recomenda rodá-lo em repositório confiável, de preferência em branch descartável ou ambiente isolado.
- Fica uma exigência de produto, que entra nas descrições das fases 1 em diante: **toda funcionalidade tem teste com duas empresas** provando que uma não enxerga a outra.

## O que fica para quem constrói

- Estrutura exata do banco central e nomes das tabelas (spec da fase 1).
- Como o painel do dono convive com o painel da empresa no Filament (dois painéis, guardas separados).
- Como o fluxo do n8n recebe a chave da empresa (spec da fase 3).
- Formato do modelo padrão de etapas, motivos e papéis.
- Texto e imagens dos tutoriais.

## Critérios de conclusão do roteiro

1. O Lara Atende da Seu Transfer segue em produção, sem nenhuma mudança vinda deste projeto.
2. O cliente de consultoria atende pelo produto novo.
3. Uma empresa se cadastra, liga WhatsApp e IA pelo tutorial e paga, sem intervenção do dono.
4. A suíte tem testes de isolamento entre empresas para consulta, arquivo, fila, tempo real e API, todos verdes.
5. O dono cria, edita e aplica planos pelo painel.
