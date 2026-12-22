<?php

declare(strict_types=1);

namespace Cvrkode;

use InvalidArgumentException;

/**
 * Klient til cvrkode — danske CVR-data gennem en enkel API.
 *
 *     $cvr = new \Cvrkode\Client('cvr_...');
 *     $liste = $cvr->virksomhed('36455071');
 *     $kort  = \Cvrkode\Virksomhed::kort($liste[0]);
 *     echo $kort['navn'], ', ', $kort['adresse'], ', ', $kort['postnummer'], ' ', $kort['by'];
 *
 * Alle kald er GET med nøglen i «Authorization: Bearer». Svarene kommer tilbage
 * som PHP-arrays i præcis den form, cvrkode sender dem. Går noget galt, kastes
 * en CvrkodeException med en fast fejlkode.
 *
 * Nøglen laves på https://cvrkode.dk/portal/profil.php. Den hører hjemme på
 * serveren og må aldrig sendes ud til en browser eller en app.
 */
final class Client
{
    public const STANDARD_ADRESSE = 'https://cvrkode.dk';
    public const VERSION = '1.0.0';

    private string $adresse;

    /**
     * @param string $noegle       API-nøglen fra profilsiden.
     * @param string $adresse      Kun til prøver: en anden adresse end https://cvrkode.dk.
     * @param int    $sekunder     Hvor længe der højst ventes på et svar. cvrkode venter selv
     *                             op til 25 sekunder på registret, så sæt den ikke lavere end 30.
     * @param int    $forsoegVed429 Så mange gange prøves et kald igen, hvis grænsen på
     *                             10 kald i sekundet er nået. 0 slår det fra.
     */
    public function __construct(
        private readonly string $noegle,
        string $adresse = self::STANDARD_ADRESSE,
        private readonly int $sekunder = 30,
        private readonly int $forsoegVed429 = 1,
    ) {
        if (trim($noegle) === '' || preg_match('/\s/', $noegle)) {
            throw new InvalidArgumentException('API-nøglen er tom eller indeholder mellemrum.');
        }

        $skema = strtolower((string) parse_url($adresse, PHP_URL_SCHEME));
        $vaert = strtolower((string) parse_url($adresse, PHP_URL_HOST));
        $lokal = in_array($vaert, ['127.0.0.1', 'localhost', '::1'], true);
        if ($skema !== 'https' && !($skema === 'http' && $lokal)) {
            /* Nøglen sendes aldrig ukrypteret ud over nettet. */
            throw new InvalidArgumentException('Adressen skal begynde med https://.');
        }

        $this->adresse = rtrim($adresse, '/');
    }

    /* ------------------------------------------------------------------
       Kaldene
       ------------------------------------------------------------------ */

    /**
     * Prøv nøglen. Tæller ikke som et opslag.
     *
     * @return array{user_id: string}
     */
    public function testApiKey(): array
    {
        return $this->hent('/api/test/apikey', []);
    }

    /**
     * Slå en eller flere virksomheder op på CVR-nummer (højst 10).
     * Listen er tom, hvis registret ikke kender nummeret.
     *
     * @param string|int|array<int, string|int> $cvrNumre
     * @return list<array<string, mixed>>
     */
    public function virksomhed(string|int|array $cvrNumre): array
    {
        return $this->hent('/api/cvr/virksomhed', ['cvr_nummer' => self::numre($cvrNumre, 8, 'CVR-nummer')]);
    }

    /**
     * Søg virksomheder på navn. Alle ord skal passe. Højst 25 virksomheder.
     *
     * @return list<array<string, mixed>>
     */
    public function soegNavn(string $navn): array
    {
        $navn = trim($navn);
        if ($navn === '' || mb_strlen($navn) > 200) {
            throw new InvalidArgumentException('Navnet skal være 1–200 tegn.');
        }

        return $this->hent('/api/cvr/virksomhed', ['navn' => $navn]);
    }

    /**
     * Slå en eller flere produktionsenheder op på P-nummer (højst 10).
     *
     * @param string|int|array<int, string|int> $pNumre
     * @return list<array<string, mixed>>
     */
    public function produktionsenhed(string|int|array $pNumre): array
    {
        return $this->hent('/api/cvr/produktionsenhed', ['p_nummer' => self::numre($pNumre, 10, 'P-nummer')]);
    }

