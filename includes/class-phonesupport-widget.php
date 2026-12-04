<?php
/**
 * Pulsante di chiamata nel frontend del negozio.
 */

defined( 'ABSPATH' ) || exit;

class PhoneSupport_Widget {

	const STATUS_TRANSIENT = 'phonesupport_can_call';

	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	public static function options() {
		return wp_parse_args(
			(array) get_option( 'phonesupport_widget', array() ),
			array(
				'position' => 'right',
				'label'    => '',
				'color'    => '#2563eb',
				// l'assistente può aggiungere prodotti al carrello del visitatore (Store API di WooCommerce)
				'cart'     => true,
				// "all": tutti i visitatori; "staff": solo amministratori, editor e shop manager (prova nascosta)
				'visibility' => 'all',
			)
		);
	}

	/** Ruoli che vedono il pulsante in modalità prova (filtro phonesupport_test_roles). */
	public static function test_roles() {
		return (array) apply_filters( 'phonesupport_test_roles', array( 'administrator', 'editor', 'shop_manager' ) );
	}

	/** Modalità prova: il pulsante è visibile solo allo staff del sito. */
	public static function staff_only() {
		return 'staff' === self::options()['visibility'];
	}

	/** L'utente collegato ha uno dei ruoli dello staff (o è super admin della rete). */
	public static function is_staff() {
		if ( ! is_user_logged_in() ) {
			return false;
		}
		if ( is_multisite() && is_super_admin() ) {
			return true;
		}
		return (bool) array_intersect( self::test_roles(), (array) wp_get_current_user()->roles );
	}

	/** Il visitatore attuale può vedere il pulsante e chiamare. */
	public static function visible_to_current_user() {
		return ! self::staff_only() || self::is_staff();
	}

	/** Aggiunta al carrello a voce: opzione attiva e WooCommerce con la Store API. */
	public static function cart_enabled() {
		$o = self::options();
		return ! empty( $o['cart'] ) && function_exists( 'wc_get_cart_url' ) && class_exists( 'Automattic\\WooCommerce\\StoreApi\\StoreApi' );
	}

	/**
	 * Salva in cache lo stato che serve al widget (evita una chiamata al backend a ogni pagina):
	 * se può essere mostrato e cosa dire al visitatore sulla registrazione.
	 */
	public static function cache_status( $tenant ) {
		if ( is_array( $tenant ) && isset( $tenant['canCall'] ) ) {
			$s = $tenant['settings'] ?? array();
			set_transient(
				self::STATUS_TRANSIENT,
				array(
					'canCall'   => (bool) $tenant['canCall'],
					'recording' => ! empty( $s['recordAudio'] ) || ! empty( $s['recordTranscripts'] ),
					'days'      => (int) ( $s['retentionDays'] ?? 30 ),
					'ordersEnabled' => ! empty( $s['ordersEnabled'] ),
				),
				5 * MINUTE_IN_SECONDS
			);
		}
	}

	public static function cached_status() {
		$s = get_transient( self::STATUS_TRANSIENT );
		return is_array( $s ) ? $s : self::status();
	}

	private static function status() {
		if ( ! PhoneSupport_Api::is_connected() ) {
			return null;
		}
		$cached = get_transient( self::STATUS_TRANSIENT );
		if ( ! is_array( $cached ) ) {
			$tenant = PhoneSupport_Api::tenant();
			if ( is_wp_error( $tenant ) ) {
				set_transient( self::STATUS_TRANSIENT, array( 'canCall' => false ), MINUTE_IN_SECONDS );
				return null;
			}
			self::cache_status( $tenant );
			$cached = get_transient( self::STATUS_TRANSIENT );
		}
		return is_array( $cached ) ? $cached : null;
	}

