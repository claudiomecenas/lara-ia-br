<?php

namespace App\Enums;

enum InboundStatus: string
{
    case Recorded = 'recorded';
    case Duplicate = 'duplicate';
    case Ignored = 'ignored';
    case Invalid = 'invalid';
}
