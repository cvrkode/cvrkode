package dk.cvrkode;

import java.io.InputStream;
import java.net.URI;
import java.nio.charset.StandardCharsets;
import java.time.Duration;
import java.util.Arrays;
import java.util.Collections;
import java.util.LinkedHashMap;
import java.util.List;
import java.util.Map;

/**
 * Prøver mod prøveserveren (proeve/server.py på port 8090). Kræver ingen testbibliotek:
 * {@code java -cp ... dk.cvrkode.Proever}. Slutkode 0 betyder, at alle prøver bestod.
 */
public final class Proever {
    private static final String ADR = "http://127.0.0.1:8090";
    private static int fejl = 0;
    private static int i = 0;

    interface Proeve {
        void koer() throws Exception;
    }

    private static void proev(String navn, Proeve p) {
        i++;
        try {
            p.koer();
            System.out.println("OK   " + navn);
        } catch (Throwable t) {
            fejl++;
            System.out.println("FEJL " + navn + ": " + t);
        }
    }

    private static void sand(boolean b, String hvad) {
        if (!b) {
            throw new AssertionError(hvad);
        }
    }

    @SuppressWarnings("unchecked")
    private static Map<String, Object> sidste() throws Exception {
        try (InputStream in = URI.create(ADR + "/_sidste").toURL().openStream()) {
            return (Map<String, Object>) Json.parse(new String(in.readAllBytes(), StandardCharsets.UTF_8));
        }
    }

    @SuppressWarnings("unchecked")
    private static Map<String, Object> felter() throws Exception {
        return (Map<String, Object>) sidste().get("felter");
    }

    @SuppressWarnings("unchecked")
    private static long antal() throws Exception {
        try (InputStream in = URI.create(ADR + "/_antal").toURL().openStream()) {
            return (Long) ((Map<String, Object>) Json.parse(new String(in.readAllBytes(), StandardCharsets.UTF_8))).get("antal");
        }
    }

    private static CvrkodeException fanger(Proeve p) throws Exception {
        try {
            p.koer();
        } catch (CvrkodeException e) {
            return e;
        }
        throw new AssertionError("Der skulle være kastet CvrkodeException.");
    }

    private static Cvrkode klient(String noegle, int forsoeg) {
        return new Cvrkode(noegle, ADR, Duration.ofSeconds(10), forsoeg);
    }

