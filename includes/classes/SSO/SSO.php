<?php
/**
 * 10up SSO client. Previously this lived in a separate plugin.
 *
 * @package  10up-experience
 */

namespace TenUpExperience\SSO;

use TenUpExperience\Singleton;
use WP_Error;
use WP_User;

/**
 * SSO class
 */
class SSO {

	use Singleton;

	/**
	 * SSO services, built on first use.
	 *
	 * @var array|null
	 */
	protected $services = null;

	/**
	 * Setup SSO
	 */
	public function setup() {

		// If using the old SSO plugin, do nothing.
		if ( function_exists( 'tenup_sso_add_login_errors' ) ) {
			return;
		}

		if ( defined( 'TENUPSSO_DISABLE' ) && TENUPSSO_DISABLE ) {
			return;
		}

		if ( TENUP_EXPERIENCE_IS_NETWORK ) {
			add_action( 'wpmu_options', [ $this, 'ms_settings' ] );
			add_action( 'admin_init', [ $this, 'ms_save_settings' ] );
		} else {
			add_action( 'admin_init', [ $this, 'single_site_setting' ] );
		}

		if ( 'yes' !== $this->get_setting() ) {
			return;
		}

		if ( defined( 'TENUPSSO_DISALLOW_ALL_DIRECT_LOGIN' ) && TENUPSSO_DISALLOW_ALL_DIRECT_LOGIN ) {
			add_filter( 'allow_password_reset', '__return_false' );
		}

		add_filter( 'wp_login_errors', [ $this, 'add_login_errors' ] );
		add_action( 'login_form_10up-login', [ $this, 'process_client_login' ] );
		add_action( 'login_form_10up-oidc', [ $this, 'process_oidc_callback' ] );
		add_action( 'login_form', [ $this, 'update_login_form' ] );
		add_action( 'login_head', [ $this, 'render_login_form_styles' ] );
		add_filter( 'authenticate', [ $this, 'prevent_standard_login_for_sso_user' ], 999 );
		add_action( 'admin_page_access_denied', [ $this, 'check_user_blog' ] );
	}

	/**
	 * Set options in multisite
	 */
	public function ms_save_settings() {
		global $pagenow;
		if ( ! is_network_admin() ) {
			return;
		}

		if ( 'settings.php' !== $pagenow ) {
			return;
		}

		if ( ! is_super_admin() ) {
			return;
		}

		// We're only checking if the nonce exists here, so no need to sanitize.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( empty( $_POST['_wpnonce'] ) || ! wp_verify_nonce( $_POST['_wpnonce'], 'siteoptions' ) ) {
			return;
		}

