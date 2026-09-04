<?php

namespace App\Enums;

enum TreeStatus: string
{
    case Healthy = 'healthy';
    case Pruned = 'pruned';
    case CutDown = 'cut_down';
}
