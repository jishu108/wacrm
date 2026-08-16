<?php

namespace App\Enums;

enum TemplateCategory: string
{
    case Marketing = 'Marketing';
    case Utility = 'Utility';
    case Authentication = 'Authentication';

    public function toMeta(): string
    {
        return strtoupper($this->value);
    }
}
