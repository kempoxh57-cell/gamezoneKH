<?php

function usd(int $cents): string
{
    return '$'.number_format($cents / 100, 2);
}

function format_bytes(?int $bytes): string
{
    if (! $bytes || $bytes <= 0) {
        return '—';
    }

    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $pow = min((int) floor(log($bytes, 1024)), count($units) - 1);

    return round($bytes / (1024 ** $pow), $pow === 0 ? 0 : 2).' '.$units[$pow];
}
