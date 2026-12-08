<?php
/**
 * Exception for an ID token signed with a key that is not in the key set.
 *
 * @package  10up-experience
 */

namespace TenUpExperience\SSO;

/**
 * The ID token names a `kid` that the key set does not hold. The caller reads the key set again once.
 */
class UnknownKeyException extends SsoException {
}
