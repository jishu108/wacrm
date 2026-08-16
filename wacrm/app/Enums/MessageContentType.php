<?php

namespace App\Enums;

enum MessageContentType: string
{
    case Text = 'text';
    case Image = 'image';
    case Document = 'document';
    case Audio = 'audio';
    case Video = 'video';
    case Location = 'location';
    case Template = 'template';
    case Interactive = 'interactive';
}
