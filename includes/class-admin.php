<?php
/**
 * The one admin page, WooCommerce > Store Health, and the one notice.
 *
 * Plain wp-admin, as Checkout Script Monitor: a `wrap`, a `widefat` table and
 * one small stylesheet. The page shows what the API reads (each area's result
 * and its one line, the last and next check, Check now); history, changes and
 * fix steps stay in the CyberShield Studio console, one click away.
 *
 * @package CyberShield_Store_Health
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class CSSH_Admin.
 */
class CSSH_Admin {

	/**
	 * @var CSSH_API
	 */
	private $api;

	/**
	 * @var CSSH_Connection
	 */
	private $connection;

	public function __construct( CSSH_API $api, CSSH_Connection $connection ) {
		$this->api        = $api;
		$this->connection = $connection;
	}

	public function hooks() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_post_cssh_check', array( $this, 'handle_check' ) );
		add_action( 'admin_post_cssh_dismiss_notice', array( $this, 'handle_dismiss_notice' ) );
		add_action( 'admin_notices', array( $this, 'install_notice' ) );
	}

	public function menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Store Health', 'cybershield-store-health' ),
			__( 'Store Health', 'cybershield-store-health' ),
			CSSH_Connection::CAP,
			CSSH_PAGE,
			array( $this, 'render' )
		);
	}

	/**
	 * The stylesheet, on this plugin's page only.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_assets( $hook ) {
		if ( false === strpos( (string) $hook, CSSH_PAGE ) ) {
			return;
		}
		wp_enqueue_style( 'cssh-admin', CSSH_URL . 'assets/admin.css', array(), CSSH_VERSION );
	}

	/**
	 * A date from the API (ISO 8601), in the site's own format and time zone.
	 *
	 * @param string $iso The time.
	 * @return string
	 */
	private static function when( $iso ) {
		$time = strtotime( (string) $iso );
		if ( false === $time ) {
			return '';
		}
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time );
	}

	private function guard() {
		if ( ! current_user_can( CSSH_Connection::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'cybershield-store-health' ) );
		}
	}

	private function back() {
		wp_safe_redirect( $this->connection->page_url() );
		exit;
	}

	/**
	 * Check now: the console's Check now, with its limits. A check that walks
	 * the checkout path adds an item to the cart, so it starts only after the
	 * owner ticks the box saying that is fine.
	 */
	public function handle_check() {
		$this->guard();
		check_admin_referer( 'cssh_check' );
		$connection = $this->connection->get();
		if ( ! $connection ) {
			$this->back();
		}
		$acknowledged = ! empty( $_POST['cssh_ack'] );
		$result       = $this->api->request( 'POST', '/api/wp/v1/store/check', array( 'acknowledged' => $acknowledged ), $connection['site_key'] );

		if ( ! is_wp_error( $result ) && 202 === $result['status'] ) {
			$this->api->forget_store();
			$this->connection->flash( 'success', __( 'Check started. It takes a few minutes; this page shows the result when it finishes.', 'cybershield-store-health' ) );
			$this->back();
		}
		$code = CSSH_API::error_code( $result );
		if ( 'unauthorized' === $code ) {
			$this->connection->forget();
			$this->connection->flash( 'error', __( 'This store was disconnected from your CyberShield Studio account. Click Connect to connect it again.', 'cybershield-store-health' ) );
			$this->back();
		}
		$message = CSSH_API::error_message( $result );
		if ( 'allowance_used' === $code && ! empty( $result['body']['error']['next_available_at'] ) ) {
			/* translators: 1: the API's message, 2: a date and time. */
			$message = sprintf( __( '%1$s Check now opens again on %2$s.', 'cybershield-store-health' ), $message, self::when( $result['body']['error']['next_available_at'] ) );
		}
		$this->connection->flash( 'error', $message );
		$this->back();
	}

	/**
	 * The one notice after install: where the page is. Gone once dismissed or
	 * connected, and never on the page itself.
	 */
	public function install_notice() {
		if ( get_option( CSSH_OPT_NOTICE ) || ! current_user_can( CSSH_Connection::CAP ) || $this->connection->get() ) {
			return;
		}
		$screen = get_current_screen();
		if ( $screen && false !== strpos( (string) $screen->id, CSSH_PAGE ) ) {
			return;
		}
		$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=cssh_dismiss_notice' ), 'cssh_dismiss_notice' );
		?>
		<div class="notice notice-info">
			<p>
				<?php esc_html_e( 'CyberShield Store Health is installed. Open WooCommerce > Store Health and click Connect to see your store\'s results here.', 'cybershield-store-health' ); ?>
				<a href="<?php echo esc_url( $this->connection->page_url() ); ?>"><?php esc_html_e( 'Open Store Health', 'cybershield-store-health' ); ?></a>
				&middot;
				<a href="<?php echo esc_url( $dismiss ); ?>"><?php esc_html_e( 'Dismiss', 'cybershield-store-health' ); ?></a>
			</p>
		</div>
		<?php
	}

	public function handle_dismiss_notice() {
		$this->guard();
		check_admin_referer( 'cssh_dismiss_notice' );
		update_option( CSSH_OPT_NOTICE, 1, false );
		$referer = wp_get_referer();
		wp_safe_redirect( $referer ? $referer : admin_url() );
		exit;
	}

	/**
	 * The page.
	 */
	public function render() {
		$this->guard();
		$flash = $this->connection->take_flash();
		?>
		<div class="wrap cssh">
			<h1><?php esc_html_e( 'Store Health', 'cybershield-store-health' ); ?></h1>
			<?php
			if ( $flash ) {
				$class = array(
					'success' => 'notice-success',
					'error'   => 'notice-error',
				);
				$class = isset( $class[ $flash['type'] ] ) ? $class[ $flash['type'] ] : 'notice-info';
				printf( '<div class="notice %1$s"><p>%2$s</p></div>', esc_attr( $class ), esc_html( $flash['text'] ) );
			}

			$connection = $this->connection->get();
			if ( ! $connection ) {
				$this->render_connect();
			} else {
				$this->render_connected( $connection );
			}
			?>
		</div>
		<?php
	}

	/**
	 * Before Connect: what it is, what Connect sends, the button.
	 *
	 * @param string $lead An optional first line, plain text.
	 */
	private function render_connect( $lead = '' ) {
		if ( '' !== $lead ) {
			printf( '<p><strong>%s</strong></p>', esc_html( $lead ) );
		}
		?>
		<p class="cssh-lead"><?php esc_html_e( 'Store Health checks your store from outside, the way customers and attackers see it, and gives each area of it a grade. Connect this site to a free CyberShield Studio account to see the results here.', 'cybershield-store-health' ); ?></p>
		<p class="description">
			<?php
			printf(
				/* translators: %s: the store's domain. */
				esc_html__( 'Nothing is sent until you click Connect. Connect opens cybershieldstudio.com with this store\'s address (%s), where you sign in or create an account and confirm the store.', 'cybershield-store-health' ),
				'<code>' . esc_html( $this->connection->site() ) . '</code>'
			);
			?>
		</p>
		<?php
		$blocker = $this->connection->connect_blocker();
		if ( '' !== $blocker ) {
			printf( '<div class="notice notice-warning inline"><p>%s</p></div>', esc_html( $blocker ) );
			return;
		}
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="cssh_connect" />
			<?php wp_nonce_field( 'cssh_connect' ); ?>
			<?php submit_button( __( 'Connect', 'cybershield-store-health' ), 'primary', 'submit', false ); ?>
		</form>
		<?php
	}

	/**
	 * The Disconnect button.
	 */
	private function render_disconnect() {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cssh-disconnect">
			<input type="hidden" name="action" value="cssh_disconnect" />
			<?php wp_nonce_field( 'cssh_disconnect' ); ?>
			<?php submit_button( __( 'Disconnect', 'cybershield-store-health' ), 'secondary small', 'submit', false ); ?>
			<span class="description"><?php esc_html_e( 'Stops this site reading your results. Your account, its store and its history stay.', 'cybershield-store-health' ); ?></span>
		</form>
		<?php
	}

	/**
	 * After Connect: the read, or what stopped it.
	 *
	 * @param array $connection The saved connection.
	 */
	private function render_connected( array $connection ) {
		$refresh = isset( $_GET['cssh_refresh'], $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'cssh_refresh' );
		$result  = $this->api->read_store( $connection['site_key'], $refresh );
		$code    = CSSH_API::error_code( $result );

		if ( 'unauthorized' === $code ) {
			// Disconnected in the console: the key no longer works anywhere.
			$this->connection->forget();
			$this->render_connect( __( 'This store was disconnected from your CyberShield Studio account. Click Connect to connect it again.', 'cybershield-store-health' ) );
			return;
		}
		if ( 'store_gone' === $code ) {
			$this->render_connect( CSSH_API::error_message( $result ) );
			$this->render_disconnect();
			return;
		}
		if ( is_wp_error( $result ) || 200 !== $result['status'] || ! is_array( $result['body'] ) ) {
			printf( '<div class="notice notice-error inline"><p>%s</p></div>', esc_html( CSSH_API::error_message( $result ) ) );
			$this->render_links( $connection['console_url'], '', '' );
			$this->render_disconnect();
			return;
		}
		$this->render_read( $result['body'], $connection );
	}

	/**
	 * The results.
	 *
	 * @param array $read       The API's read.
	 * @param array $connection The saved connection.
	 */
	private function render_read( array $read, array $connection ) {
		$store   = isset( $read['store'] ) && is_array( $read['store'] ) ? $read['store'] : array();
		$status  = isset( $read['status'] ) && is_array( $read['status'] ) ? $read['status'] : array();
		$check   = isset( $read['check_now'] ) && is_array( $read['check_now'] ) ? $read['check_now'] : array();
		$areas   = isset( $read['areas'] ) && is_array( $read['areas'] ) ? $read['areas'] : array();
		$running = ! empty( $status['running'] );
		$console = ! empty( $store['console_url'] ) ? $store['console_url'] : $connection['console_url'];
		$domain  = ! empty( $store['domain'] ) ? $store['domain'] : $connection['domain'];
		?>
		<p class="cssh-store">
			<?php
			printf(
				/* translators: 1: the store's domain, 2: the plan's name. */
				esc_html__( '%1$s on the %2$s plan', 'cybershield-store-health' ),
				'<strong>' . esc_html( $domain ) . '</strong>',
				esc_html( isset( $store['plan'] ) ? ucfirst( (string) $store['plan'] ) : '' )
			);
			if ( ! empty( $store['verified'] ) ) {
				echo ' &middot; ' . esc_html__( 'Domain verified', 'cybershield-store-health' );
			}
			?>
		</p>
		<p class="cssh-status"><?php echo esc_html( isset( $status['line'] ) ? (string) $status['line'] : '' ); ?></p>
		<p class="cssh-when">
			<?php
			$parts = array();
			if ( ! empty( $read['last_check_at'] ) ) {
				/* translators: %s: a date and time. */
				$parts[] = sprintf( __( 'Last check: %s.', 'cybershield-store-health' ), self::when( $read['last_check_at'] ) );
			}
			if ( empty( $read['next_check_at'] ) ) {
				$parts[] = __( 'Automatic checks are off.', 'cybershield-store-health' );
			} elseif ( strtotime( (string) $read['next_check_at'] ) <= time() ) {
				$parts[] = __( 'Next check: due now.', 'cybershield-store-health' );
			} else {
				/* translators: %s: a date and time. */
				$parts[] = sprintf( __( 'Next check: %s.', 'cybershield-store-health' ), self::when( $read['next_check_at'] ) );
			}
			echo esc_html( implode( ' ', $parts ) );
			?>
		</p>

		<?php if ( $areas ) : ?>
			<table class="widefat striped cssh-areas">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Area', 'cybershield-store-health' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Result', 'cybershield-store-health' ); ?></th>
						<th scope="col"><?php esc_html_e( 'What we saw', 'cybershield-store-health' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $areas as $area ) : ?>
						<?php
						if ( ! is_array( $area ) ) {
							continue;
						}
						$grade = isset( $area['grade'] ) && is_string( $area['grade'] ) ? $area['grade'] : '';
						?>
						<tr>
							<td><?php echo esc_html( isset( $area['name'] ) ? (string) $area['name'] : '' ); ?></td>
							<td>
								<?php if ( '' !== $grade ) : ?>
									<span class="cssh-grade cssh-grade--<?php echo esc_attr( strtolower( $grade[0] ) ); ?>"><?php echo esc_html( $grade ); ?></span>
								<?php else : ?>
									<?php echo esc_html( isset( $area['reading'] ) ? (string) $area['reading'] : '' ); ?>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( isset( $area['line'] ) ? (string) $area['line'] : '' ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<div class="cssh-check">
			<?php if ( $running ) : ?>
				<p>
					<?php esc_html_e( 'A check is running now. This page shows its result when it finishes.', 'cybershield-store-health' ); ?>
					<a href="<?php echo esc_url( wp_nonce_url( add_query_arg( 'cssh_refresh', '1', $this->connection->page_url() ), 'cssh_refresh' ) ); ?>"><?php esc_html_e( 'Refresh', 'cybershield-store-health' ); ?></a>
				</p>
			<?php elseif ( ! empty( $check['available'] ) ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="cssh_check" />
					<?php wp_nonce_field( 'cssh_check' ); ?>
					<?php if ( ! empty( $check['adds_to_cart'] ) ) : ?>
						<p>
							<label>
								<input type="checkbox" name="cssh_ack" value="1" required />
								<?php esc_html_e( 'This check walks my checkout path and adds an item to the cart. That is fine.', 'cybershield-store-health' ); ?>
							</label>
						</p>
					<?php endif; ?>
					<?php submit_button( __( 'Check now', 'cybershield-store-health' ), 'primary', 'submit', false ); ?>
				</form>
			<?php elseif ( ! empty( $check['next_available_at'] ) ) : ?>
				<p class="description">
					<?php
					/* translators: %s: a date and time. */
					echo esc_html( sprintf( __( 'Check now opens again on %s.', 'cybershield-store-health' ), self::when( $check['next_available_at'] ) ) );
					?>
				</p>
			<?php endif; ?>
		</div>

		<?php
		$this->render_links( $console, isset( $store['plan'] ) ? (string) $store['plan'] : '', isset( $read['plans_url'] ) ? (string) $read['plans_url'] : '' );
		$this->render_disconnect();
	}

	/**
	 * The console link, and the plans link once on the free plan.
	 *
	 * @param string $console The store's console page.
	 * @param string $plan    The plan's id.
	 * @param string $plans   The plans page.
	 */
	private function render_links( $console, $plan, $plans ) {
		?>
		<p class="cssh-links">
			<?php if ( $console ) : ?>
				<a href="<?php echo esc_url( $console ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open in CyberShield Studio', 'cybershield-store-health' ); ?></a>
				<span class="description"><?php esc_html_e( 'for history, changes and what to fix.', 'cybershield-store-health' ); ?></span>
			<?php endif; ?>
			<?php if ( 'free' === $plan && $plans ) : ?>
				<br />
				<a href="<?php echo esc_url( $plans ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'See what Pro adds', 'cybershield-store-health' ); ?></a>
			<?php endif; ?>
		</p>
		<?php
	}
}
