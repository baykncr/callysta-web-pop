<?php

namespace App\Services\Mikrotik;

use App\Models\Kelurahan;
use Illuminate\Support\Collection;

class PppoeUsernameParser
{
    /**
     * Active kelurahans keyed by uppercase code, sorted longest code first.
     *
     * @var array<string, Kelurahan>
     */
    private array $kelurahanMap = [];

    /**
     * @param  Collection<int, Kelurahan>|iterable<Kelurahan>  $kelurahans
     */
    public function __construct(iterable $kelurahans)
    {
        $items = [];
        foreach ($kelurahans as $kelurahan) {
            if (! $kelurahan->is_active) {
                continue;
            }
            $code = strtoupper(trim($kelurahan->code));
            if ($code !== '') {
                $items[$code] = $kelurahan;
            }
        }

        uksort($items, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        $this->kelurahanMap = $items;
    }

    /**
     * Build a parser loaded with all currently active master kelurahans.
     */
    public static function fromDatabase(): self
    {
        return new self(Kelurahan::query()->where('is_active', true)->get());
    }

    /**
     * Parse a MikroTik PPPoE username using format [Nama][RT/RW][KodeKelurahan].
     */
    public function parse(string $username, ?Kelurahan $defaultKelurahan = null): PppoeParseResult
    {
        $raw = trim($username);

        if ($raw === '') {
            return new PppoeParseResult(
                rawUsername: $raw,
                isStandardFormat: false,
                parseIssue: 'Username kosong',
            );
        }

        [$matchedCode, $matchedKelurahan, $beforeCode] = $this->extractKelurahanSuffix($raw);

        if ($matchedKelurahan === null) {
            [$digits, $namePart] = $this->extractTrailingDigits($raw);

            if ($digits !== null) {
                [$rt, $rw] = $this->splitRtRwDigits($digits);

                if ($rt !== null && $rw !== null) {
                    $readableName = $this->formatReadableName($namePart);
                    $fallbackCode = $defaultKelurahan?->code;

                    return new PppoeParseResult(
                        rawUsername: $raw,
                        isStandardFormat: false,
                        parsedName: $readableName,
                        parsedRt: $rt,
                        parsedRw: $rw,
                        kelurahanId: $defaultKelurahan?->id,
                        parseIssue: 'Kode kelurahan tidak ditemukan atau belum terdaftar',
                        suggestedUsername: $this->generateSuggestedUsername($readableName, $rt, $rw, $fallbackCode),
                    );
                }

                // Single-digit or non-RT/RW trailing number (e.g. BengkelTKR1, BengkelTKR2) belongs to the name.
                return new PppoeParseResult(
                    rawUsername: $raw,
                    isStandardFormat: false,
                    parsedName: $this->formatReadableName($raw),
                    kelurahanId: $defaultKelurahan?->id,
                    parseIssue: 'Kode kelurahan & RT/RW tidak ditemukan',
                );
            }

            // Detect trailing uppercase letters that might be an unregistered kelurahan code after digits.
            if (preg_match('/^(.+?)(\d+)([A-Za-z]{2,10})$/', $raw, $unknownMatch) === 1) {
                [$rt, $rw] = $this->splitRtRwDigits($unknownMatch[2]);
                $readableName = $this->formatReadableName($unknownMatch[1]);
                $unknownCode = strtoupper($unknownMatch[3]);
                $fallbackCode = $defaultKelurahan?->code;

                return new PppoeParseResult(
                    rawUsername: $raw,
                    isStandardFormat: false,
                    parsedName: $readableName,
                    parsedRt: $rt,
                    parsedRw: $rw,
                    parsedKelurahanCode: $unknownCode,
                    kelurahanId: $defaultKelurahan?->id,
                    parseIssue: "Kode kelurahan '{$unknownCode}' belum terdaftar di Master Kelurahan",
                    suggestedUsername: $this->generateSuggestedUsername($readableName, $rt, $rw, $fallbackCode),
                );
            }

            $readableName = $this->formatReadableName($raw);

            return new PppoeParseResult(
                rawUsername: $raw,
                isStandardFormat: false,
                parsedName: $readableName,
                kelurahanId: $defaultKelurahan?->id,
                parseIssue: 'Kode kelurahan & RT/RW tidak ditemukan',
            );
        }

        // Kelurahan suffix matched! Now extract trailing RT/RW digits before the kelurahan code.
        [$digits, $namePart] = $this->extractTrailingDigits($beforeCode);

        if ($digits === null) {
            $readableName = $this->formatReadableName($beforeCode);

            return new PppoeParseResult(
                rawUsername: $raw,
                isStandardFormat: false,
                parsedName: $readableName,
                parsedKelurahanCode: $matchedCode,
                kelurahanId: $matchedKelurahan->id,
                parseIssue: 'RT/RW tidak ditemukan sebelum kode kelurahan',
            );
        }

        [$rt, $rw] = $this->splitRtRwDigits($digits);
        $readableName = $this->formatReadableName($namePart);

        if ($rt === null || $rw === null) {
            return new PppoeParseResult(
                rawUsername: $raw,
                isStandardFormat: false,
                parsedName: $readableName,
                parsedKelurahanCode: $matchedCode,
                kelurahanId: $matchedKelurahan->id,
                parseIssue: "Digit RT/RW '{$digits}' tidak valid (gunakan 2 digit misal 24 atau 4 digit misal 0204)",
            );
        }

        if ($readableName === null || $readableName === '') {
            return new PppoeParseResult(
                rawUsername: $raw,
                isStandardFormat: false,
                parsedRt: $rt,
                parsedRw: $rw,
                parsedKelurahanCode: $matchedCode,
                kelurahanId: $matchedKelurahan->id,
                parseIssue: 'Nama pelanggan tidak ditemukan sebelum RT/RW',
            );
        }

        // Check for unwanted whitespace or non-alphanumeric separators in the raw username.
        if (preg_match('/^[A-Za-z0-9]+$/', $raw) !== 1) {
            return new PppoeParseResult(
                rawUsername: $raw,
                isStandardFormat: false,
                parsedName: $readableName,
                parsedRt: $rt,
                parsedRw: $rw,
                parsedKelurahanCode: $matchedCode,
                kelurahanId: $matchedKelurahan->id,
                parseIssue: 'Username mengandung spasi atau karakter pemisah non-standar',
                suggestedUsername: $this->generateSuggestedUsername($readableName, $rt, $rw, $matchedCode),
            );
        }

        return new PppoeParseResult(
            rawUsername: $raw,
            isStandardFormat: true,
            parsedName: $readableName,
            parsedRt: $rt,
            parsedRw: $rw,
            parsedKelurahanCode: $matchedCode,
            kelurahanId: $matchedKelurahan->id,
        );
    }

    /**
     * Format CamelCase / separated name into a clean human-readable name with spaces.
     *
     * Examples:
     * - "Bayu" => "Bayu"
     * - "BudiSantoso" => "Budi Santoso"
     * - "budi_santoso" => "Budi Santoso"
     * - "PakAgusJR" => "Pak Agus JR"
     */
    public function formatReadableName(string $rawName): ?string
    {
        $cleaned = trim($rawName);
        if ($cleaned === '') {
            return null;
        }

        // Replace underscores, hyphens, dots with spaces.
        $spaced = preg_replace('/[_\-.]+/', ' ', $cleaned) ?? $cleaned;

        // Insert space between lowercase/digit and uppercase (CamelCase: BudiSantoso -> Budi Santoso).
        $spaced = preg_replace('/([a-z0-9])([A-Z])/', '$1 $2', $spaced) ?? $spaced;

        // Insert space between letter and trailing unit digit (e.g. BengkelTKR1 -> Bengkel TKR 1).
        $spaced = preg_replace('/([A-Za-z])(\d)/', '$1 $2', $spaced) ?? $spaced;

        // Insert space before capitalized word following uppercase acronym (e.g. "HJAhmad" -> "HJ Ahmad").
        $spaced = preg_replace('/([A-Z]+)([A-Z][a-z])/', '$1 $2', $spaced) ?? $spaced;

        $spaced = trim(preg_replace('/\s+/', ' ', $spaced) ?? $spaced);

        if ($spaced === '') {
            return null;
        }

        // Preserve uppercase acronyms (2-3 chars like "HJ", "CV", "PT") while title-casing lowercase words.
        $words = explode(' ', $spaced);
        $formatted = array_map(static function (string $word): string {
            if (ctype_upper($word) && strlen($word) <= 3) {
                return $word;
            }

            if ($word === strtolower($word)) {
                return ucfirst($word);
            }

            return $word;
        }, $words);

        return implode(' ', $formatted);
    }

    /**
     * Generate a standard PPPoE username in [Nama][RT/RW][KodeKelurahan] format.
     */
    public function generateSuggestedUsername(
        ?string $name,
        ?string $rt,
        ?string $rw,
        ?string $kelurahanCode,
    ): ?string {
        if (blank($name) || blank($rt) || blank($rw) || blank($kelurahanCode)) {
            return null;
        }

        $cleanName = preg_replace('/[^A-Za-z0-9\s]/', ' ', trim($name)) ?? '';
        $words = preg_split('/\s+/', trim($cleanName)) ?: [];
        $pascalName = implode('', array_map(
            static fn (string $word): string => $word === '' ? '' : ucfirst(strtolower($word)),
            $words,
        ));

        if ($pascalName === '') {
            return null;
        }

        $rtInt = (int) ltrim(preg_replace('/\D/', '', $rt) ?? '', '0');
        $rwInt = (int) ltrim(preg_replace('/\D/', '', $rw) ?? '', '0');

        if ($rtInt <= 0 || $rwInt <= 0 || $rtInt > 99 || $rwInt > 99) {
            return null;
        }

        $rtRwDigits = ($rtInt <= 9 && $rwInt <= 9)
            ? sprintf('%d%d', $rtInt, $rwInt)
            : sprintf('%02d%02d', $rtInt, $rwInt);

        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $kelurahanCode) ?? '');
        if ($code === '') {
            return null;
        }

