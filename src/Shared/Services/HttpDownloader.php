<?php

declare(strict_types=1);

namespace App\Shared\Services;

interface HttpDownloader
{
    /** @param array<int, mixed> $options */
    public function request(string $url, string $source, array $options = []): string;
}
