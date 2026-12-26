package dk.cvrkode;

import java.io.IOException;
import java.net.URI;
import java.net.URLEncoder;
import java.net.http.HttpClient;
import java.net.http.HttpRequest;
import java.net.http.HttpResponse;
import java.nio.charset.StandardCharsets;
import java.time.Duration;
import java.time.LocalDate;
import java.time.format.DateTimeParseException;
import java.util.ArrayList;
import java.util.Arrays;
import java.util.Collection;
import java.util.HashSet;
import java.util.LinkedHashMap;
import java.util.LinkedHashSet;
import java.util.List;
import java.util.Locale;
import java.util.Map;
import java.util.Set;
import java.util.StringJoiner;

/**
 * Klient til cvrkode — danske CVR-data gennem en enkel API. Ingen afhængigheder, Java 11 eller nyere.
 *
 * <pre>{@code
 * Cvrkode cvr = new Cvrkode(System.getenv("CVRKODE_NOEGLE"));
 * List<Map<String, Object>> liste = cvr.virksomhed("36455071");
 * System.out.println(Virksomhedskort.af(liste.get(0)).navn);
 * }</pre>
 *
 * <p>Svarene er i Erhvervsstyrelsens eget format som {@code Map}, {@code List}, {@code String},
 * {@code Long}, {@code Double} og {@code Boolean}. Nøglen hører hjemme på serveren.
 * Klienten må deles mellem tråde.
 */
public final class Cvrkode {
    public static final String VERSION = "1.1.0";
    public static final String STANDARD_ADRESSE = "https://cvrkode.dk";

    private static final Set<String> SOEGEFELTER = new HashSet<>(Arrays.asList(
            "hovedbranchekoder", "bibranchekoder", "virksomhedsformer", "postnumre", "kommunekoder",
            "stiftelsesdato_min", "stiftelsesdato_max", "reklamebeskyttet", "kontaktoplysninger",
            "ansatte_min", "ansatte_max", "aarsvaerk_min", "aarsvaerk_max", "limit", "pagination_token"));

    private final String noegle;
    private final String adresse;
    private final Duration timeout;
    private final int forsoegVed429;
    private final HttpClient http;

    /** Klient med nøglen fra profilsiden på cvrkode.dk. */
    public Cvrkode(String noegle) {
        this(noegle, STANDARD_ADRESSE, Duration.ofSeconds(30), 1);
    }

    /**
     * @param noegle        API-nøglen.
     * @param adresse       Kun til prøver: en anden adresse end https://cvrkode.dk.
     * @param timeout       Hvor længe der højst ventes på et svar.
     * @param forsoegVed429 Så mange gange prøves et kald igen ved for_mange_kald. 0 slår det fra.
     */
    public Cvrkode(String noegle, String adresse, Duration timeout, int forsoegVed429) {
        if (noegle == null || noegle.trim().isEmpty() || noegle.matches(".*\\s.*")) {
            throw new IllegalArgumentException("API-nøglen er tom eller indeholder mellemrum.");
        }
        URI u;
        try {
            u = URI.create(adresse);
        } catch (IllegalArgumentException e) {
            throw new IllegalArgumentException("Adressen er ikke gyldig.");
        }
        String h = u.getHost() == null ? "" : u.getHost();
        boolean lokal = h.equals("127.0.0.1") || h.equals("localhost") || h.equals("[::1]");
        if (!"https".equals(u.getScheme()) && !("http".equals(u.getScheme()) && lokal)) {
            // Nøglen sendes aldrig ukrypteret ud over nettet.
            throw new IllegalArgumentException("Adressen skal begynde med https://.");
        }
        this.noegle = noegle;
        this.adresse = adresse.replaceAll("/+$", "");
        this.timeout = timeout;
        this.forsoegVed429 = forsoegVed429;
        // Følger aldrig en omdirigering: nøglen må ikke sendes videre til en anden adresse.
        this.http = HttpClient.newBuilder().followRedirects(HttpClient.Redirect.NEVER)
                .connectTimeout(Duration.ofSeconds(10)).build();
    }

    @Override
    public String toString() {
        return "Cvrkode[" + adresse + "]"; // nøglen må aldrig stå i en log
    }

    /** Prøv nøglen. Tæller ikke som et opslag. */
    public Map<String, Object> testApiKey() {
        return objekt(hent("/api/test/apikey", new LinkedHashMap<>()));
    }

    /** En eller flere virksomheder på CVR-nummer (højst 10). Tom liste, hvis registret ikke kender nummeret. */
    public List<Map<String, Object>> virksomhed(String... cvrNumre) {
        return liste(hent("/api/cvr/virksomhed", felter("cvr_nummer", numre(cvrNumre, 8, "CVR-nummer", 10))));
    }

