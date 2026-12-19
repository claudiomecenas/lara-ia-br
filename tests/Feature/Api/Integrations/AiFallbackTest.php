<?php

use App\Enums\UserRole;
use App\Mail\AiFallbackAlertMail;
use App\Models\User;
use App\Support\InitialContent;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    config(['services.n8n.secret' => 'segredo-n8n', 'services.ai_fallback.alert_every_minutes' => 60]);
    Mail::fake();
    $this->payload = [
        'feature' => 'bela',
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
    Log::shouldReceive('error')->once()->with('IA: reserva acionada', Mockery::type('array'));

    ($this->post)($this->payload)->assertStatus(202)->assertJsonPath('message', 'Incidente registrado');

    Mail::assertQueued(AiFallbackAlertMail::class, fn ($mail) => $mail->hasTo($admin->email) && ! $mail->hasTo($attendant->email)
        && $mail->envelope()->subject === '[Lara Atende] IA em reserva: bela');
});

it('logs a different message when the reserve also failed', function () {
    Log::shouldReceive('error')->once()->with('IA: reserva também falhou', Mockery::type('array'));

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

it('validates the payload', function () {
    ($this->post)([...$this->payload, 'feature' => ''])->assertStatus(422)->assertJsonValidationErrors('feature');
    ($this->post)([...$this->payload, 'paused' => 'talvez'])->assertStatus(422)->assertJsonValidationErrors('paused');
});

it('requires the integration secret', function () {
    $this->postJson('/api/integrations/ai-fallback', $this->payload, ['Accept' => 'application/json'])->assertUnauthorized();
});
