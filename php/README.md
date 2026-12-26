# cvrkode til PHP

PHP-klient til [cvrkode](https://cvrkode.dk) — danske CVR-data i jeres eget system gennem en enkel API.

Virksomheder, produktionsenheder, regnskaber, ejere, datterselskaber, roller, ansatte og målgruppesøgning. Alle data i alle abonnementer.

```bash
composer require cvrkode/cvrkode
```

Kræver PHP 8.1 eller nyere med `curl` og `json`.

## Kom i gang

Opret en konto på [cvrkode.dk](https://cvrkode.dk/tilmeld.php), og lav en API-nøgle på profilsiden.

```php
use Cvrkode\Client;
use Cvrkode\Virksomhed;

$cvr = new Client(getenv('CVRKODE_NOEGLE'));

$liste = $cvr->virksomhed('36455071');      // mellemrum og «DK» foran er i orden
if ($liste === []) {
    exit('Registret kender ikke nummeret.');
}

$v = Virksomhed::kort($liste[0]);
echo $v['navn'];          // Rishah ApS
echo $v['adresse'];       // Østerbrogade 226, 1. tv
echo $v['postnummer'];    // 2100
echo $v['by'];            // København Ø
var_dump($v['aktiv']);    // true, hvis virksomheden ikke er ophørt, under konkurs el.lign.
```

`Virksomhed::kort()` er en genvej til de felter, de fleste har brug for. Hele svaret står i `$liste[0]` i Erhvervsstyrelsens eget format.

## Alle kald

| Metode | Kald | Svar |
|---|---|---|
| `testApiKey()` | Prøv nøglen. Tæller ikke som et opslag. | `['user_id' => '42']` |
| `virksomhed($cvr)` | Op til 10 CVR-numre, som tekst, tal eller liste. | Liste af virksomheder |
| `soegNavn('Rishah')` | Alle ord skal passe. Højst 25. | Liste af virksomheder |
| `produktionsenhed($p)` | Op til 10 P-numre. | Liste af P-enheder |
| `produktionsenhedPaaAdresse('Nybrovej 410 2800')` | Vejnavn, husnummer og postnummer. | Liste af P-enheder |
| `regnskab($cvr, $dato = null, $omgjort = false)` | Regnskaber med dokumenter. | Liste af regnskaber |
| `ejere($cvr)` | Legale ejere op gennem kæden, højst fem led. | Liste |
| `datterselskaber($cvr)` | Ejede virksomheder ned gennem kæden. | Liste |
| `roller($cvr, $kunAktive = true)` | Direktion, bestyrelse, stiftere, revisor m.fl. | Liste pr. deltager |
| `ansatte($cvr)` | Ansatte og årsværk pr. måned, kvartal og år. | Liste |
| `soeg($filter)` | Målgruppesøgning. Se nedenfor. | `['virksomheder' => …, 'pagination_token' => …]` |

Felterne og svarene er beskrevet i [dokumentationen](https://cvrkode.dk/dokumentation.php).

### Målgruppesøgning

```php
$side = $cvr->soeg([
    'hovedbranchekoder' => ['620100', '620200'],
    'postnumre'         => [8000, 8200],
    'ansatte_min'       => 2,
    'reklamebeskyttet'  => false,
    'limit'             => 100,
]);

// Næste side:
$side = $cvr->soeg([... , 'pagination_token' => $side['pagination_token']]);
```

**Reklamebeskyttelse:** Står `reklamebeskyttet` til `true`, har virksomheden frabedt sig henvendelser med henblik på direkte markedsføring. Det er ulovligt at se bort fra det.

## Fejl

Går et kald galt, kastes `Cvrkode\CvrkodeException`. Læs den faste fejlkode med `getFejlkode()`:

```php
use Cvrkode\CvrkodeException;

try {
    $liste = $cvr->virksomhed($nummer);
} catch (CvrkodeException $e) {
    if ($e->erMidlertidig()) {
        // for_mange_kald, registret_svarer_ikke, forbindelse eller intern_fejl: prøv igen om lidt
    } elseif ($e->getFejlkode() === 'noegle_ugyldig') {
        // nøglen er ukendt eller tilbagekaldt
    }
}
```

Et forkert CVR-nummer (ikke 8 cifre) eller en adresse uden https afvises med `InvalidArgumentException`, før noget sendes.

Grænsen er 10 kald i sekundet pr. nøgle. Rammer klienten den, venter den selv og prøver én gang til. Det kan ændres i konstruktøren:

```php
$cvr = new Client($noegle, forsoegVed429: 0);   // ingen nye forsøg
```

## Sikkerhed

- Nøglen hører hjemme på jeres server. Send den aldrig ud til en browser eller en app.
- Klienten sender kun nøglen over https, og certifikatet kontrolleres altid.
- cvrkode gemmer ikke de numre, navne og adresser, I slår op — kun antallet af opslag.

## Prøver

Fra arkivets rod:

```bash
composer install
python3 proeve/server.py 8090 &
CVRKODE_TEST_NOEGLE=cvr_test_gyldig CVRKODE_TEST_ADRESSE=http://127.0.0.1:8090 vendor/bin/phpunit php/tests
```

Uden de to variabler kører kun prøverne, der ikke kalder API'et.

## Ændringer

- **1.1.0** — Alle pakker ligger nu i ét arkiv, [cvrkode/cvrkode](https://github.com/cvrkode/cvrkode). Ingen ændringer i kaldene.
- **1.0.0** — Første udgave.

## Licens

MIT. Udgivet af Rishah ApS, CVR 36455071, under navnet cvrkode. Spørgsmål: support@cvrkode.dk.
