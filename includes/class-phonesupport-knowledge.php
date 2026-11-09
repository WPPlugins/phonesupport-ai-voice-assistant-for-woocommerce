<?php
/**
 * Conoscenze dell'assistente: estrae i contenuti del negozio direttamente da WordPress/WooCommerce
 * (più affidabile di un crawler: prende prezzi, disponibilità, spedizioni anche dietro JavaScript o login)
 * e li invia al backend PhoneSupport. Gestisce anche l'aggiornamento automatico giornaliero.
 * Senza WooCommerce legge pagine e articoli del sito (aggiornati anche appena salvati).
 */

defined( 'ABSPATH' ) || exit;

class PhoneSupport_Knowledge {

	const CRON_HOOK     = 'phonesupport_daily_knowledge_sync';
	const CONTINUE_HOOK = 'phonesupport_knowledge_sync_continue';
	const DIRTY_HOOK    = 'phonesupport_knowledge_dirty_sync';
	const OPTION_AUTO   = 'phonesupport_knowledge_auto';
	const OPTION_DIRTY  = 'phonesupport_knowledge_dirty';
	const OPTION_STATS  = 'phonesupport_knowledge_stats';
	const MAX_PRODUCTS  = 10000;
	/** prodotti per blocco della scansione (una richiesta al server per blocco) */
	const BATCH         = 100;
	const MAX_VARIATIONS = 50;
	const MAX_PAGES     = 300;
	/** articoli più recenti letti sui siti senza WooCommerce */
	const MAX_POSTS     = 200;
	const MAX_CATEGORIES = 300;
	const MAX_DOC_CHARS = 20000;

	public static function init() {
		add_action( self::CRON_HOOK, array( __CLASS__, 'cron_sync' ) );
		add_action( self::CONTINUE_HOOK, array( __CLASS__, 'continue_sync' ), 10, 2 );
		add_action( self::DIRTY_HOOK, array( __CLASS__, 'flush_dirty' ) );

		// Prodotti cambiati (salvati, esauriti con un ordine, eliminati): aggiornati entro un minuto.
		add_action( 'woocommerce_new_product', array( __CLASS__, 'mark_dirty' ) );
		add_action( 'woocommerce_update_product', array( __CLASS__, 'mark_dirty' ) );
		add_action( 'woocommerce_new_product_variation', array( __CLASS__, 'mark_dirty' ) );
		add_action( 'woocommerce_update_product_variation', array( __CLASS__, 'mark_dirty' ) );
		add_action( 'woocommerce_product_set_stock', array( __CLASS__, 'mark_dirty' ) );
		add_action( 'woocommerce_variation_set_stock', array( __CLASS__, 'mark_dirty' ) );
		add_action( 'woocommerce_product_set_stock_status', array( __CLASS__, 'mark_dirty' ) );
		add_action( 'woocommerce_variation_set_stock_status', array( __CLASS__, 'mark_dirty' ) );
		// Senza WooCommerce: pagine e articoli salvati, aggiornati entro un minuto.
		add_action( 'save_post_page', array( __CLASS__, 'mark_dirty' ) );
		add_action( 'save_post_post', array( __CLASS__, 'mark_dirty' ) );
		add_action( 'trashed_post', array( __CLASS__, 'mark_dirty' ) );
		add_action( 'untrashed_post', array( __CLASS__, 'mark_dirty' ) );
		add_action( 'before_delete_post', array( __CLASS__, 'mark_dirty' ) );
	}

	/** Aggiornamento automatico: attivo salvo che il negozio lo spenga. */
	public static function auto_enabled() {
		return (bool) get_option( self::OPTION_AUTO, 1 );
	}

	// ------------------------------------------------------------------ contenuti cambiati

