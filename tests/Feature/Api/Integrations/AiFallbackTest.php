<?php

use App\Enums\UserRole;
use App\Mail\AiFallbackAlertMail;
use App\Models\User;
use App\Support\InitialContent;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    config([
        'services.n8n.secret' => 'segredo-n8n',
        'services.n8n.ai_name' => 'Zeta',
        'services.ai_fallback.alert_every_minutes' => 60,
        'app.name' => 'Painel Exemplo',
    ]);
    Mail::fake();
    $this->payload = [
        'feature' => 'ai',
        'provider' => 'anthropic',
        'reason' => 'HTTP 529 overloaded',
        'status' => 529,
        'paused' => true,
        'fallback_failed' => false,
    ];
    $this->post = fn (array $data) => $this->postJson('/api/integrations/ai-fallback', $data, integrationHeaders());
    $this->userWith = function (UserRole $role): User {
        app(InitialContent::class)->installPermissionsAndRoles();
        $user = User::factory()->create();
        $user->assignRole($role->value);

        return $user;
    };
});

it('logs the incident and queues the e-mail to administrators only', function () {
    $admin = ($this->userWith)(UserRole::Administrator);
    $attendant = ($this->userWith)(UserRole::Attendant);
    Log::shouldReceive('error')->once()->with('IA de Fallback acionada', Mockery::type('array'));

    ($this->post)($this->payload)->assertStatus(202)->assertExactJson(['message' => 'Incidente registrado']);

    Mail::assertQueued(AiFallbackAlertMail::class, fn ($mail) => $mail->hasTo($admin->email) && ! $mail->hasTo($attendant->email)
        && $mail->envelope()->subject === '[Painel Exemplo] IA de Fallback acionada: ai');
});

it('logs a different message when the fallback AI also failed', function () {
    Log::shouldReceive('error')->once()->with('IA de Fallback também falhou', Mockery::type('array'));

    ($this->post)([...$this->payload, 'fallback_failed' => true, 'fallback_reason' => 'timeout'])->assertStatus(202);
});

it('does not queue a second e-mail inside the window', function () {
    ($this->userWith)(UserRole::Administrator);

    ($this->post)($this->payload)->assertStatus(202);
    ($this->post)($this->payload)->assertStatus(202);

    Mail::assertQueuedCount(1);
});

it('queues again for another kind of incident', function () {
    ($this->userWith)(UserRole::Administrator);

    ($this->post)($this->payload)->assertStatus(202);
    ($this->post)([...$this->payload, 'fallback_failed' => true])->assertStatus(202);

    Mail::assertQueuedCount(2);
});

it('only logs when no user has enough level', function () {
    ($this->userWith)(UserRole::Attendant);

    ($this->post)($this->payload)->assertStatus(202);

    Mail::assertNothingQueued();
});

it('names the fallback AI, the system and the AI from the configuration in the e-mail', function (bool $failed) {
    ($this->userWith)(UserRole::Administrator);

    ($this->post)([...$this->payload, 'fallback_failed' => $failed, 'fallback_reason' => $failed ? 'timeout' : null])->assertStatus(202);

    Mail::assertQueued(AiFallbackAlertMail::class, function (AiFallbackAlertMail $mail) use ($failed) {
        $subject = $mail->envelope()->subject;
        $html = $mail->render();

        return str_contains($subject, 'IA de Fallback')
            && str_contains($html, 'IA de Fallback')
            && ! str_contains(mb_strtolower($subject.$html), 'reserva')
            && str_contains($html, 'Painel Exemplo')
            && str_contains($html, 'Zeta')
            && str_contains($html, 'então a IA pode estar sem atender') === $failed
            && str_contains($html, 'Motivo da falha da IA de Fallback:') === $failed;
    });
})->with(['fallback answered' => false, 'fallback failed too' => true]);

it('takes a feature of up to 60 characters', function () {
    ($this->post)([...$this->payload, 'feature' => str_repeat('a', 60)])->assertStatus(202);
    ($this->post)([...$this->payload, 'feature' => str_repeat('a', 61)])
        ->assertStatus(422)
        ->assertJsonPath('errors.feature.0', 'O recurso pode ter no máximo 60 caracteres.');
});

it('validates the payload', function () {
    ($this->post)([...$this->payload, 'feature' => ''])->assertStatus(422)->assertJsonValidationErrors('feature');
    ($this->post)([...$this->payload, 'paused' => 'talvez'])->assertStatus(422)->assertJsonValidationErrors('paused');
    ($this->post)(collect($this->payload)->except('fallback_failed')->all())
        ->assertStatus(422)
        ->assertJsonPath('errors.fallback_failed.0', 'Informe se a IA de Fallback também falhou.');
});

it('requires the integration secret', function () {
    $this->postJson('/api/integrations/ai-fallback', $this->payload, ['Accept' => 'application/json'])->assertUnauthorized();
});
