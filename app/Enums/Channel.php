<?php

namespace App\Enums;

/**
 * The ad platforms in the spend export.
 */
enum Channel: string
{
    case Google = 'google';
    case Meta = 'meta';
    case TikTok = 'tiktok';
}
