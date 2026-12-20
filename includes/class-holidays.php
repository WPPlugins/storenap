<?php
/**
 * Public holidays from the free Nager.Date API (https://date.nager.at, no key).
 * Fetched only when the shop owner saves settings and once a day by WP-Cron,
 * never during a customer visit.
 *
 * @package ShopClosures
 */

defined( 'ABSPATH' ) || exit;

class Shop_Closures_Holidays {

	const CRON = 'shop_closures_refresh_holidays';
	const API  = 'https://date.nager.at/api/v3/';

	public static function init() {
		add_action( self::CRON, array( __CLASS__, 'refresh' ) );
		if ( ! wp_next_scheduled( self::CRON ) ) {
			self::schedule();
		}
	}

	public static function schedule() {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
	}

	public static function unschedule() {
		wp_clear_scheduled_hook( self::CRON );
	}

	/** Raw API list for one year (cached 12 h). */
	private static function fetch_year( $country, $year ) {
		$key  = 'shop_closures_h_' . $country . '_' . $year;
		$data = get_transient( $key );
		if ( is_array( $data ) ) {
			return $data;
		}
		$res = wp_remote_get( self::API . 'PublicHolidays/' . (int) $year . '/' . rawurlencode( $country ), array( 'timeout' => 10 ) );
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return null;
		}
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $data ) ) {
			return null;
		}
		set_transient( $key, $data, 12 * HOUR_IN_SECONDS );
		return $data;
	}

	/**
	 * Holidays for a country/region over the given years.
	 *
	 * @return array|null { dates: [ {date,name} ], regions: [codes] } or null on API error.
	 */
	public static function load( $country, $region, $years ) {
		$dates   = array();
		$regions = array();
		foreach ( $years as $y ) {
			$list = self::fetch_year( $country, $y );
			if ( null === $list ) {
				return null;
			}
			foreach ( $list as $h ) {
				foreach ( isset( $h['counties'] ) && is_array( $h['counties'] ) ? $h['counties'] : array() as $c ) {
					$regions[ $c ] = true;
				}
				$applies = ! empty( $h['global'] ) || ( $region && is_array( $h['counties'] ) && in_array( $region, $h['counties'], true ) );
				if ( $applies && ! isset( $dates[ $h['date'] ] ) ) {
					$dates[ $h['date'] ] = array(
						'date' => sanitize_text_field( $h['date'] ),
						'name' => sanitize_text_field( ! empty( $h['localName'] ) ? $h['localName'] : $h['name'] ),
					);
				}
			}
		}
		ksort( $dates );
		$regions = array_keys( $regions );
		sort( $regions );
		return array(
			'dates'   => array_values( $dates ),
			'regions' => $regions,
		);
	}

	public static function years_needed() {
		$y = (int) Shop_Closures_Engine::today_in( Shop_Closures_Settings::timezone() );
		return array( $y, $y + 1 );
	}

	/** Refresh stored dates when the years have rolled over (or force). */
	public static function refresh( $force = false ) {
		$s = Shop_Closures_Settings::get();
		if ( empty( $s['holidays']['country'] ) ) {
			return true;
		}
		$years = self::years_needed();
		if ( ! $force && $s['holidays']['years'] === $years && ! empty( $s['holidays']['dates'] ) ) {
			return true;
		}
		$got = self::load( $s['holidays']['country'], $s['holidays']['region'], $years );
		if ( null === $got ) {
			return false; // keep the old dates; try again tomorrow.
		}
		$s['holidays']['dates'] = $got['dates'];
		$s['holidays']['years'] = $years;
		Shop_Closures_Settings::save( $s );
		return true;
	}

	/** Readable region names (codes from the holiday data). Unknown codes are shown as is. */
	public static function region_names() {
		// Other countries the holiday data splits by region: country => "CODE:Name,...".
		$more  = array(
			'GB' => 'ENG:England,NIR:Northern Ireland,SCT:Scotland,WLS:Wales',
			'DE' => 'BW:Baden-Württemberg,BY:Bayern,BE:Berlin,BB:Brandenburg,HB:Bremen,HH:Hamburg,HE:Hessen,MV:Mecklenburg-Vorpommern,NI:Niedersachsen,NW:Nordrhein-Westfalen,RP:Rheinland-Pfalz,SL:Saarland,SN:Sachsen,ST:Sachsen-Anhalt,SH:Schleswig-Holstein,TH:Thüringen',
			'AT' => '1:Burgenland,2:Kärnten,3:Niederösterreich,4:Oberösterreich,5:Salzburg,6:Steiermark,7:Tirol,8:Vorarlberg,9:Wien',
			'CH' => 'AG:Aargau,AI:Appenzell Innerrhoden,AR:Appenzell Ausserrhoden,BE:Bern,BL:Basel-Landschaft,BS:Basel-Stadt,FR:Fribourg,GE:Genève,GL:Glarus,GR:Graubünden,JU:Jura,LU:Luzern,NE:Neuchâtel,NW:Nidwalden,OW:Obwalden,SG:St. Gallen,SH:Schaffhausen,SO:Solothurn,SZ:Schwyz,TG:Thurgau,TI:Ticino,UR:Uri,VD:Vaud,VS:Valais,ZG:Zug,ZH:Zürich',
			'CA' => 'AB:Alberta,BC:British Columbia,MB:Manitoba,NB:New Brunswick,NL:Newfoundland and Labrador,NS:Nova Scotia,NT:Northwest Territories,NU:Nunavut,ON:Ontario,PE:Prince Edward Island,QC:Québec,SK:Saskatchewan,YT:Yukon',
			'AU' => 'ACT:Australian Capital Territory,NSW:New South Wales,NT:Northern Territory,QLD:Queensland,SA:South Australia,TAS:Tasmania,VIC:Victoria,WA:Western Australia',
			'US' => 'AL:Alabama,AK:Alaska,AZ:Arizona,AR:Arkansas,CA:California,CO:Colorado,CT:Connecticut,DE:Delaware,DC:District of Columbia,FL:Florida,GA:Georgia,HI:Hawaii,ID:Idaho,IL:Illinois,IN:Indiana,IA:Iowa,KS:Kansas,KY:Kentucky,LA:Louisiana,ME:Maine,MD:Maryland,MA:Massachusetts,MI:Michigan,MN:Minnesota,MS:Mississippi,MO:Missouri,MT:Montana,NE:Nebraska,NV:Nevada,NH:New Hampshire,NJ:New Jersey,NM:New Mexico,NY:New York,NC:North Carolina,ND:North Dakota,OH:Ohio,OK:Oklahoma,OR:Oregon,PA:Pennsylvania,RI:Rhode Island,SC:South Carolina,SD:South Dakota,TN:Tennessee,TX:Texas,UT:Utah,VT:Vermont,VA:Virginia,WA:Washington,WV:West Virginia,WI:Wisconsin,WY:Wyoming,PR:Puerto Rico',
		);
		$names = self::spanish_regions();
		foreach ( $more as $cc => $list ) {
			foreach ( explode( ',', $list ) as $pair ) {
				$i = strpos( $pair, ':' );
				$names[ $cc . '-' . substr( $pair, 0, $i ) ] = substr( $pair, $i + 1 );
			}
		}
		return $names;
	}

	/** Spanish autonomous communities. */
	private static function spanish_regions() {
		return array(
			'ES-AN' => 'Andalucía',
			'ES-AR' => 'Aragón',
			'ES-AS' => 'Asturias',
			'ES-CB' => 'Cantabria',
			'ES-CE' => 'Ceuta',
			'ES-CL' => 'Castilla y León',
			'ES-CM' => 'Castilla-La Mancha',
			'ES-CN' => 'Canarias',
			'ES-CT' => 'Cataluña',
			'ES-EX' => 'Extremadura',
			'ES-GA' => 'Galicia',
			'ES-IB' => 'Illes Balears',
			'ES-MC' => 'Región de Murcia',
			'ES-MD' => 'Comunidad de Madrid',
			'ES-ML' => 'Melilla',
			'ES-NC' => 'Navarra',
			'ES-PV' => 'País Vasco',
			'ES-RI' => 'La Rioja',
			'ES-VC' => 'Comunitat Valenciana',
		);
	}

	public static function countries() {
		$list = get_transient( 'shop_closures_countries' );
		if ( ! is_array( $list ) ) {
			$list = self::api_countries();
		}
		// Country names in the site's language when WooCommerce is there.
		if ( $list && function_exists( 'WC' ) && WC()->countries ) {
			$wc = WC()->countries->get_countries();
			foreach ( $list as $code => $name ) {
				if ( isset( $wc[ $code ] ) ) {
					$list[ $code ] = html_entity_decode( $wc[ $code ] );
				}
			}
			asort( $list );
		}
		return $list;
	}

	private static function api_countries() {
		$res = wp_remote_get( self::API . 'AvailableCountries', array( 'timeout' => 10 ) );
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return array();
		}
		$list = array();
		foreach ( (array) json_decode( wp_remote_retrieve_body( $res ), true ) as $c ) {
			if ( isset( $c['countryCode'], $c['name'] ) ) {
				$list[ sanitize_text_field( $c['countryCode'] ) ] = sanitize_text_field( $c['name'] );
			}
		}
		asort( $list );
		set_transient( 'shop_closures_countries', $list, WEEK_IN_SECONDS );
		return $list;
	}
}
