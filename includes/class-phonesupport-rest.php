<?php
/**
 * Endpoint pubblico usato dal widget per ottenere un token di chiamata (60s).
 * Il token lo emette il backend PhoneSupport; la chiave API resta sul server.
 */

defined( 'ABSPATH' ) || exit;

class PhoneSupport_Rest {

	/** Token per IP al minuto. Nota: dietro un proxy/CDN REMOTE_ADDR è l'IP del proxy. */
	const RATE_LIMIT_PER_IP = 10;
	/** Token per l'intero sito al minuto (protezione da flood distribuito). */
	const RATE_LIMIT_SITE = 60;
	/** Verifiche d'ordine (numero + email): per chiamata, per IP all'ora, per sito all'ora. */
	const LOOKUP_PER_CALL = 3;
	const LOOKUP_PER_IP   = 10;
	const LOOKUP_SITE     = 200;

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes() {
		register_rest_route(
			'phonesupport/v1',
			'/token',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'token' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			'phonesupport/v1',
			'/order-lookup',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'order_lookup' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Visitatore non collegato durante una chiamata: verifica numero d'ordine + email di fatturazione e, se
	 * corrispondono, passa quell'ordine al backend legato alla chiamata (codice monouso ricevuto dal widget).
	 * Risposta uguale per ordine inesistente ed email sbagliata: non si può scoprire quali numeri esistono.
	 */
	public static function order_lookup( WP_REST_Request $req ) {
		if ( ! self::same_origin( $req ) ) {
			return new WP_Error( 'phonesupport_bad_origin', 'Invalid request', array( 'status' => 403 ) );
		}
		$status = PhoneSupport_Widget::cached_status();
		if ( empty( $status['ordersEnabled'] ) || ! phonesupport_has_woocommerce() || ! PhoneSupport_Api::is_connected() ) {
			return new WP_Error( 'phonesupport_unavailable', 'Not available', array( 'status' => 404 ) );
		}
		$token = (string) $req->get_param( 'token' );
		if ( ! preg_match( '/^[A-Za-z0-9_-]{20,100}$/', $token ) ) {
			return new WP_Error( 'phonesupport_bad_request', 'Invalid request', array( 'status' => 400 ) );
		}
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		if ( ! self::bump_for( 'phonesupport_ol_site', self::LOOKUP_SITE, HOUR_IN_SECONDS )
			|| ! self::bump_for( 'phonesupport_ol_ip_' . md5( $ip ), self::LOOKUP_PER_IP, HOUR_IN_SECONDS )
			|| ! self::bump_for( 'phonesupport_ol_call_' . md5( $token ), self::LOOKUP_PER_CALL, HOUR_IN_SECONDS ) ) {
			return new WP_Error( 'phonesupport_rate_limited', 'Too many attempts', array( 'status' => 429 ) );
		}
		$order = PhoneSupport_Customer::lookup( $req->get_param( 'number' ), $req->get_param( 'email' ) );
		if ( ! $order ) {
			return rest_ensure_response( array( 'found' => false ) );
		}
		$res = PhoneSupport_Api::order_lookup( $token, $order );
		if ( is_wp_error( $res ) ) {
			$code = (int) ( $res->get_error_data()['status'] ?? 502 );
			// 404: la chiamata è già finita (o il codice non vale).
			return new WP_Error( 'phonesupport_expired', 'Call ended', array( 'status' => 404 === $code ? 410 : 502 ) );
		}
		return rest_ensure_response( array( 'found' => true, 'number' => $order['number'] ) );
	}

	public static function token( WP_REST_Request $req ) {
		// Niente nonce: con la cache delle pagine scadrebbe, e un bot lo otterrebbe comunque.
		// Le difese vere sono: stessa origine, limiti qui, e limiti per visitatore sul backend
		// (1 chiamata alla volta per IP, N all'ora, token monouso da 60s legato all'Origin).
		if ( ! self::same_origin( $req ) ) {
			return new WP_Error( 'phonesupport_bad_origin', 'Invalid request', array( 'status' => 403 ) );
		}
		if ( ! self::within_rate_limit() ) {
			return new WP_Error( 'phonesupport_rate_limited', 'Troppe richieste, riprova tra poco', array( 'status' => 429 ) );
		}
		if ( ! PhoneSupport_Api::is_connected() ) {
			return new WP_Error( 'phonesupport_not_connected', 'Service not configured', array( 'status' => 503 ) );
		}
		// Modalità prova: il pulsante è nascosto ai visitatori, e anche le richieste dirette qui vanno rifiutate.
		if ( ! PhoneSupport_Widget::visible_to_current_user() ) {
			return new WP_Error( 'phonesupport_unavailable', 'Assistant unavailable', array( 'status' => 403 ) );
		}

		// Cliente collegato: l'utente è quello della sessione WordPress (cookie + nonce verificati da WP),
		// mai un dato inviato dal browser.
		$customer = null;
		$status   = PhoneSupport_Widget::cached_status();
		$orders   = ! empty( $status['ordersEnabled'] ) && phonesupport_has_woocommerce();
		if ( $orders && get_current_user_id() > 0 ) {
			$customer = PhoneSupport_Customer::context( get_current_user_id() );
		}

		// Visitatore non collegato con la funzione ordini attiva: può verificare un ordine con numero + email.
		// Conversazione da riprendere dopo un cambio di pagina: blob firmato dal servizio, che lo verifica.
		// Lingua della pagina da cui parte la chiamata (codice di due lettere).
		$resume = '';
		$lang   = '';
		$bl     = '';
		$no_mic = false;
		$raw    = (string) $req->get_body();
		if ( '' !== $raw && strlen( $raw ) <= 17000 ) {
			$json = json_decode( $raw, true );
			if ( is_array( $json ) && isset( $json['resume'] ) && is_string( $json['resume'] ) && strlen( $json['resume'] ) <= 16000 ) {
				$resume = $json['resume'];
			}
			if ( is_array( $json ) && isset( $json['lang'] ) && is_string( $json['lang'] ) && preg_match( '/^[a-z]{2}$/', $json['lang'] ) ) {
				$lang = $json['lang'];
			}
			// lingua del browser del visitatore, se diversa da quella della pagina
			if ( is_array( $json ) && isset( $json['bl'] ) && is_string( $json['bl'] ) && preg_match( '/^[a-z]{2}$/', $json['bl'] ) ) {
				$bl = $json['bl'];
			}
			// il visitatore non ha il microfono (assente o negato): scrive le domande nel widget
			if ( is_array( $json ) && isset( $json['nomic'] ) && true === $json['nomic'] ) {
				$no_mic = true;
			}
		}
		$res = PhoneSupport_Api::call_token( $customer, $orders && ! $customer, PhoneSupport_Widget::cart_enabled(), $resume, $lang, $bl, $no_mic );
		if ( is_wp_error( $res ) ) {
			$status = (int) ( $res->get_error_data()['status'] ?? 502 );
			// Non esponiamo al visitatore il motivo (es. credito esaurito).
			return new WP_Error( 'phonesupport_unavailable', 'Assistant unavailable', array( 'status' => 402 === $status ? 503 : $status ) );
		}
		return rest_ensure_response(
			array(
				'token' => $res['token'],
				'wsUrl' => $res['wsUrl'],
			)
		);
	}

	private static function origin_of( $url ) {
		$p = wp_parse_url( (string) $url );
		if ( empty( $p['scheme'] ) || empty( $p['host'] ) ) {
			return '';
		}
		return strtolower( $p['scheme'] . '://' . $p['host'] . ( isset( $p['port'] ) ? ':' . $p['port'] : '' ) );
	}

	private static function same_origin( WP_REST_Request $req ) {
		$origin = (string) $req->get_header( 'origin' );
		if ( '' === $origin ) {
			$origin = (string) $req->get_header( 'referer' );
		}
		return '' !== $origin && self::origin_of( $origin ) === self::origin_of( home_url() );
	}

	private static function bump( $key, $limit ) {
		$n = (int) get_transient( $key );
		if ( $n >= $limit ) {
			return false;
		}
		set_transient( $key, $n + 1, MINUTE_IN_SECONDS );
		return true;
	}

	private static function bump_for( $key, $limit, $ttl ) {
		$n = (int) get_transient( $key );
		if ( $n >= $limit ) {
			return false;
		}
		set_transient( $key, $n + 1, $ttl );
		return true;
	}

	private static function within_rate_limit() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		return self::bump( 'phonesupport_rl_site', self::RATE_LIMIT_SITE )
			&& self::bump( 'phonesupport_rl_' . md5( $ip ), self::RATE_LIMIT_PER_IP );
	}
}
