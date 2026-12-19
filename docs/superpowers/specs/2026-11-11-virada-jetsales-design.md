# Virada do JetSales — Design (fase 12: o número antigo no Lara Atende e os atendimentos abertos no quadro)

Data: 2026-11-11
Stack: a do projeto. Base: fases 1 a 11 na `main` e em produção (legado importado em 2026-11-10; envio pela equipe em produção em 2026-11-11).

> **Estado:** aprovada pelo dono em 2026-11-11. Plano em `docs/superpowers/plans/2026-11-11-virada-jetsales.md`. Implementada em `feature/virada-jetsales` em 2026-11-11; a virada em si (passos na Meta, no painel e na VPS) é do dono, pelo roteiro `docs/virada-jetsales.md`.

## Objetivo

A equipe deixa o JetSales e passa a atender pelo Lara Atende, no número que os clientes já conhecem (+55 11 98992-3806). No dia da virada:

1. o número antigo passa a receber e enviar pelo Lara Atende, atendido pela Bela e pela equipe, como o número atual;
2. os atendimentos que ainda estão abertos no JetSales aparecem no quadro, cada um na etapa do seu departamento e com o responsável, com toda a conversa junto, para a equipe continuar de onde parou.

## Como o dono vai conduzir (2026-11-11)

1. O número antigo fica pronto no Lara Atende (acesso na Meta, webhook, cadastro, modelos).
2. O dono troca o número padrão para o antigo e pede ao time para começar a usar o Lara Atende.
3. Em paralelo, tira um backup novo do JetSales, importa e leva os abertos ao quadro.
4. O que cair no intervalo entre os passos 2 e 3, ele alinha manualmente.

## Decisões

### Do dono

1. **O número antigo será o padrão.** Conversa sem mensagem nova do cliente (as que vêm do JetSales, as iniciadas pela equipe) sai por ele.
2. **Atendimento aberto vai para a etapa do seu departamento, com o responsável** (mapas da fase 10): a mensagem do cliente cai com quem já o atendia. A Bela só atua no que estiver na etapa SDR.
3. **Lacunas da virada são resolvidas à mão** pelo dono. Não há trava nem tela para o intervalo entre ligar o número e terminar a importação.
4. **Modelos de mensagem são por número** (já é assim): o número antigo terá os seus, na conta `transferapiofc`, com o prefixo `11989923806_`.

### Minhas, para o dono derrubar se não for isso

1. **Levar ao quadro é um comando separado da importação:** `legacy:promote-open {--dry-run}`. Roda depois de `legacy:import-jetsales` com o backup novo. Separado, dá para importar, conferir o relatório e só então mexer no quadro.
2. **Quem é levado:** conversa de legado cuja situação no JetSales é "aberto" ou "pendente" no último backup importado.
3. **Quem fica no legado**, com o motivo no relatório:
   - contato que já tem uma conversa aberta no Lara Atende (escreveu depois da virada, ou pelo número novo): vale a conversa viva; o atendimento do JetSales continua no histórico dele;
   - contato na lixeira;
   - se um contato tiver mais de um atendimento aberto, só o mais recente é levado.
4. **Como a conversa chega ao quadro:** deixa de ser legado e volta a ficar aberta, no fim da coluna da etapa, com o responsável que tinha; ganha o evento "Atendimento trazido do JetSales". As mensagens antigas ficam na própria conversa, não no histórico.
5. **Atendimento na etapa SDR entra sem responsável.** A etapa é da Bela: se o cliente escrever, ela responde. Quem a equipe quiser manter com uma pessoa deve ser movido para ATENDIMENTO, no JetSales antes do backup ou no quadro depois.
6. **Destaque de quem espera resposta:** se a última mensagem do atendimento é do cliente, a conversa entra como não lida (com a contagem das mensagens dele desde a última resposta da equipe), para aparecer destacada e em Pendentes/Ativos como as outras.
7. **Janela de 24 horas:** conta da última mensagem do cliente naquele atendimento. Na prática quase todos entram fora da janela, e a equipe retoma com um modelo do número antigo.
8. **Número:** a conversa levada fica sem número próprio e sai pelo padrão, que no dia já é o antigo (decisão 1 do dono). Por isso **o padrão precisa ser trocado antes de a equipe responder**.
9. **Depois de levada, a conversa não é mais tocada pela importação** (já é assim desde a fase 10: aparece como "já no quadro"). Atendimento que foi fechado no JetSales depois do backup precisa ser fechado à mão aqui.
10. **Rodar de novo é seguro:** leva só o que ainda não foi levado.
11. **Sem aviso sonoro nem notificação** para a equipe na chegada em massa; o quadro se atualiza uma vez no fim.

