<?php
/**
 * Stand-in for the WordPress multisite admin file that UserProvisioner loads.
 *
 * @package 10up-experience
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals

/**
 * Record the call. Only a test in its own process loads this file.
 *
 * @param int $user_id User ID.
 */
function grant_super_admin( $user_id ) {
	SsoCalls::$super_admins[] = $user_id;
}
