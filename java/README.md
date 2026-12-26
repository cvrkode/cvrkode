# cvrkode til Java

Klient til [cvrkode](https://cvrkode.dk) til Java — danske CVR-data i jeres eget system gennem en enkel API.

Virksomheder, produktionsenheder, regnskaber, ejere, datterselskaber, roller, ansatte og målgruppesøgning. Alle data i alle abonnementer. Ingen afhængigheder.

Pakken hentes gennem [JitPack](https://jitpack.io/#cvrkode/cvrkode), som bygger den direkte fra koden her på GitHub.

Maven:

```xml
<repositories>
  <repository>
    <id>jitpack.io</id>
    <url>https://jitpack.io</url>
  </repository>
</repositories>

<dependency>
  <groupId>com.github.cvrkode</groupId>
  <artifactId>cvrkode</artifactId>
  <version>v1.1.0</version>
</dependency>
```

Gradle:

```groovy
repositories { maven { url 'https://jitpack.io' } }
dependencies { implementation 'com.github.cvrkode:cvrkode:v1.1.0' }
```

Kræver Java 11 eller nyere.

## Kom i gang

Opret en konto på [cvrkode.dk](https://cvrkode.dk/tilmeld.php), og lav en API-nøgle på profilsiden.

```java
import dk.cvrkode.Cvrkode;
import dk.cvrkode.Virksomhedskort;

Cvrkode cvr = new Cvrkode(System.getenv("CVRKODE_NOEGLE"));

List<Map<String, Object>> liste = cvr.virksomhed("36455071"); // mellemrum og «DK» foran er i orden
if (liste.isEmpty()) {
    throw new IllegalStateException("Registret kender ikke nummeret.");
}

Virksomhedskort v = Virksomhedskort.af(liste.get(0));
System.out.println(v.navn);        // Rishah ApS
System.out.println(v.adresse);     // Østerbrogade 226, 1. tv
System.out.println(v.postnummer);  // 2100
System.out.println(v.by);          // København Ø
System.out.println(v.aktiv);       // true, hvis virksomheden ikke er ophørt, under konkurs el.lign.
```

`Virksomhedskort.af()` er en genvej til de felter, de fleste har brug for. Hele svaret står i `liste.get(0)` i Erhvervsstyrelsens eget format som `Map`, `List`, `String`, `Long`, `Double` og `Boolean`.

## Alle kald

| Metode | Kald |
|---|---|
| `testApiKey()` | Prøv nøglen. Tæller ikke som et opslag. |
| `virksomhed(cvr...)` | Op til 10 CVR-numre. |
| `soegNavn("Rishah")` | Alle ord skal passe. Højst 25. |
| `produktionsenhed(p...)` | Op til 10 P-numre. |
| `produktionsenhedPaaAdresse("Nybrovej 410 2800")` | Vejnavn, husnummer og postnummer. |
| `regnskab(cvr)`, `regnskab(cvr, dato, omgjort)` | Regnskaber med dokumenter. |
| `ejere(cvr)` | Legale ejere op gennem kæden, højst fem led. |
| `datterselskaber(cvr)` | Ejede virksomheder ned gennem kæden. |
| `roller(cvr)`, `roller(cvr, kunAktive)` | Direktion, bestyrelse, stiftere, revisor m.fl. |
| `ansatte(cvr)` | Ansatte og årsværk pr. måned, kvartal og år. |
| `soeg(filter)` | Målgruppesøgning. |

Felterne og svarene er beskrevet i [dokumentationen](https://cvrkode.dk/dokumentation.php).

### Målgruppesøgning

```java
Map<String, Object> filter = new HashMap<>();
filter.put("hovedbranchekoder", List.of("620100", "620200"));
filter.put("postnumre", List.of(8000, 8200));
filter.put("reklamebeskyttet", false);
Map<String, Object> side = cvr.soeg(filter);
// Næste side:
filter.put("pagination_token", side.get("pagination_token"));
```

**Reklamebeskyttelse:** Står `reklamebeskyttet` til `true`, har virksomheden frabedt sig henvendelser med henblik på direkte markedsføring. Det er ulovligt at se bort fra det.

## Fejl

Et kald, der ikke lykkes, kaster `CvrkodeException` med en fast fejlkode:

```java
try {
    cvr.virksomhed(nummer);
} catch (CvrkodeException e) {
    if (e.erMidlertidig()) {
        // for_mange_kald, registret_svarer_ikke, forbindelse eller intern_fejl: prøv igen om lidt
    } else if (e.getFejlkode().equals("noegle_ugyldig")) {
        // nøglen er ukendt eller tilbagekaldt
    }
}
```

Et forkert CVR-nummer (ikke 8 cifre) eller en adresse uden https giver `IllegalArgumentException`, før noget sendes.

Grænsen er 10 kald i sekundet pr. nøgle. Rammer klienten den, venter den selv og prøver én gang til. Klienten må deles mellem tråde.

## Sikkerhed

- Nøglen hører hjemme på jeres server.
- Klienten sender kun nøglen over https og følger aldrig en omdirigering.
- cvrkode gemmer ikke de numre, navne og adresser, I slår op — kun antallet af opslag.

## Prøver

Prøverne kører mod en falsk cvrkode, der følger dokumentationen: alle kald, alle fejlkoder, grænsen pr. sekund og et register, der ikke svarer. Den kræver kun Python 3.

```bash
python3 ../proeve/server.py 8090 &
javac -d build/main $(find src/main -name "*.java")
javac -cp build/main -d build/test src/test/java/dk/cvrkode/Proever.java
java -cp build/main:build/test dk.cvrkode.Proever
```

## Ændringer

- **1.1.0** — Alle pakker ligger nu i ét arkiv, [cvrkode/cvrkode](https://github.com/cvrkode/cvrkode). JitPack-navnet er nu com.github.cvrkode:cvrkode. Ingen ændringer i kaldene.
- **1.0.1** — Kan nu bygges af JitPack. Ingen ændringer i kaldene.
- **1.0.0** — Første udgave (kunne ikke hentes gennem JitPack).

## Licens

MIT. Udgivet af Rishah ApS, CVR 36455071, under navnet cvrkode. Spørgsmål: support@cvrkode.dk.