## Fora de escopo

- Escolher o número ao iniciar uma conversa pela equipe (sai sempre pelo padrão).
- Relatórios por número.
- Mídia do JetSales (continua só texto) e envio de mídia pela equipe.
- Trazer de volta para o legado uma conversa já levada ao quadro.
- Qualquer automação do intervalo da virada (decisão 3 do dono).

## Lógica

Action `App\Actions\Legacy\PromoteLegacyConversations::handle(bool $dryRun = false): LegacyPromotionReport`, chamada pelo comando.

Para cada candidato (decisão 2), do atendimento mais recente para o mais antigo, numa transação por conversa e com a mesma trava por telefone que a entrada do WhatsApp usa:

- aplica as regras da decisão 3; quem fica é contado por motivo (`has_open_conversation`, `contact_trashed`, `older_ticket`);
- promove: `is_legacy = false`, `closed_at = null`, `position` no fim da etapa, `assigned_user_id` mantido (nulo quando a etapa é atendida pela IA), `unread_count` pela decisão 6, `last_inbound_at` = data da última mensagem `inbound` (nulo se não houver), `whatsapp_number_id` nulo, `handed_off_at` nulo; `opened_at`, `last_message_at` e a prévia ficam como estão; `jetsales_ticket_id`, `jetsales_status` e `jetsales_data` são mantidos;
- grava o evento "Atendimento trazido do JetSales".

Etapa inativa: a conversa é levada assim mesmo e contada à parte (`inactive_stage`), para o dono mover.

No fim (fora do modo de teste), um único aviso de tempo real para o quadro e as listas. Nenhum `MessageReceived` nem `ConversationHandedOff`.

**Relatório** (igual no modo de teste e no real): candidatos; levados ao quadro, por etapa e por responsável; quantos entram esperando resposta; quantos fora da janela; os que ficaram, por motivo; em etapa inativa.

**Contexto do contato** (`contact_context`, usado pela Bela e pelo cartão): não é calculado na promoção. Para as conversas na etapa SDR ele é capturado na primeira consulta da Bela, como já acontece quando falta.

## Roteiro do dono (entregue com a fase, em `docs/virada-jetsales.md`)

**Antes do dia**

1. Meta: dar ao usuário de sistema "Lara Atende" acesso com controle total à conta do WhatsApp `transferapiofc`; conferir a forma de pagamento dessa conta.
2. Meta: criar na conta `transferapiofc` os modelos com o prefixo `11989923806_` (pelo menos `retomada_atendimento`, Utilidade) e esperar a aprovação.
3. Painel: cadastrar o número antigo em Números do WhatsApp, **inativo**, com o id dele na Meta; cadastrar os modelos dele em Modelos de mensagens.
4. Ensaio: `legacy:import-jetsales` e `legacy:promote-open --dry-run` com um backup recente, para ver os números.

**No dia, em sequência**

5. JetSales: avisar o time para parar de responder por lá; desligar robôs e mensagens automáticas da conexão.
6. Meta: assinar o aplicativo "AppTransfer + Lara Atende" na conta `transferapiofc` e apontar o webhook **do número** para o workflow da Bela (o mesmo recurso de webhook por número usado no número atual; o webhook do aplicativo é do AppTransfer e não se mexe). Comandos no roteiro.
7. Painel: ativar o número antigo e marcá-lo como **padrão**. Teste: um "oi" de um celular para o número antigo aparece no painel e a Bela responde.
8. Time começa a usar o Lara Atende.
9. Backup novo do JetSales → `legacy:import-jetsales` → conferir → `legacy:promote-open --dry-run` → conferir → `legacy:promote-open`.
10. Conferir o quadro; alinhar à mão o que caiu no intervalo (conversas novas na SDR de clientes que tinham atendimento aberto).

**Voltar atrás**, se preciso: desfazer o passo 6 (o número volta a entregar só ao JetSales), desativar o número no painel e voltar o padrão. O que já foi levado ao quadro fica no quadro.

