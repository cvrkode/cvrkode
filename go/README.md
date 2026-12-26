# cvrkode til Go

Klient til [cvrkode](https://cvrkode.dk) til Go — danske CVR-data i jeres eget system gennem en enkel API.

Virksomheder, produktionsenheder, regnskaber, ejere, datterselskaber, roller, ansatte og målgruppesøgning. Alle data i alle abonnementer. Kun standardbiblioteket.

```bash
go get github.com/cvrkode/cvrkode/go@v1.1.0
```

Kræver Go 1.21 eller nyere.

## Kom i gang

Opret en konto på [cvrkode.dk](https://cvrkode.dk/tilmeld.php), og lav en API-nøgle på profilsiden.

```go
import cvrkode "github.com/cvrkode/cvrkode/go"

cvr, err := cvrkode.New(os.Getenv("CVRKODE_NOEGLE"))
if err != nil {
	log.Fatal(err)
}

liste, err := cvr.Virksomhed(ctx, "36455071") // mellemrum og «DK» foran er i orden
if err != nil {
	log.Fatal(err)
}
if len(liste) == 0 {
	log.Fatal("Registret kender ikke nummeret.")
}

v := cvrkode.Kort(liste[0])
fmt.Println(v.Navn)       // Rishah ApS
fmt.Println(v.Adresse)    // Østerbrogade 226, 1. tv
fmt.Println(v.Postnummer) // 2100
fmt.Println(v.By)         // København Ø
fmt.Println(v.Aktiv)      // true, hvis virksomheden ikke er ophørt, under konkurs el.lign.
```

`Kort()` er en genvej til de felter, de fleste har brug for. Hele svaret står i `liste[0]` (`map[string]any`) i Erhvervsstyrelsens eget format.

## Alle kald

| Metode | Kald |
|---|---|
| `TestAPIKey(ctx)` | Prøv nøglen. Tæller ikke som et opslag. |
| `Virksomhed(ctx, cvr...)` | Op til 10 CVR-numre. |
| `SoegNavn(ctx, "Rishah")` | Alle ord skal passe. Højst 25. |
| `Produktionsenhed(ctx, p...)` | Op til 10 P-numre. |
| `ProduktionsenhedPaaAdresse(ctx, "Nybrovej 410 2800")` | Vejnavn, husnummer og postnummer. |
| `Regnskab(ctx, cvr, cvrkode.RegnskabValg{Dato, Omgjort})` | Regnskaber med dokumenter. |
| `Ejere(ctx, cvr)` | Legale ejere op gennem kæden, højst fem led. |
| `Datterselskaber(ctx, cvr)` | Ejede virksomheder ned gennem kæden. |
| `Roller(ctx, cvr, kunAktive)` | Direktion, bestyrelse, stiftere, revisor m.fl. |
| `Ansatte(ctx, cvr)` | Ansatte og årsværk pr. måned, kvartal og år. |
| `Soeg(ctx, cvrkode.Soegefilter{...})` | Målgruppesøgning. |

Felterne og svarene er beskrevet i [dokumentationen](https://cvrkode.dk/dokumentation.php).

### Målgruppesøgning

```go
f := cvrkode.Soegefilter{
	Hovedbranchekoder: []string{"620100", "620200"},
	Postnumre:         []string{"8000", "8200"},
	Reklamebeskyttet:  cvrkode.Bool(false),
	Limit:             100,
}
side, err := cvr.Soeg(ctx, f)
// Næste side:
f.PaginationToken = side.PaginationToken // tom, når der ikke er flere
```

**Reklamebeskyttelse:** Står `reklamebeskyttet` til `true`, har virksomheden frabedt sig henvendelser med henblik på direkte markedsføring. Det er ulovligt at se bort fra det.

## Fejl

Et kald, der ikke lykkes, giver `*cvrkode.Fejl` med en fast `Fejlkode`:

```go
var f *cvrkode.Fejl
switch {
case errors.As(err, &f) && f.Midlertidig():
	// for_mange_kald, registret_svarer_ikke, forbindelse eller intern_fejl: prøv igen om lidt
case errors.As(err, &f) && f.Fejlkode == "noegle_ugyldig":
	// nøglen er ukendt eller tilbagekaldt
case errors.Is(err, cvrkode.ErrUgyldigtInput):
	// fx et CVR-nummer, der ikke er 8 cifre — intet er sendt
}
```

Grænsen er 10 kald i sekundet pr. nøgle. Rammer klienten den, venter den selv og prøver én gang til (`cvrkode.MedForsoegVed429(0)` slår det fra). Klienten må deles mellem goroutiner.

## Sikkerhed

- Nøglen hører hjemme på jeres server.
- Klienten sender kun nøglen over https og følger aldrig en omdirigering.
- cvrkode gemmer ikke de numre, navne og adresser, I slår op — kun antallet af opslag.

## Prøver

Prøverne kører mod en falsk cvrkode, der følger dokumentationen: alle kald, alle fejlkoder, grænsen pr. sekund og et register, der ikke svarer. Den kræver kun Python 3.

```bash
python3 ../proeve/server.py 8090 &
go test ./...
```

## Ændringer

- **1.1.0** — Alle pakker ligger nu i ét arkiv, [cvrkode/cvrkode](https://github.com/cvrkode/cvrkode). Ingen ændringer i kaldene.
- **1.0.0** — Første udgave.

## Licens

MIT. Udgivet af Rishah ApS, CVR 36455071, under navnet cvrkode. Spørgsmål: support@cvrkode.dk.