    /** Søg på navn. Alle ord skal passe. Højst 25. */
    public List<Map<String, Object>> soegNavn(String navn) {
        String n = navn == null ? "" : navn.trim();
        if (n.isEmpty() || n.codePointCount(0, n.length()) > 200) {
            throw new IllegalArgumentException("Navnet skal være 1–200 tegn.");
        }
        return liste(hent("/api/cvr/virksomhed", felter("navn", n)));
    }

    /** En eller flere produktionsenheder på P-nummer (højst 10). */
    public List<Map<String, Object>> produktionsenhed(String... pNumre) {
        return liste(hent("/api/cvr/produktionsenhed", felter("p_nummer", numre(pNumre, 10, "P-nummer", 10))));
    }

    /** Produktionsenheder på en adresse, fx «Nybrovej 410 2800». */
    public List<Map<String, Object>> produktionsenhedPaaAdresse(String adresse) {
        String a = adresse == null ? "" : adresse.trim();
        if (a.isEmpty()) {
            throw new IllegalArgumentException("Adressen mangler.");
        }
        return liste(hent("/api/cvr/produktionsenhed", felter("adresse", a)));
    }

    /** Det gældende regnskab for hver periode, nyeste først. */
    public List<Map<String, Object>> regnskab(String cvrNummer) {
        return regnskab(cvrNummer, null, false);
    }

    /**
     * @param dato    ÅÅÅÅ-MM-DD: kun regnskaber, hvis periode indeholder datoen. Null for alle.
     * @param omgjort også regnskaber, der senere er rettet.
     */
    public List<Map<String, Object>> regnskab(String cvrNummer, String dato, boolean omgjort) {
        Map<String, String> f = felter("cvr_nummer", numre(new String[] {cvrNummer}, 8, "CVR-nummer", 1));
        if (dato != null) {
            try {
                if (!LocalDate.parse(dato).toString().equals(dato)) {
                    throw new DateTimeParseException("", dato, 0);
                }
            } catch (DateTimeParseException e) {
                throw new IllegalArgumentException("Datoen skal skrives som ÅÅÅÅ-MM-DD.");
            }
            f.put("dato", dato);
        }
        if (omgjort) {
            f.put("omgjort", "true");
        }
        return liste(hent("/api/cvr/regnskab", f));
    }

    /** Legale ejere og videre op gennem ejere, der selv er virksomheder. */
    public List<Map<String, Object>> ejere(String cvrNummer) {
        return etNummer("/api/virksomhed/ejere", cvrNummer);
    }

    /** De virksomheder, virksomheden ejer, og videre ned. */
    public List<Map<String, Object>> datterselskaber(String cvrNummer) {
        return etNummer("/api/virksomhed/datterselskaber", cvrNummer);
    }

    /** Direktion, bestyrelse m.fl., kun dem, der gælder nu. */
    public List<Map<String, Object>> roller(String cvrNummer) {
        return roller(cvrNummer, true);
    }

    /** {@code kunAktive = false} giver også tidligere roller. */
    public List<Map<String, Object>> roller(String cvrNummer, boolean kunAktive) {
        Map<String, String> f = felter("cvr_nummer", numre(new String[] {cvrNummer}, 8, "CVR-nummer", 1));
        if (!kunAktive) {
            f.put("aktiv", "false");
        }
        return liste(hent("/api/virksomhed/roller", f));
    }

    /** Ansatte og årsværk pr. måned, kvartal og år, nyeste først. */
    public List<Map<String, Object>> ansatte(String cvrNummer) {
        return etNummer("/api/virksomhed/ansatte", cvrNummer);
    }

    /**
     * Målgruppesøgning. Lister må gives som {@code Collection}, sandhedsværdier som {@code Boolean}.
     * Svaret har {@code pagination_token} og {@code virksomheder}.
     *
     * <p>Husk: virksomheder med reklamebeskyttet = true må ikke kontaktes med henblik på direkte markedsføring.
     */
    public Map<String, Object> soeg(Map<String, ?> filter) {
        Map<String, String> f = new LinkedHashMap<>();
        for (Map.Entry<String, ?> e : filter.entrySet()) {
            if (!SOEGEFELTER.contains(e.getKey())) {
                throw new IllegalArgumentException("Ukendt felt i søgningen: " + e.getKey());
            }
            Object v = e.getValue();
            if (v == null) {
                continue;
            }
            if (v instanceof Collection) {
                StringJoiner j = new StringJoiner(",");
                for (Object x : (Collection<?>) v) {
                    j.add(String.valueOf(x));
                }
                f.put(e.getKey(), j.toString());
            } else {
                f.put(e.getKey(), String.valueOf(v));
            }
        }
        return objekt(hent("/api/virksomhed/soeg", f));
    }

    /* ------------------------------------------------------------------ */

