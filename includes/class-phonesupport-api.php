<?php
/**
 * Client per il backend PhoneSupport. Usato SOLO lato server: la chiave API
 * non viene mai inviata al browser.
 */

defined( 'ABSPATH' ) || exit;

class PhoneSupport_Api {

	const OPTION_KEY = 'phonesupport_license_key';

	public static function license_key() {
		return (string) get_option( self::OPTION_KEY, '' );
	}

	public static function is_connected() {
		return '' !== self::license_key();
	}

	/**
	 * @return array|WP_Error Corpo JSON decodificato oppure errore.
	 */
	public static function request( $method, $path, $body = null, $auth = true, $timeout = 15 ) {
		$args = array(
			'method'  => $method,
			'timeout' => $timeout,
			'headers' => array(
				'Accept'     => 'application/json',
				'User-Agent' => 'PhoneSupport-WP/' . PHONESUPPORT_VERSION,
			),
		);
		if ( $auth ) {
			$args['headers']['Authorization'] = 'Bearer ' . self::license_key();
		}
		// Content-Type solo se c'è un corpo: il backend rifiuta JSON vuoto (es. sulle DELETE).
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			// Un array PHP vuoto diventerebbe "[]" (lista): il backend si aspetta un oggetto "{}".
			$args['body'] = array() === $body ? '{}' : wp_json_encode( $body );
		}

