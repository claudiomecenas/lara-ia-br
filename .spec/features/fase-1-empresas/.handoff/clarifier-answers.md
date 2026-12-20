# Respostas do dono às perguntas da análise do clarifier (2026-12-19)

Valem como decisão. Onde o texto diz "decisão do roteador", foi o roteador que fechou um detalhe que a resposta deixava aberto.

## Q-01 — limpeza dos bancos de teste

**Prefixo só de teste.** Os bancos de empresa criados pelos testes usam um prefixo exclusivo do ambiente de teste, diferente do prefixo de desenvolvimento e de produção. A limpeza só apaga bancos com esse prefixo, confere `APP_ENV=testing` e confere que o banco central conectado é o `testing`. Sobras de uma rodada interrompida, com esse prefixo, podem ser apagadas no início da rodada seguinte. Nenhum outro banco é apagado por código de teste.

## Q-02 — criação de empresa que falha

**Desfaz e recria.** O comando sempre tenta desfazer tudo o que ele mesmo criou naquela execução (registro, domínio e banco). "Não pronta" só existe quando o próprio desfazer falha. Rodar o comando de novo com o mesmo subdomínio de uma empresa não pronta termina a limpeza e cria do zero, sem retomar passos. O comando nunca apaga um banco que já existia antes dele: nesse caso recusa e diz o nome do banco. "Já usado" (RF-20) não inclui empresa não pronta.

## Q-03 — DemoSeeder com banco de exemplo já existente

**Recusa e avisa.** O seeder para com mensagem clara e não apaga nada. O comando entregue ao dono para recriar o ambiente local (RF-58) já inclui os `DROP DATABASE` das duas empresas de exemplo, para ele rodar.

Decisão do roteador: os subdomínios de exemplo são escolha de quem constrói (nomes neutros, inventados); a segunda empresa de exemplo também tem `admin@example.com` com senha `password`, para a separação de sessão (RF-16) poder ser vista a olho.

## Q-04 — endereço da empresa no fluxo do n8n

**Corpo ou `app_url`.** O fluxo usa o endereço do corpo quando a execução veio do sistema (Simulador, "Fazer a IA responder") e `Configuração.app_url` quando veio da Meta. O `app_url` passa a ser documentado como o subdomínio da única empresa com WhatsApp até a fase 2. O `whatsapp/inbound` usa sempre `app_url`.

## Q-05 — links gerados fora de uma requisição

**Regra geral, com chave própria.** Requisito novo: toda URL gerada dentro de uma empresa (requisição, job, comando ou e-mail) aponta para o host da empresa. Esquema e porta vêm de `APP_URL`; o host é o subdomínio mais o domínio do produto, que vem de uma chave de configuração própria. Com teste de duas empresas no link do e-mail de `ai:watch-replies`. Vale também para o endereço da empresa mandado ao n8n quando a chamada parte de job ou comando.

## Q-06 — teto de duração da suíte

**No máximo 2 vezes a linha de base** medida na primeira tarefa, na mesma máquina (hoje cerca de 5 min 30 s, então cerca de 11 min). Os bancos de empresa de teste são criados uma vez por rodada, nunca por teste. Passar do teto reprova a fase.

## Q-07 — cache nos testes

**A suíte inteira passa a rodar em Redis.** `phpunit.xml` deixa de usar `CACHE_STORE=array`; o CI ganha o serviço Redis.

Decisão do roteador, para proteger o Redis local do dono: os testes usam um banco ou prefixo do Redis exclusivo de teste, e nunca rodam `FLUSHALL` nem `FLUSHDB` fora dele.

## Q-08 — fuso dentro do fluxo do n8n

**Limitação aceita até a fase 3.** O fluxo continua em `America/Sao_Paulo`; o painel e a API seguem a empresa; `docs/ia/workflow.md` registra a limitação.

## Observações do clarifier, aceitas (decisão do roteador)

- **Sem segredo da plataforma, a chamada ao n8n é tratada como não configurada** (`UnconfiguredN8nClient`): o Simulador e o botão "Fazer a IA responder" ficam desligados, como hoje acontece com a URL vazia. Sai da seção FLEXIBLE e vira requisito RIGID, junto do RF-47.
- **`AI_REPLY_ALERT_EMAILS` é um só para todas as empresas até a fase 3:** o e-mail "A IA não respondeu" de qualquer empresa vai para a mesma lista do `.env`. Entra como limitação conhecida no Scope.
- **RF-08, AC da busca:** a busca por "zero ocorrências" do domínio vale para o domínio de produção ou de exemplo, não para `localhost`.
- **`.env.example`:** a linha `DB_CONNECTION=sqlite` precisa mudar; o banco central é PostgreSQL. O RF-57 nomeia essa linha.
- **Ordem para o `ralph.sh`:** mover as migrations para a pasta de empresa quebra a suíte inteira de uma vez; a adaptação do `tests/Pest.php` (suíte dentro de uma empresa de teste) fica na mesma fase dessa mudança. Registrar como nota para o planejador.
