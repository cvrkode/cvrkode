<?php
/**
 * The call to cvrkode, and the answer turned into the fields the checkout needs.
 *
 * @package cvrkode-cvr-lookup-for-woocommerce
 */

defined( 'ABSPATH' ) || exit;

final class Cvrkode_Api {

	const ADRESSE = 'https://cvrkode.dk';

	/** Words in the register's status that mean the company is no longer active. */
	const IKKE_AKTIV = array( 'ophør', 'ophoer', 'konkurs', 'tvangsopløs', 'tvangsoploes', 'opløst', 'oploest', 'slettet' );

	/**
	 * Cleans what a person typed into a CVR number: spaces, dots, dashes and
	 * «DK» in front are removed. Returns '' if eight digits are not left.
	 */
	public static function rens_cvr( string $tekst ): string {
		$n = preg_replace( '/[\s.\-]/u', '', $tekst );
		$n = preg_replace( '/^DK/i', '', (string) $n );
		return preg_match( '/^\d{8}$/', (string) $n ) ? (string) $n : '';
	}

	/**
	 * Looks up one company.
	 *
	 * @return array{ok: bool, fejl?: string, virksomhed?: array<string, mixed>}
	 *   fejl is one of: noegle_mangler, ikke_fundet, noegle_ugyldig, kunde_spaerret,
	 *   email_ubekraeftet, for_mange_kald, registret_svarer_ikke, forbindelse, ugyldigt_svar
	 */
	public static function slaa_op( string $cvr ): array {
		$noegle = Cvrkode_Noegle::hent();
		if ( '' === $noegle ) {
			return array( 'ok' => false, 'fejl' => 'noegle_mangler' );
		}

		$svar = self::get( '/api/cvr/virksomhed?cvr_nummer=' . rawurlencode( $cvr ), $noegle );
		if ( ! $svar['ok'] ) {
			return $svar;
		}

		$liste = $svar['data'];
		if ( ! is_array( $liste ) || array() === $liste || ! is_array( $liste[0] ?? null ) ) {
			return array( 'ok' => false, 'fejl' => 'ikke_fundet' );
		}

		$v = self::kort( $liste[0] );
		if ( $v['cvr_nummer'] !== $cvr || '' === $v['navn'] ) {
			return array( 'ok' => false, 'fejl' => 'ikke_fundet' );
		}

		return array( 'ok' => true, 'virksomhed' => $v );
	}

	/**
	 * Tries a key without counting as a lookup.
	 *
	 * @return array{ok: bool, fejl?: string}
	 */
	public static function proev_noegle( string $noegle ): array {
		$svar = self::get( '/api/test/apikey', $noegle );
		return $svar['ok'] ? array( 'ok' => true ) : $svar;
	}

	/**
	 * @return array{ok: bool, fejl?: string, data?: mixed}
	 */
	private static function get( string $sti, string $noegle ): array {
		$adresse = (string) apply_filters( 'cvrkode_opslag_adresse', self::ADRESSE );

		for ( $forsoeg = 0; ; $forsoeg++ ) {
			$svar = wp_remote_get(
				rtrim( $adresse, '/' ) . $sti,
				array(
					'timeout'     => 30,
					'redirection' => 0,
					'sslverify'   => true,
					'headers'     => array(
						'Authorization' => 'Bearer ' . $noegle,
						'Accept'        => 'application/json',
					),
					'user-agent'  => 'cvrkode-cvr-lookup-for-woocommerce/' . CVRKODE_OPSLAG_VERSION . '; WordPress',
				)
			);

			if ( is_wp_error( $svar ) ) {
				return array( 'ok' => false, 'fejl' => 'forbindelse' );
			}

			$status = (int) wp_remote_retrieve_response_code( $svar );

			/* cvrkode allows 10 calls a second per key. If many customers look up at
			   the same moment, wait one second and try once more, so the customer
			   does not see an error for a limit that is gone a second later. */
			if ( 429 === $status && 0 === $forsoeg ) {
				sleep( 1 );
				continue;
			}
			break;
		}

		$data   = json_decode( (string) wp_remote_retrieve_body( $svar ), true );

		if ( $status >= 200 && $status < 300 ) {
			return is_array( $data ) ? array( 'ok' => true, 'data' => $data ) : array( 'ok' => false, 'fejl' => 'ugyldigt_svar' );
		}

		$fejl = is_array( $data ) && is_string( $data['fejl'] ?? null ) ? $data['fejl'] : 'ugyldigt_svar';
		return array( 'ok' => false, 'fejl' => sanitize_key( $fejl ) );
	}

