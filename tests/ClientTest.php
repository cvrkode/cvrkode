<?php

declare(strict_types=1);

namespace Cvrkode\Tests;

use Cvrkode\Client;
use Cvrkode\CvrkodeException;
use Cvrkode\Virksomhed;
use PHPUnit\Framework\TestCase;

/**
 * Kald mod en rigtig cvrkode. Springes over, medmindre begge er sat:
 *
 *   CVRKODE_TEST_NOEGLE   en API-nøgle
 *   CVRKODE_TEST_ADRESSE  fx https://cvrkode.dk
 */
final class ClientTest extends TestCase
{
    private Client $cvr;

    protected function setUp(): void
    {
        $noegle = (string) getenv('CVRKODE_TEST_NOEGLE');
        $adresse = (string) getenv('CVRKODE_TEST_ADRESSE');
        if ($noegle === '' || $adresse === '') {
            self::markTestSkipped('CVRKODE_TEST_NOEGLE og CVRKODE_TEST_ADRESSE er ikke sat.');
        }
        $this->cvr = new Client($noegle, $adresse);
    }

    public function testNoeglenVirker(): void
    {
        self::assertArrayHasKey('user_id', $this->cvr->testApiKey());
    }

    public function testVirksomhedPaaCvrNummer(): void
    {
        $liste = $this->cvr->virksomhed('DK 3645 5071');
        self::assertCount(1, $liste);
        $k = Virksomhed::kort($liste[0]);
        self::assertSame('36455071', $k['cvr_nummer']);
        self::assertNotSame('', $k['navn']);
    }

    public function testUkendtNummerGiverTomListe(): void
    {
        self::assertSame([], $this->cvr->virksomhed('12345678'));
    }

    public function testForkertNoegleGiverFastFejlkode(): void
    {
        $forkert = new Client('cvr_forkert_noegle', (string) getenv('CVRKODE_TEST_ADRESSE'));
        try {
            $forkert->testApiKey();
            self::fail('Der skulle være kastet en fejl.');
        } catch (CvrkodeException $e) {
            self::assertSame('noegle_ugyldig', $e->getFejlkode());
            self::assertSame(401, $e->getHttpStatus());
            self::assertFalse($e->erMidlertidig());
        }
    }

    public function testSoegNavn(): void
    {
        self::assertIsArray($this->cvr->soegNavn('Rishah'));
    }
}
