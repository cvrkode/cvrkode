<?php
/**
 * The CVR number field in the classic WooCommerce checkout.
 *
 * The lookup goes through the shop's own server (admin-ajax.php), so the API
 * key never reaches the browser. The browser only gets name, address,
 * postcode, city and whether the company is active.
 *
 * @package cvrkode-cvr-lookup-for-woocommerce
 */

defined( 'ABSPATH' ) || exit;

final class Cvrkode_Kasse {

	const FELT  = 'billing_cvr';
	const META  = '_billing_cvr';
	const AJAX  = 'cvrkode_slaa_op';
	const NONCE = 'cvrkode_slaa_op';

	public static function start(): void {
		add_filter( 'woocommerce_billing_fields', array( self::class, 'felt' ), 20 );
		add_action( 'wp_enqueue_scripts', array( self::class, 'script' ) );
		add_action( 'wp_ajax_' . self::AJAX, array( self::class, 'ajax' ) );
		add_action( 'wp_ajax_nopriv_' . self::AJAX, array( self::class, 'ajax' ) );
		add_action( 'woocommerce_after_checkout_validation', array( self::class, 'valider' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order', array( self::class, 'gem_paa_ordre' ), 10, 2 );
		add_action( 'woocommerce_admin_order_data_after_billing_address', array( self::class, 'vis_i_admin' ) );
		add_filter( 'woocommerce_email_order_meta_fields', array( self::class, 'vis_i_mail' ), 10, 3 );
		add_filter( 'woocommerce_order_formatted_billing_address', array( self::class, 'paa_adressen' ), 10, 2 );
	}

	/**
	 * @param array<string, array<string, mixed>> $felter
	 * @return array<string, array<string, mixed>>
	 */
	public static function felt( array $felter ): array {
		$felt = array(
			self::FELT => array(
				'label'        => __( 'CVR number', 'cvrkode-cvr-lookup-for-woocommerce' ),
				'placeholder'  => __( '8 digits – fills in company and address', 'cvrkode-cvr-lookup-for-woocommerce' ),
				'required'     => false,
				'class'        => array( 'form-row-wide', 'cvrkode-felt' ),
				'type'         => 'text',
				'autocomplete' => 'off',
				'priority'     => 25,
				'custom_attributes' => array(
					'inputmode' => 'numeric',
					'maxlength' => '14',
				),
			),
		);

		/* The lookup fills in the company name, so the company field must be there.
		   New WooCommerce shops hide it by default (WooCommerce → Settings →
		   Customizer → Company name field: Hidden). Then it is added back as an
		   optional field. If the shop has it visible already, nothing changes. */
		if ( ! isset( $felter['billing_company'] ) ) {
			$felter['billing_company'] = array(
				'label'        => __( 'Company name', 'cvrkode-cvr-lookup-for-woocommerce' ),
				'required'     => false,
				'class'        => array( 'form-row-wide' ),
				'autocomplete' => 'organization',
				'priority'     => 30,
			);
			uasort(
				$felter,
				static function ( $a, $b ) {
					return (int) ( $a['priority'] ?? 0 ) <=> (int) ( $b['priority'] ?? 0 );
				}
			);
		}

		/* Right before the company name, so the fields it fills come after it. */
		$ud = array();
		foreach ( $felter as $navn => $f ) {
			if ( 'billing_company' === $navn ) {
				$ud += $felt;
			}
			$ud[ $navn ] = $f;
		}
		return isset( $ud[ self::FELT ] ) ? $ud : $felter + $felt;
	}

	public static function script(): void {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_order_received_page() ) {
			return;
		}

		wp_enqueue_script(
			'cvrkode-kasse',
			plugins_url( 'assets/cvrkode-kasse.js', CVRKODE_OPSLAG_FIL ),
			array( 'jquery' ),
			CVRKODE_OPSLAG_VERSION,
			true
		);
		wp_localize_script(
			'cvrkode-kasse',
			'cvrkodeKasse',
			array(
				'ajax'   => admin_url( 'admin-ajax.php' ),
				'action' => self::AJAX,
				'nonce'  => wp_create_nonce( self::NONCE ),
				'tekst'  => array(
					'henter'       => __( 'Looking up the company…', 'cvrkode-cvr-lookup-for-woocommerce' ),
					'fundet'       => __( 'Company and address filled in from CVR. Correct them if something is wrong.', 'cvrkode-cvr-lookup-for-woocommerce' ),
					'ikke_aktiv'   => __( 'According to CVR, this company is no longer active.', 'cvrkode-cvr-lookup-for-woocommerce' ),
					'ikke_fundet'  => __( 'No company with this CVR number was found.', 'cvrkode-cvr-lookup-for-woocommerce' ),
					'ugyldigt'     => __( 'A CVR number has 8 digits.', 'cvrkode-cvr-lookup-for-woocommerce' ),
					'fejl'         => __( 'The lookup is not available right now. Fill in company and address yourself.', 'cvrkode-cvr-lookup-for-woocommerce' ),
				),
			)
		);
	}

	/** The lookup from the browser. Answers with JSON. */
	public static function ajax(): void {
		if ( ! check_ajax_referer( self::NONCE, 'nonce', false ) ) {
			wp_send_json( array( 'ok' => false, 'fejl' => 'udloebet' ), 403 );
		}

		$cvr = Cvrkode_Api::rens_cvr( isset( $_POST['cvr'] ) ? sanitize_text_field( wp_unslash( $_POST['cvr'] ) ) : '' );
		if ( '' === $cvr ) {
			wp_send_json( array( 'ok' => false, 'fejl' => 'ugyldigt' ), 400 );
		}

		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		if ( ! Cvrkode_Vagt::maa_slaa_op( $ip ) ) {
			wp_send_json( array( 'ok' => false, 'fejl' => 'for_mange' ), 429 );
		}

		$svar = Cvrkode_Api::slaa_op( $cvr );
		if ( ! $svar['ok'] ) {
			/* The browser is only told whether the company was found. Everything
			   else — a missing key, a blocked account — is the shop's business. */
			$fejl = 'ikke_fundet' === ( $svar['fejl'] ?? '' ) ? 'ikke_fundet' : 'fejl';
			if ( 'fejl' === $fejl ) {
				self::log( $svar['fejl'] ?? 'ukendt' );
			}
			wp_send_json( array( 'ok' => false, 'fejl' => $fejl ), 200 );
		}

		$v = $svar['virksomhed'];
		wp_send_json(
			array(
				'ok'         => true,
				'navn'       => $v['navn'],
				'adresse'    => $v['adresse'],
				'postnummer' => $v['postnummer'],
				'by'         => $v['by'],
				'aktiv'      => $v['aktiv'],
			),
			200
		);
	}

	/**
	 * A CVR number, if given, must be 8 digits and is only for Danish addresses.
	 *
	 * @param array<string, mixed> $data
	 */
	public static function valider( array $data, \WP_Error $fejl ): void {
		$raa = (string) ( $data[ self::FELT ] ?? '' );
		if ( '' === trim( $raa ) ) {
			return;
		}
		if ( '' === Cvrkode_Api::rens_cvr( $raa ) ) {
			$fejl->add( self::FELT, __( 'The CVR number must be 8 digits.', 'cvrkode-cvr-lookup-for-woocommerce' ), array( 'id' => self::FELT ) );
		}
	}

	/** @param array<string, mixed> $data */
	public static function gem_paa_ordre( \WC_Order $ordre, array $data ): void {
		$cvr = Cvrkode_Api::rens_cvr( (string) ( $data[ self::FELT ] ?? '' ) );
		if ( '' !== $cvr ) {
			$ordre->update_meta_data( self::META, $cvr );
		}
	}

	public static function vis_i_admin( \WC_Order $ordre ): void {
		$cvr = (string) $ordre->get_meta( self::META );
		if ( '' !== $cvr ) {
			echo '<p><strong>' . esc_html__( 'CVR number', 'cvrkode-cvr-lookup-for-woocommerce' ) . ':</strong> ' . esc_html( $cvr ) . '</p>';
		}
	}

	/**
	 * @param array<string, array{label: string, value: string}> $felter
	 * @return array<string, array{label: string, value: string}>
	 */
	public static function vis_i_mail( array $felter, bool $til_butik, $ordre ): array {
		if ( $ordre instanceof \WC_Order ) {
			$cvr = (string) $ordre->get_meta( self::META );
			if ( '' !== $cvr ) {
				$felter['cvrkode_cvr'] = array(
					'label' => __( 'CVR number', 'cvrkode-cvr-lookup-for-woocommerce' ),
					'value' => $cvr,
				);
			}
		}
		return $felter;
	}

	/**
	 * Puts «CVR 12345678» under the company name in the billing address.
	 *
	 * @param array<string, string>|mixed $adresse
	 * @return array<string, string>|mixed
	 */
	public static function paa_adressen( $adresse, $ordre ) {
		if ( is_array( $adresse ) && $ordre instanceof \WC_Order ) {
			$cvr = (string) $ordre->get_meta( self::META );
			if ( '' !== $cvr ) {
				$adresse['company'] = '' !== ( $adresse['company'] ?? '' ) ? $adresse['company'] . "\n" . 'CVR ' . $cvr : 'CVR ' . $cvr;
			}
		}
		return $adresse;
	}

	/** Problems for the shop owner go to WooCommerce's log, never to the customer. */
	private static function log( string $fejl ): void {
		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->warning( 'CVR lookup failed: ' . $fejl, array( 'source' => 'cvrkode' ) );
		}
	}
}