		// We're only checking if the var exists here, so no need to sanitize.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( ! isset( $_POST['tenup_allow_sso'] ) ) {
			return;
		}

		$setting = $this->validate_sso_setting( sanitize_text_field( $_POST['tenup_allow_sso'] ) );

		update_site_option( 'tenup_allow_sso', $setting );
	}

	/**
	 * Output multisite settings
	 */
	public function ms_settings() {
		$setting = $this->get_setting();
		?>
		<h2><?php esc_html_e( 'Fueled SSO', 'tenup' ); ?></h2>
		<p><?php esc_html_e( 'This allows members of Fueled on your project team to log in via SSO. This is extremely important to streamline maintenance of your website.', '10up' ); ?></p>
		<table class="form-table" role="presentation">
			<tbody>
				<tr>
					<th scope="row"><?php esc_html_e( 'Allow Fueled SSO', 'tenup' ); ?></th>
					<td>
						<fieldset>
							<legend class="screen-reader-text"><span><?php esc_html_e( 'Allow Fueled SSO', 'tenup' ); ?></span></legend>
							<label for="tenup_allow_sso_yes">
								<input name="tenup_allow_sso" <?php checked( 'yes', $setting ); ?> type="radio" id="tenup_allow_sso_yes" value="yes">
								<?php esc_html_e( 'Yes', 'tenup' ); ?>
							</label><br>
							<label for="tenup_allow_sso_no">
								<input name="tenup_allow_sso" <?php checked( 'no', $setting ); ?> type="radio" id="tenup_allow_sso_no" value="no">
								<?php esc_html_e( 'No', 'tenup' ); ?>
							</label>
						</fieldset>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Fueled SSO status', 'tenup' ); ?></th>
					<td><p><?php echo esc_html( $this->protocol_status_text() ); ?></p></td>
				</tr>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Get setting
	 *
	 * @return array
	 */
	public function get_setting() {
		$setting = ( TENUP_EXPERIENCE_IS_NETWORK ) ? get_site_option( 'tenup_allow_sso', 'yes' ) : get_option( 'tenup_allow_sso', 'yes' );

		return $setting;
	}

	/**
	 * Register restrict REST API setting.
	 */
	public function single_site_setting() {

		$settings_args = array(
			'type'              => 'string',
			'sanitize_callback' => [ $this, 'validate_sso_setting' ],
		);

		register_setting( 'general', 'tenup_allow_sso', $settings_args );
		add_settings_field( 'tenup_allow_sso', esc_html__( 'Allow Fueled SSO', 'tenup' ), [ $this, 'sso_setting_field_output' ], 'general' );
	}

	/**
	 * Validate sso setting.
	 *
	 * @param  string $value Current restriction.
	 * @return string
	 */
	public function validate_sso_setting( $value ) {
		if ( in_array( $value, array( 'yes', 'no' ), true ) ) {
			return $value;
		}

		return 'yes';
	}

	/**
	 * Display UI for restrict REST API setting.
	 *
	 * @return void
	 */
	public function sso_setting_field_output() {
		$allow_sso = $this->get_setting();
		?>
		<fieldset>
			<legend class="screen-reader-text"><span><?php esc_html_e( 'Allow Fueled SSO', 'tenup' ); ?></span></legend>
			<label for="tenup-allow-sso-yes">
				<input id="tenup-allow-sso-yes" name="tenup_allow_sso" type="radio" value="yes" <?php checked( $allow_sso, 'yes' ); ?>>
				<?php esc_html_e( 'Yes', 'tenup' ); ?>
			</label><br>
			<label for="tenup-allow-sso-no">
				<input id="tenup-allow-sso-no" name="tenup_allow_sso" type="radio" value="no" <?php checked( $allow_sso, 'no' ); ?>>
				<?php esc_html_e( 'No', 'tenup' ); ?>
			</label>
			<p class="description"><?php esc_html_e( 'This allows members of Fueled on your project team to log in via SSO. This is extremely important to streamline maintenance of your website.', '10up' ); ?></p>
			<p class="description"><?php echo esc_html( $this->protocol_status_text() ); ?></p>
		</fieldset>
		<?php
	}

	/**
	 * Show login errors on form if any exist
	 *
	 * @param WP_Error $errors Current errors
	 * @return WP_Error
	 */
	public function add_login_errors( WP_Error $errors ) {
		global $tenup_login_failed;

		if ( $tenup_login_failed ) {
			$error_code = filter_input( INPUT_GET, 'error' );
			switch ( $error_code ) {
				case 'invalid_email_domain':
					$errors->add( '10up-sso-login', esc_html__( 'The email address is not allowed.', 'tenup' ) );
					break;
				case 'bad_permissions':
					$errors->add( '10up-sso-login', esc_html__( 'You do not have permission to log into this site.', 'tenup' ) );
					break;
				default:
					$errors->add( '10up-sso-login', esc_html__( 'Login failed.', 'tenup' ) );
					break;
			}
		}

		return $errors;
	}

	/**
	 * Process a login request on `action=10up-login`: the `/auth` callback, or the start of a login.
	 */
	public function process_client_login() {
		global $tenup_login_failed;

		$email = filter_input( INPUT_GET, 'email', FILTER_VALIDATE_EMAIL );

		if ( ! empty( $_GET['error'] ) ) {
			$tenup_login_failed = true;
		} elseif ( ! empty( $email ) ) {
			$this->process_legacy_callback( $email );
		} else {
			$this->start_login();
		}
	}

	/**
	 * Start a login. Choose the protocol before the browser leaves the site (BR-008).
	 */
	protected function start_login() {
		$type = filter_input( INPUT_GET, 'type' );
		$type = is_string( $type ) && '' !== $type ? sanitize_text_field( $type ) : '10up';

		$redirect_to = '';
		// We're only checking if the var exists here, so no need to sanitize.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( isset( $_REQUEST['redirect_to'] ) && is_string( $_REQUEST['redirect_to'] ) ) {
			$redirect_to = sanitize_text_field( wp_unslash( $_REQUEST['redirect_to'] ) );
		}

		$services = $this->services();
		$choice   = $services['selector']->choose(
			Config::redirect_uri(),
			Config::oidc_disabled(),
			Config::oidc_supported(),
			time()
		);

		if ( ProtocolSelector::OIDC === $choice['protocol'] ) {
			$start = $services['oidc']->start( $choice['discovery'], $choice['client'], $redirect_to, $type, Config::login_settings() );

			$services['store']->clear_last_error();
			LoginState::send_cookie( $start['cookie'] );

			wp_redirect( $start['url'] ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
			exit;
		}

		$redirect_url = wp_login_url();
		if ( '' !== $redirect_to ) {
			$redirect_url = add_query_arg( 'redirect_to', rawurlencode( $redirect_to ), $redirect_url );
		}

		wp_redirect( $services['legacy']->start_url( $redirect_url, $type ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
		exit;
	}

	/**
	 * Complete a login on the `/auth` protocol.
	 *
	 * @param string $email Email from the callback URL.
	 */
	protected function process_legacy_callback( $email ) {
		global $tenup_login_failed;

		$nonce    = filter_input( INPUT_GET, 'nonce' );
		$services = $this->services();
		$verified = $services['legacy']->verify(
			$email,
			is_string( $nonce ) ? $nonce : '',
			(string) Url::site_for( wp_login_url() ),
			Config::login_settings()
		);

		if ( ! $verified ) {
			wp_safe_redirect( wp_login_url() );
			exit;
		}

		$user = $services['users']->find_or_create(
			$email,
			[
				'display_name' => sanitize_text_field( (string) filter_input( INPUT_GET, 'full_name' ) ),
				'first_name'   => sanitize_text_field( (string) filter_input( INPUT_GET, 'first_name' ) ),
				'last_name'    => sanitize_text_field( (string) filter_input( INPUT_GET, 'last_name' ) ),
			]
		);

		if ( ! $user ) {
			$tenup_login_failed = true;
			return;
		}

		$requested_redirect_to = '';

		// We're only checking if the var exists here, so no need to sanitize.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( isset( $_REQUEST['redirect_to'] ) && is_string( $_REQUEST['redirect_to'] ) ) {
			$requested_redirect_to = sanitize_text_field( $_REQUEST['redirect_to'] );
		}

		$this->finish_login( $user, $requested_redirect_to );
	}

	/**
	 * Complete a login on OpenID Connect, on `action=10up-oidc`.
	 *
	 * Any failure ends this login with "Login failed." and creates no user and no session (AC-007).
	 */
	public function process_oidc_callback() {
		global $tenup_login_failed;

		$cookie = '';
		if ( isset( $_COOKIE[ LoginState::COOKIE ] ) && is_string( $_COOKIE[ LoginState::COOKIE ] ) ) {
			$cookie = sanitize_text_field( wp_unslash( $_COOKIE[ LoginState::COOKIE ] ) );
		}

		LoginState::clear_cookie();

		if ( ! Config::oidc_supported() ) {
			$tenup_login_failed = true;
			return;
		}

		$query = [];
		foreach ( [ 'state', 'code', 'error' ] as $name ) {
			// The values are compared or sent to the provider as they are. Sanitizing could change a code.
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			if ( isset( $_GET[ $name ] ) && is_string( $_GET[ $name ] ) ) {
				$query[ $name ] = wp_unslash( $_GET[ $name ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			}
		}

		$services = $this->services();

		try {
			$result = $services['oidc']->callback( $query, $cookie, time() );
		} catch ( SsoException $e ) {
			$tenup_login_failed = true;
			return;
		}

		$claims = $result['claims'];
		$user   = $services['users']->find_or_create(
			$claims['email'],
			[
				'display_name' => isset( $claims['name'] ) && is_string( $claims['name'] ) ? sanitize_text_field( $claims['name'] ) : '',
				'first_name'   => isset( $claims['given_name'] ) && is_string( $claims['given_name'] ) ? sanitize_text_field( $claims['given_name'] ) : '',
				'last_name'    => isset( $claims['family_name'] ) && is_string( $claims['family_name'] ) ? sanitize_text_field( $claims['family_name'] ) : '',
			],
			$claims['sub']
		);

		if ( ! $user ) {
			$tenup_login_failed = true;
			return;
		}

		$this->finish_login( $user, $result['redirect_to'] );
	}

	/**
	 * Set the auth cookie and redirect, as in 1.18.0.
	 *
	 * @param WP_User $user                  User.
	 * @param string  $requested_redirect_to Requested return URL, or an empty string.
	 */
	protected function finish_login( $user, $requested_redirect_to ) {
		add_filter( 'auth_cookie_expiration', [ $this, 'change_cookie_expiration' ], 1000 );
		wp_set_auth_cookie( $user->ID );
		remove_filter( 'auth_cookie_expiration', [ $this, 'change_cookie_expiration' ], 1000 );

		$redirect_to = '' !== $requested_redirect_to ? $requested_redirect_to : admin_url();

		$redirect_to = apply_filters( 'login_redirect', $redirect_to, $requested_redirect_to, $user );
		if ( empty( $redirect_to ) ) {
			// If the user doesn't belong to a blog, send them to user admin. If the user can't edit posts, send them to their profile.
			if ( is_multisite() && ! get_active_blog_for_user( $user->ID ) && ! is_super_admin( $user->ID ) ) {
				$redirect_to = user_admin_url();
			} elseif ( is_multisite() && ! $user->has_cap( 'read' ) ) {
				$redirect_to = get_dashboard_url( $user->ID );
			} elseif ( ! $user->has_cap( 'edit_posts' ) ) {
				$redirect_to = admin_url( 'profile.php' );
			} else {
				// Just in case everything else fails, go home...
				$redirect_to = home_url();
			}
		}

		wp_safe_redirect( $redirect_to );
		exit;
	}

	/**
	 * Build the SSO services once per request.
	 *
	 * @return array
	 */
	protected function services() {
		if ( null === $this->services ) {
			$http      = new Http();
			$store     = new ClientStore();
			$discovery = new Discovery( Config::base_url(), $http );

			$this->services = [
				'store'    => $store,
				'selector' => new ProtocolSelector( $discovery, new Registration( $http, $store ), $store ),
				'oidc'     => new OidcLogin( $http, $discovery, $store, new LoginState() ),
				'legacy'   => new LegacyAuth( $http, Config::proxy_url() ),
				'users'    => new UserProvisioner(),
			];
		}

		return $this->services;
	}

	/**
	 * One status line for the settings screen (AC-004). Reads stored data only, with no HTTP call.
	 *
	 * @return string
	 */
	public function protocol_status_text() {
		/* translators: %s: reason the site uses the legacy protocol */
		$legacy = __( 'Sign-in protocol: legacy. Reason: %s', 'tenup' );

		if ( Config::oidc_disabled() ) {
			return sprintf( $legacy, __( 'TENUPSSO_PROXY_URL does not point at the new SSO service.', 'tenup' ) );
		}

		if ( ! Config::oidc_supported() ) {
			return sprintf( $legacy, __( 'OpenID Connect needs PHP 8.0 or later with OpenSSL.', 'tenup' ) );
		}

		$store = new ClientStore();
		$error = $store->last_error();

		if ( null !== $error ) {
			$when = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $error['time'] );

			if ( 'discovery_failed' === $error['code'] ) {
				/* translators: %s: date and time */
				return sprintf( $legacy, sprintf( __( 'the SSO service could not be reached at %s.', 'tenup' ), $when ) );
			}

			/* translators: %s: date and time */
			return sprintf( $legacy, sprintf( __( 'registration failed at %s.', 'tenup' ), $when ) );
		}

		$client = $store->get();

		if ( null === $client ) {
			return sprintf( $legacy, __( 'not registered yet. The next Fueled sign-in registers this site.', 'tenup' ) );
		}

		if ( Config::redirect_uri() !== $client['redirect_uri'] || Config::base_url() !== $client['issuer'] ) {
			return sprintf( $legacy, __( 'the login URL changed. The next Fueled sign-in registers this site again.', 'tenup' ) );
		}

		if ( 'approved' === $client['status'] ) {
			return __( 'Sign-in protocol: OpenID Connect.', 'tenup' );
		}

		if ( 'pending' === $client['status'] ) {
			return sprintf( $legacy, __( 'waiting for approval.', 'tenup' ) );
		}

		/* translators: %s: client status */
		return sprintf( $legacy, sprintf( __( 'the client status is "%s".', 'tenup' ), $client['status'] ) );
	}

	/**
	 * Insert login button into login form
	 */
	public function update_login_form() {
		$google_login = add_query_arg( 'action', '10up-login', wp_login_url() );
		if ( isset( $_REQUEST['redirect_to'] ) ) {
			$google_login = add_query_arg( 'redirect_to', rawurlencode( sanitize_text_field( $_REQUEST['redirect_to'] ) ), $google_login );
		}

		$buttons_html = '<div class="sso"><div class="buttons">';

		$buttons_html .= '<a href="' . esc_url( add_query_arg( 'type', '10up', $google_login ) ) . '" class="tenup-button button"><img src="' . TENUP_EXPERIENCE_URL . 'assets/img/planet.png" alt="Fueled logo" width="20" height="20" />' .
		'<span>Sign in with Fueled</span></a>';

		$buttons_html .= '</div><span class="or"><span>or</span></span>';
		$buttons_html .= '</div>';

		?>
		<script type="text/javascript">
			(function() {
				document.getElementById('loginform').insertAdjacentHTML(
					'beforebegin',
					'<?php echo $buttons_html; // phpcs:ignore ?>'
				);
			})();
		</script>
		<?php
	}

	/**
	 * Render login form styles
	 */
	public function render_login_form_styles() {
		?>
		<style>
			@import url('https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,500&display=swap');
			.sso {
				background: #fff;
				border: 1px solid #c3c4c7;
				box-shadow: 0 1px 3px rgb(0 0 0 / 4%);
				font-weight: 400;
				font-weight: normal;
				margin-left: 0;
				margin-top: 20px;
				overflow: hidden;
				overflow: hidden;
				padding: 26px 24px 26px;
			}

			.sso .buttons {
				align-items: center;
				display: flex;
				justify-content: center;
			}

			.sso .button {
				align-items: center;
				background-color: #fff;
				border-radius: 999px;
				border: 1px solid #6353f6;
				color: #000;
				display: inline-flex;
				font-family: "Inter", sans-serif;
				font-optical-sizing: auto;
				font-size: 14px;
				font-style: normal;
				font-weight: 500;
				gap: 8px;
				justify-content: center;
				line-height: 1;
				padding: 4px 14px 4px 4px;
				transition-duration: 0.2s;
				transition-property: background-color, color;
				transition-timing-function: ease-out;
			}

			.rtl .sso .button {
				padding-left: 16px;
			}

			.sso .button img {
				height: 32px;
				width: 32px;
			}

			.sso .button:is(:hover, :focus) {
				background-color: #6353f6;
				border-color: #6353f6;
				box-shadow: none;
				color: #fff;
			}

			.sso .button:focus {
				outline: 2px solid #6353f6;
				outline-offset: 2px;
			}

			.sso .or {
				border-bottom: 1px solid rgba(0,0,0,0.13);
				display: block;
				line-height: 1;
				margin: .8em 0 2em 0;
				text-align: center;
				width: 100%;
			}

			.sso .or span {
				background: white;
				color: #72777c;
				padding: 0 1em;
				position: relative;
				top: 0.5em;
			}

			#loginform {
				border-top: 0;
				margin-top: 0;
				padding-top: 0;
				position: relative;
				top: -17px;
			}

			<?php if ( defined( 'TENUPSSO_DISALLOW_ALL_DIRECT_LOGIN' ) && TENUPSSO_DISALLOW_ALL_DIRECT_LOGIN ) : ?>
				#loginform,
				#nav,
				.sso .or {
					display: none;
				}
			<?php endif; ?>
		</style>
		<?php
	}

	/**
	 * If a user account was created via SSO, don't let them
	 * login via password.
	 *
	 * @param WP_User $user User object
	 * @return WP_User
	 */
	public function prevent_standard_login_for_sso_user( $user ) {
		if ( ! is_wp_error( $user ) && defined( 'TENUPSSO_DISALLOW_ALL_DIRECT_LOGIN' ) && TENUPSSO_DISALLOW_ALL_DIRECT_LOGIN ) {
			return new WP_Error( 'tenup-sso', esc_html__( 'Username/password authentication is disabled', 'tenup' ) );
		}

		// Check if user was created with SSO. If so, they must use SSO.
		if ( ! is_wp_error( $user ) ) {
			$is_10up_sso = get_user_meta( $user->ID, '10up-sso', true );
			if ( filter_var( $is_10up_sso, FILTER_VALIDATE_BOOLEAN ) ) {
				return new WP_Error( 'tenup-sso', esc_html__( 'This account can only be logged into using Fueled SSO.', 'tenup' ) );
			}
		}

		return $user;
	}

	/**
	 * New cookie expiration time
	 *
	 * @return integer
	 */
	public function change_cookie_expiration() {
		return DAY_IN_SECONDS;
	}

	/**
	 * Add user to blog in multisite if needed
	 */
	public function check_user_blog() {
		if ( ! is_user_logged_in() || is_network_admin() ) {
			return;
		}

		$user_id      = get_current_user_id();
		$has_10up_sso = get_user_meta( $user_id, '10up-sso', true );
		if ( ! filter_var( $has_10up_sso, FILTER_VALIDATE_BOOLEAN ) ) {
			return;
		}

		$current_blog = get_current_blog_id();
		$blogs        = get_blogs_of_user( $user_id );
		$user_blogs   = wp_list_filter( $blogs, array( 'userblog_id' => $current_blog ) );
		if ( ! empty( $user_blogs ) ) {
			return;
		}

		if ( is_multisite() ) {
			$default_role = defined( 'TENUPSSO_DEFAULT_ROLE' )
					? TENUPSSO_DEFAULT_ROLE
					: 'subscriber';

			add_user_to_blog( $current_blog, $user_id, $default_role );
			wp_cache_delete( $user_id, 'user_meta' );
		}
	}
}
