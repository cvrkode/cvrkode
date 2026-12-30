<?php
/**
 * Settings → cvrkode: the API key and a button that tries it.
 *
 * @package cvrkode-cvr-lookup-for-woocommerce
 */

defined( 'ABSPATH' ) || exit;

final class Cvrkode_Indstillinger {

	const SIDE = 'cvrkode-cvr-lookup';

	public static function start(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_post_cvrkode_gem', array( self::class, 'gem' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( CVRKODE_OPSLAG_FIL ), array( self::class, 'link' ) );
	}

	public static function menu(): void {
		add_options_page(
			__( 'cvrkode – CVR lookup', 'cvrkode-cvr-lookup-for-woocommerce' ),
			'cvrkode',
			'manage_options',
			self::SIDE,
			array( self::class, 'vis' )
		);
	}

	/** @param array<int, string> $links */
	public static function link( array $links ): array {
		array_unshift(
			$links,
			'<a href="' . esc_url( admin_url( 'options-general.php?page=' . self::SIDE ) ) . '">' . esc_html__( 'Settings', 'cvrkode-cvr-lookup-for-woocommerce' ) . '</a>'
		);
		return $links;
	}

	public static function vis(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$besked = isset( $_GET['cvrkode'] ) ? sanitize_key( wp_unslash( $_GET['cvrkode'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only chooses which message to show.
		$beskeder = array(
			'gemt'     => array( 'success', __( 'The API key works and has been saved.', 'cvrkode-cvr-lookup-for-woocommerce' ) ),
			'fjernet'  => array( 'success', __( 'The API key has been removed.', 'cvrkode-cvr-lookup-for-woocommerce' ) ),
			'afvist'   => array( 'error', __( 'cvrkode does not know this key. It has not been saved. Check that you copied all of it.', 'cvrkode-cvr-lookup-for-woocommerce' ) ),
			'mail'     => array( 'error', __( 'The key is correct, but the email address of the cvrkode account has not been confirmed yet. Click the link in the email from cvrkode, and save the key again. It has not been saved.', 'cvrkode-cvr-lookup-for-woocommerce' ) ),
			'spaerret' => array( 'error', __( 'The key is correct, but the cvrkode account is not active. Contact support@cvrkode.dk. The key has not been saved.', 'cvrkode-cvr-lookup-for-woocommerce' ) ),
			'ikke_naaet' => array( 'error', __( 'cvrkode could not be reached, so the key could not be checked. It has not been saved. Try again in a moment.', 'cvrkode-cvr-lookup-for-woocommerce' ) ),
		);

		$slut = Cvrkode_Noegle::slutning();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'cvrkode – CVR lookup', 'cvrkode-cvr-lookup-for-woocommerce' ); ?></h1>

			<?php if ( isset( $beskeder[ $besked ] ) ) : ?>
				<div class="notice notice-<?php echo esc_attr( $beskeder[ $besked ][0] ); ?>"><p><?php echo esc_html( $beskeder[ $besked ][1] ); ?></p></div>
			<?php endif; ?>

			<?php if ( Cvrkode_Noegle::ulaeselig() ) : ?>
				<div class="notice notice-warning"><p><?php esc_html_e( 'The saved API key can no longer be read, probably because the secret keys in wp-config.php have been changed. Enter the key again.', 'cvrkode-cvr-lookup-for-woocommerce' ); ?></p></div>
			<?php endif; ?>

			<p>
				<?php
				printf(
					/* translators: %s: link to cvrkode.dk */
					esc_html__( 'When a customer in Denmark enters their CVR number at checkout, company name and address are filled in from the Danish Central Business Register. You need an API key from %s.', 'cvrkode-cvr-lookup-for-woocommerce' ),
					'<a href="https://cvrkode.dk/tilmeld.php" target="_blank" rel="noopener">cvrkode.dk</a>'
				);
				?>
			</p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="cvrkode_gem">
				<?php wp_nonce_field( 'cvrkode_gem' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="cvrkode_noegle"><?php esc_html_e( 'API key', 'cvrkode-cvr-lookup-for-woocommerce' ); ?></label></th>
						<td>
							<input type="password" id="cvrkode_noegle" name="cvrkode_noegle" class="regular-text" autocomplete="off" value="">
							<p class="description">
								<?php
								if ( '' !== $slut ) {
									/* translators: %s: the last four characters of the saved key */
									printf( esc_html__( 'A key ending in %s is saved. Leave the field empty to keep it.', 'cvrkode-cvr-lookup-for-woocommerce' ), '<code>' . esc_html( $slut ) . '</code>' );
								} else {
									esc_html_e( 'Create a key on your profile page at cvrkode.dk. It is stored encrypted.', 'cvrkode-cvr-lookup-for-woocommerce' );
								}
								?>
							</p>
						</td>
					</tr>
				</table>
				<p class="submit">
					<?php submit_button( __( 'Save and test key', 'cvrkode-cvr-lookup-for-woocommerce' ), 'primary', 'gem', false ); ?>
					<?php if ( '' !== $slut ) : ?>
						<?php submit_button( __( 'Remove key', 'cvrkode-cvr-lookup-for-woocommerce' ), 'delete', 'fjern', false ); ?>
					<?php endif; ?>
				</p>
			</form>
		</div>
		<?php
	}

	public static function gem(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'cvrkode-cvr-lookup-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'cvrkode_gem' );

		$tilbage = admin_url( 'options-general.php?page=' . self::SIDE );

		if ( isset( $_POST['fjern'] ) ) {
			Cvrkode_Noegle::gem( '' );
			wp_safe_redirect( add_query_arg( 'cvrkode', 'fjernet', $tilbage ) );
			exit;
		}

		$noegle = isset( $_POST['cvrkode_noegle'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['cvrkode_noegle'] ) ) ) : '';
		if ( '' === $noegle ) {
			wp_safe_redirect( $tilbage );
			exit;
		}

		/* The key is only saved if cvrkode accepts it. */
		$proeve = Cvrkode_Api::proev_noegle( $noegle );
		if ( $proeve['ok'] ) {
			Cvrkode_Noegle::gem( $noegle );
			$udfald = 'gemt';
		} else {
			$fejl   = $proeve['fejl'] ?? '';
			$udfald = 'afvist';
			if ( 'email_ubekraeftet' === $fejl ) {
				$udfald = 'mail';
			} elseif ( 'kunde_spaerret' === $fejl ) {
				$udfald = 'spaerret';
			} elseif ( in_array( $fejl, array( 'forbindelse', 'registret_svarer_ikke', 'intern_fejl', 'ugyldigt_svar', 'for_mange_kald' ), true ) ) {
				$udfald = 'ikke_naaet';
			}
		}

		wp_safe_redirect( add_query_arg( 'cvrkode', $udfald, $tilbage ) );
		exit;
	}
}
