<?php
/**
 * Ordini del cliente collegato, da passare all'assistente per una sola chiamata.
 * Solo dati utili a rispondere: niente indirizzi, email, telefono, dati di pagamento
 * né note scritte dal cliente.
 */

defined( 'ABSPATH' ) || exit;

class PhoneSupport_Customer {

	const MAX_ORDERS = 10;

	/** @return array|null Contesto per l'utente WordPress, oppure null se non è un cliente. */
	public static function context( $user_id ) {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return null;
		}
		$statuses = array_diff( array_keys( wc_get_order_statuses() ), array( 'wc-checkout-draft' ) );
		$orders   = wc_get_orders(
			array(
				'customer_id' => $user_id,
				'limit'       => self::MAX_ORDERS,
				'orderby'     => 'date',
				'order'       => 'DESC',
				'status'      => $statuses,
				'type'        => 'shop_order',
			)
		);
		$first    = $user->first_name ? $user->first_name : '';
		if ( ! $first && function_exists( 'WC' ) ) {
			$customer = new WC_Customer( $user_id );
			$first    = $customer->get_billing_first_name();
		}
		return array(
			'firstName' => mb_substr( (string) $first, 0, 80 ),
			'orders'    => array_map( array( __CLASS__, 'order' ), $orders ),
		);
	}

	/**
	 * Visitatore non collegato: ordine con questo numero solo se l'email di fatturazione corrisponde.
	 * Stesso controllo del modulo "Traccia ordine" di WooCommerce ([woocommerce_order_tracking]), compreso
	 * il filtro usato dai plugin che cambiano la numerazione degli ordini.
	 *
	 * @return array|null Dati dell'ordine (stessi campi dei clienti collegati), oppure null.
	 */
	public static function lookup( $number, $email ) {
		$number = ltrim( wc_clean( (string) $number ), '#' );
		$email  = strtolower( sanitize_email( (string) $email ) );
		if ( '' === $number || strlen( $number ) > 40 || ! is_email( $email ) ) {
			return null;
		}
		$order = wc_get_order( apply_filters( 'woocommerce_shortcode_order_tracking_order_id', $number ) );
		if ( ! $order instanceof WC_Order || 'checkout-draft' === $order->get_status() ) {
			return null;
		}
		if ( ! hash_equals( strtolower( (string) $order->get_billing_email() ), $email ) ) {
			return null;
		}
		return self::order( $order );
	}

	/** Formato naturale da pronunciare ("4 novembre 2026"), indipendente dal formato del sito. */
	private static function date( $d ) {
		return $d ? wp_date( 'j F Y', $d->getTimestamp() ) : '';
	}

	private static function plain( $html ) {
		return trim( html_entity_decode( wp_strip_all_tags( (string) $html ), ENT_QUOTES, 'UTF-8' ) );
	}

	private static function order( WC_Order $o ) {
		$items = array();
		foreach ( $o->get_items() as $item ) {
			$items[] = array(
				'name'     => mb_substr( self::plain( $item->get_name() ), 0, 200 ),
				'quantity' => (int) $item->get_quantity(),
				// prezzo della riga come lo mostra l'ordine (IVA inclusa o esclusa secondo le impostazioni del negozio)
				'total'    => mb_substr( self::plain( $o->get_formatted_line_subtotal( $item ) ), 0, 40 ),
			);
			if ( count( $items ) >= 30 ) {
				break;
			}
		}
		$out = array(
			'number' => (string) $o->get_order_number(),
			'date'   => self::date( $o->get_date_created() ),
			'status' => wc_get_order_status_name( $o->get_status() ),
			'total'  => self::plain( wc_price( $o->get_total(), array( 'currency' => $o->get_currency() ) ) ),
			'items'  => $items,
		);
		if ( $o->get_payment_method_title() ) {
			$out['paymentMethod'] = mb_substr( self::plain( $o->get_payment_method_title() ), 0, 120 );
		}
		if ( $o->get_shipping_method() ) {
			$out['shippingMethod'] = mb_substr( self::plain( $o->get_shipping_method() ), 0, 200 );
		}
		if ( $o->get_date_completed() ) {
			$out['dateCompleted'] = self::date( $o->get_date_completed() );
		}
		$tracking = self::tracking( $o );
		if ( $tracking ) {
			$out['tracking'] = $tracking;
		}
		// Solo le note che il negozio ha scritto al cliente (visibili anche a lui nelle email/account).
		$notes = array();
		foreach ( wc_get_order_notes( array( 'order_id' => $o->get_id(), 'type' => 'customer', 'limit' => 5 ) ) as $n ) {
			$notes[] = mb_substr( self::plain( $n->content ), 0, 500 );
		}
		if ( $notes ) {
			$out['notes'] = $notes;
		}
		return $out;
	}

	/** Tracking dai plugin più diffusi (Shipment Tracking / Advanced Shipment Tracking, AfterShip). */
	private static function tracking( WC_Order $o ) {
		$out   = array();
		$items = $o->get_meta( '_wc_shipment_tracking_items' );
		if ( is_array( $items ) ) {
			foreach ( $items as $t ) {
				if ( empty( $t['tracking_number'] ) ) {
					continue;
				}
				$row = array(
					'number'  => mb_substr( (string) $t['tracking_number'], 0, 120 ),
					'carrier' => mb_substr( (string) ( $t['custom_tracking_provider'] ?? '' ) ?: (string) ( $t['tracking_provider'] ?? '' ), 0, 120 ),
				);
				if ( ! empty( $t['custom_tracking_link'] ) ) {
					$row['url'] = mb_substr( esc_url_raw( $t['custom_tracking_link'] ), 0, 500 );
				}
				if ( ! empty( $t['date_shipped'] ) ) {
					$row['date'] = wp_date( 'j F Y', (int) $t['date_shipped'] );
				}
				$out[] = array_filter( $row, 'strlen' );
			}
		}
		$aftership = $o->get_meta( '_aftership_tracking_number' );
		if ( $aftership ) {
			$out[] = array_filter(
				array(
					'number'  => mb_substr( (string) $aftership, 0, 120 ),
					'carrier' => mb_substr( (string) $o->get_meta( '_aftership_tracking_provider_name' ), 0, 120 ),
				),
				'strlen'
			);
		}
		return array_slice( $out, 0, 5 );
	}
}
