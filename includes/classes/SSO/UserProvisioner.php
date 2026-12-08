<?php
/**
 * Finds or creates the WordPress user for an SSO login.
 *
 * @package  10up-experience
 */

namespace TenUpExperience\SSO;

use WP_User;

/**
 * Applies the 1.18.0 user rules on both protocols (US-003).
 */
class UserProvisioner {

	/**
	 * User meta that marks an SSO user.
	 */
	const SSO_META = '10up-sso';

	/**
	 * User meta that holds the ID token `sub`.
	 */
	const SUB_META = '10up-sso-sub';

	/**
	 * Find or create the user.
	 *
	 * @param string $email Verified email.
	 * @param array  $names display_name, first_name, last_name for a new user.
	 * @param string $sub   ID token `sub`, or an empty string on the `/auth` protocol.
	 * @return WP_User|null
	 */
	public function find_or_create( $email, array $names, $sub = '' ) {
		$user = ( '' !== $sub ) ? $this->find_by_sub( $sub ) : null;

		if ( ! $user ) {
			$user = $this->find_by_email( $email );
		}

		if ( ! $user ) {
			$user = $this->create( $email, $names );
		}

		if ( ! $user ) {
			return null;
		}

		// Store the `sub` once. A different stored `sub` is kept, because the email matched (AC-009).
		if ( '' !== $sub && '' === (string) get_user_meta( $user->ID, self::SUB_META, true ) ) {
			update_user_meta( $user->ID, self::SUB_META, $sub );
		}

		return $user;
	}

	/**
	 * Find a user by the stored `sub`.
	 *
	 * @param string $sub Subject.
	 * @return WP_User|null
	 */
	protected function find_by_sub( $sub ) {
		$users = get_users(
			[
				'blog_id'     => 0,
				'meta_key'    => self::SUB_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'  => $sub, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'number'      => 2,
				'count_total' => false,
			]
		);

		// More than one match means the data is not reliable. Fall back to the email rules.
		if ( 1 !== count( $users ) ) {
			return null;
		}

		return $users[0] instanceof WP_User ? $users[0] : null;
	}

	/**
	 * Find a user with the 1.18.0 email rules.
	 *
	 * @param string $email Email.
	 * @return WP_User|null
	 */
	protected function find_by_email( $email ) {
		$user = get_user_by( 'email', $email );

		if ( ! $user ) {
			$short_email = str_replace( '@get10up.com', '@10up.com', $email );
			$user        = get_user_by( 'email', $short_email );
		}

		if ( ! $user && preg_match( '#@fueled\.com$#i', $email ) ) {
			// Check if fueled person had a 10up email.
			$old_10up_email = str_replace( '@fueled.com', '@get10up.com', $email );
			$tenup_user     = get_user_by( 'email', $old_10up_email );

			if ( ! $tenup_user ) {
				$old_10up_email = str_replace( '@fueled.com', '@10up.com', $email );
				$tenup_user     = get_user_by( 'email', $old_10up_email );
			}

			if ( $tenup_user ) {
				// Turn off email change notification.
				add_filter( 'send_email_change_email', '__return_false' );

				// Update tenup user to use fueled email.
				wp_update_user(
					array(
						'ID'         => $tenup_user->ID,
						'user_email' => $email,
					)
				);

				$user = get_user_by( 'id', $tenup_user->ID );
			}
		}

		return $user ? $user : null;
	}

	/**
	 * Create a user with the default role.
	 *
	 * @param string $email Email.
	 * @param array  $names Names.
	 * @return WP_User|null
	 */
	protected function create( $email, array $names ) {
		$default_role = Config::default_role();

		$username = current( explode( '@', $email ) );

		if ( username_exists( $username ) ) {
			// Turn periods into dashes.
			$username = str_replace( '.', '-', $username );
			// Add the domain onto the end, so it's more unique.
			$username = sprintf(
				'%s-%s',
				$username,
				explode( '.', explode( '@', $email )[1], 2 )[0]
			);
		}

		$user_id = wp_insert_user(
			array(
				'user_login'   => $username,
				'user_pass'    => wp_generate_password(),
				'user_email'   => $email,
				'display_name' => isset( $names['display_name'] ) ? $names['display_name'] : '',
				'first_name'   => isset( $names['first_name'] ) ? $names['first_name'] : '',
				'last_name'    => isset( $names['last_name'] ) ? $names['last_name'] : '',
				'role'         => $default_role,
			)
		);

		if ( is_wp_error( $user_id ) ) {
			return null;
		}

		add_user_meta( $user_id, self::SSO_META, 1 );

		if ( is_multisite() ) {
			add_user_to_blog( get_current_blog_id(), $user_id, $default_role );
			if ( Config::grant_super_admin() ) {
				require_once ABSPATH . 'wp-admin/includes/ms.php';
				grant_super_admin( $user_id );
			}
		}

		$user = get_user_by( 'id', $user_id );

		return $user ? $user : null;
	}
}