    /**
     * Find produktionsenheder på en adresse, fx «Nybrovej 410 2800».
     *
     * @return list<array<string, mixed>>
     */
    public function produktionsenhedPaaAdresse(string $adresse): array
    {
        $adresse = trim($adresse);
        if ($adresse === '') {
            throw new InvalidArgumentException('Adressen mangler.');
        }

        return $this->hent('/api/cvr/produktionsenhed', ['adresse' => $adresse]);
    }

    /**
     * Regnskaber for en virksomhed.
     *
     * @param string|null $dato    Fx «2024-06-30»: kun regnskaber, hvis periode indeholder datoen.
     * @param bool        $omgjort Også regnskaber, der senere er rettet.
     * @return list<array<string, mixed>>
     */
    public function regnskab(string|int $cvrNummer, ?string $dato = null, bool $omgjort = false): array
    {
        $felter = ['cvr_nummer' => self::numre($cvrNummer, 8, 'CVR-nummer', 1)];
        if ($dato !== null) {
            $felter['dato'] = self::dato($dato);
        }
        if ($omgjort) {
            $felter['omgjort'] = 'true';
        }

        return $this->hent('/api/cvr/regnskab', $felter);
    }

    /**
     * Virksomhedens legale ejere og videre op gennem ejere, der selv er virksomheder.
     *
     * @return list<array<string, mixed>>
     */
    public function ejere(string|int $cvrNummer): array
    {
        return $this->hent('/api/virksomhed/ejere', ['cvr_nummer' => self::numre($cvrNummer, 8, 'CVR-nummer', 1)]);
    }

    /**
     * De virksomheder, virksomheden ejer, og videre ned.
     *
     * @return list<array<string, mixed>>
     */
    public function datterselskaber(string|int $cvrNummer): array
    {
        return $this->hent('/api/virksomhed/datterselskaber', ['cvr_nummer' => self::numre($cvrNummer, 8, 'CVR-nummer', 1)]);
    }

    /**
     * Direktion, bestyrelse, stiftere, revisor m.fl.
     *
     * @param bool $kunAktive false giver også tidligere roller.
     * @return list<array<string, mixed>>
     */
    public function roller(string|int $cvrNummer, bool $kunAktive = true): array
    {
        $felter = ['cvr_nummer' => self::numre($cvrNummer, 8, 'CVR-nummer', 1)];
        if (!$kunAktive) {
            $felter['aktiv'] = 'false';
        }

        return $this->hent('/api/virksomhed/roller', $felter);
    }

    /**
     * Antal ansatte og årsværk pr. måned, kvartal og år, nyeste først.
     *
     * @return list<array<string, mixed>>
     */
    public function ansatte(string|int $cvrNummer): array
    {
        return $this->hent('/api/virksomhed/ansatte', ['cvr_nummer' => self::numre($cvrNummer, 8, 'CVR-nummer', 1)]);
    }

    /**
     * Søg efter målgrupper. Felterne er de samme som i dokumentationen, fx
     *
     *     $cvr->soeg(['hovedbranchekoder' => '620100', 'postnumre' => '8000,8200', 'reklamebeskyttet' => false]);
     *
     * Lister og sandhedsværdier må gerne gives som PHP-værdier.
     * Næste side: send 'pagination_token' fra forrige svar.
     *
     * Husk: virksomheder med reklamebeskyttet = true må ikke kontaktes med
     * henblik på direkte markedsføring.
     *
     * @param array<string, scalar|array<int, scalar>|null> $filter
     * @return array<string, mixed>
     */
    public function soeg(array $filter): array
    {
        $tilladte = [
            'hovedbranchekoder', 'bibranchekoder', 'virksomhedsformer', 'postnumre', 'kommunekoder',
            'stiftelsesdato_min', 'stiftelsesdato_max', 'reklamebeskyttet', 'kontaktoplysninger',
            'ansatte_min', 'ansatte_max', 'aarsvaerk_min', 'aarsvaerk_max', 'limit', 'pagination_token',
        ];

        $felter = [];
        foreach ($filter as $navn => $vaerdi) {
            if (!in_array($navn, $tilladte, true)) {
                throw new InvalidArgumentException('Ukendt felt i søgningen: ' . $navn);
            }
            if ($vaerdi === null) {
                continue;
            }
            if (is_array($vaerdi)) {
                $vaerdi = implode(',', array_map('strval', $vaerdi));
            } elseif (is_bool($vaerdi)) {
                $vaerdi = $vaerdi ? 'true' : 'false';
            }
            $felter[$navn] = (string) $vaerdi;
        }

        return $this->hent('/api/virksomhed/soeg', $felter);
    }

