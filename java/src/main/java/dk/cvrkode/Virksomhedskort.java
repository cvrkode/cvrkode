package dk.cvrkode;

import java.util.Arrays;
import java.util.Collections;
import java.util.List;
import java.util.Locale;
import java.util.Map;

/**
 * De felter, de fleste har brug for, fra én virksomhed i Erhvervsstyrelsens format. Intet netværk.
 *
 * <pre>{@code
 * Virksomhedskort k = Virksomhedskort.af(cvr.virksomhed("36455071").get(0));
 * }</pre>
 */
public final class Virksomhedskort {
    private static final List<String> IKKE_AKTIV = Arrays.asList(
            "ophør", "ophoer", "konkurs", "tvangsopløs", "tvangsoploes", "opløst", "oploest", "slettet");

    public final String cvrNummer;
    public final String navn;
    public final String adresse;
    public final String coNavn;
    public final String postnummer;
    public final String by;
    public final String kommune;
    public final String status;
    public final boolean aktiv;
    public final boolean reklamebeskyttet;

    private Virksomhedskort(String cvrNummer, String navn, String adresse, String coNavn, String postnummer,
                            String by, String kommune, String status, boolean aktiv, boolean reklamebeskyttet) {
        this.cvrNummer = cvrNummer;
        this.navn = navn;
        this.adresse = adresse;
        this.coNavn = coNavn;
        this.postnummer = postnummer;
        this.by = by;
        this.kommune = kommune;
        this.status = status;
        this.aktiv = aktiv;
        this.reklamebeskyttet = reklamebeskyttet;
    }

    /** Laver kortet fra én virksomhed fra {@link Cvrkode#virksomhed} eller {@link Cvrkode#soegNavn}. */
    public static Virksomhedskort af(Map<String, Object> v) {
        Map<String, Object> m = obj(v, "virksomhedMetadata");
        Map<String, Object> a = obj(m, "nyesteBeliggenhedsadresse");
        String status = felt(m, "sammensatStatus");
        String s = status.toLowerCase(Locale.ROOT);

        boolean aktiv = false;
        boolean stoppet = false;
        for (String o : IKKE_AKTIV) {
            if (!s.isEmpty() && s.contains(o)) {
                stoppet = true;
            }
        }
        Object liv = v == null ? null : v.get("livsforloeb");
        if (!stoppet && liv instanceof List) {
            for (Object l : (List<?>) liv) {
                Map<String, Object> p = obj(l instanceof Map ? cast(l) : null, "periode");
                if (p.containsKey("gyldigTil") && p.get("gyldigTil") == null) {
                    aktiv = true;
                    break;
                }
            }
        }

        String by = felt(a, "postdistrikt");
        if (by.isEmpty()) {
            by = felt(a, "bynavn");
        }
        String co = felt(a, "conavn");
        if (co.isEmpty()) {
            co = felt(a, "coNavn");
        }
        return new Virksomhedskort(felt(v, "cvrNummer"), felt(obj(m, "nyesteNavn"), "navn"), adresselinje(a), co,
                felt(a, "postnummer"), by, felt(obj(a, "kommune"), "kommuneNavn"), status, aktiv,
                v != null && Boolean.TRUE.equals(v.get("reklamebeskyttet")));
    }

    /** Vejnavn, husnummer, etage og dør på én linje, som på et brev. */
    public static String adresselinje(Map<String, Object> a) {
        String vej = felt(a, "vejnavn");
        if (vej.isEmpty()) {
            return felt(a, "fritekst");
        }
        StringBuilder linje = new StringBuilder(vej);
        String fra = felt(a, "husnummerFra") + felt(a, "bogstavFra");
        String til = felt(a, "husnummerTil") + felt(a, "bogstavTil");
        if (!fra.isEmpty()) {
            linje.append(' ').append(fra);
            if (!til.isEmpty() && !til.equals(fra)) {
                linje.append('-').append(til);
            }
        }
        String etage = felt(a, "etage");
        String doer = felt(a, "sidedoer");
        if (!etage.isEmpty()) {
            linje.append(", ").append(etage).append('.');
        }
        if (!doer.isEmpty()) {
            linje.append(etage.isEmpty() ? ", " : " ").append(doer);
        }
        return linje.toString();
    }

    @SuppressWarnings("unchecked")
    private static Map<String, Object> cast(Object o) {
        return (Map<String, Object>) o;
    }

    private static Map<String, Object> obj(Map<String, Object> o, String navn) {
        Object v = o == null ? null : o.get(navn);
        return v instanceof Map ? cast(v) : Collections.emptyMap();
    }

    private static String felt(Map<String, Object> o, String navn) {
        Object v = o == null ? null : o.get(navn);
        if (v instanceof String) {
            return ((String) v).trim();
        }
        if (v instanceof Long || v instanceof Integer) {
            return String.valueOf(v);
        }
        return "";
    }
}
