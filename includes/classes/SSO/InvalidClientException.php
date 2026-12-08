<?php
/**
 * Exception for a client that the provider no longer accepts.
 *
 * @package  10up-experience
 */

namespace TenUpExperience\SSO;

/**
 * The provider refused the stored client credentials. The caller deletes the stored client (BR-010).
 */
class InvalidClientException extends SsoException {
}