		$res = wp_remote_request( untrailingslashit( PHONESUPPORT_API_URL ) . $path, $args );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = wp_remote_retrieve_response_code( $res );
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( $code >= 400 ) {
			$err = is_array( $data ) && isset( $data['error'] ) ? $data['error'] : 'http_' . $code;
			return new WP_Error( 'phonesupport_' . $err, $err, array( 'status' => $code ) );
		}
		return is_array( $data ) ? $data : array();
	}

	public static function register( $email, $marketing = false ) {
		$res = self::request(
			'POST',
			'/v1/tenants',
			array(
				'email'     => $email,
				'siteUrl'   => home_url(),
				'acceptDpa' => true, // il chiamante ha già verificato la casella di accettazione
				'language'  => self::site_language(),
				'marketing' => (bool) $marketing,
			),
			false
		);
		if ( ! is_wp_error( $res ) && ! empty( $res['licenseKey'] ) ) {
			update_option( self::OPTION_KEY, $res['licenseKey'], false );
		}
		return $res;
	}

	public static function verify_email( $code ) {
		return self::request( 'POST', '/v1/tenant/verification/verify', array( 'code' => (string) $code ) );
	}

	public static function resend_code( $email = '' ) {
		return self::request( 'POST', '/v1/tenant/verification/resend', '' !== $email ? array( 'email' => $email ) : array() );
	}

	/**
	 * Testo pubblico dell'accordo sul trattamento dei dati: l'indirizzo comunicato dal backend
	 * (pubblico) se lo conosciamo, altrimenti quello del servizio. Versione italiana se l'amministratore
	 * usa WordPress in italiano, altrimenti inglese.
	 */
	public static function dpa_url( $tenant = null ) {
		$it = 0 === strpos( get_user_locale(), 'it' );
		if ( is_array( $tenant ) && ! empty( $tenant['dpa']['url'] ) ) {
			return ( $it && ! empty( $tenant['dpa']['urls']['it'] ) ) ? $tenant['dpa']['urls']['it'] : $tenant['dpa']['url'];
		}
		if ( defined( 'PHONESUPPORT_DPA_URL' ) ) {
			return PHONESUPPORT_DPA_URL;
		}
		return $it ? 'https://www.phonesupport.app/legal/it/dpa' : 'https://www.phonesupport.app/legal/dpa';
	}

	/** Termini di servizio e privacy policy sul sito pubblico, in italiano se l'amministratore usa WordPress in italiano. */
	public static function legal_url( $doc ) {
		$base = defined( 'PHONESUPPORT_WEBSITE_URL' ) ? PHONESUPPORT_WEBSITE_URL : 'https://www.phonesupport.app';
		$it   = 0 === strpos( get_user_locale(), 'it' );
		return $base . ( $it ? '/legal/it/' : '/legal/' ) . $doc;
	}

	/** Lingua iniziale dell'assistente: quella del sito, se supportata, altrimenti inglese. */
	public static function site_language() {
		$lang = substr( get_locale(), 0, 2 );
		return in_array( $lang, array( 'it', 'en', 'es', 'fr', 'de' ), true ) ? $lang : 'en';
	}

	public static function accept_dpa() {
		return self::request( 'POST', '/v1/tenant/accept-dpa', array( 'acceptDpa' => true ) );
	}

	public static function tenant() {
		return self::request( 'GET', '/v1/tenant' );
	}

	public static function update_settings( array $settings ) {
		$settings['siteUrl'] = home_url();
		return self::request( 'PUT', '/v1/tenant/settings', $settings );
	}

	public static function voices() {
		$cached = get_transient( 'phonesupport_voices' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$res = self::request( 'GET', '/v1/voices' );
		if ( ! is_wp_error( $res ) ) {
			set_transient( 'phonesupport_voices', $res['voices'], HOUR_IN_SECONDS );
			return $res['voices'];
		}
		return $res;
	}

	public static function calls( $limit = 20 ) {
		return self::request( 'GET', '/v1/calls?limit=' . absint( $limit ) );
	}

	public static function rotate_key() {
		$res = self::request( 'POST', '/v1/tenant/rotate-key', array() );
		if ( ! is_wp_error( $res ) && ! empty( $res['licenseKey'] ) ) {
			update_option( self::OPTION_KEY, $res['licenseKey'], false );
		}
		return $res;
	}

	// --- Conoscenze -------------------------------------------------------

	public static function knowledge() {
		return self::request( 'GET', '/v1/knowledge' );
	}

	public static function clear_site_knowledge() {
		return self::request( 'DELETE', '/v1/knowledge/site' );
	}

	public static function delete_knowledge_doc( $id ) {
		return self::request( 'DELETE', '/v1/knowledge/docs/' . rawurlencode( $id ) );
	}

	/** Invia il PDF così com'è (application/pdf). */
	public static function upload_pdf( $path, $name ) {
		$res = wp_remote_post(
			untrailingslashit( PHONESUPPORT_API_URL ) . '/v1/knowledge/pdf?name=' . rawurlencode( $name ),
			array(
				'timeout' => 120,
				'headers' => array(
					'Authorization' => 'Bearer ' . self::license_key(),
					'Content-Type'  => 'application/pdf',
					'Accept'        => 'application/json',
					'User-Agent'    => 'PhoneSupport-WP/' . PHONESUPPORT_VERSION,
				),
				'body'    => file_get_contents( $path ), // phpcs:ignore WordPress.WP.AlternativeFunctions
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = wp_remote_retrieve_response_code( $res );
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( $code >= 400 ) {
			$err = is_array( $data ) && isset( $data['error'] ) ? $data['error'] : 'http_' . $code;
			return new WP_Error( 'phonesupport_' . $err, $err, array( 'status' => $code ) );
		}
		return is_array( $data ) ? $data : array();
	}

	public static function call_detail( $id ) {
		return self::request( 'GET', '/v1/calls/' . rawurlencode( $id ) );
	}

	public static function delete_recording( $id ) {
		return self::request( 'DELETE', '/v1/calls/' . rawurlencode( $id ) . '/recording' );
	}

	/**
	 * @param array|null $customer     Ordini del cliente collegato.
	 * @param bool       $order_lookup Il widget può verificare un ordine con numero + email (visitatori non collegati).
	 * @param bool       $cart         Il widget può aggiungere prodotti al carrello (opzione del negozio).
	 * @param string     $resume       Conversazione da riprendere dopo un cambio di pagina (firmata dal servizio).
	 * @param string     $lang         Lingua della pagina (codice di due lettere): la chiamata parte in quella lingua.
	 * @param string     $visitor_lang Lingua del browser del visitatore.
	 * @param bool       $no_mic       Il visitatore non ha il microfono: scrive le domande nel widget.
	 */
	public static function call_token( $customer = null, $order_lookup = false, $cart = false, $resume = '', $lang = '', $visitor_lang = '', $no_mic = false ) {
		$body = $customer ? array( 'customer' => $customer ) : array();
		if ( $resume ) {
			$body['resume'] = $resume;
		}
		if ( $lang ) {
			$body['lang'] = $lang;
		}
		if ( $visitor_lang && $visitor_lang !== $lang ) {
			$body['visitorLang'] = $visitor_lang;
		}
		if ( $order_lookup ) {
			$body['orderLookup'] = true;
		}
		if ( $cart ) {
			$body['cart'] = true;
		}
		// Il widget di questa versione mostra la riga per scrivere una parola: l'assistente può proporla.
		$body['text'] = true;
		if ( $no_mic ) {
			$body['noMic'] = true;
		}
		// Sito senza WooCommerce: l'assistente parla del sito, non di un negozio, e non ha ordini né carrello.
		if ( ! phonesupport_has_woocommerce() ) {
			$body['store'] = false;
		}
		return self::request( 'POST', '/v1/call-tokens', $body );
	}

	/** Lega alla chiamata in corso l'ordine verificato con numero + email. */
	public static function order_lookup( $token, $order ) {
		return self::request( 'POST', '/v1/order-lookup', array( 'token' => $token, 'order' => $order ) );
	}

	public static function checkout( $kind, $return_url, $pack_id = '', $plan = 'monthly' ) {
		$body = array(
			'kind'      => $kind,
			'returnUrl' => $return_url,
		);
		if ( 'topup' === $kind ) {
			$body['packId'] = $pack_id;
		} else {
			$body['plan'] = in_array( $plan, array( 'yearly', 'small' ), true ) ? $plan : 'monthly';
		}
		return self::request( 'POST', '/v1/billing/checkout', $body );
	}

	/** Cambio tra piano Small e Standard mensile sull'abbonamento in corso. */
	public static function change_plan( $plan ) {
		return self::request( 'POST', '/v1/billing/change-plan', array( 'plan' => 'small' === $plan ? 'small' : 'monthly' ) );
	}

	public static function portal( $return_url ) {
		return self::request( 'POST', '/v1/billing/portal', array( 'returnUrl' => $return_url ) );
	}
}
