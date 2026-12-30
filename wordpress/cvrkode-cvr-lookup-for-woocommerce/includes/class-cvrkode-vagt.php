<?php
/**
 * Guards the lookups made from the checkout, which anyone can reach.
 *
 * Without a limit, a stranger could use the shop's checkout to spend the shop's
 * lookups. Each visitor gets a limited number of lookups in a time window, and
 * the whole shop has a limit per hour. The visitor's IP address is never
 * stored: only a salted hash of it, in a transient that expires by itself.
 *
 * @package cvrkode-cvr-lookup-for-woocommerce
 */

defined( 'ABSPATH' ) || exit;

final class Cvrkode_Vagt {

	/** Lookups per visitor per window. Filter: cvrkode_opslag_pr_besoegende. */
	const PR_BESOEGENDE = 10;

	/** The visitor's window in seconds. */
	const VINDUE = 600;

	/** Lookups for the whole shop per hour. Filter: cvrkode_opslag_pr_time. */
	const PR_TIME = 300;

	/** true if the lookup may go ahead; it is then counted. */
	public static function maa_slaa_op( string $ip ): bool {
		$pr_besoegende = (int) apply_filters( 'cvrkode_opslag_pr_besoegende', self::PR_BESOEGENDE );
		$pr_time       = (int) apply_filters( 'cvrkode_opslag_pr_time', self::PR_TIME );

		$besoegende = 'cvrkode_v_' . substr( hash_hmac( 'sha256', $ip, wp_salt( 'nonce' ) ), 0, 32 );
		$butik      = 'cvrkode_b_' . gmdate( 'YmdH' );

		$antal_b = (int) get_transient( $besoegende );
		$antal_t = (int) get_transient( $butik );

		if ( $antal_b >= $pr_besoegende || $antal_t >= $pr_time ) {
			return false;
		}

		set_transient( $besoegende, $antal_b + 1, self::VINDUE );
		set_transient( $butik, $antal_t + 1, HOUR_IN_SECONDS );
		return true;
	}
}
