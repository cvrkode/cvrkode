<?php

declare(strict_types=1);

namespace Cvrkode;

/**
 * Gør en virksomhed i Erhvervsstyrelsens format om til de felter, de fleste
 * har brug for: navn, adresse, postnummer, by, status og reklamebeskyttelse.
 * Ren regning — intet netværk.
 *
 *     $kort = Virksomhed::kort($cvr->virksomhed('36455071')[0]);
 */
final class Virksomhed
{
    /** Ord i registrets status, der betyder, at virksomheden ikke længere er aktiv. */
    private const IKKE_AKTIV = ['ophør', 'ophoer', 'konkurs', 'tvangsopløs', 'tvangsoploes', 'opløst', 'oploest', 'slettet'];

    /**
     * @param array<string, mixed> $v Én virksomhed fra Client::virksomhed() eller Client::soegNavn().
     * @return array{
     *     cvr_nummer: string,
     *     navn: string,
     *     adresse: string,
     *     co_navn: string,
     *     postnummer: string,
     *     by: string,
     *     kommune: string,
     *     status: string,
     *     aktiv: bool,
     *     reklamebeskyttet: bool
     * }
     */
    public static function kort(array $v): array
    {
        $m = is_array($v['virksomhedMetadata'] ?? null) ? $v['virksomhedMetadata'] : [];
        $a = is_array($m['nyesteBeliggenhedsadresse'] ?? null) ? $m['nyesteBeliggenhedsadresse'] : [];

        $by = self::felt($a, 'postdistrikt');
        if ($by === '') {
            $by = self::felt($a, 'bynavn');
        }

        $status = self::felt($m, 'sammensatStatus');

        return [
            'cvr_nummer'       => self::felt($v, 'cvrNummer'),
            'navn'             => is_array($m['nyesteNavn'] ?? null) ? self::felt($m['nyesteNavn'], 'navn') : '',
            'adresse'          => self::adresselinje($a),
            'co_navn'          => self::felt($a, 'conavn') !== '' ? self::felt($a, 'conavn') : self::felt($a, 'coNavn'),
            'postnummer'       => self::felt($a, 'postnummer'),
            'by'               => $by,
            'kommune'          => is_array($a['kommune'] ?? null) ? self::felt($a['kommune'], 'kommuneNavn') : '',
            'status'           => $status,
            'aktiv'            => self::aktiv($v, $status),
            'reklamebeskyttet' => ($v['reklamebeskyttet'] ?? false) === true,
        ];
    }

    /**
     * Vejnavn, husnummer, etage og dør på én linje, som på et brev.
     * Uden vejnavn bruges registrets egen fritekst.
     *
     * @param array<string, mixed> $a
     */
    public static function adresselinje(array $a): string
    {
        $vej = self::felt($a, 'vejnavn');
        if ($vej === '') {
            return self::felt($a, 'fritekst');
        }

        $linje = $vej;
        $fra = self::felt($a, 'husnummerFra') . self::felt($a, 'bogstavFra');
        $til = self::felt($a, 'husnummerTil') . self::felt($a, 'bogstavTil');
        if ($fra !== '') {
            $linje .= ' ' . $fra;
            if ($til !== '' && $til !== $fra) {
                $linje .= '-' . $til;
            }
        }

        $etage = self::felt($a, 'etage');
        $doer = self::felt($a, 'sidedoer');
        if ($etage !== '') {
            $linje .= ', ' . $etage . '.';
        }
        if ($doer !== '') {
            $linje .= ($etage === '' ? ', ' : ' ') . $doer;
        }

        return $linje;
    }

    /**
     * Aktiv betyder: registret har en åben periode i livsforløbet, og status
     * siger ikke ophørt, konkurs, tvangsopløst, opløst eller slettet.
     * Mangler livsforløbet, siges nej — så bekræftes intet, vi ikke ved.
     *
     * @param array<string, mixed> $v
     */
    private static function aktiv(array $v, string $status): bool
    {
        $s = mb_strtolower($status, 'UTF-8');
        foreach (self::IKKE_AKTIV as $ord) {
            if ($s !== '' && str_contains($s, $ord)) {
                return false;
            }
        }

        foreach ((array) ($v['livsforloeb'] ?? []) as $l) {
            if (is_array($l) && is_array($l['periode'] ?? null)
                && array_key_exists('gyldigTil', $l['periode']) && $l['periode']['gyldigTil'] === null) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string, mixed> $a */
    private static function felt(array $a, string $navn): string
    {
        $v = $a[$navn] ?? null;
        if (is_string($v)) {
            return trim($v);
        }
        if (is_int($v)) {
            return (string) $v;
        }

        return '';
    }
}
