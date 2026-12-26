# cvrkode

Klient til [cvrkode](https://cvrkode.dk) til Python — danske CVR-data i jeres eget system gennem en enkel API.

Virksomheder, produktionsenheder, regnskaber, ejere, datterselskaber, roller, ansatte og målgruppesøgning. Alle data i alle abonnementer. Ingen afhængigheder.

```bash
pip install cvrkode
```

Kræver Python 3.9 eller nyere.

## Kom i gang

Opret en konto på [cvrkode.dk](https://cvrkode.dk/tilmeld.php), og lav en API-nøgle på profilsiden.

```python
import os
from cvrkode import Client, kort

cvr = Client(os.environ["CVRKODE_NOEGLE"])

liste = cvr.virksomhed("36455071")      # mellemrum og «DK» foran er i orden
if not liste:
    raise SystemExit("Registret kender ikke nummeret.")

v = kort(liste[0])
print(v["navn"])        # Rishah ApS
print(v["adresse"])     # Østerbrogade 226, 1. tv
print(v["postnummer"])  # 2100
print(v["by"])          # København Ø
print(v["aktiv"])       # True, hvis virksomheden ikke er ophørt, under konkurs el.lign.
```

`kort()` er en genvej til de felter, de fleste har brug for. Hele svaret står i `liste[0]` i Erhvervsstyrelsens eget format.

## Alle kald

| Metode | Kald |
|---|---|
| `test_api_key()` | Prøv nøglen. Tæller ikke som et opslag. |
| `virksomhed(cvr)` | Op til 10 CVR-numre, som tekst, tal eller liste. |
| `soeg_navn("Rishah")` | Alle ord skal passe. Højst 25. |
| `produktionsenhed(p)` | Op til 10 P-numre. |
| `produktionsenhed_paa_adresse("Nybrovej 410 2800")` | Vejnavn, husnummer og postnummer. |
| `regnskab(cvr, dato=None, omgjort=False)` | Regnskaber med dokumenter. |
| `ejere(cvr)` | Legale ejere op gennem kæden, højst fem led. |
| `datterselskaber(cvr)` | Ejede virksomheder ned gennem kæden. |
| `roller(cvr, kun_aktive=True)` | Direktion, bestyrelse, stiftere, revisor m.fl. |
| `ansatte(cvr)` | Ansatte og årsværk pr. måned, kvartal og år. |
| `soeg(**filter)` | Målgruppesøgning. |

Felterne og svarene er beskrevet i [dokumentationen](https://cvrkode.dk/dokumentation.php).

### Målgruppesøgning

```python
side = cvr.soeg(hovedbranchekoder=["620100", "620200"], postnumre=[8000, 8200],
                reklamebeskyttet=False, limit=100)
# Næste side:
side = cvr.soeg(hovedbranchekoder=["620100", "620200"], pagination_token=side["pagination_token"])
```

**Reklamebeskyttelse:** Står `reklamebeskyttet` til `True`, har virksomheden frabedt sig henvendelser med henblik på direkte markedsføring. Det er ulovligt at se bort fra det.

## Fejl

Et kald, der ikke lykkes, kaster `CvrkodeFejl` med en fast `fejlkode`:

```python
from cvrkode import CvrkodeFejl

try:
    cvr.virksomhed(nummer)
except CvrkodeFejl as e:
    if e.er_midlertidig:
        ...  # for_mange_kald, registret_svarer_ikke, forbindelse eller intern_fejl: prøv igen om lidt
    elif e.fejlkode == "noegle_ugyldig":
        ...  # nøglen er ukendt eller tilbagekaldt
```

Et forkert CVR-nummer (ikke 8 cifre) eller en adresse uden https giver `ValueError`, før noget sendes.

Grænsen er 10 kald i sekundet pr. nøgle. Rammer klienten den, venter den selv og prøver én gang til (`forsoeg_ved_429=0` slår det fra).

## Sikkerhed

- Nøglen hører hjemme på jeres server.
- Klienten sender kun nøglen over https, kontrollerer altid certifikatet og følger aldrig en omdirigering.
- cvrkode gemmer ikke de numre, navne og adresser, I slår op — kun antallet af opslag.

## Prøver

Prøverne kører mod en falsk cvrkode, der følger dokumentationen: alle kald, alle fejlkoder, grænsen pr. sekund og et register, der ikke svarer. Den kræver kun Python 3.

```bash
python3 ../proeve/server.py 8090 &
PYTHONPATH=src python3 -m unittest -v tests/test_klient.py
```

## Ændringer

- **1.1.0** — Alle pakker ligger nu i ét arkiv, [cvrkode/cvrkode](https://github.com/cvrkode/cvrkode). Ingen ændringer i kaldene.
- **1.0.0** — Første udgave.

## Licens

MIT. Udgivet af Rishah ApS, CVR 36455071, under navnet cvrkode. Spørgsmål: support@cvrkode.dk.
