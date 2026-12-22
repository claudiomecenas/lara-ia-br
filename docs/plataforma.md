# Painel da plataforma: do primeiro acesso à primeira empresa

Passo a passo do dono da plataforma. O painel fica no domínio central, em `{dominio-do-produto}/plataforma`, e serve para criar empresas e ver a lista delas. `{dominio-do-produto}` é o valor de `PRODUCT_DOMAIN` (sem valor, o host de `APP_URL`); no Sail, `localhost`. No endereço de uma empresa, `/plataforma` responde 404.

A pessoa da plataforma não pertence a nenhuma empresa: fica na tabela central `platform_users`, entra só neste painel e não abre o painel de nenhuma empresa. Ela é criada e tem o acesso reaberto só por comando, no servidor; não há cadastro, "esqueci a senha" nem código de recuperação neste painel.

Os comandos abaixo são os de produção. No ambiente local, troque `php artisan` por `vendor/bin/sail artisan`. São comandos para o dono rodar.

## Passo a passo

### 1. Aplicar as migrations centrais

```sh
php artisan migrate
```

Cria no banco central as tabelas `sessions` e `platform_users`. Os bancos das empresas não mudam. Em produção o comando pede confirmação; com `--force` ele não pergunta. Sem este passo, o login da plataforma responde erro 500.

### 2. Criar a sua pessoa da plataforma

```sh
php artisan platform:user "Nome" email@example.com
```

Troque pelo seu nome e pelo seu e-mail. O comando mostra o endereço do painel, o e-mail e a senha gerada. **A senha aparece uma única vez**: guarde-a na hora. E-mail inválido ou que já é de outra pessoa da plataforma é recusado, e nada é criado.

### 3. Entrar com o autenticador

1. Abra `{dominio-do-produto}/plataforma` e entre com o e-mail e a senha do passo 2.
2. No primeiro acesso o painel mostra um QR code e uma chave. Leia o QR code num aplicativo autenticador (ou digite a chave nele) e confirme com o código que o aplicativo mostrar. Enquanto isso não for feito, nenhuma outra página abre.
3. Nos próximos acessos, o painel pede a senha e o código do aplicativo.

### 4. Criar a primeira empresa

1. No menu, abra **"Nova empresa"** e informe o nome da empresa, o subdomínio, e o nome e o e-mail da primeira pessoa, que entra como Super Admin da empresa.
2. Clique em "Criar empresa" e espere na página até terminar.
3. A entrega mostra o endereço da empresa, o e-mail, a senha da primeira pessoa e o segredo da API. **A senha e o segredo aparecem só nessa resposta**: copie os dois antes de sair da página.
4. A empresa aparece em **"Empresas"** como "pronta", com o link para o endereço dela.

Se um passo da criação falhar, a tela diz qual foi e em que estado a empresa ficou; tentar de novo com o mesmo subdomínio recomeça do zero. O comando `tenants:create {name} {subdomain} {admin_name} {admin_email}` continua disponível e faz a mesma criação pelo terminal.

## Tempo máximo da requisição em produção

A empresa é criada dentro da requisição da tela: banco, tabelas, conteúdo inicial e primeira pessoa. Na suíte de testes, na máquina de desenvolvimento, uma criação levou cerca de 0,6 s. Um servidor de produção pode levar mais, e o tempo cresce com o número de migrations de empresa.

Deixe folga: **120 segundos** em cada camada que corta requisição demorada.

| Camada | O que ajustar |
|---|---|
| PHP | `max_execution_time` do PHP que atende a web (o da linha de comando é outro) |
| PHP-FPM, se houver | `request_terminate_timeout`, quando estiver definido |
| Servidor web | o tempo de leitura da resposta do PHP: no Nginx, `fastcgi_read_timeout` (ou `proxy_read_timeout`, quando ele repassa a outro servidor) |
| Balanceador ou proxy na frente, se houver | o tempo máximo de espera da resposta |

Enquanto uma criação roda, outra com o mesmo subdomínio é recusada com "Criação em andamento para este subdomínio". Essa trava é solta quando a criação termina e, se o processo morrer no meio, vence sozinha em 15 minutos. Por isso nenhum dos tempos acima deve chegar a 15 minutos.

Se a página der erro de tempo esgotado, abra "Empresas" antes de tentar de novo:

- **pronta:** a criação terminou e só a entrega se perdeu; siga a próxima seção;
- **não pronta, ou fora da lista:** tente de novo com o mesmo subdomínio; se aparecer "Criação em andamento", espere até 15 minutos.

## Recuperar o acesso de uma empresa

Para quando a empresa foi criada, mas a senha ou o segredo da entrega se perdeu. Nenhum dos dois pode ser mostrado de novo; os dois podem ser trocados.

**Segredo da API.** Gere um novo:

```sh
php artisan tenants:settings {subdomain} --new-secret
```

O segredo novo aparece uma única vez e o antigo deixa de valer na hora. A IA não usa esse segredo, então nada muda no n8n; só outra integração que chame a API da empresa precisa do novo (ver `docs/api-n8n.md`).

**Senha da primeira pessoa.** Ela mesma troca: no login do painel da empresa (`{subdomain}.{dominio-do-produto}/admin`), usa o "esqueci a senha" e recebe o link no e-mail informado na criação. O e-mail sai pela fila: o servidor precisa de `MAIL_*` configurado e do worker rodando.

## Recuperar o acesso da pessoa da plataforma

Senha perdida:

```sh
php artisan platform:user-reset email@example.com --new-password
```

Aplicativo autenticador perdido:

```sh
php artisan platform:user-reset email@example.com --reset-2fa
```

Os dois:

```sh
php artisan platform:user-reset email@example.com --new-password --reset-2fa
```

- `--new-password` gera uma senha nova e a mostra uma única vez; a antiga deixa de valer.
- `--reset-2fa` apaga o autenticador; no próximo acesso o painel mostra um QR code novo, como no passo 3.
- Em todos os casos, as sessões abertas dessa pessoa são encerradas.
- Sem nenhuma das opções, ou com um e-mail que não é de uma pessoa da plataforma, o comando recusa e nada muda.
