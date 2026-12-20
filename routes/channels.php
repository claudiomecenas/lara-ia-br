<?php

use App\Broadcasting\AtendimentoChannel;
use App\Support\TenantChannel;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel(TenantChannel::PATTERN, AtendimentoChannel::class);
