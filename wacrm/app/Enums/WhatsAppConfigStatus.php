<?php

namespace App\Enums;

enum WhatsAppConfigStatus: string
{
    case Connected = 'connected';
    case Disconnected = 'disconnected';
}
