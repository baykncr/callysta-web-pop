<?php

namespace Tests\Unit;

use App\Models\Kelurahan;
use App\Services\Mikrotik\PppoeUsernameParser;
use PHPUnit\Framework\TestCase;

class PppoeUsernameParserTest extends TestCase
{
    private PppoeUsernameParser $parser;

    private Kelurahan $ktg;

    private Kelurahan $pmj;

    private Kelurahan $kbmn;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ktg = $this->makeKelurahan(1, 'KTG', 'Karangtengah');
        $this->pmj = $this->makeKelurahan(2, 'PMJ', 'Pamijen');
        $this->kbmn = $this->makeKelurahan(3, 'KBMN', 'Kebumen');

        $this->parser = new PppoeUsernameParser([$this->ktg, $this->pmj, $this->kbmn]);
    }

    public function test_parses_standard_two_digit_rt_rw_username(): void
    {
        $result = $this->parser->parse('Bayu24KTG');

        $this->assertTrue($result->isStandardFormat);
        $this->assertSame('Bayu', $result->parsedName);
        $this->assertSame('02', $result->parsedRt);
        $this->assertSame('04', $result->parsedRw);
        $this->assertSame('KTG', $result->parsedKelurahanCode);
        $this->assertSame(1, $result->kelurahanId);
        $this->assertNull($result->parseIssue);
    }

    public function test_splits_camel_case_name_with_spaces_automatically(): void
    {
        $result = $this->parser->parse('BudiSantoso24KTG');

        $this->assertTrue($result->isStandardFormat);
        $this->assertSame('Budi Santoso', $result->parsedName);
        $this->assertSame('02', $result->parsedRt);
        $this->assertSame('04', $result->parsedRw);
        $this->assertSame('KTG', $result->parsedKelurahanCode);
    }

    public function test_parses_standard_four_digit_rt_rw_and_longer_kelurahan_code(): void
    {
        $result = $this->parser->parse('SitiRahmawati1204KBMN');

        $this->assertTrue($result->isStandardFormat);
        $this->assertSame('Siti Rahmawati', $result->parsedName);
        $this->assertSame('12', $result->parsedRt);
        $this->assertSame('04', $result->parsedRw);
        $this->assertSame('KBMN', $result->parsedKelurahanCode);
        $this->assertSame(3, $result->kelurahanId);
    }

    public function test_flags_missing_rt_rw_as_non_standard(): void
    {
        $result = $this->parser->parse('SukhediPMJ');

        $this->assertFalse($result->isStandardFormat);
        $this->assertSame('Sukhedi', $result->parsedName);
        $this->assertNull($result->parsedRt);
        $this->assertNull($result->parsedRw);
        $this->assertSame('PMJ', $result->parsedKelurahanCode);
        $this->assertSame(2, $result->kelurahanId);
        $this->assertNotNull($result->parseIssue);
    }

    public function test_flags_plain_camel_case_name_without_code_or_rt_rw_and_uses_default_kelurahan(): void
    {
        $result = $this->parser->parse('BudiSantoso', $this->ktg);

        $this->assertFalse($result->isStandardFormat);
        $this->assertSame('Budi Santoso', $result->parsedName);
        $this->assertSame(1, $result->kelurahanId);
        $this->assertNotNull($result->parseIssue);
    }

    public function test_flags_unregistered_kelurahan_code(): void
    {
        $result = $this->parser->parse('Agus24XYZ', $this->ktg);

        $this->assertFalse($result->isStandardFormat);
        $this->assertSame('Agus', $result->parsedName);
        $this->assertSame('02', $result->parsedRt);
        $this->assertSame('04', $result->parsedRw);
        $this->assertSame('XYZ', $result->parsedKelurahanCode);
        $this->assertStringContainsString('XYZ', (string) $result->parseIssue);
        $this->assertSame('Agus24KTG', $result->suggestedUsername);
    }

    public function test_preserves_trailing_unit_number_on_non_standard_room_names(): void
    {
        $result = $this->parser->parse('BengkelTKR1', $this->ktg);

        $this->assertFalse($result->isStandardFormat);
        $this->assertSame('Bengkel TKR 1', $result->parsedName);
        $this->assertNull($result->parsedRt);
        $this->assertNull($result->parsedRw);
        $this->assertSame(1, $result->kelurahanId);
    }

    public function test_generates_standard_suggested_username(): void
    {
        $this->assertSame(
            'BudiSantoso24KTG',
            $this->parser->generateSuggestedUsername('Budi Santoso', '02', '04', 'KTG'),
        );

        $this->assertSame(
            'SitiRahmawati1204PMJ',
            $this->parser->generateSuggestedUsername('Siti Rahmawati', '12', '04', 'PMJ'),
        );
    }

    private function makeKelurahan(int $id, string $code, string $name): Kelurahan
    {
        $kelurahan = new Kelurahan;
        $kelurahan->id = $id;
        $kelurahan->code = $code;
        $kelurahan->name = $name;
        $kelurahan->is_active = true;

        return $kelurahan;
    }
}
