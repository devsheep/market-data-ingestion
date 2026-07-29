<?php

namespace App\Enums;

enum Resolution: string
{
    case MINUTE = 'minute';
    case HOUR = 'hour';
    case DAY = 'day';
}