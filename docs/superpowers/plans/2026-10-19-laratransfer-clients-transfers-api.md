# LaraTransfer-V2: `GET /api/clients/transfers` — Plano de implementação

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Expor no LaraTransfer-V2 um endpoint de leitura que devolve o cliente e os últimos transfers de um telefone, para o Lara Atende montar o contexto do contato da Bela.

**Architecture:** Um controller novo ao lado de `ClientController`, protegido por `auth:sanctum` e `throttle:clients`, resolvendo o cliente pela mesma regra do `ClientFinder` (`PhoneKey::key`) e serializando os transfers sem nenhum campo de valor ou pagamento.

**Tech Stack:** O do LaraTransfer-V2 (Laravel, Pest 3, Sanctum). Sem dependências novas.

**Spec:** `docs/superpowers/specs/2026-10-19-bela-sdr-design.md` (neste repositório, seção "LaraTransfer-V2: endpoint de leitura"). O código vai no repositório `../LaraTransfer-V2`.

## Global Constraints

- As mesmas regras absolutas do `CLAUDE.md` deste repositório valem lá (são as do dono, para todos os repositórios irmãos): nada destrutivo no banco, commit só em `feature/*` a partir da `dev`, nunca `merge`/`push` sem o dono, nunca produção. Branch: `feature/clients-transfers-api`.
- Antes de começar: `git -C ../LaraTransfer-V2 status` deve estar limpo nos arquivos que a tarefa toca (hoje há `.serena/project.yml` modificado e uma pasta `@..comandos-importantes/` sem versionar: não tocar, não adicionar ao commit).
- Testes: `php artisan test` (ou `vendor/bin/pest`) com `RefreshDatabase` no banco de teste daquele projeto; conferir `phpunit.xml` antes de rodar e **não** rodar contra o banco de desenvolvimento.
- Nunca devolver `negotiated_value`, `negotiated_value_back`, `payment_type`, `payment_proofs`, `obs`, `car_id`, dados de motorista ou de pagamento.
- `limit` padrão 10, máximo 20. Ordenação `departure_date desc, departure_time desc`. Cancelados entram com `situation`; `transfers_count` conta só os não cancelados.
- Mensagem de erro em português: `'Telefone inválido.'` (422, como `ClientController::store`).

## Review Focus

1. Telefone com e sem o 9º dígito deve achar o mesmo cliente (a chave é `PhoneKey::key`, não o texto gravado em `phone_number`) — teste na Task 1.
2. Cliente com transfers só cancelados: `client` preenchido, `transfers_count: 0`, `transfers` com os cancelados — teste na Task 1.
3. `limit=50` deve ser cortado em 20, e `limit=abc` → 422 — teste na Task 1.

---

### Task 1: Endpoint `GET /api/clients/transfers`

**Files (em `../LaraTransfer-V2`):**
- Create: `app/Http/Controllers/Api/ClientTransfersController.php`
- Modify: `routes/api.php:42-43` (rota ao lado das de `clients`)
- Modify: `app/Services/ClientFinder.php` (tornar `findByKey` público ou extrair `findByPhone(string $phone): ?Client`)
- Create: `tests/Feature/Api/ClientTransfersEndpointTest.php`
- Modify: `README.md` daquele repositório (seção da API: rota nova e receita do token Sanctum de integração para o Lara Atende)

**Interfaces:**
- Produces: `GET /api/clients/transfers?phone=+5511999990000&limit=10` → `200 { client: { id, name, created_at (ISO 8601), transfers_count } | null, transfers: [ { id, departure_date (Y-m-d), departure_time (H:i), origin_address, destination_address, pax, bags, stops, round_trip (bool), in_out (bool), origin_back, destination_back, car_type, transfer_type, situation } ] }`; `ClientFinder::findByPhone(string $phone): ?Client`.

- [ ] **Step 1: Escrever os testes que falham** (molde: `tests/Feature/Api/OpportunitiesWithoutMirrorsTest.php`)

```php
it('returns the client and the latest transfers without money fields', function () {
    Sanctum::actingAs(User::factory()->create());
    $client = Client::create(['name' => 'Mariana Exemplo', 'phone_number' => '(11) 99999-0000', 'gender' => 'feminino', 'status' => true]);
    // três transfers: completed 2026-09-12 05:30, completed 2026-08-01 10:00, cancelled 2026-07-01 08:00

    $json = $this->getJson('/api/clients/transfers?phone=%2B5511999990000')->assertOk()->json();

    expect($json['client']['name'])->toBe('Mariana Exemplo')
        ->and($json['client']['transfers_count'])->toBe(2)
        ->and($json['transfers'])->toHaveCount(3)
        ->and($json['transfers'][0]['departure_date'])->toBe('2026-09-12')
        ->and($json['transfers'][0]['departure_time'])->toBe('05:30')
        ->and($json['transfers'][2]['situation'])->toBe('cancelled')
        ->and($json['transfers'][0])->not->toHaveKeys(['negotiated_value', 'payment_type', 'obs', 'car_id', 'payment_proofs']);
});

it('matches the client with or without the ninth digit', ...);      // phone=5511 9999-0000 (sem 9) acha o mesmo cliente
it('returns null client for an unknown phone', ...);                   // client null, transfers []
it('fills the client with only cancelled transfers', ...);             // transfers_count 0, transfers com 1 cancelled
it('caps the limit at 20 and validates it', ...);                      // limit=50 → 20 itens; limit=abc → 422
it('rejects an invalid phone and requires a token', ...);              // phone=123 → 422 'Telefone inválido.'; sem Sanctum → 401
```

- [ ] **Step 2: Rodar e ver falhar**

Run (em `../LaraTransfer-V2`): `vendor/bin/pest tests/Feature/Api/ClientTransfersEndpointTest.php`
Expected: FAIL com 404 na rota.

- [ ] **Step 3: Implementar o controller, a rota e `ClientFinder::findByPhone`**

Validação: `phone` obrigatório string; `limit` nullable integer min 1 (cortar em 20 no controller, não recusar). Consulta: `$client->transfers()->orderByDesc('departure_date')->orderByDesc('departure_time')->limit($limit)->get()`; `transfers_count` com `->whereNot('situation', TransferSituationEnum::Cancelled)->count()`. Serializar à mão (array), sem `toArray()` do model.

- [ ] **Step 4: Rodar e ver passar**

Run: `vendor/bin/pest tests/Feature/Api/ClientTransfersEndpointTest.php`
Expected: PASS. Depois a suíte inteira do projeto e o Pint (`vendor/bin/pint --dirty`).

- [ ] **Step 5: README e commit**

Receita do token no README: `php artisan tinker` → `User::where('email', 'integracao@...')->first()->createToken('lara-atende')->plainTextToken` (o dono cria o usuário de integração e roda; nunca executar).

```bash
git -C ../LaraTransfer-V2 checkout -b feature/clients-transfers-api dev
git -C ../LaraTransfer-V2 add app/Http/Controllers/Api/ClientTransfersController.php routes/api.php app/Services/ClientFinder.php tests/Feature/Api/ClientTransfersEndpointTest.php README.md
git -C ../LaraTransfer-V2 commit -m "feat: clients transfers endpoint for Lara Atende"
```

- [ ] **Step 6: Parar e relatar ao dono** (merge, push e deploy do LaraTransfer-V2 são dele). O Lara Atende precisa de `LARATRANSFER_API_URL` apontando para `{url}/api` e do token no `.env` de produção.