        return "{$pascalName}{$rtRwDigits}{$code}";
    }

    /**
     * Normalize RT or RW numeric string into 2-digit zero-padded form (e.g. "2" => "02").
     */
    public static function normalizeRtRw(?string $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        $digits = preg_replace('/\D/', '', $value) ?? '';
        if ($digits === '') {
            return null;
        }

        $number = (int) ltrim($digits, '0');
        if ($number <= 0 || $number > 99) {
            return null;
        }

        return str_pad((string) $number, 2, '0', STR_PAD_LEFT);
    }

    /**
     * Match a registered kelurahan code at the end of the username (case-insensitive, longest first).
     *
     * @return array{0: ?string, 1: ?Kelurahan, 2: string}
     */
    private function extractKelurahanSuffix(string $username): array
    {
        $upper = strtoupper($username);

        foreach ($this->kelurahanMap as $code => $kelurahan) {
            if (str_ends_with($upper, $code) && strlen($username) > strlen($code)) {
                $prefix = substr($username, 0, -strlen($code));

                return [$code, $kelurahan, $prefix];
            }
        }

        return [null, null, $username];
    }

    /**
     * Extract trailing digits from a string (e.g. "Bayu24" => ["24", "Bayu"]).
     *
     * @return array{0: ?string, 1: string}
     */
    private function extractTrailingDigits(string $input): array
    {
        if (preg_match('/^(.*?)(\d+)$/', trim($input), $matches) === 1) {
            return [$matches[2], trim($matches[1])];
        }

        return [null, trim($input)];
    }

    /**
     * Split 2-digit ("24" => ["02", "04"]) or 4-digit ("0204" => ["02", "04"]) RT/RW strings.
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function splitRtRwDigits(string $digits): array
    {
        $length = strlen($digits);

        if ($length === 2) {
            $rt = (int) $digits[0];
            $rw = (int) $digits[1];

            if ($rt >= 1 && $rw >= 1) {
                return [
                    str_pad((string) $rt, 2, '0', STR_PAD_LEFT),
                    str_pad((string) $rw, 2, '0', STR_PAD_LEFT),
                ];
            }

            return [null, null];
        }

        if ($length === 4) {
            $rt = (int) substr($digits, 0, 2);
            $rw = (int) substr($digits, 2, 2);

            if ($rt >= 1 && $rw >= 1) {
                return [
                    str_pad((string) $rt, 2, '0', STR_PAD_LEFT),
                    str_pad((string) $rw, 2, '0', STR_PAD_LEFT),
                ];
            }

            return [null, null];
        }

        return [null, null];
    }
}
