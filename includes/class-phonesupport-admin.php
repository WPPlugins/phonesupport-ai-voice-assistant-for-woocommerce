<?php
/**
 * Pannello di controllo: WooCommerce → PhoneSupport, oppure Impostazioni → PhoneSupport sui siti senza WooCommerce.
 */

defined( 'ABSPATH' ) || exit;

class PhoneSupport_Admin {

	const SLUG = 'phonesupport';

	/** Opzione: momento in cui l'invito alla recensione è stato chiuso. */
	const REVIEW_OPTION = 'phonesupport_review_dismissed';

	/** Chiamate concluse e di almeno 30 secondi prima di chiedere una recensione. */
	const REVIEW_MIN_CALLS = 3;

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		foreach ( array( 'register', 'verify', 'resend', 'save', 'checkout', 'change_plan', 'portal', 'disconnect', 'rotate', 'kb_scan', 'kb_pdf', 'kb_delete', 'kb_clear', 'kb_auto', 'call_delete', 'accept_dpa', 'auto_topup', 'review_dismiss' ) as $action ) {
			add_action( 'admin_post_phonesupport_' . $action, array( __CLASS__, 'handle_' . $action ) );
		}
		add_action( 'wp_ajax_phonesupport_kb_estimate', array( __CLASS__, 'ajax_kb_estimate' ) );
		add_action( 'wp_ajax_phonesupport_kb_step', array( __CLASS__, 'ajax_kb_step' ) );
	}

	/** Chi può gestire PhoneSupport: chi gestisce il negozio, oppure gli amministratori se WooCommerce non c'è. */
	public static function capability() {
		return phonesupport_has_woocommerce() ? 'manage_woocommerce' : 'manage_options';
	}

	public static function menu() {
		if ( phonesupport_has_woocommerce() ) {
			add_submenu_page( 'woocommerce', 'PhoneSupport', 'PhoneSupport', 'manage_woocommerce', self::SLUG, array( __CLASS__, 'render' ) );
		} else {
			add_options_page( 'PhoneSupport', 'PhoneSupport', 'manage_options', self::SLUG, array( __CLASS__, 'render' ) );
		}
	}

	public static function assets( $hook ) {
		if ( ! in_array( $hook, array( 'woocommerce_page_' . self::SLUG, 'settings_page_' . self::SLUG ), true ) ) {
			return;
		}
		wp_enqueue_style( 'phonesupport-admin', PHONESUPPORT_URL . 'assets/css/admin.css', array(), phonesupport_asset_version( 'assets/css/admin.css' ) );
		wp_enqueue_script( 'phonesupport-admin', PHONESUPPORT_URL . 'assets/js/admin.js', array(), phonesupport_asset_version( 'assets/js/admin.js' ), true );
		wp_localize_script(
			'phonesupport-admin',
			'phonesupportKb',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'phonesupport_kb_ajax' ),
				'i18n'    => array(
					/* translators: 1: number of products, 2: duration (e.g. "about 4 minutes") */
					'estimate'   => __( 'Your store has %1$s products to read. The scan will take %2$s. Keep this page open until it finishes: you can keep working in another tab.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					/* translators: %s: maximum number of products */
					'overMax'    => __( 'Only the first %s products will be read (in the order of your catalog).', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'start'      => __( 'Start scan', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'cancel'     => __( 'Cancel', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'stop'       => __( 'Stop', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'checking'   => __( 'Counting products…', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'pages'      => __( 'Reading pages, categories and store settings…', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'sitePages'  => __( 'Reading pages and posts…', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					/* translators: 1: products read, 2: total products, 3: time left */
					'progress'   => __( 'Products read: %1$s of %2$s. Time left: %3$s.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'finishing'  => __( 'Saving…', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'stopped'    => __( 'Scan stopped. The assistant keeps using the previous content.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'leave'      => __( 'The scan is still running. If you leave this page it will stop.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'error'      => __( 'The scan did not complete. The assistant keeps using the previous content. Please try again.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'lessMinute' => __( 'less than a minute', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'aboutMin'   => __( 'about 1 minute', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					/* translators: %s: number of minutes */
					'aboutMins'  => __( 'about %s minutes', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					/* translators: 1: hours, 2: minutes */
					'aboutHours' => __( 'about %1$s h %2$s min', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
				),
			)
		);
	}

	private static function page_url( $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'admin.php' ) );
	}

	/** Solo chi gestisce il negozio (o il sito); il nonce è verificato da ogni handler con check_admin_referer(). */
	private static function guard() {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'Permission denied.', 'phonesupport-ai-voice-assistant-for-woocommerce' ), 403 );
		}
	}

	private static function back( $notice, $type = 'success' ) {
		wp_safe_redirect( self::page_url( array( 'phonesupport_notice' => rawurlencode( $notice ), 'phonesupport_type' => $type ) ) );
		exit;
	}

	private static function error_message( WP_Error $err ) {
		$map = array(
			'already_subscribed' => __( 'You already have an active subscription.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
			'unknown_voice'      => __( 'Invalid voice.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
			'invalid_license_key'=> __( 'Invalid API key: reconnect your site.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
			'bad_return_url'     => __( 'The site URL does not match the registered one.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
			'invalid_code'          => __( 'Incorrect code.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
			'code_expired'          => __( 'The code has expired: request a new one.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
			'too_many_attempts'     => __( 'Too many attempts: request a new code.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
			'no_code'               => __( 'Request a new code.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
			'resend_too_soon'       => __( 'Wait a minute before requesting a new code.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
			'already_verified'      => __( 'Email already verified.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
			'email_not_verified'    => __( 'Verify your email first.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
			'subscription_required' => __( 'Top-ups are available with an active subscription.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
			'validation'            => __( 'Invalid data.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
			'auto_topup_consent_required' => __( 'To turn on automatic top-up, tick the authorisation box.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
			'unknown_pack'          => __( 'Choose a top-up.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
			'dpa_update_required'   => __( 'To turn on this feature, first accept the updated Data Processing Agreement (box above).', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
			'rate_limited'          => __( 'Too many requests, try again in a few minutes.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
			'not_a_pdf'             => __( 'The file is not a valid PDF.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
			'pdf_unreadable'        => __( 'Unable to read the PDF (damaged or password-protected file).', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
			'pdf_no_text'           => __( 'The PDF contains no text: it looks like a scan. Upload a PDF with selectable text.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
			'too_many_pages'        => __( 'The PDF is too long (maximum 300 pages).', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
			'too_many_pdfs'         => __( 'You have reached the maximum number of PDFs: delete one to upload another.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
			'managed_by_agency'     => __( 'Payments for this site are managed by its agency from the PhoneSupport web dashboard.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
			'http_413'              => __( 'The file is too large (maximum 10 MB).', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
		);
		$code = $err->get_error_message();
		return $map[ $code ] ?? sprintf( /* translators: %s: error code */ __( 'PhoneSupport service error: %s', 'phonesupport-ai-voice-assistant-for-woocommerce' ), $code );
	}

	// ---------------------------------------------------------------- actions

	public static function handle_register() {
		self::guard();
		check_admin_referer( 'phonesupport_register' );
		$accepted = ! empty( $_POST['accept_dpa'] );
		$existing = isset( $_POST['license_key'] ) ? sanitize_text_field( wp_unslash( $_POST['license_key'] ) ) : '';
		if ( '' !== $existing ) {
			update_option( PhoneSupport_Api::OPTION_KEY, $existing, false );
			$check = PhoneSupport_Api::tenant();
			if ( is_wp_error( $check ) ) {
				delete_option( PhoneSupport_Api::OPTION_KEY );
				self::back( self::error_message( $check ), 'error' );
			}
			if ( $accepted && empty( $check['dpa']['accepted'] ) ) {
				PhoneSupport_Api::accept_dpa();
			}
			PhoneSupport_Api::update_settings( array() );
			self::back( __( 'Site reconnected to PhoneSupport.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) );
		}
		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		if ( ! is_email( $email ) ) {
			self::back( __( 'Enter a valid email address.', 'phonesupport-ai-voice-assistant-for-woocommerce' ), 'error' );
		}
		if ( ! $accepted ) {
			self::back( __( 'To activate PhoneSupport you must accept the Terms of Service and the Data Processing Agreement.', 'phonesupport-ai-voice-assistant-for-woocommerce' ), 'error' );
		}
		$res = PhoneSupport_Api::register( $email, ! empty( $_POST['marketing'] ) );
		if ( is_wp_error( $res ) ) {
			self::back( self::error_message( $res ), 'error' );
		}
		if ( empty( $res['emailSent'] ) ) {
			self::back( __( 'Site connected, but we couldn\'t send the email: request a new code.', 'phonesupport-ai-voice-assistant-for-woocommerce' ), 'error' );
		}
		/* translators: %s: email address */
		self::back( sprintf( __( 'We sent a verification code to %s.', 'phonesupport-ai-voice-assistant-for-woocommerce' ), $email ) );
	}

	public static function handle_verify() {
		self::guard();
		check_admin_referer( 'phonesupport_verify' );
		$code = isset( $_POST['code'] ) ? preg_replace( '/\D/', '', sanitize_text_field( wp_unslash( $_POST['code'] ) ) ) : '';
		if ( 6 !== strlen( $code ) ) {
			self::back( __( 'The code has 6 digits.', 'phonesupport-ai-voice-assistant-for-woocommerce' ), 'error' );
		}
		$res = PhoneSupport_Api::verify_email( $code );
		if ( is_wp_error( $res ) ) {
			self::back( self::error_message( $res ), 'error' );
		}
		PhoneSupport_Widget::cache_status( $res['tenant'] );
		if ( ! empty( $res['trialGranted'] ) ) {
			/* translators: %d: trial minutes */
			self::back( sprintf( ( phonesupport_has_woocommerce() ? __( 'Email verified! You have %d free trial minutes: the call button is already live in your store.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) : __( 'Email verified! You have %d free trial minutes: the call button is already live on your site.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) ), (int) $res['tenant']['trialMinutes'] ) );
		}
		if ( ! empty( $res['tenant']['subscription']['trial']['eligible'] ) ) {
			/* translators: %d: trial days */
			self::back( sprintf( __( 'Email verified! Start the %d-day free trial below to switch on the call button.', 'phonesupport-ai-voice-assistant-for-woocommerce' ), (int) $res['tenant']['subscription']['trial']['days'] ) );
		}
		self::back( __( 'Email verified. The free trial has already been used with this address: subscribe to get started.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) );
	}

	public static function handle_resend() {
		self::guard();
		check_admin_referer( 'phonesupport_resend' );
		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		if ( '' !== $email && ! is_email( $email ) ) {
			self::back( __( 'Enter a valid email address.', 'phonesupport-ai-voice-assistant-for-woocommerce' ), 'error' );
		}
		$res = PhoneSupport_Api::resend_code( $email );
		if ( is_wp_error( $res ) ) {
			self::back( self::error_message( $res ), 'error' );
		}
		/* translators: %s: email address */
		self::back( sprintf( __( 'New code sent to %s.', 'phonesupport-ai-voice-assistant-for-woocommerce' ), $res['email'] ) );
	}

	/** Email del negozio per le risposte ai riepiloghi: quella di WooCommerce, altrimenti quella del sito. */
	private static function store_email() {
		$email = sanitize_email( (string) get_option( 'woocommerce_email_from_address' ) );
		if ( ! is_email( $email ) ) {
			$email = sanitize_email( (string) get_option( 'admin_email' ) );
		}
		return is_email( $email ) ? $email : '';
	}

	public static function handle_save() {
		self::guard();
		check_admin_referer( 'phonesupport_save' );
		$p = wp_unslash( $_POST );

		$limits = array();
		if ( isset( $p['lim_minutes'], $p['lim_hour'], $p['lim_concurrent'] ) ) {
			$limits = array(
				'callMaxMinutes'         => max( 1, absint( $p['lim_minutes'] ) ),
				'callsPerVisitorPerHour' => max( 1, absint( $p['lim_hour'] ) ),
				'maxConcurrentCalls'     => max( 1, absint( $p['lim_concurrent'] ) ),
			);
		}
		$res = PhoneSupport_Api::update_settings(
			$limits + array(
				'enabled'        => ! empty( $p['enabled'] ),
				'voiceId'        => sanitize_text_field( $p['voice_id'] ?? '' ),
				'language'       => sanitize_key( $p['language'] ?? 'it' ),
				'welcomeMessage' => sanitize_text_field( $p['welcome_message'] ?? '' ),
				'systemPrompt'   => sanitize_textarea_field( $p['system_prompt'] ?? '' ),
				// Promozioni in corso (banner e popup che l'assistente non vede dal sito), con ultimo giorno facoltativo.
				'promoText'      => mb_substr( sanitize_textarea_field( $p['promo_text'] ?? '' ), 0, 1500 ),
				'promoUntil'     => preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $p['promo_until'] ?? '' ) ) ? (string) $p['promo_until'] : '',
				'recordAudio'       => ! empty( $p['record_audio'] ),
				'recordTranscripts' => ! empty( $p['record_transcripts'] ),
				'retentionDays'     => in_array( (int) ( $p['retention_days'] ?? 30 ), array( 7, 30, 90, 365 ), true ) ? (int) $p['retention_days'] : 30,
				'ordersEnabled'     => ! empty( $p['orders_enabled'] ),
				'recapEnabled'           => ! empty( $p['recap_enabled'] ),
				'recapCopyToStore'       => ! empty( $p['recap_copy'] ),
				'recapIncludeTranscript' => ! empty( $p['recap_transcript'] ),
				'contactEnabled'         => ! empty( $p['contact_enabled'] ),
				// Mittente visibile e indirizzo di risposta dei riepiloghi via email.
				'storeName'              => mb_substr( wp_strip_all_tags( get_bloginfo( 'name' ) ), 0, 120 ),
				'storeEmail'             => self::store_email(),
			)
		);

		update_option(
			'phonesupport_widget',
			array(
				'position' => in_array( $p['position'] ?? '', array( 'right', 'left' ), true ) ? $p['position'] : 'right',
				'label'    => sanitize_text_field( $p['label'] ?? '' ),
				'color'    => sanitize_hex_color( $p['color'] ?? '' ) ?: '#2563eb',
				'cart'     => ! empty( $p['cart_enabled'] ),
				'visibility' => 'staff' === ( $p['visibility'] ?? '' ) ? 'staff' : 'all',
			)
		);

		if ( is_wp_error( $res ) ) {
			self::back( self::error_message( $res ), 'error' );
		}
		PhoneSupport_Widget::cache_status( $res );
		self::back( __( 'Settings saved.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) );
	}

	public static function handle_checkout() {
		self::guard();
		check_admin_referer( 'phonesupport_checkout' );
		$kind = isset( $_POST['kind'] ) && 'topup' === $_POST['kind'] ? 'topup' : 'subscription';
		$pack = isset( $_POST['pack'] ) ? sanitize_key( wp_unslash( $_POST['pack'] ) ) : '';
		$plan = isset( $_POST['plan'] ) ? sanitize_key( wp_unslash( $_POST['plan'] ) ) : 'monthly';
		$plan = in_array( $plan, array( 'yearly', 'small' ), true ) ? $plan : 'monthly';
		$res  = PhoneSupport_Api::checkout( $kind, self::page_url(), $pack, $plan );
		if ( is_wp_error( $res ) || empty( $res['url'] ) ) {
			self::back( is_wp_error( $res ) ? self::error_message( $res ) : __( 'Checkout unavailable.', 'phonesupport-ai-voice-assistant-for-woocommerce' ), 'error' );
		}
		wp_redirect( $res['url'] ); // phpcs:ignore WordPress.Security.SafeRedirect -- URL Stripe dal nostro backend
		exit;
	}

	public static function handle_auto_topup() {
		self::guard();
		check_admin_referer( 'phonesupport_auto_topup' );
		$enabled  = ! empty( $_POST['auto_enabled'] );
		$settings = array(
			'autoTopupEnabled'      => $enabled,
			'autoTopupPackId'       => isset( $_POST['auto_pack'] ) ? sanitize_key( wp_unslash( $_POST['auto_pack'] ) ) : '',
			'autoTopupMonthlyLimit' => isset( $_POST['auto_limit'] ) ? absint( $_POST['auto_limit'] ) : 3,
		);
		if ( $enabled && ! empty( $_POST['auto_consent'] ) ) {
			$settings['autoTopupConsent'] = true;
		}
		$res = PhoneSupport_Api::update_settings( $settings );
		if ( is_wp_error( $res ) ) {
			self::back( self::error_message( $res ), 'error' );
		}
		self::back( $enabled ? __( 'Automatic top-up is on.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) : __( 'Automatic top-up is off.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) );
	}

	public static function handle_change_plan() {
		self::guard();
		check_admin_referer( 'phonesupport_change_plan' );
		$plan = isset( $_POST['plan'] ) && 'small' === sanitize_key( wp_unslash( $_POST['plan'] ) ) ? 'small' : 'monthly';
		$res  = PhoneSupport_Api::change_plan( $plan );
		if ( is_wp_error( $res ) ) {
			self::back( self::error_message( $res ), 'error' );
		}
		self::back( __( 'Plan changed.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) );
	}

	public static function handle_portal() {
		self::guard();
		check_admin_referer( 'phonesupport_portal' );
		$res = PhoneSupport_Api::portal( self::page_url() );
		if ( is_wp_error( $res ) || empty( $res['url'] ) ) {
			self::back( is_wp_error( $res ) ? self::error_message( $res ) : __( 'Billing portal unavailable.', 'phonesupport-ai-voice-assistant-for-woocommerce' ), 'error' );
		}
		wp_redirect( $res['url'] ); // phpcs:ignore WordPress.Security.SafeRedirect
		exit;
	}

	public static function handle_rotate() {
		self::guard();
		check_admin_referer( 'phonesupport_rotate' );
		$res = PhoneSupport_Api::rotate_key();
		if ( is_wp_error( $res ) ) {
			self::back( self::error_message( $res ), 'error' );
		}
		self::back( __( 'New API key generated. The previous one no longer works.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) );
	}

	// ---------------------------------------------------------------- conoscenze

	public static function handle_kb_scan() {
		self::guard();
		check_admin_referer( 'phonesupport_kb_scan' );
		// Senza JavaScript: tutta la scansione in questa richiesta (con JavaScript il pannello la fa a blocchi).
		$res = PhoneSupport_Knowledge::sync();
		if ( is_wp_error( $res ) ) {
			self::back( self::error_message( $res ), 'error' );
		}
		self::back( self::scan_notice( $res ) );
	}

	/** Scansione dal pannello, passo 1: quanti prodotti e quanto tempo serve (il negoziante conferma). */
	public static function ajax_kb_estimate() {
		check_ajax_referer( 'phonesupport_kb_ajax' );
		if ( ! current_user_can( self::capability() ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) ), 403 );
		}
		$e = PhoneSupport_Knowledge::estimate();
		$e['syncId'] = PhoneSupport_Knowledge::new_sync_id();
		wp_send_json_success( $e );
	}

	/** Scansione dal pannello, passo 2: un blocco alla volta (nessun limite di tempo dell'hosting per i cataloghi grandi). */
	public static function ajax_kb_step() {
		check_ajax_referer( 'phonesupport_kb_ajax' );
		if ( ! current_user_can( self::capability() ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) ), 403 );
		}
		$sync_id = isset( $_POST['sync_id'] ) ? sanitize_text_field( wp_unslash( $_POST['sync_id'] ) ) : '';
		$step    = isset( $_POST['step'] ) ? absint( $_POST['step'] ) : 0;
		if ( ! preg_match( '/^[A-Za-z0-9]{8,40}$/', $sync_id ) ) {
			wp_send_json_error( array( 'message' => 'bad_sync_id' ), 400 );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, Squiz.PHP.DiscouragedFunctions.Discouraged
		}
		$res = PhoneSupport_Knowledge::sync_step( $sync_id, $step, true );
		if ( is_wp_error( $res ) ) {
			wp_send_json_error( array( 'message' => self::error_message( $res ) ) );
		}
		$out = array(
			'done'     => $res['done'],
			'next'     => $res['next'],
			'products' => $res['products'],
		);
		if ( $res['done'] ) {
			$out['redirect'] = self::page_url(
				array(
					'phonesupport_notice' => rawurlencode( self::scan_notice( $res['summary'] ) ),
					'phonesupport_type'   => 'success',
				)
			);
		}
		wp_send_json_success( $out );
	}

	private static function scan_notice( array $summary ) {
		if ( ! phonesupport_has_woocommerce() ) {
			/* translators: %d: pages and posts */
			return sprintf( __( 'Site scanned: %d pages and posts are now available to the assistant.', 'phonesupport-ai-voice-assistant-for-woocommerce' ), (int) ( $summary['site']['pages'] ?? 0 ) );
		}
		return sprintf(
			/* translators: 1: products, 2: pages */
			__( 'Site scanned: %1$d products and %2$d pages are now available to the assistant.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
			(int) ( $summary['site']['products'] ?? 0 ),
			(int) ( $summary['site']['pages'] ?? 0 )
		);
	}

	public static function handle_kb_pdf() {
		self::guard();
		check_admin_referer( 'phonesupport_kb_pdf' );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- file temporaneo di PHP, controllato sotto
		$file = $_FILES['pdf'] ?? null;
		if ( ! $file || UPLOAD_ERR_OK !== $file['error'] || ! is_uploaded_file( $file['tmp_name'] ) ) {
			$too_big = $file && in_array( $file['error'], array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true );
			self::back( $too_big ? __( 'The file is too large for the server.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) : __( 'Select a PDF file.', 'phonesupport-ai-voice-assistant-for-woocommerce' ), 'error' );
		}
		if ( $file['size'] > 10 * MB_IN_BYTES ) {
			self::back( __( 'The file is too large (maximum 10 MB).', 'phonesupport-ai-voice-assistant-for-woocommerce' ), 'error' );
		}
		$check = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'], array( 'pdf' => 'application/pdf' ) );
		if ( 'pdf' !== $check['ext'] ) {
			self::back( __( 'The file is not a valid PDF.', 'phonesupport-ai-voice-assistant-for-woocommerce' ), 'error' );
		}
		$res = PhoneSupport_Api::upload_pdf( $file['tmp_name'], sanitize_file_name( $file['name'] ) );
		if ( is_wp_error( $res ) ) {
			self::back( self::error_message( $res ), 'error' );
		}
		/* translators: %s: file name */
		self::back( sprintf( __( 'PDF “%s” uploaded: the assistant now knows its content.', 'phonesupport-ai-voice-assistant-for-woocommerce' ), sanitize_file_name( $file['name'] ) ) );
	}

	public static function handle_kb_delete() {
		self::guard();
		check_admin_referer( 'phonesupport_kb_delete' );
		$id  = isset( $_POST['doc'] ) ? sanitize_text_field( wp_unslash( $_POST['doc'] ) ) : '';
		$res = PhoneSupport_Api::delete_knowledge_doc( $id );
		if ( is_wp_error( $res ) ) {
			self::back( self::error_message( $res ), 'error' );
		}
		self::back( __( 'Document deleted.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) );
	}

	public static function handle_kb_clear() {
		self::guard();
		check_admin_referer( 'phonesupport_kb_clear' );
		$res = PhoneSupport_Api::clear_site_knowledge();
		PhoneSupport_Knowledge::set_auto( false );
		if ( is_wp_error( $res ) ) {
			self::back( self::error_message( $res ), 'error' );
		}
		self::back( __( 'Site content removed from the assistant.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) );
	}

	public static function handle_kb_auto() {
		self::guard();
		check_admin_referer( 'phonesupport_kb_auto' );
		PhoneSupport_Knowledge::set_auto( ! empty( $_POST['auto'] ) );
		self::back( PhoneSupport_Knowledge::auto_enabled() ? __( 'Automatic updates enabled.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) : __( 'Automatic refresh disabled.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) );
	}

	public static function handle_call_delete() {
		self::guard();
		check_admin_referer( 'phonesupport_call_delete' );
		$id  = isset( $_POST['call'] ) ? sanitize_text_field( wp_unslash( $_POST['call'] ) ) : '';
		$res = PhoneSupport_Api::delete_recording( $id );
		if ( is_wp_error( $res ) ) {
			self::back( self::error_message( $res ), 'error' );
		}
		wp_safe_redirect( self::page_url( array( 'call' => $id, 'phonesupport_notice' => rawurlencode( __( 'Recording and transcript permanently deleted.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) ), 'phonesupport_type' => 'success' ) ) );
		exit;
	}

	public static function handle_accept_dpa() {
		self::guard();
		check_admin_referer( 'phonesupport_accept_dpa' );
		if ( empty( $_POST['accept_dpa'] ) ) {
			self::back( __( 'Tick the box to accept the agreement.', 'phonesupport-ai-voice-assistant-for-woocommerce' ), 'error' );
		}
		$res = PhoneSupport_Api::accept_dpa();
		if ( is_wp_error( $res ) ) {
			self::back( self::error_message( $res ), 'error' );
		}
		PhoneSupport_Widget::cache_status( $res );
		self::back( __( 'Data Processing Agreement accepted.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) );
	}

	public static function handle_disconnect() {
		self::guard();
		check_admin_referer( 'phonesupport_disconnect' );
		delete_option( PhoneSupport_Api::OPTION_KEY );
		delete_transient( PhoneSupport_Widget::STATUS_TRANSIENT );
		self::back( __( 'Site disconnected from PhoneSupport.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) );
	}

	/** Invito alla recensione: non mostrarlo più. */
	public static function handle_review_dismiss() {
		self::guard();
		check_admin_referer( 'phonesupport_review_dismiss' );
		update_option( self::REVIEW_OPTION, time(), false );
		wp_safe_redirect( self::page_url() );
		exit;
	}

	// ---------------------------------------------------------------- render

	private static function form_open( $action, $multipart = false ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( $multipart ? ' enctype="multipart/form-data"' : '' ) . '>';
		echo '<input type="hidden" name="action" value="phonesupport_' . esc_attr( $action ) . '">';
		wp_nonce_field( 'phonesupport_' . $action );
	}

	private static function minutes( $seconds ) {
		return number_format_i18n( floor( max( 0, (int) $seconds ) / 60 ) );
	}

	public static function render() {
		if ( ! current_user_can( self::capability() ) ) {
			return;
		}
		echo '<div class="wrap phonesupport-admin"><h1>' . esc_html__( 'PhoneSupport – AI Voice Assistant', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</h1>';

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- solo messaggi di stato
		if ( ! empty( $_GET['phonesupport_notice'] ) ) {
			$type = isset( $_GET['phonesupport_type'] ) && 'error' === sanitize_key( wp_unslash( $_GET['phonesupport_type'] ) ) ? 'error' : 'success';
			printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $type ), esc_html( sanitize_text_field( wp_unslash( $_GET['phonesupport_notice'] ) ) ) );
		}
		if ( isset( $_GET['phonesupport_checkout'] ) && 'success' === sanitize_key( wp_unslash( $_GET['phonesupport_checkout'] ) ) ) {
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Payment complete! Your credit will be available in a few seconds.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</p></div>';
		}
		// phpcs:enable

		if ( ! PhoneSupport_Api::is_connected() ) {
			self::render_connect();
			echo '</div>';
			return;
		}

		$tenant = PhoneSupport_Api::tenant();
		if ( is_wp_error( $tenant ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html( self::error_message( $tenant ) ) . '</p></div>';
			self::render_disconnect();
			echo '</div>';
			return;
		}

		PhoneSupport_Widget::cache_status( $tenant );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- sola lettura: id della chiamata da mostrare
		$call_id = isset( $_GET['call'] ) ? sanitize_text_field( wp_unslash( $_GET['call'] ) ) : '';
		// phpcs:enable
		if ( '' !== $call_id ) {
			self::render_call_detail( $call_id );
			echo '</div>';
			return;
		}

		if ( PhoneSupport_Widget::staff_only() ) {
			echo '<div class="notice notice-info"><p>' . esc_html__( 'Test mode: only logged-in staff see the call button. When you are ready, choose "All visitors" in the settings below.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</p></div>';
		}

		if ( empty( $tenant['emailVerified'] ) ) {
			self::render_verify( $tenant );
			self::render_disconnect();
			echo '</div>';
			return;
		}

		if ( empty( $tenant['dpa']['accepted'] ) || ( $tenant['dpa']['acceptedVersion'] ?? '' ) !== ( $tenant['dpa']['currentVersion'] ?? '' ) ) {
			self::render_dpa_notice( $tenant );
		}
		self::render_billing( $tenant );
		self::render_knowledge();
		self::render_settings( $tenant );
		self::render_calls();
		self::render_disconnect();
		echo '</div>';
	}

	private static function render_connect() {
		echo '<div class="phonesupport-card"><h2>' . ( phonesupport_has_woocommerce() ? esc_html__( 'Connect your store', 'phonesupport-ai-voice-assistant-for-woocommerce' ) : esc_html__( 'Connect your site', 'phonesupport-ai-voice-assistant-for-woocommerce' ) ) . '</h2>';
		echo '<p>' . esc_html__( 'Enter your email: we\'ll send you a verification code and, once verified, you can start the free trial.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</p>';
		self::form_open( 'register' );
		echo '<p><input type="email" name="email" class="regular-text" value="' . esc_attr( get_option( 'admin_email' ) ) . '"></p>';
		echo '<details><summary>' . esc_html__( 'Already have an API key?', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</summary><p><input type="text" name="license_key" class="regular-text" placeholder="ps_live_…"></p></details>';
		self::dpa_checkbox();
		echo '<p class="phonesupport-dpa"><label><input type="checkbox" name="marketing" value="1"> ' . esc_html__( 'Send me product news and offers by email (optional). I can unsubscribe at any time.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</label></p>';
		submit_button( __( 'Activate PhoneSupport', 'phonesupport-ai-voice-assistant-for-woocommerce' ) );
		echo '</form></div>';
	}

	/** Casella obbligatoria di accettazione di termini di servizio e accordo art. 28, con link ai testi pubblici. */
	private static function dpa_checkbox( $tenant = null ) {
		$attrs = ' target="_blank" rel="noopener"';
		$terms = '<a href="' . esc_url( PhoneSupport_Api::legal_url( 'terms' ) ) . '"' . $attrs . '>' . esc_html__( 'Terms of Service', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</a>';
		$dpa   = '<a href="' . esc_url( PhoneSupport_Api::dpa_url( $tenant ) ) . '"' . $attrs . '>' . esc_html__( 'Data Processing Agreement', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</a>';
		echo '<p class="phonesupport-dpa"><label><input type="checkbox" name="accept_dpa" value="1" required> ';
		echo wp_kses(
			/* translators: 1: link to the terms of service, 2: link to the data processing agreement */
			sprintf( __( 'I accept the %1$s and the %2$s (Art. 28 GDPR) of Digital Innovation Studio PLT, which will process my site visitors\' data on my behalf.', 'phonesupport-ai-voice-assistant-for-woocommerce' ), $terms, $dpa ),
			array( 'a' => array( 'href' => array(), 'target' => array(), 'rel' => array() ) )
		);
		echo '</label></p>';
	}

	private static function render_dpa_notice( array $t ) {
		if ( ! empty( $t['dpa']['accepted'] ) ) {
			// Nuova versione dell'accordo: il servizio continua a funzionare, servono solo le nuove funzioni.
			echo '<div class="phonesupport-card phonesupport-card--warn"><h2>' . esc_html__( 'We have updated the Data Processing Agreement', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</h2>';
			echo '<p>' . esc_html__( 'The new version covers email summaries of calls. The voice assistant keeps working; accept the update to use the new features.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</p>';
		} else {
			echo '<div class="phonesupport-card phonesupport-card--warn"><h2>' . esc_html__( 'Accept the Data Processing Agreement', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</h2>';
			echo '<p>' . esc_html__( 'You need to accept the agreement to use the voice assistant: until you do, the call button stays off.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</p>';
		}
		self::form_open( 'accept_dpa' );
		self::dpa_checkbox( $t );
		submit_button( __( 'Accept', 'phonesupport-ai-voice-assistant-for-woocommerce' ), 'primary', 'submit', false );
		echo '</form></div>';
	}

	/** Valuta dei prezzi del servizio (dal backend); USD salvo diversa indicazione. */
	private static $currency = 'usd';

	private static function euro( $cents ) {
		$amount = number_format_i18n( ( (int) $cents ) / 100, 2 );
		return 'eur' === self::$currency ? $amount . ' €' : '$' . $amount;
	}

	private static function render_verify( array $t ) {
		echo '<div class="phonesupport-card"><h2>' . esc_html__( 'Verify your email', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</h2>';
		/* translators: %s: email address */
		echo '<p>' . wp_kses( sprintf( __( 'We sent a 6-digit code to <strong>%s</strong>. Enter it below to continue.', 'phonesupport-ai-voice-assistant-for-woocommerce' ), esc_html( $t['email'] ) ), array( 'strong' => array() ) ) . '</p>';
		self::form_open( 'verify' );
		echo '<p><input type="text" name="code" class="phonesupport-code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]{6,7}" maxlength="7" required placeholder="000000"></p>';
		submit_button( __( 'Verify', 'phonesupport-ai-voice-assistant-for-woocommerce' ), 'primary', 'submit', false );
		echo '</form>';

		echo '<details class="phonesupport-resend"><summary>' . esc_html__( 'Didn\'t get the code?', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</summary>';
		echo '<p class="description">' . esc_html__( 'Check your spam folder too. You can request a new code or change the address.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</p>';
		self::form_open( 'resend' );
		echo '<p><input type="email" name="email" class="regular-text" value="' . esc_attr( $t['email'] ) . '"> ';
		submit_button( __( 'Send a new code', 'phonesupport-ai-voice-assistant-for-woocommerce' ), 'secondary', 'submit', false );
		echo '</p></form></details></div>';
	}

	/** Ricarica automatica: si attiva con un consenso esplicito; il servizio la sospende se un addebito non riesce. */
	private static function render_auto_topup( array $t ) {
		$a = $t['autoTopup'] ?? array();
		if ( empty( $a ) ) {
			return;
		}
		$enabled = ! empty( $a['enabled'] ) && empty( $a['paused'] );
		echo '<h3>' . esc_html__( 'Automatic top-up', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</h3>';
		if ( ! empty( $a['paused'] ) ) {
			$why = array(
				'declined' => __( 'the card was declined', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
				'auth'     => __( 'the bank asked to confirm the payment', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
				'no_card'  => __( 'no card is saved on the subscription', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
			);
			$reason = $why[ $a['pauseReason'] ?? '' ] ?? __( 'the payment did not go through', 'phonesupport-ai-voice-assistant-for-woocommerce' );
			/* translators: %s: reason */
			echo '<p class="phonesupport-warn">' . esc_html( sprintf( __( 'Automatic top-up is paused because %s. Buy minutes manually or turn it back on below.', 'phonesupport-ai-voice-assistant-for-woocommerce' ), $reason ) ) . '</p>';
		}
		if ( ! empty( $t['subscription']['cancelAt'] ) ) {
			echo '<p class="description">' . esc_html__( 'The subscription has been cancelled: no automatic top-ups will be charged.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</p>';
		}
		self::form_open( 'auto_topup' );
		echo '<p><label><input type="checkbox" name="auto_enabled" value="1" ' . checked( $enabled, true, false ) . '> ';
		/* translators: %d: minutes */
		echo esc_html( sprintf( __( 'Top up automatically when fewer than %d minutes are left', 'phonesupport-ai-voice-assistant-for-woocommerce' ), (int) ( $a['thresholdMinutes'] ?? 10 ) ) ) . '</label></p>';
		echo '<p><label>' . esc_html__( 'Top-up', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . ' <select name="auto_pack">';
		foreach ( $t['topupPacks'] as $pack ) {
			/* translators: 1: minutes, 2: price */
			printf( '<option value="%s" %s>%s</option>', esc_attr( $pack['id'] ), selected( $a['packId'] ?? '', $pack['id'], false ), esc_html( sprintf( __( '%1$d minutes – %2$s', 'phonesupport-ai-voice-assistant-for-woocommerce' ), (int) $pack['minutes'], self::euro( $pack['amount'] ) ) ) );
		}
		echo '</select></label> <label>' . esc_html__( 'at most', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . ' <select name="auto_limit">';
		foreach ( (array) ( $a['limits'] ?? array( 1, 2, 3, 5, 10 ) ) as $n ) {
			/* translators: %d: number of top-ups */
			printf( '<option value="%d" %s>%s</option>', (int) $n, selected( (int) ( $a['monthlyLimit'] ?? 3 ), (int) $n, false ), esc_html( sprintf( _n( '%d time a month', '%d times a month', (int) $n, 'phonesupport-ai-voice-assistant-for-woocommerce' ), (int) $n ) ) );
		}
		echo '</select></label></p>';
		if ( ! $enabled ) {
			echo '<p class="phonesupport-dpa"><label><input type="checkbox" name="auto_consent" value="1"> ' . esc_html__( 'I authorise Digital Innovation Studio PLT to charge the chosen top-up to the card on my subscription each time the credit drops below the threshold, up to the monthly limit. I can turn this off at any time.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</label></p>';
		}
		if ( isset( $a['usedThisMonth'] ) && $enabled ) {
			/* translators: 1: used, 2: limit */
			echo '<p class="description">' . esc_html( sprintf( __( 'Automatic top-ups this month: %1$d of %2$d.', 'phonesupport-ai-voice-assistant-for-woocommerce' ), (int) $a['usedThisMonth'], (int) ( $a['monthlyLimit'] ?? 3 ) ) ) . '</p>';
		}
		submit_button( __( 'Save automatic top-up', 'phonesupport-ai-voice-assistant-for-woocommerce' ), 'secondary', 'submit', false );
		echo '</form>';
	}

	/** Sito gestito da un'agenzia: chi paga e dove si gestisce. */
	private static function render_agency_note( $agency ) {
		/* translators: %s: agency name */
		echo '<p>' . esc_html( sprintf( __( 'The subscription and top-ups for this site are managed by %s.', 'phonesupport-ai-voice-assistant-for-woocommerce' ), $agency ) ) . '</p>';
		printf(
			'<p class="description">%s <a href="%s" target="_blank" rel="noopener">%s</a></p>',
			esc_html__( 'The agency manages payments from the PhoneSupport web dashboard, where you can also sign in with this site\'s email.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
			esc_url( 'https://www.phonesupport.app/app/' ),
			esc_html__( 'Open the web dashboard', 'phonesupport-ai-voice-assistant-for-woocommerce' )
		);
	}

	private static function render_billing( array $t ) {
		self::$currency = strtolower( (string) ( $t['subscription']['currency'] ?? 'usd' ) );
		$sub    = $t['subscription'];
		$credit = $t['credit'];
		$active = ! empty( $sub['active'] );
		// Sito gestito da un'agenzia: abbonamento e ricariche li paga l'agenzia dal pannello web, qui niente pagamenti né prezzi.
		$agency = ! empty( $t['agency']['name'] ) ? (string) $t['agency']['name'] : '';

		echo '<div class="phonesupport-grid">';

		// Abbonamento
		echo '<div class="phonesupport-card"><h2>' . esc_html__( 'Subscription', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</h2>';
		$yearly_amount = 0;
		$small         = null;
		$standard      = null;
		foreach ( (array) ( $sub['plans'] ?? array() ) as $plan ) {
			if ( 'yearly' === ( $plan['id'] ?? '' ) ) {
				$yearly_amount = (int) $plan['amount'];
			}
			if ( 'small' === ( $plan['id'] ?? '' ) && ! empty( $plan['available'] ) ) {
				$small = $plan;
			}
			if ( 'monthly' === ( $plan['id'] ?? '' ) ) {
				$standard = $plan;
			}
		}
		if ( $active ) {
			$trialing = 'trialing' === ( $sub['status'] ?? '' );
			echo '<p class="phonesupport-status phonesupport-ok">' . esc_html( $trialing ? __( 'Free trial', 'phonesupport-ai-voice-assistant-for-woocommerce' ) : __( 'Active', 'phonesupport-ai-voice-assistant-for-woocommerce' ) ) . '</p>';
			if ( ! empty( $sub['interval'] ) ) {
				echo '<p>' . esc_html( 'year' === $sub['interval'] ? __( 'Yearly plan', 'phonesupport-ai-voice-assistant-for-woocommerce' ) : ( 'small' === ( $sub['plan'] ?? '' ) ? __( 'Small plan', 'phonesupport-ai-voice-assistant-for-woocommerce' ) : __( 'Monthly plan', 'phonesupport-ai-voice-assistant-for-woocommerce' ) ) ) . '</p>';
			}
			if ( ! empty( $sub['cancelAt'] ) ) {
				// Disdetta a fine periodo: resta attivo fino a quella data, poi non si rinnova.
				$until = esc_html( wp_date( get_option( 'date_format' ), strtotime( $sub['cancelAt'] ) ) );
				/* translators: %s: date */
				echo '<p>' . wp_kses( sprintf( __( 'Cancelled: active until <strong>%s</strong>, then it won\'t renew.', 'phonesupport-ai-voice-assistant-for-woocommerce' ), $until ), array( 'strong' => array() ) ) . '</p>';
				if ( ! $agency ) {
					echo '<p class="description">' . esc_html__( 'You can use the included minutes until then. Changed your mind? Resume it from "Manage subscription and invoices".', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</p>';
				}
			} elseif ( $trialing && $agency && ! empty( $sub['currentPeriodEnd'] ) ) {
				/* translators: %s: date */
				echo '<p>' . esc_html( sprintf( __( 'The free trial ends on %s.', 'phonesupport-ai-voice-assistant-for-woocommerce' ), wp_date( get_option( 'date_format' ), strtotime( $sub['currentPeriodEnd'] ) ) ) ) . '</p>';
			} elseif ( $trialing && ! empty( $sub['currentPeriodEnd'] ) ) {
				$is_year = 'year' === ( $sub['interval'] ?? '' ) && $yearly_amount;
				echo '<p>' . esc_html(
					sprintf(
						/* translators: 1: date, 2: price */
						$is_year ? __( 'The trial ends on %1$s: after that %2$s/year, unless you cancel.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) : __( 'The trial ends on %1$s: after that %2$s/month, unless you cancel.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
						wp_date( get_option( 'date_format' ), strtotime( $sub['currentPeriodEnd'] ) ),
						self::euro( $is_year ? $yearly_amount : $sub['amount'] )
					)
				) . '</p>';
			} elseif ( ! empty( $sub['currentPeriodEnd'] ) ) {
				printf(
					'<p>%s <strong>%s</strong></p>',
					esc_html__( 'Next renewal:', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					esc_html( wp_date( get_option( 'date_format' ), strtotime( $sub['currentPeriodEnd'] ) ) )
				);
			}
			if ( $agency ) {
				self::render_agency_note( $agency );
			} else {
				self::form_open( 'portal' );
				submit_button( __( 'Manage subscription and invoices', 'phonesupport-ai-voice-assistant-for-woocommerce' ), 'secondary', 'submit', false );
				echo '</form>';
				// cambio tra Small e Standard mensile
				if ( $small && $standard && 'month' === ( $sub['interval'] ?? '' ) && empty( $sub['cancelAt'] ) ) {
					$to_small = 'small' !== ( $sub['plan'] ?? '' );
					$target   = $to_small ? $small : $standard;
					self::form_open( 'change_plan' );
					echo '<input type="hidden" name="plan" value="' . esc_attr( $to_small ? 'small' : 'monthly' ) . '">';
					$confirm = $to_small
						/* translators: 1: price, 2: minutes */
						? sprintf( __( 'Switch to Small? This month\'s minutes stay; from the next renewal you pay %1$s and get %2$d minutes a month.', 'phonesupport-ai-voice-assistant-for-woocommerce' ), self::euro( $small['amount'] ), (int) $small['minutes'] )
						: __( 'Switch to Standard now? You pay the difference for the rest of this month and get the extra minutes right away.', 'phonesupport-ai-voice-assistant-for-woocommerce' );
					submit_button(
						$to_small
							/* translators: 1: price, 2: minutes */
							? sprintf( __( 'Switch to Small – %1$s/month, %2$d minutes', 'phonesupport-ai-voice-assistant-for-woocommerce' ), self::euro( $target['amount'] ), (int) $target['minutes'] )
							/* translators: 1: price, 2: minutes */
							: sprintf( __( 'Switch to Standard – %1$s/month, %2$d minutes', 'phonesupport-ai-voice-assistant-for-woocommerce' ), self::euro( $target['amount'] ), (int) $target['minutes'] ),
						'secondary',
						'submit',
						false,
						array( 'onclick' => 'return confirm(' . wp_json_encode( $confirm ) . ');' )
					);
					echo '</form>';
				}
			}
		} elseif ( $agency ) {
			echo '<p class="phonesupport-status phonesupport-ko">' . esc_html__( 'Not active', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</p>';
			self::render_agency_note( $agency );
		} else {
			echo '<p class="phonesupport-status phonesupport-ko">' . esc_html( 'none' === $sub['status'] ? __( 'Not active', 'phonesupport-ai-voice-assistant-for-woocommerce' ) : $sub['status'] ) . '</p>';
			printf(
				'<p>%s</p>',
				esc_html(
					sprintf(
						/* translators: 1: price, 2: included minutes */
						__( '%1$s/month with %2$d minutes of conversation included every month.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
						self::euro( $sub['amount'] ),
						(int) $sub['includedMinutesPerPeriod']
					)
				)
			);
			$trial = ! empty( $sub['trial']['eligible'] ) && (int) ( $sub['trial']['days'] ?? 0 ) > 0 ? $sub['trial'] : null;
			if ( $small ) {
				echo '<p class="description">' . esc_html(
					sprintf(
						/* translators: 1: included minutes, 2: price */
						__( 'Few visitors? The Small plan has %1$d minutes a month for %2$s.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
						(int) $small['minutes'],
						self::euro( $small['amount'] )
					)
				) . '</p>';
			}
			if ( $trial && (int) ( $credit['trialSeconds'] ?? 0 ) > 0 ) {
				echo '<p class="phonesupport-offer">' . esc_html(
					sprintf(
						/* translators: %d: free minutes left */
						__( 'You have %d free minutes to try it now, no card needed. When they run out, start the free trial below.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
						(int) floor( (int) $credit['trialSeconds'] / 60 )
					)
				) . '</p>';
			}
			if ( $trial ) {
				echo '<p>' . esc_html(
					sprintf(
						/* translators: 1: trial days, 2: trial minutes, 3: date of the first charge */
						__( 'Try it free for %1$d days with %2$d minutes of conversation. A card is required, but nothing is charged until %3$s: cancel any time before then from "Manage subscription and invoices".', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
						(int) $trial['days'],
						(int) $trial['minutes'],
						wp_date( get_option( 'date_format' ), time() + (int) $trial['days'] * DAY_IN_SECONDS )
					)
				) . '</p>';
			}
			if ( ! empty( $sub['offer']['percentOff'] ) ) {
				$offer = $sub['offer'];
				$text  = isset( $offer['remaining'], $offer['total'] )
					? sprintf(
						/* translators: 1: discount percentage, 2: months, 3: places left, 4: total places */
						__( 'Launch offer: %1$d%% off for the first %2$d months. %3$d of %4$d places left.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
						(int) $offer['percentOff'],
						(int) ( $offer['months'] ?? 12 ),
						(int) $offer['remaining'],
						(int) $offer['total']
					)
					: sprintf(
						/* translators: 1: discount percentage, 2: months */
						__( 'Launch offer: %1$d%% off for the first %2$d months.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
						(int) $offer['percentOff'],
						(int) ( $offer['months'] ?? 12 )
					);
				echo '<p class="phonesupport-offer"><strong>' . esc_html( $text ) . '</strong></p>';
			}
			echo '<div class="phonesupport-packs">';
			self::form_open( 'checkout' );
			echo '<input type="hidden" name="kind" value="subscription"><input type="hidden" name="plan" value="monthly">';
			submit_button(
				$trial
					/* translators: 1: trial days, 2: price */
					? sprintf( __( 'Start the %1$d-day free trial – then %2$s/month', 'phonesupport-ai-voice-assistant-for-woocommerce' ), (int) $trial['days'], self::euro( $sub['amount'] ) )
					/* translators: %s: price */
					: sprintf( __( 'Monthly – %s/month', 'phonesupport-ai-voice-assistant-for-woocommerce' ), self::euro( $sub['amount'] ) ),
				'primary',
				'submit',
				false
			);
			echo '</form>';
			foreach ( (array) ( $sub['plans'] ?? array() ) as $plan ) {
				if ( 'yearly' !== ( $plan['id'] ?? '' ) || empty( $plan['available'] ) ) {
					continue;
				}
				self::form_open( 'checkout' );
				echo '<input type="hidden" name="kind" value="subscription"><input type="hidden" name="plan" value="yearly">';
				submit_button(
					$trial
						/* translators: %s: price */
						? sprintf( __( 'Free trial – then %s/year (2 months free)', 'phonesupport-ai-voice-assistant-for-woocommerce' ), self::euro( $plan['amount'] ) )
						/* translators: %s: price */
						: sprintf( __( 'Yearly – %s/year (2 months free)', 'phonesupport-ai-voice-assistant-for-woocommerce' ), self::euro( $plan['amount'] ) ),
					'secondary',
					'submit',
					false
				);
				echo '</form>';
			}
			if ( $small ) {
				self::form_open( 'checkout' );
				echo '<input type="hidden" name="kind" value="subscription"><input type="hidden" name="plan" value="small">';
				submit_button(
					$trial
						/* translators: 1: price, 2: minutes */
						? sprintf( __( 'Free trial of Small – then %1$s/month (%2$d min)', 'phonesupport-ai-voice-assistant-for-woocommerce' ), self::euro( $small['amount'] ), (int) $small['minutes'] )
						/* translators: 1: price, 2: minutes */
						: sprintf( __( 'Small – %1$s/month, %2$d minutes', 'phonesupport-ai-voice-assistant-for-woocommerce' ), self::euro( $small['amount'] ), (int) $small['minutes'] ),
					'secondary',
					'submit',
					false
				);
				echo '</form>';
			}
			echo '</div>';
			if ( 'none' !== $sub['status'] ) {
				self::form_open( 'portal' );
				submit_button( __( 'Update payment method', 'phonesupport-ai-voice-assistant-for-woocommerce' ), 'secondary', 'submit', false );
				echo '</form>';
			}
		}
		echo '</div>';

		// Credito
		echo '<div class="phonesupport-card"><h2>' . esc_html__( 'Available minutes', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</h2>';
		printf( '<p class="phonesupport-big">%s <span>min</span></p>', esc_html( self::minutes( $credit['availableSeconds'] ) ) );
		echo '<ul class="phonesupport-breakdown">';
		if ( $credit['trialSeconds'] > 0 ) {
			printf( '<li>%s: <strong>%s min</strong></li>', esc_html__( 'Free trial', 'phonesupport-ai-voice-assistant-for-woocommerce' ), esc_html( self::minutes( $credit['trialSeconds'] ) ) );
		}
		if ( $active ) {
			printf( '<li>%s: <strong>%s min</strong> <span class="description">(%s)</span></li>', esc_html__( 'Included in subscription', 'phonesupport-ai-voice-assistant-for-woocommerce' ), esc_html( self::minutes( $credit['includedSeconds'] ) ), esc_html__( 'reset at renewal', 'phonesupport-ai-voice-assistant-for-woocommerce' ) );
		}
		if ( $credit['topupSeconds'] > 0 || $active ) {
			printf( '<li>%s: <strong>%s min</strong> <span class="description">(%s)</span></li>', esc_html__( 'Top-ups', 'phonesupport-ai-voice-assistant-for-woocommerce' ), esc_html( self::minutes( $credit['topupSeconds'] ) ), esc_html__( 'never expire, used with an active subscription', 'phonesupport-ai-voice-assistant-for-woocommerce' ) );
		}
		echo '</ul>';
		if ( ! $active && $credit['topupSeconds'] > 0 ) {
			if ( ! empty( $credit['topupForfeitAt'] ) ) {
				echo '<p class="phonesupport-warn">' . esc_html(
					sprintf(
						/* translators: 1: minutes, 2: date */
						__( 'You have %1$s top-up minutes you can\'t use without a subscription. Resubscribe by %2$s to get them back, otherwise they will be lost.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
						self::minutes( $credit['topupSeconds'] ),
						wp_date( get_option( 'date_format' ), strtotime( $credit['topupForfeitAt'] ) )
					)
				) . '</p>';
			} else {
				echo '<p class="description">' . esc_html__( 'Top-ups can only be used with an active subscription.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</p>';
			}
		}

		if ( $active && ! $agency && ! empty( $t['topupPacks'] ) ) {
			echo '<h3>' . esc_html__( 'Buy more minutes', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</h3><div class="phonesupport-packs">';
			foreach ( $t['topupPacks'] as $pack ) {
				self::form_open( 'checkout' );
				echo '<input type="hidden" name="kind" value="topup"><input type="hidden" name="pack" value="' . esc_attr( $pack['id'] ) . '">';
				/* translators: 1: minutes, 2: price */
				submit_button( sprintf( __( '+%1$d min – %2$s', 'phonesupport-ai-voice-assistant-for-woocommerce' ), (int) $pack['minutes'], self::euro( $pack['amount'] ) ), 'secondary', 'submit', false );
				echo '</form>';
			}
			echo '</div><p class="description">' . esc_html__( 'Top-up minutes never expire and are used while your subscription is active.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</p>';
			self::render_auto_topup( $t );
		}
		if ( ! $t['canCall'] ) {
			$reasons = array(
				'trial_ended'        => __( 'The widget is hidden: the free trial has ended. Subscribe to continue.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
				'trial_not_started'  => __( 'The widget is off: start the free trial (Subscription box) to switch it on.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
				'no_subscription'    => __( 'The widget is hidden: an active subscription is required.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
				'no_credit'          => __( 'The widget is hidden: no minutes left. Buy a top-up or wait for the renewal.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
				'disabled'           => __( 'The widget is turned off in the settings.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
				'email_not_verified' => __( 'Verify your email to enable the widget.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
				'dpa_not_accepted'   => __( 'The widget is hidden: accept the Data Processing Agreement (box above).', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
				'suspended'          => __( 'Account suspended because of a payment dispute. Contact PhoneSupport support.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
			);
			if ( $agency && in_array( $t['blockedReason'], array( 'trial_ended', 'trial_not_started', 'no_subscription', 'no_credit' ), true ) ) {
				/* translators: %s: agency name */
				$reasons[ $t['blockedReason'] ] = sprintf( __( 'The widget is hidden: the subscription or the minutes are missing. Contact %s, who manages this site\'s subscription.', 'phonesupport-ai-voice-assistant-for-woocommerce' ), $agency );
			}
			echo '<p class="phonesupport-warn">' . esc_html( $reasons[ $t['blockedReason'] ] ?? $t['blockedReason'] ) . '</p>';
		}
		echo '</div></div>';
	}

	private static function render_knowledge() {
		$kb = PhoneSupport_Api::knowledge();
		echo '<div class="phonesupport-card"><h2>' . esc_html__( 'Assistant knowledge', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</h2>';
		echo '<p class="description">' . ( phonesupport_has_woocommerce() ? esc_html__( 'Let the assistant read your store content so it answers consistently about products, prices, shipping and terms of sale.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) : esc_html__( 'Let the assistant read your pages, posts and documents so it answers consistently about your services, prices, opening hours and terms.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) ) . '</p>';
		if ( is_wp_error( $kb ) ) {
			echo '<p class="phonesupport-warn">' . esc_html( self::error_message( $kb ) ) . '</p></div>';
			return;
		}

		echo '<div class="phonesupport-grid phonesupport-kb">';

		// Sito
		$site = $kb['site'];
		echo '<div><h3>' . esc_html__( 'Site content', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</h3>';
		if ( ! empty( $site['scannedAt'] ) ) {
			printf(
				'<p>%s<br><span class="description">%s</span></p>',
				esc_html(
					! phonesupport_has_woocommerce()
					/* translators: %d: pages and posts */
					? sprintf( __( '%d pages and posts', 'phonesupport-ai-voice-assistant-for-woocommerce' ), (int) $site['pages'] )
					: sprintf(
						/* translators: 1: products, 2: categories, 3: pages, 4: settings */
						__( '%1$d products, %2$d categories, %3$d pages, %4$d store sheets (store, shipping, payments)', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
						(int) $site['products'],
						(int) ( $site['categories'] ?? 0 ),
						(int) $site['pages'],
						(int) $site['settings']
					)
				),
				esc_html(
					sprintf(
						/* translators: %s: date */
						__( 'Last scan: %s', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
						wp_date( get_option( 'date_format' ) . ' H:i', strtotime( $site['scannedAt'] ) )
					)
				)
			);
		} else {
			echo '<p>' . esc_html__( 'The site hasn\'t been scanned yet.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</p>';
		}
		echo '<div id="phonesupport-kb-scan">';
		self::form_open( 'kb_scan' );
		submit_button( $site['scannedAt'] ? __( 'Rescan', 'phonesupport-ai-voice-assistant-for-woocommerce' ) : __( 'Scan site', 'phonesupport-ai-voice-assistant-for-woocommerce' ), 'primary', 'submit', false );
		echo '</form>';
		echo '<div class="phonesupport-kb-progress" hidden><p class="phonesupport-kb-msg"></p><progress max="100" value="0" hidden></progress><p class="phonesupport-kb-actions"></p></div>';
		echo '</div>';
		self::form_open( 'kb_auto' );
		echo '<p><label><input type="checkbox" name="auto" value="1" onchange="this.form.submit()" ' . checked( PhoneSupport_Knowledge::auto_enabled(), true, false ) . '> ' . ( phonesupport_has_woocommerce() ? esc_html__( 'Keep up to date automatically: changed products within a minute (prices, stock, new and deleted products), everything else once a day', 'phonesupport-ai-voice-assistant-for-woocommerce' ) : esc_html__( 'Keep up to date automatically: changed pages and posts within a minute, everything else once a day', 'phonesupport-ai-voice-assistant-for-woocommerce' ) ) . '</label></p>';
		echo '</form>';
		if ( ! empty( $site['scannedAt'] ) ) {
			self::form_open( 'kb_clear' );
			submit_button( __( 'Remove site content', 'phonesupport-ai-voice-assistant-for-woocommerce' ), 'link-delete', 'submit', false );
			echo '</form>';
		}
		echo '</div>';

		// PDF
		echo '<div><h3>' . esc_html__( 'PDF documents', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</h3>';
		echo '<p class="description">' . esc_html__( 'Instructions, FAQs, price lists, policies: the assistant follows them during calls. PDFs with selectable text, up to 10 MB.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</p>';
		if ( ! empty( $kb['pdfs'] ) ) {
			echo '<ul class="phonesupport-pdfs">';
			foreach ( $kb['pdfs'] as $pdf ) {
				echo '<li><span class="dashicons dashicons-media-document"></span> <strong>' . esc_html( $pdf['fileName'] ) . '</strong> ';
				/* translators: %d: pages */
				echo '<span class="description">' . esc_html( sprintf( _n( '%d page', '%d pages', (int) $pdf['pages'], 'phonesupport-ai-voice-assistant-for-woocommerce' ), (int) $pdf['pages'] ) ) . '</span> ';
				self::form_open( 'kb_delete' );
				echo '<input type="hidden" name="doc" value="' . esc_attr( $pdf['id'] ) . '">';
				submit_button( __( 'Delete', 'phonesupport-ai-voice-assistant-for-woocommerce' ), 'link-delete small', 'submit', false, array( 'onclick' => "return confirm('" . esc_js( __( 'Delete this document?', 'phonesupport-ai-voice-assistant-for-woocommerce' ) ) . "')" ) );
				echo '</form></li>';
			}
			echo '</ul>';
		}
		self::form_open( 'kb_pdf', true );
		echo '<p><input type="file" name="pdf" accept="application/pdf,.pdf" required> ';
		submit_button( __( 'Upload PDF', 'phonesupport-ai-voice-assistant-for-woocommerce' ), 'secondary', 'submit', false );
		echo '</p></form></div>';

		echo '</div>';

		if ( ! empty( $kb['searchable'] ) ) {
			echo '<p class="description">' . ( phonesupport_has_woocommerce() ? esc_html__( 'Your catalogue is large: during calls the assistant searches products and pages when needed (it always knows the PDF instructions, shipping and policies).', 'phonesupport-ai-voice-assistant-for-woocommerce' ) : esc_html__( 'Your site has a lot of content: during calls the assistant searches pages and posts when needed (it always knows the PDF instructions and policies).', 'phonesupport-ai-voice-assistant-for-woocommerce' ) ) . '</p>';
		}
		echo '</div>';
	}

	private static function render_settings( array $t ) {
		$s      = $t['settings'];
		$w      = PhoneSupport_Widget::options();
		$voices = PhoneSupport_Api::voices();

		echo '<div class="phonesupport-card"><h2>' . esc_html__( 'Assistant', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</h2>';
		self::form_open( 'save' );
		echo '<table class="form-table" role="presentation">';

		echo '<tr><th>' . esc_html__( 'Widget enabled', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</th><td><label><input type="checkbox" name="enabled" value="1" ' . checked( $s['enabled'], true, false ) . '> ' . ( phonesupport_has_woocommerce() ? esc_html__( 'Show the call button in the store', 'phonesupport-ai-voice-assistant-for-woocommerce' ) : esc_html__( 'Show the call button on the site', 'phonesupport-ai-voice-assistant-for-woocommerce' ) ) . '</label></td></tr>';

		// Prova nascosta: il pulsante compare solo allo staff, i visitatori non lo vedono.
		echo '<tr><th>' . esc_html__( 'Who sees the button', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</th><td><fieldset>';
		echo '<label><input type="radio" name="visibility" value="all" ' . checked( $w['visibility'], 'all', false ) . '> ' . esc_html__( 'All visitors', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</label><br>';
		echo '<label><input type="radio" name="visibility" value="staff" ' . checked( $w['visibility'], 'staff', false ) . '> ' . ( phonesupport_has_woocommerce() ? esc_html__( 'Only administrators, editors and shop managers (test mode)', 'phonesupport-ai-voice-assistant-for-woocommerce' ) : esc_html__( 'Only administrators and editors (test mode)', 'phonesupport-ai-voice-assistant-for-woocommerce' ) ) . '</label>';
		echo '<p class="description">' . esc_html__( 'In test mode, log in and open the site to try the assistant: visitors don\'t see the button. Test calls use your minutes like any other call.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</p>';
		echo '</fieldset></td></tr>';

		echo '<tr><th><label for="phonesupport-voice">' . esc_html__( 'Voice', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</label></th><td>';
		if ( is_wp_error( $voices ) ) {
			echo '<input type="text" name="voice_id" id="phonesupport-voice" value="' . esc_attr( $s['voiceId'] ) . '">';
			echo '<p class="description">' . esc_html__( 'Unable to load the available voices.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</p>';
		} else {
			echo '<select name="voice_id" id="phonesupport-voice">';
			foreach ( $voices as $v ) {
				printf(
					'<option value="%s" data-sample="%s" %s>%s</option>',
					esc_attr( $v['id'] ),
					esc_url( $v['audio_url'] ),
					selected( $s['voiceId'], $v['id'], false ),
					esc_html( $v['name'] . ( $v['description'] ? ' – ' . $v['description'] : '' ) )
				);
			}
			echo '</select> <button type="button" class="button" id="phonesupport-voice-play">▶ ' . esc_html__( 'Listen', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</button>';
		}
		echo '</td></tr>';

		$langs = array( 'it' => 'Italiano', 'en' => 'English', 'es' => 'Español', 'fr' => 'Français', 'de' => 'Deutsch' );
		echo '<tr><th><label for="phonesupport-lang">' . esc_html__( 'Language', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</label></th><td><select name="language" id="phonesupport-lang">';
		foreach ( $langs as $code => $name ) {
			printf( '<option value="%s" %s>%s</option>', esc_attr( $code ), selected( $s['language'], $code, false ), esc_html( $name ) );
		}
		echo '</select></td></tr>';

		echo '<tr><th><label for="phonesupport-welcome">' . esc_html__( 'Welcome message', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</label></th><td><input type="text" class="large-text" name="welcome_message" id="phonesupport-welcome" maxlength="500" value="' . esc_attr( $s['welcomeMessage'] ) . '" placeholder="' . esc_attr__( 'Hi! How can I help you?', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '"><p class="description">' . esc_html__( 'Leave empty to generate it automatically.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</p></td></tr>';

		echo '<tr><th><label for="phonesupport-prompt">' . esc_html__( 'Instructions for the assistant', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</label></th><td><textarea class="large-text" rows="8" maxlength="8000" name="system_prompt" id="phonesupport-prompt" placeholder="' . ( phonesupport_has_woocommerce() ? esc_attr__( 'You are the assistant of the store … Opening hours, shipping, returns …', 'phonesupport-ai-voice-assistant-for-woocommerce' ) : esc_attr__( 'You are the assistant of … Opening hours, services, how to book …', 'phonesupport-ai-voice-assistant-for-woocommerce' ) ) . '">' . esc_textarea( $s['systemPrompt'] ) . '</textarea></td></tr>';

		$promo_until = (string) ( $s['promoUntil'] ?? '' );
		echo '<tr><th><label for="phonesupport-promo">' . esc_html__( 'Current promotions', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</label></th><td><textarea class="large-text" rows="3" maxlength="1500" name="promo_text" id="phonesupport-promo" placeholder="' . esc_attr__( 'e.g. 20% off all jackets with code AUTUMN20. Free shipping over $49 until Sunday.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '">' . esc_textarea( (string) ( $s['promoText'] ?? '' ) ) . '</textarea>';
		echo '<p class="description">' . esc_html__( 'Offers your site shows with banners or popups, which the assistant may not see on the site. It mentions them when customers ask about prices, products or purchases.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</p>';
		echo '<p><label for="phonesupport-promo-until">' . esc_html__( 'Last day (optional)', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</label> <input type="date" name="promo_until" id="phonesupport-promo-until" value="' . esc_attr( $promo_until ) . '"></p>';
		if ( '' !== $promo_until && '' !== (string) ( $s['promoText'] ?? '' ) && $promo_until < gmdate( 'Y-m-d' ) ) {
			echo '<p class="description"><strong>' . esc_html__( 'This promotion has ended: the assistant no longer mentions it.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</strong></p>';
		}
		echo '</td></tr>';

		// Ordini e carrello: solo con WooCommerce. Senza, l'opzione del carrello resta com'era (se WooCommerce arriva dopo).
		$woo = phonesupport_has_woocommerce();
		if ( $woo ) {
			echo '<tr><th>' . esc_html__( 'Customer orders', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</th><td>';
			echo '<label><input type="checkbox" name="orders_enabled" value="1" ' . checked( ! empty( $s['ordersEnabled'] ), true, false ) . '> ' . esc_html__( 'The assistant can answer customers about their orders (status, products, shipping, tracking)', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</label>';
			echo '<p class="description">' . esc_html__( 'Signed-in customers: their last 10 orders. Other visitors: one order, after they type its number and the billing email in the widget (the same check as the WooCommerce order tracking form). Orders are used only for the duration of the call; addresses, emails, phone numbers and payment details are never shared. Remember to mention this in your privacy policy.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</p>';
			echo '</td></tr>';
		}

		if ( ! empty( $t['callLimits']['max'] ) ) {
			$l   = $t['callLimits'];
			$sel = static function ( $name, $max, $cur, $fmt ) {
				$o = '<select name="' . esc_attr( $name ) . '">';
				for ( $n = 1; $n <= (int) $max; $n++ ) {
					$o .= sprintf( '<option value="%d" %s>%s</option>', $n, selected( (int) $cur, $n, false ), esc_html( $fmt ? sprintf( $fmt, $n ) : (string) $n ) );
				}
				return $o . '</select>';
			};
			echo '<tr><th>' . esc_html__( 'Call limits', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</th><td><fieldset>';
			/* translators: %d: minutes */
			$num = static function ( $name, $max, $cur ) {
				return sprintf( '<input type="number" class="small-text" name="%s" min="1" max="%d" step="1" value="%d" required>', esc_attr( $name ), (int) $max, (int) $cur );
			};
			/* translators: %d: maximum minutes */
			echo '<label>' . esc_html__( 'Maximum call length', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . ' ' . $num( 'lim_minutes', $l['max']['maxMinutes'], $l['maxMinutes'] ) . ' ' . esc_html( sprintf( __( 'min (up to %d)', 'phonesupport-ai-voice-assistant-for-woocommerce' ), (int) $l['max']['maxMinutes'] ) ) . '</label><br>'; // phpcs:ignore WordPress.Security.EscapeOutput -- costruito con esc_*
			/* translators: %d: maximum simultaneous calls */
			echo '<label>' . esc_html__( 'Simultaneous calls on the site', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . ' ' . $num( 'lim_concurrent', $l['max']['concurrent'], $l['concurrent'] ) . ' ' . esc_html( sprintf( __( '(up to %d)', 'phonesupport-ai-voice-assistant-for-woocommerce' ), (int) $l['max']['concurrent'] ) ) . '</label><br>'; // phpcs:ignore WordPress.Security.EscapeOutput -- costruito con esc_*
			echo '<label>' . esc_html__( 'Calls per visitor per hour', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . ' ' . $sel( 'lim_hour', $l['max']['perVisitorPerHour'], $l['perVisitorPerHour'], '' ) . '</label>'; // phpcs:ignore WordPress.Security.EscapeOutput -- costruito con esc_*
			echo '<p class="description">' . esc_html__( 'They protect your minutes: a call ends when it reaches the maximum length, and extra calls are refused politely.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</p>';
			echo '</fieldset></td></tr>';
		}

		echo '<tr><th>' . esc_html__( 'Email summary', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</th><td><fieldset>';
		echo '<label><input type="checkbox" name="recap_enabled" value="1" ' . checked( ! empty( $s['recapEnabled'] ), true, false ) . '> ' . esc_html__( 'Offer visitors a written summary of the call by email', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</label><br>';
		echo '<label><input type="checkbox" name="recap_transcript" value="1" ' . checked( ! isset( $s['recapIncludeTranscript'] ) || ! empty( $s['recapIncludeTranscript'] ), true, false ) . '> ' . esc_html__( 'Include the full transcript', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</label><br>';
		echo '<label><input type="checkbox" name="recap_copy" value="1" ' . checked( ! empty( $s['recapCopyToStore'] ), true, false ) . '> ' . esc_html__( 'Send me a copy of every summary', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</label>';
		echo '<p class="description">' . esc_html__( 'The visitor chooses whether to type the address in the widget or dictate it to the assistant, who reads it back to confirm. The summary is sent when the call ends, with links to the products and pages mentioned; replies go to your store email. The address is deleted after sending. Remember to mention this in your privacy policy.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</p>';
		if ( ! empty( $t['recap']['needsDpaUpdate'] ) ) {
			echo '<p class="phonesupport-warn">' . esc_html__( 'Email summaries are paused until you accept the updated Data Processing Agreement (box above).', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</p>';
		}
		echo '</fieldset></td></tr>';

		echo '<tr><th>' . esc_html__( 'Contact requests', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</th><td>';
		echo '<label><input type="checkbox" name="contact_enabled" value="1" ' . checked( ! empty( $s['contactEnabled'] ), true, false ) . '> ' . esc_html__( 'Let visitors leave a contact request (name, phone or email, reason)', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</label>';
		echo '<p class="description">' . esc_html__( 'Useful for call-backs, quotes and appointments, and when the assistant can\'t answer. The assistant reads the details back to confirm, and the request reaches your email when the call ends; the details are then deleted from the PhoneSupport servers. Remember to mention this in your privacy policy.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</p>';
		if ( ! empty( $t['contact']['needsDpaUpdate'] ) ) {
			echo '<p class="phonesupport-warn">' . esc_html__( 'Contact requests are paused until you accept the updated Data Processing Agreement (box above).', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</p>';
		}
		echo '</td></tr>';

		echo '<tr><th>' . esc_html__( 'Call recording', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</th><td><fieldset>';
		echo '<label><input type="checkbox" name="record_transcripts" value="1" ' . checked( ! empty( $s['recordTranscripts'] ), true, false ) . '> ' . esc_html__( 'Keep transcripts', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</label><br>';
		echo '<label><input type="checkbox" name="record_audio" value="1" ' . checked( ! empty( $s['recordAudio'] ), true, false ) . '> ' . esc_html__( 'Keep audio recordings', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</label><br>';
		echo '<label>' . esc_html__( 'Delete automatically after', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . ' <select name="retention_days">';
		foreach ( array( 7, 30, 90, 365 ) as $d ) {
			/* translators: %d: days */
			printf( '<option value="%d" %s>%s</option>', (int) $d, selected( (int) ( $s['retentionDays'] ?? 30 ), $d, false ), esc_html( sprintf( _n( '%d day', '%d days', $d, 'phonesupport-ai-voice-assistant-for-woocommerce' ), $d ) ) );
		}
		echo '</select></label>';
		echo '<p class="description">' . esc_html__( 'Visitors are told in the widget that the conversation is recorded and for how long. Remember to mention this in your site\'s privacy policy too. If you turn off both options, each conversation is deleted a few minutes after it ends.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</p>';
		echo '</fieldset></td></tr>';

		if ( ! $woo ) {
			echo '<input type="hidden" name="cart_enabled" value="' . ( empty( $w['cart'] ) ? '' : '1' ) . '">';
		} else {
			echo '<tr><th>' . esc_html__( 'Add to cart', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</th><td>';
			echo '<label><input type="checkbox" name="cart_enabled" value="1" ' . checked( ! empty( $w['cart'] ), true, false ) . '> ' . esc_html__( 'When asked, the assistant can add products to the visitor\'s cart', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</label>';
			echo '<p class="description">' . esc_html__( 'The assistant confirms the product and quantity first, and asks which option to pick for products with variations. Visitors still review the cart and pay on their own.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</p>';
			echo '</td></tr>';
		}

		echo '<tr><th>' . esc_html__( 'Button appearance', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</th><td>';
		echo '<select name="position"><option value="right" ' . selected( $w['position'], 'right', false ) . '>' . esc_html__( 'Bottom right', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</option><option value="left" ' . selected( $w['position'], 'left', false ) . '>' . esc_html__( 'Bottom left', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</option></select> ';
		echo '<input type="text" name="label" value="' . esc_attr( $w['label'] ) . '" placeholder="' . esc_attr__( 'Talk to us', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '"> ';
		echo '<input type="color" name="color" value="' . esc_attr( $w['color'] ) . '">';
		echo '</td></tr>';

		echo '</table>';
		submit_button( __( 'Save settings', 'phonesupport-ai-voice-assistant-for-woocommerce' ) );
		echo '</form></div>';
	}

	private static function render_calls() {
		$res = PhoneSupport_Api::calls( 20 );
		echo '<div class="phonesupport-card"><h2>' . esc_html__( 'Recent calls', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</h2>';
		if ( is_wp_error( $res ) || empty( $res['calls'] ) ) {
			echo '<p>' . esc_html__( 'No calls yet.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</p></div>';
			return;
		}
		self::render_review_invite( $res['calls'] );
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Date', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</th><th>' . esc_html__( 'Duration', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</th><th>' . esc_html__( 'Outcome', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( $res['calls'] as $c ) {
			$sec  = (int) $c['billedSeconds'];
			$link = ! empty( $c['hasRecording'] ) && 'active' !== $c['status']
				? '<a href="' . esc_url( self::page_url( array( 'call' => $c['id'] ) ) ) . '">' . esc_html__( 'Listen and read', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</a>'
				: '';
			printf(
				'<tr><td>%s</td><td>%d:%02d</td><td>%s</td><td>%s</td></tr>',
				esc_html( wp_date( get_option( 'date_format' ) . ' H:i', strtotime( $c['startedAt'] ) ) ),
				(int) floor( $sec / 60 ),
				absint( $sec % 60 ),
				esc_html( self::end_reason( $c ) ),
				$link // phpcs:ignore WordPress.Security.EscapeOutput -- costruito con esc_url/esc_html
			);
		}
		echo '</tbody></table></div>';
	}

	/** Dopo qualche chiamata riuscita: invito (chiudibile) a lasciare una recensione su WordPress.org. */
	private static function render_review_invite( array $calls ) {
		if ( get_option( self::REVIEW_OPTION ) ) {
			return;
		}
		$good = 0;
		foreach ( $calls as $c ) {
			if ( 'active' !== ( $c['status'] ?? '' ) && (int) ( $c['billedSeconds'] ?? 0 ) >= 30 ) {
				++$good;
			}
		}
		if ( $good < self::REVIEW_MIN_CALLS ) {
			return;
		}
		echo '<div class="phonesupport-review"><p><strong>' . esc_html__( 'Is PhoneSupport helping your visitors?', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</strong> ';
		echo esc_html__( 'A short review on WordPress.org helps other site owners find it, and tells us what to improve.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</p>';
		echo '<p><a class="button button-primary" href="https://wordpress.org/support/plugin/phonesupport-ai-voice-assistant-for-woocommerce/reviews/#new-post" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Write a review', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</a> ';
		echo '<a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=phonesupport_review_dismiss' ), 'phonesupport_review_dismiss' ) ) . '">' . esc_html__( 'Don\'t show again', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</a></p></div>';
	}

	private static function end_reason( array $c ) {
		if ( 'active' === $c['status'] ) {
			return __( 'In progress', 'phonesupport-ai-voice-assistant-for-woocommerce' );
		}
		$map = array(
			'assistant_ended'  => __( 'Ended by the assistant', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
			'client_closed'    => __( 'Ended by the visitor', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
			'credit_exhausted' => __( 'Out of minutes', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
			'max_duration'     => __( 'Maximum duration reached', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
		);
		return $map[ $c['endReason'] ] ?? __( 'Interrupted', 'phonesupport-ai-voice-assistant-for-woocommerce' );
	}

	private static function render_call_detail( $id ) {
		echo '<p><a href="' . esc_url( self::page_url() ) . '">&larr; ' . esc_html__( 'Back to dashboard', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</a></p>';
		$c = PhoneSupport_Api::call_detail( $id );
		if ( is_wp_error( $c ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html( self::error_message( $c ) ) . '</p></div>';
			return;
		}
		$sec = (int) $c['billedSeconds'];
		echo '<div class="phonesupport-card phonesupport-call">';
		printf(
			'<h2>%s</h2><p class="description">%s · %d:%02d · %s</p>',
			esc_html__( 'Call', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
			esc_html( wp_date( get_option( 'date_format' ) . ' H:i', strtotime( $c['startedAt'] ) ) ),
			(int) floor( $sec / 60 ),
			absint( $sec % 60 ),
			esc_html( self::end_reason( $c + array( 'status' => 'ended' ) ) )
		);

		if ( empty( $c['available'] ) ) {
			$why = array(
				'deleted'         => __( 'The recording has been deleted.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
				'expired'         => sprintf( /* translators: %d: days */ __( 'The recording is no longer available (retention: %d days) or was not recorded.', 'phonesupport-ai-voice-assistant-for-woocommerce' ), (int) $c['retentionDays'] ),
				'no_conversation' => __( 'The call didn\'t start: no recording.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
				'not_recorded'    => __( 'Call recording is turned off in the settings.', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
			);
			echo '<p>' . esc_html( $why[ $c['reason'] ] ?? $why['expired'] ) . '</p></div>';
			return;
		}

		if ( ! empty( $c['summary'] ) ) {
			echo '<div class="phonesupport-summary"><strong>' . esc_html__( 'Summary', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</strong><p>' . esc_html( $c['summary'] ) . '</p></div>';
		}
		if ( ! empty( $c['audioUrl'] ) ) {
			echo '<audio class="phonesupport-audio" controls preload="none" src="' . esc_url( $c['audioUrl'] ) . '"></audio>';
		}
		if ( ! empty( $c['transcript'] ) ) {
			echo '<h3>' . esc_html__( 'Transcript', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</h3><div class="phonesupport-transcript">';
			$t0 = strtotime( $c['startedAt'] );
			foreach ( $c['transcript'] as $turn ) {
				$who  = 'user' === $turn['role'] ? __( 'Visitor', 'phonesupport-ai-voice-assistant-for-woocommerce' ) : __( 'Assistant', 'phonesupport-ai-voice-assistant-for-woocommerce' );
				$off  = $turn['at'] ? max( 0, strtotime( $turn['at'] ) - $t0 ) : null;
				echo '<div class="phonesupport-turn phonesupport-turn--' . esc_attr( 'user' === $turn['role'] ? 'user' : 'assistant' ) . '">';
				echo '<span class="phonesupport-who">' . esc_html( $who ) . ( null !== $off ? ' · ' . esc_html( sprintf( '%d:%02d', floor( $off / 60 ), $off % 60 ) ) : '' ) . '</span>';
				foreach ( $turn['searches'] as $q ) {
					/* translators: %s: search query */
					echo '<span class="phonesupport-search">' . esc_html( sprintf( __( 'Searched the site: “%s”', 'phonesupport-ai-voice-assistant-for-woocommerce' ), $q ) ) . '</span>';
				}
				if ( '' !== $turn['text'] ) {
					echo '<p>' . esc_html( $turn['text'] ) . '</p>';
				}
				echo '</div>';
			}
			echo '</div>';
		}
		self::form_open( 'call_delete' );
		echo '<input type="hidden" name="call" value="' . esc_attr( $c['id'] ) . '">';
		submit_button( __( 'Delete recording and transcript', 'phonesupport-ai-voice-assistant-for-woocommerce' ), 'link-delete', 'submit', false, array( 'onclick' => "return confirm('" . esc_js( __( 'Permanently delete this call\'s audio and transcript?', 'phonesupport-ai-voice-assistant-for-woocommerce' ) ) . "')" ) );
		echo '</form></div>';
	}

	private static function render_disconnect() {
		echo '<div class="phonesupport-card"><h2>' . esc_html__( 'API key', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Keep it safe: you need it to reconnect the site (e.g. after a migration) without losing your subscription and credit.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</p>';
		echo '<p><input type="password" readonly class="regular-text phonesupport-key" value="' . esc_attr( PhoneSupport_Api::license_key() ) . '" onfocus="this.type=\'text\';this.select()"></p>';
		self::form_open( 'rotate' );
		submit_button( __( 'Generate a new API key', 'phonesupport-ai-voice-assistant-for-woocommerce' ), 'secondary', 'submit', false, array( 'onclick' => "return confirm('" . esc_js( __( 'The current key will stop working. Continue?', 'phonesupport-ai-voice-assistant-for-woocommerce' ) ) . "')" ) );
		echo '</form></div>';
		echo '<p class="phonesupport-disconnect">';
		self::form_open( 'disconnect' );
		submit_button( __( 'Disconnect this site', 'phonesupport-ai-voice-assistant-for-woocommerce' ), 'link-delete', 'submit', false, array( 'onclick' => "return confirm('" . esc_js( __( 'Disconnect this site from PhoneSupport?', 'phonesupport-ai-voice-assistant-for-woocommerce' ) ) . "')" ) );
		echo '</form></p>';
	}
}
