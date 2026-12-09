<?php
/**
 * WordPress stand-ins for the 1.18.0 comparison tests (PRD AC-016).
 *
 * Only a test that runs in its own process loads this file, because it defines global
 * functions that the other tests must not see.
 *
 * @package 10up-experience
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals, Universal.Files.SeparateFunctionsFromOO.Mixed, Generic.Files.OneObjectStructurePerFile

/**
 * Calls that the stand-ins record.
 */
class SsoCalls {
	/**
	 * Arguments of wp_insert_user().
	 *
	 * @var array
	 */
	public static $users = [];

	/**
	 * Arguments of add_user_to_blog().
	 *
	 * @var array
	 */
	public static $blog_roles = [];

	/**
	 * IDs given to grant_super_admin().
	 *
	 * @var array
	 */
	public static $super_admins = [];
}

/**
 * Minimal WP_User.
 */
class WP_User {
	/**
	 * ID.
	 *
	 * @var int
	 */
	public $ID = 42; // phpcs:ignore WordPress.NamingConventions.ValidVariableName
}

function add_action( $hook, $callback ) {
	return add_filter( $hook, $callback );
}

function get_site_option( $name, $default_value = false ) {
	return get_option( $name, $default_value );
}

function esc_html__( $text ) {
	return $text;
}

function get_users() {
	return [];
}

function get_user_by( $field ) {
	return 'id' === $field ? new WP_User() : false;
}

function get_user_meta() {
	return '';
}

function update_user_meta() {
	return true;
}

function add_user_meta() {
	return true;
}

function username_exists() {
	return false;
}

function wp_generate_password() {
	return 'password';
}

function wp_insert_user( $data ) {
	SsoCalls::$users[] = $data;
	return 42;
}

function add_user_to_blog( $blog_id, $user_id, $role ) {
	SsoCalls::$blog_roles[] = $role;
	return true;
}

function get_current_blog_id() {
	return 1;
}