    /* ------------------------------------------------------------------
       Selve kaldet
       ------------------------------------------------------------------ */

    /**
     * @param array<string, string> $felter
     * @return array<mixed>
     */
    private function hent(string $sti, array $felter): array
    {
        $url = $this->adresse . $sti . ($felter === [] ? '' : '?' . http_build_query($felter, '', '&', PHP_QUERY_RFC3986));

        for ($forsoeg = 0; ; $forsoeg++) {
            [$status, $krop, $retryAfter] = $this->get($url);

            if ($status === 429 && $forsoeg < $this->forsoegVed429) {
                /* Grænsen er pr. sekund. Vent det, cvrkode beder om, dog højst 5 sekunder. */
                sleep(max(1, min(5, $retryAfter ?? 1)));
                continue;
            }

            break;
        }

        $data = json_decode($krop, true);

        if ($status >= 200 && $status < 300) {
            if (!is_array($data)) {
                throw new CvrkodeException('ugyldigt_svar', 'Svaret fra cvrkode kunne ikke læses.', $status);
            }
            return $data;
        }

        $fejlkode = is_array($data) && is_string($data['fejl'] ?? null) ? $data['fejl'] : 'ugyldigt_svar';
        $besked = is_array($data) && is_string($data['besked'] ?? null) ? $data['besked'] : 'cvrkode svarede ' . $status . '.';

        throw new CvrkodeException($fejlkode, $besked, $status, $status === 429 ? ($retryAfter ?? 1) : null);
    }

    /**
     * @return array{0: int, 1: string, 2: int|null}
     */
    private function get(string $url): array
    {
        $retryAfter = null;
        $c = curl_init($url);
        if ($c === false) {
            throw new CvrkodeException('forbindelse', 'cvrkode kunne ikke nås.');
        }

        curl_setopt_array($c, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPGET        => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT        => $this->sekunder,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER     => [
                'Authorization: Bearer ' . $this->noegle,
                'Accept: application/json',
            ],
            CURLOPT_USERAGENT      => 'cvrkode-php/' . self::VERSION,
            CURLOPT_HEADERFUNCTION => static function ($c, string $linje) use (&$retryAfter): int {
                if (preg_match('/^Retry-After:\s*(\d+)/i', $linje, $m)) {
                    $retryAfter = (int) $m[1];
                }
                return strlen($linje);
            },
        ]);

        $krop = curl_exec($c);
        $status = (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE);
        $fejl = curl_error($c);
        curl_close($c);

        if (!is_string($krop) || $status === 0) {
            throw new CvrkodeException('forbindelse', 'cvrkode kunne ikke nås' . ($fejl !== '' ? ': ' . $fejl : '.'));
        }

        return [$status, $krop, $retryAfter];
    }

    /* ------------------------------------------------------------------
       Kontrol af felterne, før noget sendes
       ------------------------------------------------------------------ */

    /**
     * @param string|int|array<int, string|int> $numre
     */
    private static function numre(string|int|array $numre, int $cifre, string $navn, int $hoejst = 10): string
    {
        $liste = is_array($numre) ? $numre : explode(',', (string) $numre);
        $ud = [];
        foreach ($liste as $n) {
            /* Mellemrum og «DK» foran er almindeligt, når et nummer er skrevet af et menneske. */
            $n = preg_replace('/^DK/i', '', preg_replace('/[\s.\-]/', '', (string) $n) ?? '') ?? '';
            if (!preg_match('/^\d{' . $cifre . '}$/', $n)) {
                throw new InvalidArgumentException($navn . ' skal være præcis ' . $cifre . ' cifre.');
            }
            $ud[] = $n;
        }
        if ($ud === [] || count($ud) > $hoejst) {
            throw new InvalidArgumentException('Send mellem 1 og ' . $hoejst . ' numre.');
        }

        return implode(',', array_unique($ud));
    }

    private static function dato(string $dato): string
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $dato);
        if ($d === false || $d->format('Y-m-d') !== $dato) {
            throw new InvalidArgumentException('Datoen skal skrives som ÅÅÅÅ-MM-DD.');
        }

        return $dato;
    }
}