    public static void main(String[] args) {
        Cvrkode cvr = klient("cvr_test_gyldig", 1);

        proev("nøglen virker", () -> {
            sand("42".equals(cvr.testApiKey().get("user_id")), "user_id");
            Map<String, Object> s = sidste();
            sand("application/json".equals(s.get("accept")), "accept");
            sand(((String) s.get("agent")).startsWith("cvrkode-java/"), "agent");
        });

        proev("virksomhed og kort", () -> {
            List<Map<String, Object>> l = cvr.virksomhed("DK 3645 5071");
            sand("36455071".equals(felter().get("cvr_nummer")), "nummer sendt");
            Virksomhedskort k = Virksomhedskort.af(l.get(0));
            sand(k.navn.equals("Rishah ApS"), k.navn);
            sand(k.adresse.equals("Østerbrogade 226, 1. tv"), k.adresse);
            sand(k.postnummer.equals("2100") && k.by.equals("København Ø") && k.kommune.equals("KØBENHAVN"), "by");
            sand(k.aktiv && !k.reklamebeskyttet && k.cvrNummer.equals("36455071"), "aktiv");
        });

        proev("ukendt giver tom liste", () -> sand(cvr.virksomhed("12345678").isEmpty(), "tom"));

        proev("ulovligt sendes aldrig", () -> {
            long foer = antal();
            String[] elleve = new String[11];
            Arrays.fill(elleve, "36455071");
            for (Proeve p : Arrays.<Proeve>asList(
                    () -> cvr.virksomhed("1234"),
                    () -> cvr.virksomhed(elleve),
                    () -> cvr.soeg(Collections.singletonMap("branche", "620100")),
                    () -> cvr.regnskab("36455071", "2024-02-30", false))) {
                try {
                    p.koer();
                    throw new AssertionError("ingen fejl");
                } catch (IllegalArgumentException forventet) {
                    // rigtigt
                }
            }
            sand(antal() == foer, "der blev sendt noget");
        });

        proev("forkert nøgle", () -> {
            CvrkodeException e = fanger(() -> klient("cvr_forkert", 1).testApiKey());
            sand(e.getFejlkode().equals("noegle_ugyldig") && e.getHttpStatus() == 401 && !e.erMidlertidig(), e.getFejlkode());
        });

        proev("ubekræftet mail", () -> {
            CvrkodeException e = fanger(() -> klient("cvr_test_mail", 1).testApiKey());
            sand(e.getFejlkode().equals("email_ubekraeftet") && e.getHttpStatus() == 403, e.getFejlkode());
        });

        proev("429: venter og prøver igen", () -> sand("42".equals(klient("cvr_test_travl", 1).testApiKey().get("user_id")), "svar"));

        proev("429 uden genforsøg", () -> {
            Cvrkode travl = klient("cvr_test_travl", 0);
            CvrkodeException e = null;
            for (int n = 0; n < 2 && e == null; n++) {
                try {
                    travl.testApiKey();
                } catch (CvrkodeException x) {
                    e = x;
                }
            }
            sand(e != null && e.getFejlkode().equals("for_mange_kald") && e.getRetryAfter() == 1 && e.erMidlertidig(), "429");
        });

        proev("registret svarer ikke", () -> {
            CvrkodeException e = fanger(() -> cvr.virksomhed("99999999"));
            sand(e.getFejlkode().equals("registret_svarer_ikke") && e.getHttpStatus() == 503 && e.erMidlertidig(), e.getFejlkode());
        });

        proev("søgning", () -> {
            Map<String, Object> f = new LinkedHashMap<>();
            f.put("hovedbranchekoder", Arrays.asList("620100", 620200));
            f.put("reklamebeskyttet", false);
            f.put("limit", 5);
            f.put("pagination_token", null);
            Map<String, Object> r = cvr.soeg(f);
            sand(((List<?>) r.get("virksomheder")).size() == 1, "antal");
            Map<String, Object> forventet = new LinkedHashMap<>();
            forventet.put("hovedbranchekoder", "620100,620200");
            forventet.put("reklamebeskyttet", "false");
            forventet.put("limit", "5");
            sand(felter().equals(forventet), String.valueOf(felter()));
        });

        proev("øvrige kald", () -> {
            cvr.regnskab("36455071", "2024-06-30", true);
            Map<String, Object> f = felter();
            sand(f.get("dato").equals("2024-06-30") && f.get("omgjort").equals("true") && f.size() == 3, String.valueOf(f));
            cvr.roller("36455071", false);
            sand("false".equals(felter().get("aktiv")), "aktiv");
            cvr.ejere("36455071");
            sand(sidste().get("sti").equals("/api/virksomhed/ejere"), "ejere");
            cvr.datterselskaber("36455071");
            sand(sidste().get("sti").equals("/api/virksomhed/datterselskaber"), "datter");
            cvr.ansatte("36455071");
            sand(sidste().get("sti").equals("/api/virksomhed/ansatte"), "ansatte");
            sand(cvr.produktionsenhed("1004862579", "1004862580").size() == 2, "p");
            sand(cvr.produktionsenhedPaaAdresse("Nybrovej 410 2800").size() == 1, "adresse");
            sand("Nybrovej 410 2800".equals(felter().get("adresse")), "adresse sendt");
            sand(cvr.soegNavn("Rishah").size() == 1, "navn");
        });

        proev("https og tom nøgle", () -> {
            for (Proeve p : Arrays.<Proeve>asList(
                    () -> new Cvrkode("cvr_x", "http://cvrkode.dk", Duration.ofSeconds(1), 1),
                    () -> new Cvrkode(" "))) {
                try {
                    p.koer();
                    throw new AssertionError("ingen fejl");
                } catch (IllegalArgumentException forventet) {
                    // rigtigt
                }
            }
            sand(!cvr.toString().contains("cvr_test_gyldig"), "nøgle i toString");
        });

        proev("ingen server", () -> {
            CvrkodeException e = fanger(() -> new Cvrkode("cvr_x", "http://127.0.0.1:1", Duration.ofSeconds(3), 1).testApiKey());
            sand(e.getFejlkode().equals("forbindelse") && e.erMidlertidig(), e.getFejlkode());
        });

        proev("kort: grænsetilfælde", () -> {
            Map<String, Object> ophoert = (Map<String, Object>) Json.parse(
                    "{\"virksomhedMetadata\":{\"sammensatStatus\":\"OPHØRT\"},\"livsforloeb\":[{\"periode\":{\"gyldigTil\":null}}]}");
            Map<String, Object> lukket = (Map<String, Object>) Json.parse(
                    "{\"livsforloeb\":[{\"periode\":{\"gyldigTil\":\"2020-01-01\"}}]}");
            sand(!Virksomhedskort.af(ophoert).aktiv && !Virksomhedskort.af(lukket).aktiv
                    && !Virksomhedskort.af(new LinkedHashMap<>()).aktiv, "aktiv");
            Map<String, Object> a = (Map<String, Object>) Json.parse(
                    "{\"vejnavn\":\"Vej\",\"husnummerFra\":2,\"bogstavFra\":\"A\",\"husnummerTil\":4}");
            sand(Virksomhedskort.adresselinje(a).equals("Vej 2A-4"), Virksomhedskort.adresselinje(a));
            sand(Virksomhedskort.adresselinje((Map<String, Object>) Json.parse("{\"fritekst\":\"Matr. 7b\"}")).equals("Matr. 7b"), "fritekst");
            sand("æ\"\n".equals(Json.parse("\"\\u00e6\\\"\\n\"")), "json-escape");
        });

        System.out.println(i + " prøver, " + fejl + " fejl");
        System.exit(fejl == 0 ? 0 : 1);
    }
}