	public static function enqueue() {
		$status = self::status();
		if ( is_admin() || empty( $status['canCall'] ) || ! self::visible_to_current_user() ) {
			return;
		}
		$notice = __( 'You are talking to an AI-powered virtual assistant.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . ' ';
		$notice .= ! empty( $status['recording'] )
			/* translators: %d: days */
			? sprintf( __( 'The conversation is recorded and kept for %d days to handle your request.', 'phonesupport-ai-voice-assistant-for-woocommerce' ), (int) $status['days'] )
			: __( 'The conversation is not recorded.', 'phonesupport-ai-voice-assistant-for-woocommerce' );
		$o = self::options();
		wp_enqueue_style( 'phonesupport-widget', PHONESUPPORT_URL . 'assets/css/widget.css', array(), phonesupport_asset_version( 'assets/css/widget.css' ) );
		wp_enqueue_script( 'phonesupport-widget', PHONESUPPORT_URL . 'assets/js/widget.js', array(), phonesupport_asset_version( 'assets/js/widget.js' ), array( 'in_footer' => true, 'strategy' => 'defer' ) );
		wp_localize_script(
			'phonesupport-widget',
			'phonesupportConfig',
			array(
				'tokenUrl' => esc_url_raw( rest_url( 'phonesupport/v1/token' ) ),
				// Solo per i clienti collegati (pagine di norma non in cache): permette a WordPress
				// di riconoscere l'utente e passare i suoi ordini all'assistente.
				// In modalità prova serve sempre: il token si dà solo allo staff, che va riconosciuto.
				'nonce'    => ( ! empty( $status['ordersEnabled'] ) && is_user_logged_in() ) || self::staff_only() ? wp_create_nonce( 'wp_rest' ) : '',
				'position' => $o['position'],
				'color'    => $o['color'],
				'privacy'  => esc_url_raw( get_privacy_policy_url() ),
				// Verifica dell'ordine con numero + email per i visitatori non collegati (funzione ordini attiva).
				'lookupUrl' => ! empty( $status['ordersEnabled'] ) ? esc_url_raw( rest_url( 'phonesupport/v1/order-lookup' ) ) : '',
				// Aggiunta al carrello a voce (Store API di WooCommerce sul carrello di questo browser).
				'storeApi'  => self::cart_enabled() ? esc_url_raw( rest_url( 'wc/store/v1/' ) ) : '',
				'cartUrl'   => self::cart_enabled() ? esc_url_raw( wc_get_cart_url() ) : '',
				// Testo durante la chiamata: l'ultima frase dell'assistente resta scritta e il visitatore può scrivere
				// una parola che a voce non si capisce (nomi, codici, indirizzi).
				'text'      => true,
				'i18n'     => array(
					'label'      => $o['label'] ? $o['label'] : __( 'Talk to us', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'connecting' => __( 'Connecting…', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'listening'  => __( 'Listening…', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'speaking'   => __( 'Speaking…', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'hangup'     => __( 'End', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'ended'      => __( 'Call ended', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'micDenied'  => __( 'Allow microphone access to talk to the assistant.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'micAsk'     => __( 'Allow the microphone when your browser asks, to talk to the assistant.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'noMic'      => __( 'No microphone: type your question below. The assistant answers out loud and in writing.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'error'      => __( 'The assistant isn\'t available right now. Please try again later.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'busy'       => __( 'All lines are busy right now. Please try again in a minute.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'aiNotice'   => $notice,
					'privacyLink'=> __( 'Privacy', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					// Riepilogo via email (usati solo se il negozio l'ha attivato).
					'recapOpen'        => __( 'Email me a summary', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'recapTitle'       => __( 'Get the summary by email', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'recapHint'        => __( 'Type your email here, or say it to the assistant.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'recapPlaceholder' => __( 'you@example.com', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'recapSend'        => __( 'Send', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					/* translators: %s: email address */
					'recapHeard'       => __( 'The assistant heard %s. Correct it here if needed.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					/* translators: %s: email address */
					'recapSaved'       => __( 'The summary will be sent to %s when the call ends.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'recapInvalid'     => __( 'This email address doesn\'t look right.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'recapLimit'       => __( 'We can\'t send more summaries to this address right now. Please try again later.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'recapExpired'     => __( 'It\'s too late to ask for the summary of this call.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'recapPrivacy'     => __( 'Your email is used only to send this summary and is then deleted.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'contactOpen' => __( 'Ask to be contacted', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'contactTitle' => __( 'Leave your contact details', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'contactHint' => __( 'Write your details here, or tell them to the assistant.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'contactName' => __( 'Name', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'contactPhone' => __( 'Phone', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'contactEmail' => __( 'Email', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'contactMessage' => __( 'How can we help?', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'contactSend' => __( 'Send', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'contactHeard' => __( 'This is what the assistant took down. Correct it here if needed and press Send.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'contactSaved' => __( 'Thanks! Your request will be forwarded when the call ends.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'contactMissing' => __( 'Enter a phone number or an email address.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'contactInvalidPhone' => __( 'This phone number doesn\'t look right.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'contactLimit' => __( 'We can\'t take your request right now. Please use the contact details on the site.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'contactExpired' => __( 'It\'s too late to send a request for this call.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'contactPrivacy' => __( 'Your details are used only to get back to you about this request and are then deleted from our servers.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'close'            => __( 'Close', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'linksLabel'       => __( 'Pages mentioned in the call', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					// Verifica dell'ordine (visitatori non collegati).
					'orderTitle'    => __( 'Find your order', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'orderHint'     => __( 'Type the order number and the email you used for the purchase.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'orderNumber'   => __( 'Order number', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'orderEmail'    => __( 'Email used for the order', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'orderSend'     => __( 'Check', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					/* translators: %s: order number */
					'orderFound'    => __( 'Order %s found: tell the assistant you are done.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'orderNotFound' => __( 'We couldn\'t find an order with these details. Please check them and try again.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'orderLimit'    => __( 'Too many attempts. Please contact the store.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'orderExpired'  => __( 'This call has ended.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'orderPrivacy'  => __( 'Used only to find your order during this call.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'cartView'      => __( 'View your cart', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'resume'        => __( 'Resume the conversation', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'navNote'       => __( 'If you change page in this tab, the call ends. Links open in a new tab.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'textOpen'        => __( 'Type here', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'textPlaceholder' => __( 'Name, code, address…', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'textSend'        => __( 'Send', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					/* translators: %s: the word or phrase the visitor typed */
					'textSent'        => __( 'Sent to the assistant: “%s”', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'captionLabel'    => __( 'What the assistant just said', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
				),
			)
		);
	}
}
