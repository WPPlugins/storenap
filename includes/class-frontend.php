<?php
/**
 * Storefront banner and admin preview.
 *
 * @package ShopClosures
 */

defined( 'ABSPATH' ) || exit;

class Shop_Closures_Frontend {

	private static $printed = false;

	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'styles' ) );
		add_action( 'wp_body_open', array( __CLASS__, 'banner' ), 5 );
		add_action( 'wp_footer', array( __CLASS__, 'banner' ), 5 ); // themes without wp_body_open.
		add_filter( 'body_class', array( __CLASS__, 'body_class' ) );
	}

	/** ?shop_closures_preview=blocked|delay|upcoming|open — only for shop managers. */
	public static function preview_state() {
		if ( ! isset( $_GET['shop_closures_preview'] ) || ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return '';
		}
		$p = sanitize_key( wp_unslash( $_GET['shop_closures_preview'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return in_array( $p, array( 'blocked', 'delay', 'upcoming', 'open' ), true ) ? $p : '';
	}

	/** A made-up status so the owner can see each message before it goes live. */
	public static function fake_status( $state, $settings, $today ) {
		$s                 = $settings;
		$s['enabled']      = true;
		$start             = Shop_Closures_Engine::add_days( $today, 'upcoming' === $state ? 3 : 0 );
		$end               = Shop_Closures_Engine::add_days( $start, 6 );
		$s['ranges']       = 'open' === $state ? array() : array(
			array(
				'start'  => $start,
				'end'    => $end,
				'label'  => __( 'Preview', 'storenap' ),
				'action' => 'delay' === $state ? 'delay' : 'block',
			),
		);
		$s['leadDays']     = max( 3, (int) $s['leadDays'] );
		$status            = Shop_Closures_Engine::get_status( $s, $today );
		$status['preview'] = true;
		return $status;
	}

	public static function format_date( $date ) {
		if ( ! $date ) {
			return '';
		}
		$ts = strtotime( $date . ' 12:00:00 UTC' );
		/* translators: PHP date format for dates shown to customers (weekday, day, month). */
		$format = __( 'l, F j', 'storenap' );
		if ( substr( $date, 0, 4 ) !== wp_date( 'Y' ) ) {
			/* translators: PHP date format for dates in another year. */
			$format = __( 'l, F j, Y', 'storenap' );
		}
		return wp_date( $format, $ts, new DateTimeZone( 'UTC' ) );
	}

	public static function message( $key, $status = null ) {
		$status   = $status ? $status : shop_closures_status();
		$settings = Shop_Closures_Settings::get();
		$tpl      = isset( $settings['messages'][ $key ] ) ? $settings['messages'][ $key ] : '';
		return Shop_Closures_Engine::render_message( $tpl, $status, array( __CLASS__, 'format_date' ) );
	}

	/** Which banner text applies now ('' = none). */
	public static function banner_text() {
		$status = shop_closures_status();
		if ( 'blocked' === $status['state'] ) {
			return self::message( 'blocked', $status );
		}
		if ( 'delay' === $status['state'] ) {
			return self::message( 'delay', $status );
		}
		if ( ! empty( $status['upcoming'] ) ) {
			return self::message( 'upcoming', $status );
		}
		return '';
	}

	public static function styles() {
		wp_enqueue_style( 'storenap', SHOP_CLOSURES_URL . 'assets/banner.css', array(), SHOP_CLOSURES_VERSION );
		$b = Shop_Closures_Settings::get()['banner'];
		wp_add_inline_style( 'storenap', sprintf( '.shop-closures-banner{--sc-bg:%s;--sc-fg:%s}', esc_attr( $b['background'] ), esc_attr( $b['color'] ) ) );
	}

	public static function body_class( $classes ) {
		$status = shop_closures_status();
		if ( 'open' !== $status['state'] ) {
			$classes[] = 'shop-closures-' . $status['state'];
		}
		return $classes;
	}

	public static function banner() {
		if ( self::$printed || is_admin() ) {
			return;
		}
		$settings = Shop_Closures_Settings::get();
		$status   = shop_closures_status();
		if ( empty( $settings['banner']['show'] ) && empty( $status['preview'] ) ) {
			return;
		}
		$text = self::banner_text();
		if ( '' === $text ) {
			return;
		}
		self::$printed = true;
		$pos           = 'bottom' === $settings['banner']['position'] ? 'bottom' : 'top';
		printf(
			'<div class="shop-closures-banner shop-closures-banner--%1$s shop-closures-banner--%2$s" role="status">%3$s%4$s</div>',
			esc_attr( $pos ),
			esc_attr( $status['state'] ),
			! empty( $status['preview'] ) ? '<strong class="shop-closures-banner__preview">' . esc_html__( 'Preview', 'storenap' ) . '</strong> ' : '',
			esc_html( $text )
		);
	}
}