    private List<Map<String, Object>> etNummer(String sti, String cvrNummer) {
        return liste(hent(sti, felter("cvr_nummer", numre(new String[] {cvrNummer}, 8, "CVR-nummer", 1))));
    }

    private static Map<String, String> felter(String k, String v) {
        Map<String, String> m = new LinkedHashMap<>();
        m.put(k, v);
        return m;
    }

    @SuppressWarnings("unchecked")
    private static Map<String, Object> objekt(Object o) {
        if (!(o instanceof Map)) {
            throw new CvrkodeException("ugyldigt_svar", "Svaret fra cvrkode havde ikke den ventede form.", 200, null);
        }
        return (Map<String, Object>) o;
    }

    @SuppressWarnings("unchecked")
    private static List<Map<String, Object>> liste(Object o) {
        if (!(o instanceof List)) {
            throw new CvrkodeException("ugyldigt_svar", "Svaret fra cvrkode havde ikke den ventede form.", 200, null);
        }
        return (List<Map<String, Object>>) o;
    }

    private Object hent(String sti, Map<String, String> felter) {
        StringJoiner q = new StringJoiner("&");
        for (Map.Entry<String, String> e : felter.entrySet()) {
            q.add(enc(e.getKey()) + "=" + enc(e.getValue()));
        }
        URI uri = URI.create(adresse + sti + (felter.isEmpty() ? "" : "?" + q));
        HttpRequest req = HttpRequest.newBuilder(uri).GET().timeout(timeout)
                .header("Authorization", "Bearer " + noegle)
                .header("Accept", "application/json")
                .header("User-Agent", "cvrkode-java/" + VERSION)
                .build();

        HttpResponse<String> svar;
        Integer retryAfter;
        for (int forsoeg = 0; ; forsoeg++) {
            try {
                svar = http.send(req, HttpResponse.BodyHandlers.ofString(StandardCharsets.UTF_8));
            } catch (IOException e) {
                throw new CvrkodeException("forbindelse", "cvrkode kunne ikke nås: " + e, 0, null);
            } catch (InterruptedException e) {
                Thread.currentThread().interrupt();
                throw new CvrkodeException("forbindelse", "Kaldet blev afbrudt.", 0, null);
            }
            retryAfter = svar.headers().firstValue("Retry-After").filter(s -> s.matches("\\d+"))
                    .map(Integer::valueOf).orElse(null);
            if (svar.statusCode() == 429 && forsoeg < forsoegVed429) {
                int vent = Math.max(1, Math.min(5, retryAfter == null ? 1 : retryAfter));
                try {
                    Thread.sleep(vent * 1000L);
                } catch (InterruptedException e) {
                    Thread.currentThread().interrupt();
                    throw new CvrkodeException("forbindelse", "Kaldet blev afbrudt.", 0, null);
                }
                continue;
            }
            break;
        }

        int status = svar.statusCode();
        Object data;
        try {
            data = Json.parse(svar.body());
        } catch (RuntimeException e) {
            data = null;
        }

        if (status >= 200 && status < 300) {
            if (!(data instanceof Map) && !(data instanceof List)) {
                throw new CvrkodeException("ugyldigt_svar", "Svaret fra cvrkode kunne ikke læses.", status, null);
            }
            return data;
        }

        Map<?, ?> d = data instanceof Map ? (Map<?, ?>) data : new LinkedHashMap<>();
        Object fejl = d.get("fejl");
        Object besked = d.get("besked");
        throw new CvrkodeException(
                fejl instanceof String ? (String) fejl : "ugyldigt_svar",
                besked instanceof String ? (String) besked : "cvrkode svarede " + status + ".",
                status,
                status == 429 ? (retryAfter == null ? 1 : retryAfter) : null);
    }

    private static String enc(String s) {
        return URLEncoder.encode(s, StandardCharsets.UTF_8).replace("+", "%20");
    }

    private static String numre(String[] ind, int cifre, String navn, int hoejst) {
        List<String> liste = new ArrayList<>();
        for (String s : ind == null ? new String[0] : ind) {
            liste.addAll(Arrays.asList((s == null ? "" : s).split(",", -1)));
        }
        Set<String> ud = new LinkedHashSet<>();
        for (String raa : liste) {
            // Mellemrum, punktum, bindestreg og «DK» foran er almindeligt, når et menneske har skrevet nummeret.
            String n = raa.replaceAll("[\\s.\\-]", "");
            if (n.toUpperCase(Locale.ROOT).startsWith("DK")) {
                n = n.substring(2);
            }
            if (!n.matches("\\d{" + cifre + "}")) {
                throw new IllegalArgumentException(navn + " skal være præcis " + cifre + " cifre.");
            }
            ud.add(n);
        }
        if (ud.isEmpty() || liste.size() > hoejst) {
            throw new IllegalArgumentException("Send mellem 1 og " + hoejst + " numre.");
        }
        return String.join(",", ud);
    }
}
