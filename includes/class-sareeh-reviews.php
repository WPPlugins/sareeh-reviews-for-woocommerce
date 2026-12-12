<?php
/**
 * Sareeh Reviews for WooCommerce.
 *
 * Sends each completed order to Sareeh (https://sareehsy.com/developers/stores), which emails the buyer
 * one review invitation on the store's behalf, and shows the store's Sareeh widget through a shortcode.
 *
 * @package Sareeh_Reviews
 */

defined( 'ABSPATH' ) || exit;

/**
 * The whole plugin: settings page, order sending (via Action Scheduler, with retries), shortcode.
 */
final class Sareeh_Reviews {

	const OPTION       = 'sareeh_reviews_settings';
	const STORE        = 'sareeh_reviews_store';
	const ACTION       = 'sareeh_reviews_send_order';
	const GROUP        = 'sareeh-reviews';
	const META_SENT    = '_sareeh_reviews_sent';
	const MAX_ATTEMPTS = 5;
	const PAGE         = 'sareeh-reviews';

	/** Widget heights by style, as on Sareeh's integration page. */
	const STYLES = array(
		1  => array( 130, 300 ),
		2  => array( 130, 320 ),
		3  => array( 310, 0 ),
		4  => array( 310, 0 ),
		5  => array( 320, 0 ),
		6  => array( 380, 0 ),
		7  => array( 560, 0 ),
		8  => array( 600, 0 ),
		9  => array( 620, 0 ),
		10 => array( 380, 0 ),
	);

