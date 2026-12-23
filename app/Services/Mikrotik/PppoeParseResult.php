<?php

namespace App\Services\Mikrotik;

class PppoeParseResult
{
    public function __construct(
        public readonly string $rawUsername,
        public readonly bool $isStandardFormat,
        public readonly ?string $parsedName = null,
        public readonly ?string $parsedRt = null,
        public readonly ?string $parsedRw = null,
        public readonly ?string $parsedKelurahanCode = null,
        public readonly ?int $kelurahanId = null,
        public readonly ?string $parseIssue = null,
        public readonly ?string $suggestedUsername = null,
    ) {}
}
