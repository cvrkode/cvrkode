package dk.cvrkode;

import java.util.Arrays;
import java.util.List;

/**
 * Kastes, når et kald ikke lykkes. Læs den faste kode med {@link #getFejlkode()}.
 *
 * <p>Fra cvrkode: ugyldig_forespoergsel, noegle_mangler, noegle_ugyldig, kunde_spaerret,
 * email_ubekraeftet, metode_ikke_tilladt, for_mange_kald, intern_fejl, registret_svarer_ikke.
 * Fra klienten: forbindelse, ugyldigt_svar.
 *
 * <p>Et felt med en form, der ikke kan sendes (fx et CVR-nummer, der ikke er otte cifre),
 * giver {@link IllegalArgumentException}, før noget sendes.
 */
public final class CvrkodeException extends RuntimeException {
    private static final long serialVersionUID = 1L;
    private static final List<String> MIDLERTIDIG =
            Arrays.asList("for_mange_kald", "registret_svarer_ikke", "forbindelse", "intern_fejl");

    private final String fejlkode;
    private final int httpStatus;
    private final Integer retryAfter;

    CvrkodeException(String fejlkode, String besked, int httpStatus, Integer retryAfter) {
        super(besked);
        this.fejlkode = fejlkode;
        this.httpStatus = httpStatus;
        this.retryAfter = retryAfter;
    }

    /** Den faste fejlkode, fx «noegle_ugyldig». */
    public String getFejlkode() {
        return fejlkode;
    }

    /** HTTP-status fra cvrkode. 0, hvis der aldrig kom et svar. */
    public int getHttpStatus() {
        return httpStatus;
    }

    /** Sekunder, der skal ventes før næste forsøg (kun ved for_mange_kald), ellers null. */
    public Integer getRetryAfter() {
        return retryAfter;
    }

    /** Kan det betale sig at prøve igen om lidt? */
    public boolean erMidlertidig() {
        return MIDLERTIDIG.contains(fejlkode);
    }
}
