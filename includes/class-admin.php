<?php
/**
 * Settings screen.
 *
 * @package ShopClosures
 */

defined( 'ABSPATH' ) || exit;

class Shop_Closures_Admin {

	const SLUG = 'storenap';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_post_shop_closures_save', array( __CLASS__, 'save' ) );
		add_action( 'wp_ajax_shop_closures_holidays', array( __CLASS__, 'ajax_holidays' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SHOP_CLOSURES_FILE ), array( __CLASS__, 'action_links' ) );
	}

	public static function page_url() {
		return admin_url( ( class_exists( 'WooCommerce' ) ? 'admin.php' : 'options-general.php' ) . '?page=' . self::SLUG );
	}

	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Settings', 'storenap' ) . '</a>' );
		return $links;
	}

	public static function menu() {
		$title = __( 'StoreNap', 'storenap' );
		if ( class_exists( 'WooCommerce' ) ) {
			add_submenu_page( 'woocommerce', $title, $title, 'manage_woocommerce', self::SLUG, array( __CLASS__, 'render' ) );
		} else {
			add_options_page( $title, $title, 'manage_options', self::SLUG, array( __CLASS__, 'render' ) );
		}
	}

	private static function cap() {
		return class_exists( 'WooCommerce' ) ? 'manage_woocommerce' : 'manage_options';
	}

	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, self::SLUG ) ) {
			return;
		}
		wp_enqueue_style( 'shop-closures-admin', SHOP_CLOSURES_URL . 'assets/admin.css', array(), SHOP_CLOSURES_VERSION );
		wp_enqueue_script( 'shop-closures-admin', SHOP_CLOSURES_URL . 'assets/admin.js', array(), SHOP_CLOSURES_VERSION, true );
		wp_localize_script(
			'shop-closures-admin',
			'ShopClosures',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'shop_closures_holidays' ),
				'regionNames' => Shop_Closures_Holidays::region_names(),
				'i18n'  => array(
					'none'    => __( 'National holidays only', 'storenap' ),
					'error'   => __( 'Could not load holidays. Try again later.', 'storenap' ),
					'loading' => __( 'Loading…', 'storenap' ),
					'skip'    => __( 'Open this day', 'storenap' ),
				),
			)
		);
	}

	public static function save() {
		if ( ! current_user_can( self::cap() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'storenap' ) );
		}
		check_admin_referer( 'shop_closures_save' );
		$in  = isset( $_POST['sc'] ) && is_array( $_POST['sc'] ) ? wp_unslash( $_POST['sc'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized below.
		$new = Shop_Closures_Settings::sanitize( $in );
		Shop_Closures_Settings::save( $new );
		$ok = Shop_Closures_Holidays::refresh( empty( $new['holidays']['dates'] ) );
		wp_safe_redirect( add_query_arg( 'sc_saved', $ok ? '1' : 'holidays', self::page_url() ) );
		exit;
	}

	public static function ajax_holidays() {
		check_ajax_referer( 'shop_closures_holidays' );
		if ( ! current_user_can( self::cap() ) ) {
			wp_send_json_error( null, 403 );
		}
		$country = isset( $_POST['country'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_POST['country'] ) ) ) : '';
		$region  = isset( $_POST['region'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_POST['region'] ) ) ) : '';
		if ( ! preg_match( '/^[A-Z]{2}$/', $country ) ) {
			wp_send_json_success( array( 'dates' => array(), 'regions' => array() ) );
		}
		$got = Shop_Closures_Holidays::load( $country, $region, Shop_Closures_Holidays::years_needed() );
		if ( null === $got ) {
			wp_send_json_error( null, 502 );
		}
		$today        = Shop_Closures_Engine::today_in( Shop_Closures_Settings::timezone() );
		$got['dates'] = array_values(
			array_map(
				function ( $h ) {
					$h['label'] = Shop_Closures_Frontend::format_date( $h['date'] );
					return $h;
				},
				array_filter(
					$got['dates'],
					function ( $h ) use ( $today ) {
						return $h['date'] >= $today;
					}
				)
			)
		);
		wp_send_json_success( $got );
	}

	private static function action_select( $name, $value ) {
		printf( '<select name="%s">', esc_attr( $name ) );
		foreach ( array(
			'delay' => __( 'Keep selling, ship later', 'storenap' ),
			'block' => __( 'Stop sales', 'storenap' ),
		) as $k => $label ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $k ), selected( $value, $k, false ), esc_html( $label ) );
		}
		echo '</select>';
	}

	private static function range_row( $i, $r ) {
		$n = 'sc[ranges][' . $i . ']';
		?>
		<tr class="sc-range">
			<td><input type="date" name="<?php echo esc_attr( $n ); ?>[start]" value="<?php echo esc_attr( $r['start'] ); ?>"></td>
			<td><input type="date" name="<?php echo esc_attr( $n ); ?>[end]" value="<?php echo esc_attr( $r['end'] ); ?>"></td>
			<td><input type="text" name="<?php echo esc_attr( $n ); ?>[label]" value="<?php echo esc_attr( $r['label'] ); ?>" placeholder="<?php esc_attr_e( 'Summer holidays', 'storenap' ); ?>"></td>
			<td><?php self::action_select( $n . '[action]', $r['action'] ); ?></td>
			<td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[yearly]" value="1" <?php checked( ! empty( $r['yearly'] ) ); ?>> <?php esc_html_e( 'Every year', 'storenap' ); ?></label></td>
			<td><button type="button" class="button-link sc-remove" aria-label="<?php esc_attr_e( 'Remove', 'storenap' ); ?>">✕</button></td>
		</tr>
		<?php
	}

	public static function render() {
		if ( ! current_user_can( self::cap() ) ) {
			return;
		}
		$s         = Shop_Closures_Settings::get();
		$status    = Shop_Closures_Engine::get_status( $s, Shop_Closures_Engine::today_in( Shop_Closures_Settings::timezone() ) );
		$countries = Shop_Closures_Holidays::countries();
		$days      = array(
			1 => __( 'Monday', 'storenap' ),
			2 => __( 'Tuesday', 'storenap' ),
			3 => __( 'Wednesday', 'storenap' ),
			4 => __( 'Thursday', 'storenap' ),
			5 => __( 'Friday', 'storenap' ),
			6 => __( 'Saturday', 'storenap' ),
			0 => __( 'Sunday', 'storenap' ),
		);
		$states    = array(
			'open'    => __( 'Open', 'storenap' ),
			'delay'   => __( 'Open, orders ship later', 'storenap' ),
			'blocked' => __( 'Closed, sales stopped', 'storenap' ),
		);
		$saved     = isset( $_GET['sc_saved'] ) ? sanitize_key( wp_unslash( $_GET['sc_saved'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$home      = home_url( '/' );
		?>
		<div class="wrap sc-wrap">
			<h1><?php esc_html_e( 'StoreNap', 'storenap' ); ?></h1>

			<?php if ( '1' === $saved ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'storenap' ); ?></p></div>
			<?php elseif ( 'holidays' === $saved ) : ?>
				<div class="notice notice-warning"><p><?php esc_html_e( 'Settings saved, but the public holidays could not be downloaded. They will be retried automatically.', 'storenap' ); ?></p></div>
			<?php endif; ?>

			<div class="sc-status sc-status--<?php echo esc_attr( empty( $s['enabled'] ) ? 'off' : $status['state'] ); ?>">
				<strong><?php esc_html_e( 'Right now:', 'storenap' ); ?></strong>
				<?php
				if ( empty( $s['enabled'] ) ) {
					esc_html_e( 'Off — the shop works as usual.', 'storenap' );
				} else {
					echo esc_html( $states[ $status['state'] ] );
					if ( $status['shipDate'] && 'blocked' !== $status['state'] ) {
						/* translators: %s: date */
						echo ' · ' . esc_html( sprintf( __( 'orders placed today ship on %s', 'storenap' ), Shop_Closures_Frontend::format_date( $status['shipDate'] ) ) );
					}
					if ( $status['reopenDate'] && 'blocked' === $status['state'] ) {
						/* translators: %s: date */
						echo ' · ' . esc_html( sprintf( __( 'sales reopen on %s', 'storenap' ), Shop_Closures_Frontend::format_date( $status['reopenDate'] ) ) );
					}
				}
				?>
			</div>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="shop_closures_save">
				<?php wp_nonce_field( 'shop_closures_save' ); ?>

				<div class="sc-card">
					<label class="sc-switch"><input type="checkbox" name="sc[enabled]" value="1" <?php checked( $s['enabled'] ); ?>> <strong><?php esc_html_e( 'Turn on StoreNap', 'storenap' ); ?></strong></label>
					<p class="description"><?php esc_html_e( 'Untick to switch everything off at once. Your settings are kept.', 'storenap' ); ?></p>
				</div>

				<div class="sc-card">
					<h2><?php esc_html_e( 'Vacations and closures', 'storenap' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Dates when you are away. Tick “Every year” for closures that repeat (e.g. August, Christmas).', 'storenap' ); ?></p>
					<table class="widefat sc-ranges">
						<thead><tr>
							<th><?php esc_html_e( 'From', 'storenap' ); ?></th>
							<th><?php esc_html_e( 'To', 'storenap' ); ?></th>
							<th><?php esc_html_e( 'Name (optional)', 'storenap' ); ?></th>
							<th><?php esc_html_e( 'During the closure', 'storenap' ); ?></th>
							<th></th><th></th>
						</tr></thead>
						<tbody>
							<?php
							foreach ( $s['ranges'] as $i => $r ) {
								self::range_row( $i, $r );
							}
							?>
						</tbody>
					</table>
					<template id="sc-range-template">
						<?php
						self::range_row(
							'__i__',
							array(
								'start'  => '',
								'end'    => '',
								'label'  => '',
								'action' => 'block',
								'yearly' => false,
							)
						);
						?>
					</template>
					<p><button type="button" class="button" id="sc-add-range">+ <?php esc_html_e( 'Add closure', 'storenap' ); ?></button></p>
				</div>

				<div class="sc-card">
					<h2><?php esc_html_e( 'Weekly days off', 'storenap' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Days you do not ship (e.g. weekends). Orders placed on these days ship on the next working day.', 'storenap' ); ?></p>
					<p class="sc-days">
						<?php foreach ( $days as $d => $label ) : ?>
							<label><input type="checkbox" name="sc[weekly][days][]" value="<?php echo esc_attr( $d ); ?>" <?php checked( in_array( $d, array_map( 'intval', $s['weekly']['days'] ), true ) ); ?>> <?php echo esc_html( $label ); ?></label>
						<?php endforeach; ?>
					</p>
					<p><?php esc_html_e( 'On these days:', 'storenap' ); ?> <?php self::action_select( 'sc[weekly][action]', $s['weekly']['action'] ); ?></p>
				</div>

				<div class="sc-card">
					<h2><?php esc_html_e( 'Public holidays', 'storenap' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Choose your country and region; holidays are added automatically every year.', 'storenap' ); ?></p>
					<p>
						<select name="sc[holidays][country]" id="sc-country">
							<option value=""><?php esc_html_e( '— No public holidays —', 'storenap' ); ?></option>
							<?php foreach ( $countries as $code => $name ) : ?>
								<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $s['holidays']['country'], $code ); ?>><?php echo esc_html( $name ); ?></option>
							<?php endforeach; ?>
							<?php if ( ! $countries && $s['holidays']['country'] ) : ?>
								<option value="<?php echo esc_attr( $s['holidays']['country'] ); ?>" selected><?php echo esc_html( $s['holidays']['country'] ); ?></option>
							<?php endif; ?>
						</select>
						<select name="sc[holidays][region]" id="sc-region" data-value="<?php echo esc_attr( $s['holidays']['region'] ); ?>">
							<option value=""><?php esc_html_e( 'National holidays only', 'storenap' ); ?></option>
							<?php if ( $s['holidays']['region'] ) : ?>
								<option value="<?php echo esc_attr( $s['holidays']['region'] ); ?>" selected><?php echo esc_html( isset( Shop_Closures_Holidays::region_names()[ $s['holidays']['region'] ] ) ? Shop_Closures_Holidays::region_names()[ $s['holidays']['region'] ] : $s['holidays']['region'] ); ?></option>
							<?php endif; ?>
						</select>
					</p>
					<p><?php esc_html_e( 'On holidays:', 'storenap' ); ?> <?php self::action_select( 'sc[holidays][action]', $s['holidays']['action'] ); ?></p>
					<div id="sc-holiday-list" data-skip="<?php echo esc_attr( wp_json_encode( array_values( $s['holidays']['skip'] ) ) ); ?>"></div>
					<p class="description"><?php esc_html_e( 'Holiday data: Nager.Date public API. Only your country and year are sent; nothing about your shop or customers.', 'storenap' ); ?></p>
				</div>

				<div class="sc-card">
					<h2><?php esc_html_e( 'Shipping dates', 'storenap' ); ?></h2>
					<p>
						<label><?php esc_html_e( 'Working days to prepare an order', 'storenap' ); ?>
							<input type="number" min="0" max="60" name="sc[processingDays]" value="<?php echo esc_attr( $s['processingDays'] ); ?>" class="small-text"></label>
					</p>
					<p><label><input type="checkbox" name="sc[shipNotice][product]" value="1" <?php checked( $s['shipNotice']['product'] ); ?>> <?php esc_html_e( 'Show the ship date on product pages', 'storenap' ); ?></label></p>
					<p><label><input type="checkbox" name="sc[shipNotice][cart]" value="1" <?php checked( $s['shipNotice']['cart'] ); ?>> <?php esc_html_e( 'Show the ship date in the cart and checkout', 'storenap' ); ?></label></p>
				</div>

				<div class="sc-card">
					<h2><?php esc_html_e( 'Banner and messages', 'storenap' ); ?></h2>
					<p><label><input type="checkbox" name="sc[banner][show]" value="1" <?php checked( $s['banner']['show'] ); ?>> <?php esc_html_e( 'Show a banner on every page', 'storenap' ); ?></label></p>
					<p>
						<?php esc_html_e( 'Position', 'storenap' ); ?>
						<select name="sc[banner][position]">
							<option value="top" <?php selected( $s['banner']['position'], 'top' ); ?>><?php esc_html_e( 'Top', 'storenap' ); ?></option>
							<option value="bottom" <?php selected( $s['banner']['position'], 'bottom' ); ?>><?php esc_html_e( 'Bottom (fixed)', 'storenap' ); ?></option>
						</select>
						&nbsp; <?php esc_html_e( 'Background', 'storenap' ); ?> <input type="color" name="sc[banner][background]" value="<?php echo esc_attr( $s['banner']['background'] ); ?>">
						&nbsp; <?php esc_html_e( 'Text', 'storenap' ); ?> <input type="color" name="sc[banner][color]" value="<?php echo esc_attr( $s['banner']['color'] ); ?>">
					</p>
					<p class="description"><?php esc_html_e( 'You can use: {reopen_date} {ship_date} {closure_start} {closure_end} {reason}', 'storenap' ); ?></p>
					<?php
					$labels = array(
						'blocked'  => __( 'Closed, sales stopped', 'storenap' ),
						'delay'    => __( 'Closed, still selling', 'storenap' ),
						'upcoming' => __( 'Before a closure', 'storenap' ),
						'ship'     => __( 'Ship date (product, cart)', 'storenap' ),
						'cart'     => __( 'Cart / checkout when sales are stopped', 'storenap' ),
					);
					foreach ( $labels as $k => $label ) :
						?>
						<p class="sc-msg"><label><strong><?php echo esc_html( $label ); ?></strong>
							<textarea name="sc[messages][<?php echo esc_attr( $k ); ?>]" rows="2" class="large-text"><?php echo esc_textarea( $s['messages'][ $k ] ); ?></textarea></label></p>
					<?php endforeach; ?>
					<p>
						<label><?php esc_html_e( 'Show the “before a closure” banner', 'storenap' ); ?>
							<input type="number" min="0" max="60" name="sc[leadDays]" value="<?php echo esc_attr( $s['leadDays'] ); ?>" class="small-text"> <?php esc_html_e( 'days ahead', 'storenap' ); ?></label>
					</p>
					<p class="sc-preview">
						<?php esc_html_e( 'Preview on your shop (only you see it):', 'storenap' ); ?>
						<a class="button" target="_blank" href="<?php echo esc_url( add_query_arg( 'shop_closures_preview', 'blocked', $home ) ); ?>"><?php esc_html_e( 'Closed', 'storenap' ); ?></a>
						<a class="button" target="_blank" href="<?php echo esc_url( add_query_arg( 'shop_closures_preview', 'delay', $home ) ); ?>"><?php esc_html_e( 'Closed, still selling', 'storenap' ); ?></a>
						<a class="button" target="_blank" href="<?php echo esc_url( add_query_arg( 'shop_closures_preview', 'upcoming', $home ) ); ?>"><?php esc_html_e( 'Before a closure', 'storenap' ); ?></a>
						<br><span class="description"><?php esc_html_e( 'Save first: the preview uses your saved messages.', 'storenap' ); ?></span>
					</p>
				</div>

				<?php submit_button( __( 'Save changes', 'storenap' ) ); ?>
			</form>
		</div>
		<?php
	}
}