O Claude Code não executa nada disso em produção: escreve os comandos e o roteiro.

## Testes (Feature, Pest, factories)

- Promove atendimento aberto e pendente; fechado não é candidato.
- Estado da conversa promovida, campo a campo; evento gravado; aparece no quadro, nas abas do Chat e nos contadores; some do menu Legado; as mensagens antigas aparecem na conversa.
- Etapa da IA entra sem responsável; etapa humana mantém o responsável.
- Não lidas: última mensagem do cliente (contagem certa), última da equipe (zero), sem mensagens (zero).
- `last_inbound_at` e a janela: dentro e fora das 24 horas.
- Fica no legado: contato com conversa aberta; contato na lixeira; segundo atendimento aberto do mesmo contato.
- Etapa inativa: promovida e contada.
- Modo de teste não altera nada e dá o mesmo relatório; segunda rodada não promove de novo.
- Reimportação depois da promoção não toca na conversa (já coberto na fase 10; um teste de ponta a ponta com o comando).
- Um só aviso de tempo real; nenhum aviso sonoro à equipe.
- Comando: saída do relatório, `--dry-run`.

## Critérios de conclusão

- Os três portões verdes.
- `legacy:promote-open --dry-run` rodado pelo dono em produção com números coerentes com o backup (hoje: 622 abertos ou pendentes).
- Roteiro `docs/virada-jetsales.md` entregue, com os comandos da Meta.
- Revisão fresca do código.

## Deixado para quem constrói

- Nomes exatos de classes e do relatório.
- Formato do relatório no terminal.
- Como calcular em lote as não lidas e o `last_inbound_at`.

## Ajustes da implementação (2026-11-11, depois da revisão do código)

1. **Quem ficou no legado fica de vez** (corrige a decisão minha 10): o atendimento deixado no legado porque o contato já tinha conversa aberta, ou porque outro mais recente foi ao quadro, recebe a marca `legacy_kept_reason` e não é levado numa rodada posterior. Sem isso, rodar o comando de novo dias depois traria um atendimento velho de volta assim que aquela conversa fechasse. Contato na lixeira não é marcado: restaurar e rodar de novo leva.
2. **Dois avisos de tempo real no fim**, um para o quadro e um de conversa, porque as listas do Chat e os contadores só ouvem o segundo.
3. **A Bela não lê as mensagens do JetSales nem nas conversas levadas ao quadro:** o `history` da API deixa de fora toda mensagem importada (`jetsales_id`), e a conversa vinda do JetSales conta como contato que retorna. Vale a regra do prompt para retorno sem conversa anterior.
4. **Destinatário de quem nunca escreveu ao Lara Atende:** o envio vai para o número como o JetSales o guardava (`contacts.jetsales_data`), antes de cair no telefone canônico. É o formato a que o WhatsApp daquele contato já respondia.
5. **A importação não refecha conversa promovida** mesmo se rodar no mesmo instante da promoção.
6. **Roteiro:** o número é ativado no painel antes de a Meta começar a entregar; backup do banco antes de levar ao quadro; comandos um a um; voltar atrás completo.

7. **Só vai ao quadro o que teve movimento recente** (decisão do dono em 2026-11-11, depois da medição do peso do quadro): atendimento aberto com mensagem nos últimos **15 dias**. **Exceção, também do dono:** os da etapa LOGISTICA (departamentos Logística, GrupoWhatsApp, Ônibus e Vans e Transfes-Execução-3-FUTUROS) vão todos, qualquer que seja a data. O corte é `jetsales.promotion_recent_days` (15) e a exceção, `jetsales.promotion_always_stages`; `--days=N` muda o corte numa rodada e `--days=0` leva todos. Quem fica de fora pelo corte não é marcado: pode ser levado depois com mais dias. Com o backup de 10/11/2026: cerca de 296 vão (155 Logística, 110 Atendimento, 31 SDR) e 326 ficam.

**Medição que motivou o corte:** no banco de teste, com 620 conversas abertas, o quadro leva cerca de 1,3 s para montar e pesa 3,3 MB a cada atualização; a lista "Todas" do Chat, cerca de 1 s e 2,5 MB, e as telas se atualizam a cada mensagem recebida. Limitar os cartões por coluna, com "mostrar mais", fica como melhoria a avaliar com o painel em uso.
