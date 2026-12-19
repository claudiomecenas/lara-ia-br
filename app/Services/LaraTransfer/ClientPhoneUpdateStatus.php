<?php

namespace App\Services\LaraTransfer;

enum ClientPhoneUpdateStatus: string
{
    case Updated = 'updated';
    case PhoneTaken = 'phone_taken';
    case ClientMissing = 'client_missing';
}
