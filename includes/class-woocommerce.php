<?php
/**
 * WooCommerce: stop sales while closed, show ship dates, save them on orders.
 *
 * @package ShopClosures
 */

defined( 'ABSPATH' ) || exit;

class Shop_Closures_WooCommerce {

	const META = '_shop_closures_ship_date';

	public static function init() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		// Sales blocked.
		add_filter( 'woocommerce_is_purchasable', array( __CLASS__, 'purchasable' ), 99 );
		add_filter( 'woocommerce_variation_is_purchasable', array( __CLASS__, 'purchasable' ), 99 );
		add_filter( 'woocommerce_add_to_cart_validation', array( __CLASS__, 'add_to_cart' ), 99 );
		add_action( 'woocommerce_check_cart_items', array( __CLASS__, 'check_cart' ) );
		add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'checkout_validation' ), 10, 2 );
		add_action( 'woocommerce_store_api_cart_errors', array( __CLASS__, 'store_api_errors' ) );

		// Ship-date notices.
		add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'product_notice' ), 31 );
		add_action( 'woocommerce_before_cart', array( __CLASS__, 'cart_notice' ) );
		add_action( 'woocommerce_before_checkout_form', array( __CLASS__, 'cart_notice' ), 5 );
		add_filter( 'render_block_woocommerce/cart', array( __CLASS__, 'block_notice' ) );
		add_filter( 'render_block_woocommerce/checkout', array( __CLASS__, 'block_notice' ) );

		// Expected ship date stored on the order (classic and block checkout).
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'save_ship_date' ) );
		add_action( 'woocommerce_store_api_checkout_update_order_meta', array( __CLASS__, 'save_ship_date' ) );
		add_action( 'woocommerce_admin_order_data_after_shipping_address', array( __CLASS__, 'admin_order' ) );
		add_action( 'woocommerce_email_order_meta', array( __CLASS__, 'email' ), 20, 3 );
		add_action( 'woocommerce_order_details_after_order_table', array( __CLASS__, 'thankyou' ) );
	}

	private static function blocked() {
		$s = shop_closures_status();
		return 'blocked' === $s['state'];
	}

	public static function purchasable( $purchasable ) {
		return self::blocked() ? false : $purchasable;
	}

	public static function add_to_cart( $passed ) {
		if ( self::blocked() ) {
			wc_add_notice( esc_html( Shop_Closures_Frontend::message( 'cart' ) ), 'error' );
			return false;
		}
		return $passed;
	}

	public static function check_cart() {
		if ( self::blocked() ) {
			wc_add_notice( esc_html( Shop_Closures_Frontend::message( 'cart' ) ), 'error' );
		}
	}

	public static function checkout_validation( $data, $errors ) {
		if ( self::blocked() ) {
			$errors->add( 'shop_closures', esc_html( Shop_Closures_Frontend::message( 'cart' ) ) );
		}
	}

	public static function store_api_errors( $errors ) {
		if ( self::blocked() && is_wp_error( $errors ) ) {
			$errors->add( 'shop_closures_closed', Shop_Closures_Frontend::message( 'cart' ) );
		}
	}

	/** Text for the ship-date line, or '' when it is not worth showing. */
	private static function ship_text() {
		$s = shop_closures_status();
		if ( 'blocked' === $s['state'] || empty( $s['shipDate'] ) ) {
			return '';
		}
		return Shop_Closures_Frontend::message( 'ship', $s );
	}

	public static function product_notice() {
		$settings = Shop_Closures_Settings::get();
		$text     = self::ship_text();
		if ( empty( $settings['enabled'] ) || empty( $settings['shipNotice']['product'] ) || '' === $text ) {
			return;
		}
		echo '<p class="shop-closures-ship">' . esc_html( $text ) . '</p>';
	}

	private static function cart_text() {
		$settings = Shop_Closures_Settings::get();
		$s        = shop_closures_status();
		if ( 'blocked' === $s['state'] ) {
			return Shop_Closures_Frontend::message( 'cart', $s );
		}
		if ( ! empty( $settings['enabled'] ) && ! empty( $settings['shipNotice']['cart'] ) ) {
			return self::ship_text();
		}
		return '';
	}

	public static function cart_notice() {
		$text = self::cart_text();
		if ( '' !== $text && function_exists( 'wc_print_notice' ) ) {
			wc_print_notice( esc_html( $text ), self::blocked() ? 'error' : 'notice' );
		}
	}

	public static function block_notice( $html ) {
		// When sales are stopped the block cart already shows the Store API error.
		$text = self::blocked() ? '' : self::cart_text();
		if ( '' === $text ) {
			return $html;
		}
		return '<p class="shop-closures-ship shop-closures-ship--block">' . esc_html( $text ) . '</p>' . $html;
	}

	public static function save_ship_date( $order ) {
		$settings = Shop_Closures_Settings::get();
		$s        = shop_closures_status();
		if ( empty( $settings['enabled'] ) || empty( $s['shipDate'] ) || ! empty( $s['preview'] ) ) {
			return;
		}
		$order->update_meta_data( self::META, $s['shipDate'] );
		if ( doing_action( 'woocommerce_store_api_checkout_update_order_meta' ) ) {
			$order->save();
		}
	}

	private static function order_line( $order ) {
		$d = $order ? $order->get_meta( self::META ) : '';
		if ( ! $d ) {
			return '';
		}
		/* translators: %s: date */
		return sprintf( __( 'Expected ship date: %s', 'storenap' ), Shop_Closures_Frontend::format_date( $d ) );
	}

	public static function admin_order( $order ) {
		$line = self::order_line( $order );
		if ( $line ) {
			echo '<p><strong>' . esc_html( $line ) . '</strong></p>';
		}
	}

	public static function email( $order, $sent_to_admin, $plain_text ) {
		$line = self::order_line( $order );
		if ( ! $line ) {
			return;
		}
		echo $plain_text ? "\n" . esc_html( $line ) . "\n" : '<p>' . esc_html( $line ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	public static function thankyou( $order ) {
		$line = self::order_line( $order );
		if ( $line ) {
			echo '<p class="shop-closures-ship">' . esc_html( $line ) . '</p>';
		}
	}
}
