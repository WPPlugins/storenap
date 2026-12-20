<?php
/**
 * Settings storage, defaults and sanitizing.
 *
 * @package ShopClosures
 */

defined( 'ABSPATH' ) || exit;

class Shop_Closures_Settings {

	const OPTION = 'shop_closures_settings';

	public static function defaults() {
		return array(
			'enabled'        => false,
			'processingDays' => 1,
			'leadDays'       => 7,
			'ranges'         => array(),
			'weekly'         => array(
				'days'   => array( 0, 6 ),
				'action' => 'delay',
			),
			'holidays'       => array(
				'country' => '',
				'region'  => '',
				'action'  => 'delay',
				'dates'   => array(),
				'skip'    => array(),
				'years'   => array(),
			),
			'banner'         => array(
				'show'       => true,
				'position'   => 'top',
				'background' => '#1f2937',
				'color'      => '#ffffff',
			),
			'shipNotice'     => array(
				'product' => true,
				'cart'    => true,
			),
			'messages'       => array(
				'blocked'  => __( 'We are closed until {reopen_date}. You can browse, but orders are paused until then.', 'storenap' ),
				'delay'    => __( 'We are on a break until {closure_end}. Orders placed now will ship on {ship_date}.', 'storenap' ),
				'upcoming' => __( 'Heads up: we will be closed from {closure_start} to {closure_end}.', 'storenap' ),
				'ship'     => __( 'Order today and it ships on {ship_date}.', 'storenap' ),
				'cart'     => __( 'Sales are paused until {reopen_date}.', 'storenap' ),
			),
		);
	}

	public static function get() {
		$saved = get_option( self::OPTION, array() );
		return self::merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	private static function merge( $defaults, $saved ) {
		foreach ( $defaults as $k => $v ) {
			if ( ! array_key_exists( $k, $saved ) ) {
				$saved[ $k ] = $v;
			} elseif ( is_array( $v ) && is_array( $saved[ $k ] ) && self::is_assoc( $v ) ) {
				$saved[ $k ] = self::merge( $v, $saved[ $k ] );
			}
		}
		return $saved;
	}

	private static function is_assoc( $a ) {
		return array_keys( $a ) !== range( 0, count( $a ) - 1 );
	}

	public static function save( $settings ) {
		update_option( self::OPTION, $settings, true );
	}

	public static function timezone() {
		return wp_timezone_string();
	}

	private static function date_or_empty( $v ) {
		$v = sanitize_text_field( (string) $v );
		return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $v ) ? $v : '';
	}

	private static function action( $v, $default ) {
		return in_array( $v, array( 'block', 'delay' ), true ) ? $v : $default;
	}

	/**
	 * Clean the posted form. Holiday dates are kept from the current settings
	 * (they are refreshed from the API, never posted).
	 */
	public static function sanitize( $in ) {
		$cur = self::get();
		$out = self::defaults();

		$out['enabled']        = ! empty( $in['enabled'] );
		$out['processingDays'] = min( 60, max( 0, absint( isset( $in['processingDays'] ) ? $in['processingDays'] : 0 ) ) );
		$out['leadDays']       = min( 60, max( 0, absint( isset( $in['leadDays'] ) ? $in['leadDays'] : 0 ) ) );

		$out['ranges'] = array();
		foreach ( isset( $in['ranges'] ) && is_array( $in['ranges'] ) ? $in['ranges'] : array() as $r ) {
			$start = self::date_or_empty( isset( $r['start'] ) ? $r['start'] : '' );
			$end   = self::date_or_empty( isset( $r['end'] ) ? $r['end'] : '' );
			if ( ! $start ) {
				continue;
			}
			if ( ! $end ) {
				$end = $start;
			}
			$yearly = ! empty( $r['yearly'] );
			if ( ! $yearly && $end < $start ) {
				list( $start, $end ) = array( $end, $start );
			}
			$out['ranges'][] = array(
				'id'     => substr( md5( $start . $end . wp_rand() ), 0, 8 ),
				'start'  => $start,
				'end'    => $end,
				'label'  => sanitize_text_field( isset( $r['label'] ) ? $r['label'] : '' ),
				'action' => self::action( isset( $r['action'] ) ? $r['action'] : '', 'block' ),
				'yearly' => $yearly,
			);
		}

		$days = array();
		foreach ( isset( $in['weekly']['days'] ) ? (array) $in['weekly']['days'] : array() as $d ) {
			$d = (int) $d;
			if ( $d >= 0 && $d <= 6 ) {
				$days[] = $d;
			}
		}
		$out['weekly'] = array(
			'days'   => array_values( array_unique( $days ) ),
			'action' => self::action( isset( $in['weekly']['action'] ) ? $in['weekly']['action'] : '', 'delay' ),
		);

		$country = strtoupper( sanitize_text_field( isset( $in['holidays']['country'] ) ? $in['holidays']['country'] : '' ) );
		$region  = strtoupper( sanitize_text_field( isset( $in['holidays']['region'] ) ? $in['holidays']['region'] : '' ) );
		$country = preg_match( '/^[A-Z]{2}$/', $country ) ? $country : '';
		$region  = preg_match( '/^[A-Z]{2}-[A-Z0-9]{1,3}$/', $region ) ? $region : '';
		$skip    = array();
		foreach ( isset( $in['holidays']['skip'] ) ? (array) $in['holidays']['skip'] : array() as $d ) {
			$d = self::date_or_empty( $d );
			if ( $d ) {
				$skip[] = $d;
			}
		}
		$same          = $country === $cur['holidays']['country'] && $region === $cur['holidays']['region'];
		$out['holidays'] = array(
			'country' => $country,
			'region'  => $region,
			'action'  => self::action( isset( $in['holidays']['action'] ) ? $in['holidays']['action'] : '', 'delay' ),
			'dates'   => $same ? $cur['holidays']['dates'] : array(),
			'years'   => $same ? $cur['holidays']['years'] : array(),
			'skip'    => $skip,
		);

		$pos           = isset( $in['banner']['position'] ) ? $in['banner']['position'] : 'top';
		$out['banner'] = array(
			'show'       => ! empty( $in['banner']['show'] ),
			'position'   => in_array( $pos, array( 'top', 'bottom' ), true ) ? $pos : 'top',
			'background' => sanitize_hex_color( isset( $in['banner']['background'] ) ? $in['banner']['background'] : '' ) ?: '#1f2937',
			'color'      => sanitize_hex_color( isset( $in['banner']['color'] ) ? $in['banner']['color'] : '' ) ?: '#ffffff',
		);

		$out['shipNotice'] = array(
			'product' => ! empty( $in['shipNotice']['product'] ),
			'cart'    => ! empty( $in['shipNotice']['cart'] ),
		);

		foreach ( array_keys( $out['messages'] ) as $k ) {
			if ( isset( $in['messages'][ $k ] ) ) {
				$out['messages'][ $k ] = sanitize_textarea_field( wp_unslash( $in['messages'][ $k ] ) );
			}
		}
		return $out;
	}
}
