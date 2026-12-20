<?php
/**
 * Schedule engine. PHP port of engine/engine.js — keep both in step
 * (checked against engine/test-vectors.json by tests/run-vectors.php).
 *
 * Dates are 'Y-m-d' strings in the shop's time zone.
 *
 * @package ShopClosures
 */

defined( 'ABSPATH' ) || exit;

class Shop_Closures_Engine {

	const MAX_SCAN = 800;

	public static function add_days( $date, $n ) {
		$d = new DateTimeImmutable( $date . ' 00:00:00', new DateTimeZone( 'UTC' ) );
		return $d->modify( ( $n >= 0 ? '+' : '' ) . (int) $n . ' days' )->format( 'Y-m-d' );
	}

	public static function weekday( $date ) {
		return (int) ( new DateTimeImmutable( $date . ' 00:00:00', new DateTimeZone( 'UTC' ) ) )->format( 'w' );
	}

	/** Today's date in the given time zone. */
	public static function today_in( $timezone, $now = null ) {
		$now = $now ? $now : new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) );
		try {
			$tz = new DateTimeZone( $timezone ? $timezone : 'UTC' );
		} catch ( Exception $e ) {
			$tz = new DateTimeZone( 'UTC' );
		}
		return $now->setTimezone( $tz )->format( 'Y-m-d' );
	}

	private static function range_covers( $range, $date ) {
		if ( empty( $range['start'] ) || empty( $range['end'] ) ) {
			return false;
		}
		if ( empty( $range['yearly'] ) ) {
			return $date >= $range['start'] && $date <= $range['end'];
		}
		$md = substr( $date, 5 );
		$s  = substr( $range['start'], 5 );
		$e  = substr( $range['end'], 5 );
		return $s <= $e ? ( $md >= $s && $md <= $e ) : ( $md >= $s || $md <= $e );
	}

	/** All rules that apply to one date. */
	public static function rules_for( $date, $settings ) {
		$out = array();
		foreach ( isset( $settings['ranges'] ) ? (array) $settings['ranges'] : array() as $r ) {
			if ( self::range_covers( $r, $date ) ) {
				$out[] = array(
					'kind'   => 'range',
					'action' => ! empty( $r['action'] ) ? $r['action'] : 'block',
					'label'  => isset( $r['label'] ) ? (string) $r['label'] : '',
				);
			}
		}
		$w = isset( $settings['weekly'] ) ? $settings['weekly'] : null;
		if ( $w && in_array( self::weekday( $date ), array_map( 'intval', isset( $w['days'] ) ? (array) $w['days'] : array() ), true ) ) {
			$out[] = array(
				'kind'   => 'weekly',
				'action' => ! empty( $w['action'] ) ? $w['action'] : 'delay',
				'label'  => '',
			);
		}
		$h = isset( $settings['holidays'] ) ? $settings['holidays'] : null;
		if ( $h && ! in_array( $date, isset( $h['skip'] ) ? (array) $h['skip'] : array(), true ) ) {
			foreach ( isset( $h['dates'] ) ? (array) $h['dates'] : array() as $x ) {
				if ( isset( $x['date'] ) && $x['date'] === $date ) {
					$out[] = array(
						'kind'   => 'holiday',
						'action' => ! empty( $h['action'] ) ? $h['action'] : 'delay',
						'label'  => isset( $x['name'] ) ? (string) $x['name'] : '',
					);
					break;
				}
			}
		}
		return $out;
	}

	public static function is_working_day( $date, $settings ) {
		return count( self::rules_for( $date, $settings ) ) === 0;
	}

	public static function is_blocked( $date, $settings ) {
		foreach ( self::rules_for( $date, $settings ) as $r ) {
			if ( 'block' === $r['action'] ) {
				return true;
			}
		}
		return false;
	}

	public static function next_sales_day( $date, $settings ) {
		$d = $date;
		for ( $i = 0; $i < self::MAX_SCAN; $i++, $d = self::add_days( $d, 1 ) ) {
			if ( ! self::is_blocked( $d, $settings ) ) {
				return $d;
			}
		}
		return null;
	}

	public static function next_working_day( $date, $settings ) {
		$d = $date;
		for ( $i = 0; $i < self::MAX_SCAN; $i++, $d = self::add_days( $d, 1 ) ) {
			if ( self::is_working_day( $d, $settings ) ) {
				return $d;
			}
		}
		return null;
	}

	public static function ship_date( $order_date, $settings ) {
		$d = self::next_working_day( $order_date, $settings );
		if ( ! $d ) {
			return null;
		}
		$left = max( 0, (int) ( isset( $settings['processingDays'] ) ? $settings['processingDays'] : 0 ) );
		while ( $left > 0 ) {
			$d = self::next_working_day( self::add_days( $d, 1 ), $settings );
			if ( ! $d ) {
				return null;
			}
			$left--;
		}
		return $d;
	}

	private static function closure_end( $date, $settings ) {
		$d = $date;
		for ( $i = 0; $i < self::MAX_SCAN; $i++ ) {
			$next = self::add_days( $d, 1 );
			if ( self::is_working_day( $next, $settings ) ) {
				return $d;
			}
			$d = $next;
		}
		return $d;
	}

	private static function range_rules( $rules ) {
		return array_values(
			array_filter(
				$rules,
				function ( $r ) {
					return 'range' === $r['kind'];
				}
			)
		);
	}

	private static function upcoming_range( $today, $settings ) {
		$lead = max( 0, (int) ( isset( $settings['leadDays'] ) ? $settings['leadDays'] : 0 ) );
		if ( ! $lead || count( self::range_rules( self::rules_for( $today, $settings ) ) ) ) {
			return null;
		}
		for ( $i = 1; $i <= $lead; $i++ ) {
			$d     = self::add_days( $today, $i );
			$rules = self::range_rules( self::rules_for( $d, $settings ) );
			if ( $rules ) {
				$action = 'delay';
				foreach ( $rules as $r ) {
					if ( 'block' === $r['action'] ) {
						$action = 'block';
					}
				}
				return array(
					'start'  => $d,
					'end'    => self::closure_end( $d, $settings ),
					'action' => $action,
					'label'  => $rules[0]['label'],
				);
			}
		}
		return null;
	}

	/**
	 * What the shop should show/do today. state: open | delay | blocked.
	 */
	public static function get_status( $settings, $today ) {
		$base = array(
			'state'        => 'open',
			'today'        => $today,
			'reason'       => null,
			'label'        => '',
			'reopenDate'   => null,
			'closureStart' => null,
			'closureEnd'   => null,
			'shipDate'     => null,
			'upcoming'     => null,
		);
		if ( empty( $settings ) || empty( $settings['enabled'] ) ) {
			$base['shipDate'] = $today;
			return $base;
		}

		$rules              = self::rules_for( $today, $settings );
		$status             = $base;
		$status['shipDate'] = self::ship_date( $today, $settings );
		$status['upcoming'] = self::upcoming_range( $today, $settings );

		$block = null;
		foreach ( $rules as $r ) {
			if ( 'block' === $r['action'] ) {
				$block = $r;
				break;
			}
		}
		$ranges = self::range_rules( $rules );

		if ( $block ) {
			$status['state']        = 'blocked';
			$status['reason']       = $block['kind'];
			$status['label']        = $block['label'];
			$status['reopenDate']   = self::next_sales_day( $today, $settings );
			$status['closureStart'] = $today;
			$status['closureEnd']   = $status['reopenDate'] ? self::add_days( $status['reopenDate'], -1 ) : null;
			$status['shipDate']     = $status['reopenDate'] ? self::ship_date( $status['reopenDate'], $settings ) : null;
		} elseif ( $ranges ) {
			$status['state']        = 'delay';
			$status['reason']       = 'range';
			$status['label']        = $ranges[0]['label'];
			$status['closureStart'] = $today;
			$status['closureEnd']   = self::closure_end( $today, $settings );
			$status['reopenDate']   = self::add_days( $status['closureEnd'], 1 );
		} elseif ( $rules ) {
			$status['reason'] = $rules[0]['kind'];
			$status['label']  = $rules[0]['label'];
		}
		return $status;
	}

	/** Replace {placeholders}. $fmt formats a Y-m-d date for display. */
	public static function render_message( $template, $status, $fmt = null ) {
		$up  = $status['upcoming'];
		$map = array(
			'reopen_date'   => $status['reopenDate'],
			'ship_date'     => $status['shipDate'],
			'closure_start' => $up ? $up['start'] : $status['closureStart'],
			'closure_end'   => $up ? $up['end'] : $status['closureEnd'],
			'reason'        => $status['label'],
		);
		return preg_replace_callback(
			'/\{(\w+)\}/',
			function ( $m ) use ( $map, $fmt ) {
				if ( ! array_key_exists( $m[1], $map ) ) {
					return $m[0];
				}
				$v = $map[ $m[1] ];
				if ( ! $v ) {
					return '';
				}
				if ( 'reason' === $m[1] || ! $fmt ) {
					return $v;
				}
				return call_user_func( $fmt, $v );
			},
			(string) $template
		);
	}
}
