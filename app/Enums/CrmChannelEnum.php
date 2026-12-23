<?php

namespace App\Enums;

enum CrmChannelEnum: string
{
    case WHATSAPP = 'WHATSAPP';
    case MESSENGER = 'MESSENGER';
    case PHONE = 'PHONE';
    case WEBSITE = 'WEBSITE';
}