	/** Hooks. */
	public static function init() {
		load_plugin_textdomain( 'sareeh-reviews-for-woocommerce', false, dirname( plugin_basename( SAREEH_REVIEWS_FILE ) ) . '/languages' );

		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'queue_order' ), 20, 1 );
		add_action( self::ACTION, array( __CLASS__, 'send_order' ), 10, 2 );
		add_shortcode( 'sareeh_reviews', array( __CLASS__, 'shortcode' ) );

		if ( is_admin() ) {
			add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
			add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
			add_action( 'admin_init', array( __CLASS__, 'privacy_text' ) );
			add_action( 'admin_post_sareeh_reviews_test', array( __CLASS__, 'handle_test' ) );
			add_action( 'admin_post_sareeh_reviews_backfill', array( __CLASS__, 'handle_backfill' ) );
			add_filter( 'plugin_action_links_' . plugin_basename( SAREEH_REVIEWS_FILE ), array( __CLASS__, 'action_links' ) );
		}
	}

	/* ------------------------------------------------------------------ settings */

	/** @return array{key:string,enabled:bool} */
	public static function settings() {
		$s = get_option( self::OPTION, array() );

		return array(
			'key'     => isset( $s['key'] ) ? (string) $s['key'] : '',
			'enabled' => ! empty( $s['enabled'] ),
		);
	}

	/** Sareeh's API base. Filterable for a staging server. */
	private static function api( $path ) {
		$base = apply_filters( 'sareeh_reviews_api_base', 'https://sareehsy.com/api/v1/store/' );

		return trailingslashit( $base ) . ltrim( $path, '/' );
	}

	public static function menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Sareeh Reviews', 'sareeh-reviews-for-woocommerce' ),
			__( 'Sareeh Reviews', 'sareeh-reviews-for-woocommerce' ),
			'manage_woocommerce',
			self::PAGE,
			array( __CLASS__, 'render_page' )
		);
	}

	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Settings', 'sareeh-reviews-for-woocommerce' ) . '</a>' );

		return $links;
	}

	public static function register_settings() {
		register_setting(
			'sareeh_reviews',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => array(),
				'show_in_rest'      => false,
			)
		);
	}

	/** An empty key field keeps the saved key: the page never prints it back. */
	public static function sanitize( $input ) {
		$old = self::settings();
		$key = isset( $input['key'] ) ? trim( sanitize_text_field( wp_unslash( $input['key'] ) ) ) : '';
		if ( '' === $key ) {
			$key = $old['key'];
		} elseif ( ! preg_match( '/^srh_[A-Za-z0-9]{20,80}$/', $key ) ) {
			add_settings_error( self::OPTION, 'bad_key', __( 'This does not look like a Sareeh store key. It starts with srh_.', 'sareeh-reviews-for-woocommerce' ) );
			$key = $old['key'];
		} elseif ( $key !== $old['key'] ) {
			delete_option( self::STORE );
		}

		return array(
			'key'     => $key,
			'enabled' => ! empty( $input['enabled'] ),
		);
	}

	public static function render_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$s      = self::settings();
		$store  = get_option( self::STORE, array() );
		$notice = get_transient( 'sareeh_reviews_notice' );
		delete_transient( 'sareeh_reviews_notice' );
		$counts = self::counts();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Sareeh Reviews', 'sareeh-reviews-for-woocommerce' ); ?></h1>
			<p style="max-width:720px">
				<?php esc_html_e( 'After an order is completed, Sareeh emails the buyer one invitation, on your store\'s behalf, to review it on Sareeh. Reviews carry Sareeh\'s verified badge. You choose the delay, and approve stores, from your Sareeh Business account.', 'sareeh-reviews-for-woocommerce' ); ?>
			</p>

			<?php if ( is_array( $notice ) ) : ?>
				<div class="notice notice-<?php echo esc_attr( 'ok' === $notice['type'] ? 'success' : 'error' ); ?> is-dismissible"><p><?php echo esc_html( $notice['text'] ); ?></p></div>
			<?php endif; ?>
			<?php settings_errors( self::OPTION ); ?>

			<form method="post" action="options.php">
				<?php settings_fields( 'sareeh_reviews' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="sareeh-key"><?php esc_html_e( 'Store key', 'sareeh-reviews-for-woocommerce' ); ?></label></th>
						<td>
							<input type="password" id="sareeh-key" name="<?php echo esc_attr( self::OPTION ); ?>[key]" class="regular-text" autocomplete="off" dir="ltr"
								placeholder="<?php echo esc_attr( $s['key'] ? __( 'Saved. Paste a new key to replace it.', 'sareeh-reviews-for-woocommerce' ) : 'srh_…' ); ?>">
							<p class="description">
								<?php
								printf(
									/* translators: %s: link to Sareeh Business */
									esc_html__( 'Create it in %s → Purchase reviews.', 'sareeh-reviews-for-woocommerce' ),
									'<a href="https://sareehsy.com/business" target="_blank" rel="noopener">' . esc_html__( 'Sareeh Business', 'sareeh-reviews-for-woocommerce' ) . '</a>'
								);
								?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Send completed orders', 'sareeh-reviews-for-woocommerce' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[enabled]" value="1" <?php checked( $s['enabled'] ); ?>>
								<?php esc_html_e( 'Send each completed order to Sareeh (order number, buyer\'s first name, email and phone).', 'sareeh-reviews-for-woocommerce' ); ?></label>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>

			<hr>
			<h2><?php esc_html_e( 'Connection', 'sareeh-reviews-for-woocommerce' ); ?></h2>
			<?php if ( ! empty( $store['store'] ) ) : ?>
				<p>
					<?php
					printf(
						/* translators: %s: store name on Sareeh */
						esc_html__( 'Connected to %s on Sareeh.', 'sareeh-reviews-for-woocommerce' ),
						'<strong>' . esc_html( $store['store'] ) . '</strong>'
					);
					echo ' ';
					echo empty( $store['approved'] )
						? '<span style="color:#b26200">' . esc_html__( 'Waiting for Sareeh to approve your store: orders are kept, and no invitation is sent until then.', 'sareeh-reviews-for-woocommerce' ) . '</span>'
						: '<span style="color:#007017">' . esc_html__( 'Approved.', 'sareeh-reviews-for-woocommerce' ) . '</span>';
					?>
				</p>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-inline-end:8px">
				<input type="hidden" name="action" value="sareeh_reviews_test">
				<?php wp_nonce_field( 'sareeh_reviews_test' ); ?>
				<?php submit_button( __( 'Test connection', 'sareeh-reviews-for-woocommerce' ), 'secondary', 'submit', false, $s['key'] ? array() : array( 'disabled' => 'disabled' ) ); ?>
			</form>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block">
				<input type="hidden" name="action" value="sareeh_reviews_backfill">
				<?php wp_nonce_field( 'sareeh_reviews_backfill' ); ?>
				<?php submit_button( __( 'Send completed orders from the last 30 days', 'sareeh-reviews-for-woocommerce' ), 'secondary', 'submit', false, ( $s['key'] && $s['enabled'] ) ? array() : array( 'disabled' => 'disabled' ) ); ?>
			</form>
			<p class="description">
				<?php
				printf(
					/* translators: 1: orders sent, 2: orders waiting to be sent */
					esc_html__( 'Sent to Sareeh: %1$d orders. Waiting to send: %2$d.', 'sareeh-reviews-for-woocommerce' ),
					(int) $counts['sent'],
					(int) $counts['pending']
				);
				?>
			</p>

			<hr>
			<h2><?php esc_html_e( 'Show your Sareeh rating on your site', 'sareeh-reviews-for-woocommerce' ); ?></h2>
			<p><?php esc_html_e( 'Add this shortcode to any page, post or widget area. style is 1 to 10, the same designs as Sareeh\'s integration page.', 'sareeh-reviews-for-woocommerce' ); ?></p>
			<p><code dir="ltr">[sareeh_reviews style="1"]</code></p>
			<?php if ( ! empty( $store['embed_id'] ) && empty( $store['widgets'] ) ) : ?>
				<p class="description"><?php esc_html_e( 'Your current Sareeh plan does not include the integration widgets, so the shortcode shows nothing yet.', 'sareeh-reviews-for-woocommerce' ); ?></p>
			<?php elseif ( empty( $store['embed_id'] ) ) : ?>
				<p class="description"><?php esc_html_e( 'Test the connection once so the shortcode knows your store.', 'sareeh-reviews-for-woocommerce' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/** @return array{sent:int,pending:int} */
	private static function counts() {
		$pending = 0;
		if ( function_exists( 'as_get_scheduled_actions' ) ) {
			$pending = count(
				as_get_scheduled_actions(
					array(
						'hook'     => self::ACTION,
						'group'    => self::GROUP,
						'status'   => ActionScheduler_Store::STATUS_PENDING,
						'per_page' => 500,
					),
					'ids'
				)
			);
		}
		$sent = wc_get_orders(
			array(
				'limit'      => 1,
				'paginate'   => true,
				'return'     => 'ids',
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'     => self::META_SENT,
						'value'   => 0,
						'compare' => '>',
						'type'    => 'NUMERIC',
					),
				),
			)
		);

		return array(
			'sent'    => is_object( $sent ) ? (int) $sent->total : 0,
			'pending' => $pending,
		);
	}

	private static function notice( $type, $text ) {
		set_transient(
			'sareeh_reviews_notice',
			array(
				'type' => $type,
				'text' => $text,
			),
			60
		);
	}

	private static function back() {
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE ) );
		exit;
	}

	/** «Test connection»: asks Sareeh whether the key works, and keeps what the shortcode needs. */
	public static function handle_test() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'sareeh-reviews-for-woocommerce' ) );
		}
		check_admin_referer( 'sareeh_reviews_test' );
		$r = self::request( 'GET', 'ping' );
		if ( 200 === $r['code'] && ! empty( $r['body']['ok'] ) ) {
			$b = $r['body'];
			update_option(
				self::STORE,
				array(
					'store'    => isset( $b['store'] ) ? sanitize_text_field( $b['store'] ) : '',
					'approved' => ! empty( $b['approved'] ),
					'embed_id' => isset( $b['embed_id'] ) && preg_match( '/^[A-Za-z0-9]{1,40}$/', (string) $b['embed_id'] ) ? (string) $b['embed_id'] : '',
					'widgets'  => ! empty( $b['widgets'] ),
				),
				false
			);
			self::notice( 'ok', __( 'Connected to Sareeh.', 'sareeh-reviews-for-woocommerce' ) );
		} elseif ( 401 === $r['code'] ) {
			self::notice( 'error', __( 'Sareeh did not accept this key. Copy it again from Sareeh Business → Purchase reviews.', 'sareeh-reviews-for-woocommerce' ) );
		} else {
			self::notice( 'error', __( 'Could not reach Sareeh. Try again in a few minutes.', 'sareeh-reviews-for-woocommerce' ) );
		}
		self::back();
	}

	/** «Send the last 30 days»: queues completed orders not sent yet (Sareeh ignores older ones). */
	public static function handle_backfill() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'sareeh-reviews-for-woocommerce' ) );
		}
		check_admin_referer( 'sareeh_reviews_backfill' );
		$ids = wc_get_orders(
			array(
				'status'         => 'completed',
				'date_completed' => '>' . ( time() - 29 * DAY_IN_SECONDS ),
				'limit'          => 500,
				'return'         => 'ids',
			)
		);
		$n = 0;
		foreach ( (array) $ids as $i => $id ) {
			if ( self::queue_order( (int) $id, (int) floor( $i / 50 ) * MINUTE_IN_SECONDS ) ) {
				++$n;
			}
		}
		/* translators: %d: number of orders */
		self::notice( 'ok', sprintf( _n( '%d order will be sent to Sareeh over the next minutes.', '%d orders will be sent to Sareeh over the next minutes.', $n, 'sareeh-reviews-for-woocommerce' ), $n ) );
		self::back();
	}

	/* ------------------------------------------------------------------ orders */

	/**
	 * Queues one order for sending (in the background, never during checkout or the status change).
	 *
	 * @param int $order_id Order.
	 * @param int $delay    Seconds from now.
	 * @return bool Whether it was queued.
	 */
	public static function queue_order( $order_id, $delay = 0 ) {
		$s = self::settings();
		if ( ! $s['enabled'] || '' === $s['key'] || ! function_exists( 'as_schedule_single_action' ) ) {
			return false;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order || $order->get_meta( self::META_SENT ) || ! $order->get_billing_email() ) {
			return false;
		}
		$args = array( (int) $order_id, 1 );
		if ( as_has_scheduled_action( self::ACTION, $args, self::GROUP ) ) {
			return false;
		}
		as_schedule_single_action( time() + max( 5, (int) $delay ), self::ACTION, $args, self::GROUP );

		return true;
	}

	/**
	 * Sends one order. Network errors, 429 and 5xx retry later (up to 5 tries); a bad key or bad data stop.
	 *
	 * @param int $order_id Order.
	 * @param int $attempt  1-based.
	 */
	public static function send_order( $order_id, $attempt = 1 ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || $order->get_meta( self::META_SENT ) || '' === self::settings()['key'] ) {
			return;
		}
		$completed = $order->get_date_completed();
		$body      = array(
			'order_id'      => substr( preg_replace( '/[^A-Za-z0-9._#:-]/', '', (string) $order->get_order_number() ), 0, 64 ),
			'customer_name' => substr( (string) $order->get_billing_first_name(), 0, 100 ),
			'email'         => (string) $order->get_billing_email(),
			'phone'         => preg_match( '/^[+\d\s()-]{7,32}$/', (string) $order->get_billing_phone() ) ? (string) $order->get_billing_phone() : null,
			'delivered_at'  => $completed ? $completed->format( DATE_ATOM ) : null,
		);
		$body      = array_filter( apply_filters( 'sareeh_reviews_order_payload', $body, $order ), static fn( $v ) => null !== $v && '' !== $v );

		$r = self::request( 'POST', 'orders', $body );

		if ( in_array( $r['code'], array( 200, 201 ), true ) ) {
			$order->update_meta_data( self::META_SENT, time() );
			$order->save();
			$order->add_order_note( __( 'Sent to Sareeh: the buyer will be invited to review your store.', 'sareeh-reviews-for-woocommerce' ) );

			return;
		}
		if ( 422 === $r['code'] ) {
			$order->update_meta_data( self::META_SENT, -1 );
			$order->save();
			$order->add_order_note( __( 'Sareeh did not accept this order (missing or invalid email), so no review invitation will be sent.', 'sareeh-reviews-for-woocommerce' ) );

			return;
		}
		if ( 401 === $r['code'] ) {
			$order->add_order_note( __( 'Not sent to Sareeh: the store key was refused. Check it in WooCommerce → Sareeh Reviews.', 'sareeh-reviews-for-woocommerce' ) );

			return;
		}
		if ( $attempt < self::MAX_ATTEMPTS ) {
			// 5 min, 30 min, 2 h, 12 h.
			$wait = array( 1 => 300, 2 => 1800, 3 => 7200, 4 => 43200 );
			as_schedule_single_action( time() + $wait[ $attempt ], self::ACTION, array( (int) $order_id, $attempt + 1 ), self::GROUP );
		}
	}

	/**
	 * @return array{code:int,body:array}
	 */
	private static function request( $method, $path, $body = null ) {
		$key  = self::settings()['key'];
		$args = array(
			'method'  => $method,
			'timeout' => 10,
			'headers' => array(
				'Authorization' => 'Bearer ' . $key,
				'Accept'        => 'application/json',
				'User-Agent'    => 'SareehReviews-WooCommerce/' . SAREEH_REVIEWS_VERSION,
			),
		);
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
		}
		$res = wp_remote_request( self::api( $path ), $args );
		if ( is_wp_error( $res ) ) {
			return array(
				'code' => 0,
				'body' => array(),
			);
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );

		return array(
			'code' => (int) wp_remote_retrieve_response_code( $res ),
			'body' => is_array( $data ) ? $data : array(),
		);
	}

	/* ------------------------------------------------------------------ shortcode */

	/** [sareeh_reviews style="1"]: the store's Sareeh widget, in an iframe from sareehsy.com. */
	public static function shortcode( $atts ) {
		$atts  = shortcode_atts( array( 'style' => '1' ), $atts, 'sareeh_reviews' );
		$store = get_option( self::STORE, array() );
		if ( empty( $store['embed_id'] ) || empty( $store['widgets'] ) ) {
			return '';
		}
		$style = (int) $atts['style'];
		if ( ! isset( self::STYLES[ $style ] ) ) {
			$style = 1;
		}
		list( $height, $width ) = self::STYLES[ $style ];
		$src = 'https://sareehsy.com/businesses/embed/' . rawurlencode( $store['embed_id'] ) . ( 1 === $style ? '' : '?v=' . $style );
		$css = $width ? 'border:0;display:block;width:' . $width . 'px;max-width:100%;' : 'border:0;display:block;width:100%;';

		return sprintf(
			'<iframe class="sareeh-reviews-widget" src="%1$s" height="%2$d" style="%3$s" loading="lazy" scrolling="no" title="%4$s"></iframe>',
			esc_url( $src ),
			(int) $height,
			esc_attr( $css ),
			esc_attr__( 'Sareeh reviews', 'sareeh-reviews-for-woocommerce' )
		);
	}

	/* ------------------------------------------------------------------ privacy */

	/** Suggested text for the site's privacy policy (Settings → Privacy). */
	public static function privacy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content(
			__( 'Sareeh Reviews for WooCommerce', 'sareeh-reviews-for-woocommerce' ),
			'<p>' . wp_kses_post(
				__( 'When your order is completed, we send Sareeh (sareehsy.com) your order number, first name, email address and phone number, so that Sareeh can email you one invitation, on our behalf, to review our store, and one reminder. Sareeh uses this data for that invitation only and deletes it after you review, unsubscribe, or 30 days at the latest. See <a href="https://sareehsy.com/privacy-policy">Sareeh\'s privacy policy</a>.', 'sareeh-reviews-for-woocommerce' )
			) . '</p>'
		);
	}
}
