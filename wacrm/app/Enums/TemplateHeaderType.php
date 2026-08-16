<?php

namespace App\Enums;

enum TemplateHeaderType: string
{
    case Text = 'text';
    case Image = 'image';
    case Video = 'video';
    case Document = 'document';
}