	/**
	 * The fields the checkout needs, from one company in the register's format.
	 *
	 * @param array<string, mixed> $v
	 * @return array{cvr_nummer: string, navn: string, adresse: string, postnummer: string, by: string, aktiv: bool}
	 */
	public static function kort( array $v ): array {
		$m = is_array( $v['virksomhedMetadata'] ?? null ) ? $v['virksomhedMetadata'] : array();
		$a = is_array( $m['nyesteBeliggenhedsadresse'] ?? null ) ? $m['nyesteBeliggenhedsadresse'] : array();

		$by = self::felt( $a, 'postdistrikt' );
		if ( '' === $by ) {
			$by = self::felt( $a, 'bynavn' );
		}

		return array(
			'cvr_nummer' => self::felt( $v, 'cvrNummer' ),
			'navn'       => is_array( $m['nyesteNavn'] ?? null ) ? self::felt( $m['nyesteNavn'], 'navn' ) : '',
			'adresse'    => self::adresselinje( $a ),
			'postnummer' => self::felt( $a, 'postnummer' ),
			'by'         => $by,
			'aktiv'      => self::aktiv( $v, self::felt( $m, 'sammensatStatus' ) ),
		);
	}

	/** @param array<string, mixed> $a */
	public static function adresselinje( array $a ): string {
		$vej = self::felt( $a, 'vejnavn' );
		if ( '' === $vej ) {
			return self::felt( $a, 'fritekst' );
		}

		$linje = $vej;
		$fra   = self::felt( $a, 'husnummerFra' ) . self::felt( $a, 'bogstavFra' );
		$til   = self::felt( $a, 'husnummerTil' ) . self::felt( $a, 'bogstavTil' );
		if ( '' !== $fra ) {
			$linje .= ' ' . $fra;
			if ( '' !== $til && $til !== $fra ) {
				$linje .= '-' . $til;
			}
		}

		$etage = self::felt( $a, 'etage' );
		$doer  = self::felt( $a, 'sidedoer' );
		if ( '' !== $etage ) {
			$linje .= ', ' . $etage . '.';
		}
		if ( '' !== $doer ) {
			$linje .= ( '' === $etage ? ', ' : ' ' ) . $doer;
		}

		return $linje;
	}

	/** @param array<string, mixed> $v */
	private static function aktiv( array $v, string $status ): bool {
		$s = mb_strtolower( $status, 'UTF-8' );
		foreach ( self::IKKE_AKTIV as $ord ) {
			if ( '' !== $s && false !== strpos( $s, $ord ) ) {
				return false;
			}
		}

		foreach ( (array) ( $v['livsforloeb'] ?? array() ) as $l ) {
			if ( is_array( $l ) && is_array( $l['periode'] ?? null )
				&& array_key_exists( 'gyldigTil', $l['periode'] ) && null === $l['periode']['gyldigTil'] ) {
				return true;
			}
		}

		return false;
	}

	/** @param array<string, mixed> $a */
	private static function felt( array $a, string $navn ): string {
		$v = $a[ $navn ] ?? null;
		if ( is_string( $v ) ) {
			return trim( $v );
		}
		if ( is_int( $v ) ) {
			return (string) $v;
		}
		return '';
	}
}
