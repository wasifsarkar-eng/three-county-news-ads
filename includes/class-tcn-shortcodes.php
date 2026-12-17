<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the two advertiser-facing shortcodes and loads the glass CSS/JS
 * only when one of them is actually about to render — never site-wide.
 */
class TCN_Shortcodes {

	private $assets_registered = false;
	private $assets_enqueued   = false;

	public function __construct() {
		add_action( 'init', array( $this, 'register_shortcodes' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
	}

	public function register_shortcodes() {
		add_shortcode( 'tcn_package_builder', array( $this, 'render_builder' ) );
		add_shortcode( 'tcn_advertiser_dashboard', array( $this, 'render_dashboard' ) );
		add_shortcode( 'tcn_login', array( $this, 'render_login' ) );
	}

	public function register_assets() {
		if ( $this->assets_registered ) {
			return;
		}
		wp_register_style( 'tcn-glass', TCN_PLUGIN_URL . 'public/css/tcn-glass.css', array(), TCN_VERSION );
		wp_register_script( 'tcn-app', TCN_PLUGIN_URL . 'public/js/tcn-app.js', array(), TCN_VERSION, true );
		$this->assets_registered = true;
	}

	/** The login/register form is a plain <form> POST — no JS required, so it only needs the stylesheet. */
	private function enqueue_style_only() {
		$this->register_assets();
		wp_enqueue_style( 'tcn-glass' );
	}

	private function enqueue_assets() {
		$this->register_assets();
		if ( $this->assets_enqueued ) {
			return;
		}
		wp_enqueue_style( 'tcn-glass' );
		wp_enqueue_script( 'tcn-app' );
		wp_localize_script(
			'tcn-app',
			'TCN_CONFIG',
			array(
				'restUrl'     => esc_url_raw( rest_url( TCN_REST_Controller::NS . '/' ) ),
				'nonce'       => wp_create_nonce( 'wp_rest' ),
				'isLoggedIn'  => is_user_logged_in(),
				'loginUrl'    => wp_login_url( get_permalink() ),
				'currency'    => function_exists( 'get_woocommerce_currency_symbol' ) ? get_woocommerce_currency_symbol() : '$',
				'accountUrl'  => function_exists( 'wc_get_account_endpoint_url' ) ? wc_get_account_endpoint_url( 'edit-account' ) : '',
				'addressUrl'  => function_exists( 'wc_get_account_endpoint_url' ) ? wc_get_account_endpoint_url( 'edit-address' ) : '',
				'userEmail'   => is_user_logged_in() ? wp_get_current_user()->user_email : '',
				'userName'    => is_user_logged_in() ? wp_get_current_user()->display_name : '',
				'i18n'        => array(
					'selectPlacement' => __( 'Select a placement to get started.', 'three-county-news-ads' ),
					'loading'         => __( 'Loading…', 'three-county-news-ads' ),
					'error'           => __( 'Something went wrong. Please try again.', 'three-county-news-ads' ),
					'confirmDelete'   => __( 'Delete this draft ad?', 'three-county-news-ads' ),
					'addToCart'       => __( 'Continue to checkout →', 'three-county-news-ads' ),
					'remaining'       => __( 'slot(s) left', 'three-county-news-ads' ),
					'soldOut'         => __( 'Sold out', 'three-county-news-ads' ),
				),
			)
		);
		$this->assets_enqueued = true;
	}

	public function render_builder( $atts ) {
		$this->enqueue_assets();
		ob_start();
		?>
		<div class="tcn-app" data-tcn-builder>
			<div class="tcn-header">
				<div>
					<div class="tcn-title"><?php esc_html_e( 'Build your ad package', 'three-county-news-ads' ); ?></div>
					<div class="tcn-subtitle"><?php esc_html_e( 'Pick a placement, set your quantity and duration — pricing updates live.', 'three-county-news-ads' ); ?></div>
				</div>
			</div>
			<div id="tcn-notice-area"></div>
			<div class="tcn-builder-layout">
				<div id="tcn-placements-grid" class="tcn-grid" aria-live="polite"></div>
				<div class="tcn-sticky">
					<div class="tcn-glass tcn-glass-pad" id="tcn-summary-panel">
						<div class="tcn-eyebrow"><?php esc_html_e( 'Price summary', 'three-county-news-ads' ); ?></div>
						<div id="tcn-summary-body"><p class="tcn-hint"><?php esc_html_e( 'Select a placement to get started.', 'three-county-news-ads' ); ?></p></div>
					</div>
				</div>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	public function render_dashboard( $atts ) {
		if ( ! is_user_logged_in() ) {
			$this->enqueue_style_only();
			return $this->render_auth_forms( $this->current_url() );
		}

		$this->enqueue_assets();

		$user = wp_get_current_user();
		ob_start();
		?>
		<div class="tcn-app" data-tcn-dashboard>
			<div class="tcn-header">
				<div>
					<div class="tcn-title"><?php esc_html_e( 'Advertiser Dashboard', 'three-county-news-ads' ); ?></div>
					<div class="tcn-subtitle"><?php printf( esc_html__( 'Welcome back, %s', 'three-county-news-ads' ), esc_html( $user->display_name ) ); ?></div>
				</div>
				<a class="tcn-btn tcn-btn-ghost tcn-btn-sm" href="<?php echo esc_url( wp_logout_url( $this->current_url() ) ); ?>"><?php esc_html_e( 'Log out', 'three-county-news-ads' ); ?></a>
			</div>
			<div id="tcn-notice-area"></div>
			<div class="tcn-tabs" role="tablist">
				<button class="tcn-tab is-active" data-tab="overview" role="tab" aria-selected="true"><?php esc_html_e( 'Overview', 'three-county-news-ads' ); ?></button>
				<button class="tcn-tab" data-tab="packages" role="tab" aria-selected="false"><?php esc_html_e( 'My Packages', 'three-county-news-ads' ); ?></button>
				<button class="tcn-tab" data-tab="ads" role="tab" aria-selected="false"><?php esc_html_e( 'Ads', 'three-county-news-ads' ); ?></button>
				<button class="tcn-tab" data-tab="analytics" role="tab" aria-selected="false"><?php esc_html_e( 'Analytics', 'three-county-news-ads' ); ?></button>
				<button class="tcn-tab" data-tab="orders" role="tab" aria-selected="false"><?php esc_html_e( 'Orders', 'three-county-news-ads' ); ?></button>
				<button class="tcn-tab" data-tab="account" role="tab" aria-selected="false"><?php esc_html_e( 'Account', 'three-county-news-ads' ); ?></button>
			</div>
			<div id="tcn-tab-panels">
				<div class="tcn-tab-panel" data-panel="overview"></div>
				<div class="tcn-tab-panel" data-panel="packages" hidden></div>
				<div class="tcn-tab-panel" data-panel="ads" hidden></div>
				<div class="tcn-tab-panel" data-panel="analytics" hidden></div>
				<div class="tcn-tab-panel" data-panel="orders" hidden></div>
				<div class="tcn-tab-panel" data-panel="account" hidden></div>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * [tcn_login] — a standalone login/register page. If the visitor is
	 * already logged in, shows a short "you're in" card instead of the form.
	 */
	public function render_login( $atts ) {
		$this->enqueue_style_only();

		if ( is_user_logged_in() ) {
			return $this->render_already_logged_in();
		}

		return $this->render_auth_forms( $this->current_url() );
	}

	private function current_url() {
		global $wp;
		return home_url( add_query_arg( array(), $wp->request ) );
	}

	private function render_already_logged_in() {
		$user = wp_get_current_user();
		ob_start();
		?>
		<div class="tcn-app">
			<div class="tcn-glass tcn-glass-pad tcn-auth-card">
				<div class="tcn-title" style="font-size:18px;"><?php printf( esc_html__( 'You\'re logged in as %s', 'three-county-news-ads' ), esc_html( $user->display_name ) ); ?></div>
				<div class="tcn-row" style="margin-top:18px;">
					<a class="tcn-btn tcn-btn-primary" href="<?php echo esc_url( apply_filters( 'tcn_dashboard_url', home_url( '/' ) ) ); ?>"><?php esc_html_e( 'Go to dashboard', 'three-county-news-ads' ); ?></a>
					<a class="tcn-btn tcn-btn-ghost" href="<?php echo esc_url( wp_logout_url( $this->current_url() ) ); ?>"><?php esc_html_e( 'Log out', 'three-county-news-ads' ); ?></a>
				</div>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * The login/register form shared by [tcn_login] and the dashboard's
	 * logged-out state. Plain <form> POSTs to admin-post.php — TCN_Auth
	 * handles them with wp_signon()/wc_create_new_customer() and redirects
	 * back to $redirect_to, so the visitor never sees /wp-login.php.
	 */
	private function render_auth_forms( $redirect_to ) {
		$view  = ( isset( $_GET['tcn_view'] ) && 'register' === $_GET['tcn_view'] ) ? 'register' : 'login'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view toggle, not a state change
		$error = isset( $_GET['tcn_auth_error'] ) ? sanitize_key( wp_unslash( $_GET['tcn_auth_error'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$error_messages = array(
			'nonce'               => __( 'Your session expired — please try again.', 'three-county-news-ads' ),
			'invalid'             => __( 'That username/email or password is incorrect.', 'three-county-news-ads' ),
			'bad_email'           => __( 'Enter a valid email address.', 'three-county-news-ads' ),
			'weak_password'       => __( 'Password must be at least 8 characters.', 'three-county-news-ads' ),
			'exists'              => __( 'An account with that email already exists — try logging in instead.', 'three-county-news-ads' ),
			'registration_failed' => __( 'Could not create your account. Please try again.', 'three-county-news-ads' ),
		);

		$login_tab_url    = add_query_arg( 'tcn_view', 'login', $redirect_to );
		$register_tab_url = add_query_arg( 'tcn_view', 'register', $redirect_to );

		ob_start();
		?>
		<div class="tcn-app">
			<div class="tcn-glass tcn-glass-pad tcn-auth-card">
				<div class="tcn-tabs" role="tablist">
					<a class="tcn-tab <?php echo 'login' === $view ? 'is-active' : ''; ?>" href="<?php echo esc_url( $login_tab_url ); ?>"><?php esc_html_e( 'Log in', 'three-county-news-ads' ); ?></a>
					<a class="tcn-tab <?php echo 'register' === $view ? 'is-active' : ''; ?>" href="<?php echo esc_url( $register_tab_url ); ?>"><?php esc_html_e( 'Create account', 'three-county-news-ads' ); ?></a>
				</div>

				<?php if ( $error && isset( $error_messages[ $error ] ) ) : ?>
					<div class="tcn-notice tcn-notice-error"><?php echo esc_html( $error_messages[ $error ] ); ?></div>
				<?php endif; ?>

				<?php if ( 'login' === $view ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'tcn_login', 'tcn_login_nonce' ); ?>
						<input type="hidden" name="action" value="tcn_login">
						<input type="hidden" name="redirect_to" value="<?php echo esc_url( $redirect_to ); ?>">
						<div class="tcn-field">
							<label class="tcn-label" for="tcn_username"><?php esc_html_e( 'Email or username', 'three-county-news-ads' ); ?></label>
							<input class="tcn-input" type="text" id="tcn_username" name="tcn_username" required autocomplete="username">
						</div>
						<div class="tcn-field">
							<label class="tcn-label" for="tcn_password"><?php esc_html_e( 'Password', 'three-county-news-ads' ); ?></label>
							<input class="tcn-input" type="password" id="tcn_password" name="tcn_password" required autocomplete="current-password">
						</div>
						<label class="tcn-hint" style="display:flex;gap:6px;align-items:center;margin-bottom:16px;cursor:pointer;">
							<input type="checkbox" name="tcn_remember" value="1"> <?php esc_html_e( 'Stay logged in', 'three-county-news-ads' ); ?>
						</label>
						<button type="submit" class="tcn-btn tcn-btn-primary tcn-btn-block"><?php esc_html_e( 'Log in', 'three-county-news-ads' ); ?></button>
					</form>
					<p class="tcn-hint" style="margin-top:14px;text-align:center;">
						<a href="<?php echo esc_url( wp_lostpassword_url( $redirect_to ) ); ?>"><?php esc_html_e( 'Forgot your password?', 'three-county-news-ads' ); ?></a>
					</p>
				<?php else : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'tcn_register', 'tcn_register_nonce' ); ?>
						<input type="hidden" name="action" value="tcn_register">
						<input type="hidden" name="redirect_to" value="<?php echo esc_url( $redirect_to ); ?>">
						<div class="tcn-field">
							<label class="tcn-label" for="tcn_name"><?php esc_html_e( 'Name', 'three-county-news-ads' ); ?></label>
							<input class="tcn-input" type="text" id="tcn_name" name="tcn_name" autocomplete="name">
						</div>
						<div class="tcn-field">
							<label class="tcn-label" for="tcn_email"><?php esc_html_e( 'Email', 'three-county-news-ads' ); ?></label>
							<input class="tcn-input" type="email" id="tcn_email" name="tcn_email" required autocomplete="email">
						</div>
						<div class="tcn-field">
							<label class="tcn-label" for="tcn_reg_password"><?php esc_html_e( 'Password', 'three-county-news-ads' ); ?></label>
							<input class="tcn-input" type="password" id="tcn_reg_password" name="tcn_password" required minlength="8" autocomplete="new-password">
						</div>
						<button type="submit" class="tcn-btn tcn-btn-primary tcn-btn-block"><?php esc_html_e( 'Create account', 'three-county-news-ads' ); ?></button>
					</form>
				<?php endif; ?>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}
}
