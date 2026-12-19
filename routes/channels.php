<?php

use App\Broadcasting\AtendimentoChannel;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('atendimento', AtendimentoChannel::class);