	/**
	 * Con WooCommerce: prodotti cambiati. Senza: pagine e articoli cambiati.
	 * @param int|WC_Product $product
	 */
	public static function mark_dirty( $product ) {
		$id = ( class_exists( 'WC_Product' ) && $product instanceof WC_Product ) ? $product->get_id() : absint( $product );
		if ( ! $id || ! self::auto_enabled() || ! PhoneSupport_Api::is_connected() ) {
			return;
		}
		$type = get_post_type( $id );
		if ( ! phonesupport_has_woocommerce() ) {
			if ( ! in_array( $type, array( 'page', 'post' ), true ) || wp_is_post_revision( $id ) || wp_is_post_autosave( $id ) ) {
				return;
			}
		} elseif ( 'product_variation' === $type ) {
			$id = (int) wp_get_post_parent_id( $id );
		} elseif ( 'product' !== $type ) {
			return;
		}
		if ( ! $id ) {
			return;
		}
		$dirty = (array) get_option( self::OPTION_DIRTY, array() );
		if ( ! in_array( $id, $dirty, true ) && count( $dirty ) < 2000 ) {
			$dirty[] = $id;
			update_option( self::OPTION_DIRTY, $dirty, false );
		}
		if ( ! wp_next_scheduled( self::DIRTY_HOOK ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::DIRTY_HOOK );
		}
	}

	/** Invia al server i prodotti (o le pagine e gli articoli) cambiati, a blocchi, o li toglie se non sono più pubblicati. */
	public static function flush_dirty() {
		$ids = array_map( 'absint', (array) get_option( self::OPTION_DIRTY, array() ) );
		delete_option( self::OPTION_DIRTY );
		if ( ! $ids || ! PhoneSupport_Api::is_connected() ) {
			return;
		}
		foreach ( array_chunk( $ids, 100 ) as $chunk ) {
			$upsert = array();
			$remove = array();
			foreach ( $chunk as $id ) {
				if ( ! phonesupport_has_woocommerce() ) {
					$post = get_post( $id );
					$doc  = $post && in_array( $post->post_type, array( 'page', 'post' ), true ) && self::post_included( $post ) ? self::finalize( self::post_doc( $post ) ) : null;
					if ( $doc ) {
						$upsert[] = $doc;
					} else {
						$remove[] = 'page:' . $id;
						$remove[] = 'post:' . $id;
					}
					continue;
				}
				$p = wc_get_product( $id );
				if ( $p && 'publish' === $p->get_status() && 'hidden' !== $p->get_catalog_visibility() && ! $p->is_type( 'variation' ) ) {
					$upsert[] = self::finalize( self::product_doc( $p ) );
				} else {
					$remove[] = 'product:' . $id;
				}
			}
			$res = PhoneSupport_Api::request( 'PATCH', '/v1/knowledge/site', array( 'upsert' => array_values( array_filter( $upsert ) ), 'remove' => $remove ), true, 60 );
			if ( is_wp_error( $res ) && ! ( ( $res->get_error_data()['status'] ?? 0 ) >= 400 && ( $res->get_error_data()['status'] ?? 0 ) < 500 ) ) {
				// server non raggiungibile: si riprova più tardi
				update_option( self::OPTION_DIRTY, array_values( array_unique( array_merge( (array) get_option( self::OPTION_DIRTY, array() ), $chunk ) ) ), false );
				wp_schedule_single_event( time() + 10 * MINUTE_IN_SECONDS, self::DIRTY_HOOK );
				return;
			}
		}
	}

	public static function set_auto( $enabled ) {
		update_option( self::OPTION_AUTO, $enabled ? 1 : 0, false );
		$next = wp_next_scheduled( self::CRON_HOOK );
		if ( $enabled && ! $next ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		} elseif ( ! $enabled && $next ) {
			wp_clear_scheduled_hook( self::CRON_HOOK );
		}
		if ( ! $enabled ) {
			wp_clear_scheduled_hook( self::DIRTY_HOOK );
			wp_clear_scheduled_hook( self::CONTINUE_HOOK );
			delete_option( self::OPTION_DIRTY );
		}
	}

	public static function cron_sync() {
		if ( PhoneSupport_Api::is_connected() && self::auto_enabled() ) {
			self::sync( 240 );
		}
	}

	/** Seguito di una scansione automatica che non è stata completata nel tempo a disposizione. */
	public static function continue_sync( $sync_id, $step ) {
		if ( PhoneSupport_Api::is_connected() ) {
			self::run( (string) $sync_id, (int) $step, 240 );
		}
	}

