<?php

use App\Models\Contact;
use App\Rules\CanonicalPhone;
use Illuminate\Support\Facades\Validator;

it('refuses a phone of the simulator range, except for the simulator contact that holds it', function () {
    $simulated = Contact::factory()->simulation()->create();

    $errors = fn (?int $ignore): array => Validator::make(
        ['phone' => $simulated->phone],
        ['phone' => [new CanonicalPhone($ignore)]],
    )->errors()->all();

    expect($errors(null))->toBe(['Este telefone é reservado ao simulador da Bela.'])
        ->and($errors($simulated->id))->toBe([]);
});
