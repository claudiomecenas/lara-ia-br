<?php

/*
 * Maps of the JetSales legacy import (`legacy:import-jetsales`). The backup carries only ids:
 * the names came from the owner (spec docs/superpowers/specs/2026-11-10-legado-jetsales-design.md).
 */
return [
    // Department (queueId) => stage name. Stages are looked up ignoring case.
    'queues' => [
        394 => 'SDR',
        230 => 'ATENDIMENTO',
        403 => 'FOLLOW UP',
        405 => 'FOLLOW UP',
        404 => 'FOLLOW UP',
    ],

    // Every other department.
    'other_queues_stage' => 'LOGISTICA',

    // Tickets without a department.
    'no_queue_stage' => 'Legado Analisar',

    // Ticket owner (userId) => user e-mail.
    'users' => [
        342 => 'ingrid@seutransfer.com.br',
        874 => 'aliah@seutransfer.com.br',
        343 => 'felipe@seutransfer.com.br',
        344 => 'felipe@seutransfer.com.br',
    ],

    // Name in the message signature (lowercase, no accents) => user e-mail.
    'signatures' => [
        'ingrid' => 'ingrid@seutransfer.com.br',
        'aliah' => 'aliah@seutransfer.com.br',
        'felipe' => 'felipe@seutransfer.com.br',
        'claudio' => 'mecenas@seutransfer.com.br',
    ],

    // Cutover (`legacy:promote-open`): only open tickets with a message in the last N days go to the
    // board (0 = all of them), so the board does not get hundreds of stale cards at once...
    'promotion_recent_days' => 15,

    // ...except the tickets of these stages, which all go, whatever their age (owner, 2026-11-11:
    // Logística, GrupoWhatsApp, Ônibus e Vans and Transfes-Execução-3-FUTUROS, all mapped to LOGISTICA).
    'promotion_always_stages' => ['LOGISTICA'],

    // Sender shown for company messages without a signature.
    'company_sender' => 'Seu Transfer',
];
