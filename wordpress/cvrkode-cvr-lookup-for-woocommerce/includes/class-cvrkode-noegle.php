<?php
/**
 * The API key, encrypted in the database.
 *
 * The key is stored encrypted with libsodium. The encryption key is derived
 * from the site's own secret salt in wp-config.php, so a copy of the database
 * alone does not reveal the API key. If the salts are changed, the stored key
 * can no longer be read, and the shop owner is asked to enter it again.
 *
 * @package cvrkode-cvr-lookup-for-woocommerce
 */

defined( 'ABSPATH' ) || exit;

final class Cvrkode_Noegle {

	const OPTION = 'cvrkode_opslag_noegle';

	/** Saves the key encrypted. An empty string removes it. */
	public static function gem( string $noegle ): bool {
		$noegle = trim( $noegle );
		if ( '' === $noegle ) {
			delete_option( self::OPTION );
			return true;
		}

		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$krypt = sodium_crypto_secretbox( $noegle, $nonce, self::krypteringsnoegle() );

		update_option( self::OPTION, 'v1:' . base64_encode( $nonce . $krypt ), false );
		return true;
	}

	/** The key in plain text, or '' if none is saved or it cannot be read. */
	public static function hent(): string {
		$gemt = get_option( self::OPTION, '' );
		if ( ! is_string( $gemt ) || 0 !== strpos( $gemt, 'v1:' ) ) {
			return '';
		}

		$raa = base64_decode( substr( $gemt, 3 ), true );
		if ( false === $raa || strlen( $raa ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return '';
		}

		$nonce = substr( $raa, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$krypt = substr( $raa, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$klar  = sodium_crypto_secretbox_open( $krypt, $nonce, self::krypteringsnoegle() );

		return is_string( $klar ) ? $klar : '';
	}

	/** Is a key saved that cannot be read (salts changed)? */
	public static function ulaeselig(): bool {
		$gemt = get_option( self::OPTION, '' );
		return is_string( $gemt ) && '' !== $gemt && '' === self::hent();
	}

	/** The last four characters, to show which key is saved without showing it. */
	public static function slutning(): string {
		$n = self::hent();
		return strlen( $n ) >= 8 ? substr( $n, -4 ) : '';
	}

	private static function krypteringsnoegle(): string {
		return hash( 'sha256', 'cvrkode-cvr-opslag|' . wp_salt( 'auth' ), true );
	}
}
