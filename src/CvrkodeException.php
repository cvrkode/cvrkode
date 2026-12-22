<?php

declare(strict_types=1);

namespace Cvrkode;

use RuntimeException;

/**
 * Kastes, når et kald til cvrkode ikke lykkes.
 *
 * Læs fejlkoden med getFejlkode(). Den er fast og skifter ikke, og det er den,
 * jeres program skal reagere på. getMessage() er en forklaring til et menneske.
 *
 * Fejlkoderne fra cvrkode:
 *   ugyldig_forespoergsel  400  et felt har en form, der ikke kan bruges
 *   noegle_mangler         401  nøglen blev ikke sendt
 *   noegle_ugyldig         401  nøglen er ukendt eller tilbagekaldt
 *   kunde_spaerret         403  kontoen er ikke aktiv
 *   email_ubekraeftet      403  ejerens mailadresse er ikke bekræftet endnu
 *   metode_ikke_tilladt    405  kaldet brugte ikke GET
 *   for_mange_kald         429  mere end 10 kald i samme sekund
 *   intern_fejl            500  uventet fejl hos cvrkode
 *   registret_svarer_ikke  503  Erhvervsstyrelsens register svarer ikke lige nu
 *
 * Og to, som klienten selv laver:
 *   forbindelse            0    cvrkode kunne ikke nås (netværk, DNS, timeout)
 *   ugyldigt_svar          …    svaret kunne ikke læses som JSON
 */
final class CvrkodeException extends RuntimeException
{
    public function __construct(
        private readonly string $fejlkode,
        string $besked,
        private readonly int $httpStatus = 0,
        private readonly ?int $retryAfter = null,
    ) {
        parent::__construct($besked, $httpStatus);
    }

    /** Den faste fejlkode, fx «noegle_ugyldig». */
    public function getFejlkode(): string
    {
        return $this->fejlkode;
    }

    /** HTTP-status fra cvrkode. 0, hvis der aldrig kom et svar. */
    public function getHttpStatus(): int
    {
        return $this->httpStatus;
    }

    /** Sekunder, der skal ventes før næste forsøg (kun ved 429), ellers null. */
    public function getRetryAfter(): ?int
    {
        return $this->retryAfter;
    }

    /** Kan det betale sig at prøve igen om lidt? */
    public function erMidlertidig(): bool
    {
        return in_array($this->fejlkode, ['for_mange_kald', 'registret_svarer_ikke', 'forbindelse', 'intern_fejl'], true);
    }
}