	/**
	 * Scansione completa, a blocchi. Con $budget (secondi) si ferma prima e prosegue con un evento programmato:
	 * l'aggiornamento automatico non supera così i limiti di tempo dell'hosting.
	 * @return array|WP_Error riepilogo del server a fine scansione, oppure array( 'continued' => true )
	 */
	public static function sync( $budget = 0 ) {
		return self::run( self::new_sync_id(), 0, $budget );
	}

	public static function new_sync_id() {
		return wp_generate_password( 24, false );
	}

	private static function run( $sync_id, $step, $budget ) {
		$start = time();
		while ( true ) {
			if ( function_exists( 'set_time_limit' ) ) {
				@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, Squiz.PHP.DiscouragedFunctions.Discouraged
			}
			$res = self::sync_step( $sync_id, $step, 0 === $budget );
			if ( is_wp_error( $res ) || $res['done'] ) {
				return is_wp_error( $res ) ? $res : $res['summary'];
			}
			$step = $res['next'];
			if ( $budget && time() - $start > $budget ) {
				wp_schedule_single_event( time() + 30, self::CONTINUE_HOOK, array( $sync_id, $step ) );
				return array( 'continued' => true );
			}
		}
	}

	/**
	 * Un blocco della scansione. Blocco 0: schede del negozio, pagine e categorie; blocchi 1..n: prodotti.
	 * I contenuti restano da parte sul server finché l'ultimo blocco non conferma la scansione.
	 * $manual: scansione avviata dal negoziante (non l'aggiornamento giornaliero), per le statistiche del servizio.
	 * @return array|WP_Error array( 'done' => bool, 'next' => int, 'products' => prodotti letti finora, 'summary' => ... )
	 */
	public static function sync_step( $sync_id, $step, $manual = false ) {
		$path = '/v1/knowledge/site/sync/' . rawurlencode( $sync_id );
		if ( 0 === $step ) {
			set_transient( 'phonesupport_kb_sync_' . $sync_id, time(), DAY_IN_SECONDS );
			$docs = array_merge( self::store_docs(), self::page_docs(), self::category_docs() );
			$res  = PhoneSupport_Api::request( 'POST', $path . '/parts', array( 'documents' => self::finalize_all( $docs ) ), true, 120 );
			return is_wp_error( $res ) ? $res : array( 'done' => false, 'next' => 1, 'products' => 0 );
		}
		$products = self::product_page( $step );
		$docs     = self::finalize_all( array_map( array( __CLASS__, 'product_doc' ), $products ) );
		if ( $docs ) {
			$res = PhoneSupport_Api::request( 'POST', $path . '/parts', array( 'documents' => $docs ), true, 120 );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
		}
		$read = ( $step - 1 ) * self::BATCH + count( $products );
		if ( count( $products ) === self::BATCH && $read < self::MAX_PRODUCTS ) {
			return array( 'done' => false, 'next' => $step + 1, 'products' => $read );
		}
		$summary = PhoneSupport_Api::request( 'POST', $path . '/commit' . ( $manual ? '?trigger=manual' : '' ), array(), true, 120 );
		if ( is_wp_error( $summary ) ) {
			return $summary;
		}
		$started = (int) get_transient( 'phonesupport_kb_sync_' . $sync_id );
		delete_transient( 'phonesupport_kb_sync_' . $sync_id );
		if ( $started && $read ) {
			// per stimare la durata delle prossime scansioni
			update_option( self::OPTION_STATS, array( 'products' => $read, 'seconds' => max( 1, time() - $started ) ), false );
		}
		if ( self::auto_enabled() && ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
		return array( 'done' => true, 'next' => 0, 'products' => $read, 'summary' => $summary );
	}

	/** Prodotti in vendita da leggere, e quanti secondi servono più o meno per la scansione. */
	public static function estimate() {
		if ( ! phonesupport_has_woocommerce() ) {
			// solo pagine e articoli: un blocco solo, pochi secondi
			return array(
				'products' => 0,
				'included' => 0,
				'max'      => self::MAX_PRODUCTS,
				'seconds'  => 10,
				'store'    => false,
			);
		}
		$query = array(
			'status'     => 'publish',
			'visibility' => 'visible',
			'limit'      => 1,
			'paginate'   => true,
			'return'     => 'ids',
		);
		$total    = (int) wc_get_products( $query )->total;
		$included = min( $total, self::MAX_PRODUCTS );
		$stats    = get_option( self::OPTION_STATS );
		if ( is_array( $stats ) && ! empty( $stats['products'] ) && $stats['products'] >= 50 ) {
			// durata reale dell'ultima scansione
			$per_product = $stats['seconds'] / $stats['products'];
		} else {
			// prova su 20 prodotti, più l'invio e l'indicizzazione sul server
			$t      = microtime( true );
			$sample = self::product_page( 1, 20 );
			foreach ( $sample as $p ) {
				self::product_doc( $p );
			}
			$per_product = ( microtime( true ) - $t ) / max( 1, count( $sample ) ) + 0.03;
		}
		return array(
			'products' => $total,
			'included' => $included,
			'max'      => self::MAX_PRODUCTS,
			'seconds'  => (int) ceil( 5 + $included * $per_product ),
			'store'    => true,
		);
	}

	// ------------------------------------------------------------------ estrazione

	private static function text( $html, $max = self::MAX_DOC_CHARS ) {
		$html = strip_shortcodes( (string) $html );
		$html = preg_replace( '#<(script|style)[^>]*>.*?</\1>#si', ' ', $html );
		$html = preg_replace( '#<(br|/p|/li|/h[1-6]|/tr|/div)[^>]*>#i', "\n", $html );
		$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = preg_replace( "/[ \t]+/u", ' ', $text );
		$text = trim( preg_replace( "/\n\s*\n+/u", "\n", $text ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $max ) : substr( $text, 0, $max );
	}

	private static function money( $amount ) {
		if ( ! function_exists( 'wc_price' ) ) {
			return (string) $amount;
		}
		return html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' );
	}

	/** Pulisce un contenuto prima dell'invio; null se è vuoto. */
	private static function finalize( array $d ) {
		if ( '' === trim( $d['text'] ) ) {
			return null;
		}
		$title      = trim( (string) $d['title'] );
		$d['title'] = mb_substr( '' !== $title ? $title : __( '(untitled)', 'phonesupport-ai-voice-assistant-for-woocommerce' ), 0, 300 );
		if ( empty( $d['url'] ) || ! wp_http_validate_url( $d['url'] ) ) {
			unset( $d['url'] );
		}
		return $d;
	}

	private static function finalize_all( array $docs ) {
		return array_values( array_filter( array_map( array( __CLASS__, 'finalize' ), $docs ) ) );
	}

	private static function store_docs() {
		$docs = array();

		// Dati del negozio
		$lines   = array();
		$lines[] = __( 'Name', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . ': ' . get_bloginfo( 'name' );
		if ( get_bloginfo( 'description' ) ) {
			$lines[] = __( 'Description', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . ': ' . get_bloginfo( 'description' );
		}
		$lines[] = __( 'Website', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . ': ' . home_url();
		if ( ! phonesupport_has_woocommerce() ) {
			// sito senza negozio: indirizzo, orari e contatti sono nelle pagine
			return array(
				array(
					'kind'  => 'store',
					'title' => __( 'Site details', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'url'   => home_url( '/' ),
					'text'  => implode( "\n", $lines ),
				),
			);
		}
		$address = array_filter(
			array(
				get_option( 'woocommerce_store_address' ),
				get_option( 'woocommerce_store_address_2' ),
				trim( get_option( 'woocommerce_store_postcode' ) . ' ' . get_option( 'woocommerce_store_city' ) ),
			)
		);
		if ( $address ) {
			$lines[] = __( 'Address', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . ': ' . implode( ', ', $address );
		}
		$lines[] = __( 'Currency', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . ': ' . get_woocommerce_currency();
		$email   = get_option( 'woocommerce_email_from_address' );
		if ( $email ) {
			$lines[] = __( 'Contact email', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . ': ' . $email;
		}
		$docs[] = array(
			'kind'  => 'store',
			'title' => __( 'Store details', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
			'url'   => home_url( '/' ),
			'text'  => implode( "\n", $lines ),
		);

		// Spedizioni
		if ( class_exists( 'WC_Shipping_Zones' ) ) {
			$zones   = WC_Shipping_Zones::get_zones();
			$zones[] = array(
				'zone_name'        => __( 'Rest of the world', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
				'shipping_methods' => ( new WC_Shipping_Zone( 0 ) )->get_shipping_methods( true ),
				'formatted_zone_location' => '',
			);
			$lines   = array();
			foreach ( $zones as $zone ) {
				$methods = array();
				foreach ( (array) $zone['shipping_methods'] as $m ) {
					if ( 'yes' !== $m->enabled ) {
						continue;
					}
					$desc = $m->get_title();
					$cost = $m->get_option( 'cost' );
					if ( 'free_shipping' === $m->id ) {
						$min  = $m->get_option( 'min_amount' );
						$desc .= $min ? ' (' . sprintf( /* translators: %s: amount */ __( 'free on orders from %s', 'phonesupport-ai-voice-assistant-for-woocommerce' ), self::money( $min ) ) . ')' : ' (' . __( 'free', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . ')';
					} elseif ( '' !== (string) $cost && is_numeric( $cost ) ) {
						$desc .= ': ' . self::money( $cost );
					} elseif ( '' !== (string) $cost ) {
						$desc .= ': ' . $cost;
					}
					$methods[] = $desc;
				}
				if ( $methods ) {
					$where   = trim( $zone['zone_name'] . ( ! empty( $zone['formatted_zone_location'] ) ? ' (' . wp_strip_all_tags( $zone['formatted_zone_location'] ) . ')' : '' ) );
					$lines[] = $where . ': ' . implode( '; ', $methods );
				}
			}
			if ( $lines ) {
				$docs[] = array(
					'kind'  => 'shipping',
					'title' => __( 'Shipping', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'text'  => implode( "\n", $lines ),
				);
			}
		}

		// Pagamenti
		if ( function_exists( 'WC' ) && WC()->payment_gateways() ) {
			$titles = array();
			foreach ( WC()->payment_gateways()->payment_gateways() as $gw ) {
				if ( 'yes' === $gw->enabled ) {
					$titles[] = wp_strip_all_tags( $gw->get_title() );
				}
			}
			if ( $titles ) {
				$docs[] = array(
					'kind'  => 'payments',
					'title' => __( 'Payment methods', 'phonesupport-ai-voice-assistant-for-woocommerce' ),
					'text'  => implode( ', ', $titles ),
				);
			}
		}
		return $docs;
	}

	private static function page_docs() {
		$woo     = phonesupport_has_woocommerce();
		$exclude = $woo ? array_filter(
			array(
				wc_get_page_id( 'cart' ),
				wc_get_page_id( 'checkout' ),
				wc_get_page_id( 'myaccount' ),
			),
			static fn( $id ) => $id > 0
		) : array();
		$policy  = array_filter(
			array(
				(int) get_option( 'wp_page_for_privacy_policy' ),
				$woo ? wc_terms_and_conditions_page_id() : 0,
				$woo ? (int) get_option( 'woocommerce_refund_returns_page_id' ) : 0,
			)
		);
		$pages   = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'posts_per_page' => self::MAX_PAGES + count( $exclude ),
				'has_password'   => false,
				'orderby'        => 'menu_order title',
				'order'          => 'ASC',
			)
		);
		$docs    = array();
		$pages   = array_slice( array_values( array_filter( $pages, static fn( $p ) => ! in_array( $p->ID, $exclude, true ) ) ), 0, self::MAX_PAGES );
		foreach ( $pages as $p ) {
			if ( self::post_included( $p ) ) {
				$docs[] = self::post_doc( $p, in_array( $p->ID, $policy, true ) );
			}
		}
		if ( ! $woo ) {
			// sito senza negozio: anche gli articoli più recenti (servizi, novità, guide)
			$posts = get_posts(
				array(
					'post_type'      => 'post',
					'post_status'    => 'publish',
					'posts_per_page' => self::MAX_POSTS,
					'has_password'   => false,
					'orderby'        => 'date',
					'order'          => 'DESC',
				)
			);
			foreach ( $posts as $p ) {
				if ( self::post_included( $p ) ) {
					$docs[] = self::post_doc( $p );
				}
			}
		}
		return $docs;
	}

	/** Pagina o articolo da far leggere all'assistente: pubblicato, senza password, non i contenuti di esempio di WordPress mai modificati. */
	private static function post_included( WP_Post $p ) {
		if ( 'publish' !== $p->post_status || '' !== $p->post_password ) {
			return false;
		}
		$untouched = $p->post_date === $p->post_modified;
		if ( $untouched && ( ( 2 === $p->ID && 'sample-page' === $p->post_name ) || ( 1 === $p->ID && 'hello-world' === $p->post_name ) ) ) {
			return false;
		}
		return true;
	}

	private static function post_doc( WP_Post $p, $policy = null ) {
		if ( null === $policy ) {
			$policy = (int) get_option( 'wp_page_for_privacy_policy' ) === $p->ID;
		}
		return array(
			'kind'  => $policy ? 'policy' : 'page',
			'title' => wp_strip_all_tags( get_the_title( $p ) ),
			'url'   => get_permalink( $p ),
			// riferimento stabile: la pagina si aggiorna da sola quando viene salvata
			'ref'   => ( 'post' === $p->post_type ? 'post:' : 'page:' ) . $p->ID,
			'text'  => self::text( $p->post_content ),
		);
	}

	/** Categorie di prodotto con link, descrizione e alcuni prodotti: l'assistente può indicarle al visitatore. */
	private static function category_docs() {
		if ( ! phonesupport_has_woocommerce() ) {
			return array();
		}
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => true,
				'number'     => self::MAX_CATEGORIES,
			)
		);
		if ( is_wp_error( $terms ) ) {
			return array();
		}
		$docs = array();
		foreach ( $terms as $term ) {
			$url = get_term_link( $term );
			if ( is_wp_error( $url ) ) {
				continue;
			}
			$lines = array();
			$desc  = self::text( $term->description, 2000 );
			if ( '' !== $desc ) {
				$lines[] = $desc;
			}
			$names = wc_get_products(
				array(
					'status'     => 'publish',
					'visibility' => 'visible',
					'category'   => array( $term->slug ),
					'limit'      => 20,
					'return'     => 'objects',
				)
			);
			if ( $names ) {
				$lines[] = __( 'Products', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . ': ' . implode( ', ', array_map( static fn( $p ) => $p->get_name(), $names ) );
			}
			$docs[] = array(
				'kind'  => 'category',
				'title' => wp_strip_all_tags( $term->name ),
				'url'   => $url,
				'text'  => implode( "\n", $lines ? $lines : array( wp_strip_all_tags( $term->name ) ) ),
			);
		}
		return $docs;
	}

	private static function product_page( $page, $limit = self::BATCH ) {
		if ( ! phonesupport_has_woocommerce() ) {
			return array();
		}
		return wc_get_products(
			array(
				'status'     => 'publish',
				'visibility' => 'visible',
				'limit'      => $limit,
				'page'       => $page,
				'orderby'    => 'menu_order ID',
				'order'      => 'ASC',
			)
		);
	}

	/** Disponibilità a parole: esaurito, su ordinazione, disponibile (con "ultimi N" se le scorte sono poche). */
	private static function stock_text( WC_Product $p ) {
		if ( ! $p->is_in_stock() ) {
			return __( 'out of stock', 'phonesupport-ai-voice-assistant-for-woocommerce' );
		}
		if ( $p->is_on_backorder() ) {
			return __( 'available on backorder', 'phonesupport-ai-voice-assistant-for-woocommerce' );
		}
		$qty = $p->managing_stock() ? $p->get_stock_quantity() : null;
		if ( null !== $qty && $qty > 0 && $qty <= 5 ) {
			/* translators: %d: items left */
			return sprintf( __( 'in stock (only %d left)', 'phonesupport-ai-voice-assistant-for-woocommerce' ), $qty );
		}
		return __( 'in stock', 'phonesupport-ai-voice-assistant-for-woocommerce' );
	}

	/** Una riga per variante: attributi, prezzo e disponibilità (es. "Taglia: M, Colore: Rosso — 29,00 € — disponibile"). */
	private static function variation_lines( WC_Product $p ) {
		$lines    = array();
		$children = $p->get_children();
		foreach ( array_slice( $children, 0, self::MAX_VARIATIONS ) as $vid ) {
			$v = wc_get_product( $vid );
			if ( ! $v || 'publish' !== $v->get_status() ) {
				continue;
			}
			$attrs = wp_strip_all_tags( wc_get_formatted_variation( $v, true, true, false ) );
			$parts = array( '' !== $attrs ? $attrs : '#' . $vid );
			if ( '' !== (string) $v->get_price() ) {
				$price = self::money( wc_get_price_to_display( $v ) );
				if ( $v->is_on_sale() && $v->get_regular_price() ) {
					$price .= ' (' . sprintf( /* translators: %s: regular price */ __( 'on sale, regular price %s', 'phonesupport-ai-voice-assistant-for-woocommerce' ), self::money( wc_get_price_to_display( $v, array( 'price' => $v->get_regular_price() ) ) ) ) . ')';
				}
				$parts[] = $price;
			}
			$parts[] = self::stock_text( $v );
			if ( $v->get_sku() && $v->get_sku() !== $p->get_sku() ) {
				$parts[] = 'SKU ' . $v->get_sku();
			}
			$lines[] = implode( ' — ', $parts );
		}
		if ( count( $children ) > self::MAX_VARIATIONS ) {
			/* translators: %d: number of variations not listed */
			$lines[] = sprintf( __( '…and %d more variations', 'phonesupport-ai-voice-assistant-for-woocommerce' ), count( $children ) - self::MAX_VARIATIONS );
		}
		return $lines;
	}

	private static function product_doc( WC_Product $p ) {
		$lines = array();

		if ( $p->is_type( 'variable' ) ) {
			$min = $p->get_variation_price( 'min', true );
			$max = $p->get_variation_price( 'max', true );
			if ( '' !== (string) $min ) {
				$lines[] = __( 'Price', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . ': ' . ( $min === $max ? self::money( $min ) : sprintf( /* translators: 1: min, 2: max */ __( 'from %1$s to %2$s', 'phonesupport-ai-voice-assistant-for-woocommerce' ), self::money( $min ), self::money( $max ) ) );
			}
		} elseif ( '' !== (string) $p->get_price() ) {
			$price = self::money( wc_get_price_to_display( $p ) );
			if ( $p->is_on_sale() && $p->get_regular_price() ) {
				$price .= ' (' . sprintf( /* translators: %s: regular price */ __( 'on sale, regular price %s', 'phonesupport-ai-voice-assistant-for-woocommerce' ), self::money( wc_get_price_to_display( $p, array( 'price' => $p->get_regular_price() ) ) ) ) . ')';
			}
			$lines[] = __( 'Price', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . ': ' . $price;
		}

		$lines[] = __( 'Availability', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . ': ' . self::stock_text( $p );

		$cats = wp_get_post_terms( $p->get_id(), 'product_cat', array( 'fields' => 'names' ) );
		if ( $cats && ! is_wp_error( $cats ) ) {
			$lines[] = __( 'Categories', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . ': ' . implode( ', ', $cats );
		}
		foreach ( $p->get_attributes() as $attr ) {
			$name = wc_attribute_label( $attr->get_name() );
			$vals = $attr->is_taxonomy() ? wc_get_product_terms( $p->get_id(), $attr->get_name(), array( 'fields' => 'names' ) ) : $attr->get_options();
			if ( $vals ) {
				$lines[] = $name . ': ' . implode( ', ', (array) $vals );
			}
		}
		if ( $p->get_sku() ) {
			$lines[] = 'SKU: ' . $p->get_sku();
		}
		$desc = self::text( $p->get_short_description() ? $p->get_short_description() : $p->get_description(), 1500 );
		if ( $desc ) {
			$lines[] = $desc;
		}
		if ( $p->is_type( 'variable' ) ) {
			$vars = self::variation_lines( $p );
			if ( $vars ) {
				$lines[] = __( 'Variations', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . ":\n" . implode( "\n", $vars );
			}
		}

		return array(
			'kind'  => 'product',
			'title' => wp_strip_all_tags( $p->get_name() ),
			'url'   => get_permalink( $p->get_id() ),
			'ref'   => 'product:' . $p->get_id(),
			'text'  => implode( "\n", $lines ),
		);
	}
}
