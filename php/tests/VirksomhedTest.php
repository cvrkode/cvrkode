<?php

declare(strict_types=1);

namespace Cvrkode\Tests;

use Cvrkode\Client;
use Cvrkode\Virksomhed;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class VirksomhedTest extends TestCase
{
    private function rishah(): array
    {
        return [
            'cvrNummer' => 36455071,
            'reklamebeskyttet' => false,
            'virksomhedMetadata' => [
                'nyesteNavn' => ['navn' => 'Rishah ApS'],
                'sammensatStatus' => 'NORMAL',
                'nyesteBeliggenhedsadresse' => [
                    'vejnavn' => 'Østerbrogade', 'husnummerFra' => 226, 'etage' => '1', 'sidedoer' => 'tv',
                    'postnummer' => 2100, 'postdistrikt' => 'København Ø',
                ],
            ],
            'livsforloeb' => [['periode' => ['gyldigFra' => '2014-12-01', 'gyldigTil' => null]]],
        ];
    }

    public function testKortGiverNavnOgAdresse(): void
    {
        $k = Virksomhed::kort($this->rishah());
        self::assertSame('36455071', $k['cvr_nummer']);
        self::assertSame('Rishah ApS', $k['navn']);
        self::assertSame('Østerbrogade 226, 1. tv', $k['adresse']);
        self::assertSame('2100', $k['postnummer']);
        self::assertSame('København Ø', $k['by']);
        self::assertTrue($k['aktiv']);
        self::assertFalse($k['reklamebeskyttet']);
    }

    public function testOphoertErIkkeAktiv(): void
    {
        $v = $this->rishah();
        $v['virksomhedMetadata']['sammensatStatus'] = 'OPHØRT';
        self::assertFalse(Virksomhed::kort($v)['aktiv']);
    }

    public function testLukketPeriodeErIkkeAktiv(): void
    {
        $v = $this->rishah();
        $v['livsforloeb'] = [['periode' => ['gyldigFra' => '2010-01-01', 'gyldigTil' => '2020-01-01']]];
        self::assertFalse(Virksomhed::kort($v)['aktiv']);
    }

    public function testManglendeLivsforloebErIkkeAktiv(): void
    {
        $v = $this->rishah();
        unset($v['livsforloeb']);
        self::assertFalse(Virksomhed::kort($v)['aktiv']);
    }

    public function testHusnummerIntervalOgFritekst(): void
    {
        self::assertSame('Vej 2A-4', Virksomhed::adresselinje(['vejnavn' => 'Vej', 'husnummerFra' => 2, 'bogstavFra' => 'A', 'husnummerTil' => 4]));
        self::assertSame('Matr. 7b', Virksomhed::adresselinje(['fritekst' => 'Matr. 7b']));
        self::assertSame('Vej 1, th', Virksomhed::adresselinje(['vejnavn' => 'Vej', 'husnummerFra' => 1, 'sidedoer' => 'th']));
    }

    public function testTomtSvarKnaekkerIkke(): void
    {
        $k = Virksomhed::kort([]);
        self::assertSame('', $k['navn']);
        self::assertFalse($k['aktiv']);
    }

    public function testNoegleUdenHttpsAfvises(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Client('cvr_x', 'http://cvrkode.dk');
    }

    public function testTomNoegleAfvises(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Client(' ');
    }

    public function testForkertCvrNummerSendesIkke(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new Client('cvr_x'))->virksomhed('1234');
    }

    public function testForMangeNumreSendesIkke(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new Client('cvr_x'))->virksomhed(array_fill(0, 11, '36455071'));
    }

    public function testUkendtSoegefeltAfvises(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new Client('cvr_x'))->soeg(['branche' => '620100']);
    }
}
