<?php
/**
 * Exception for a failed SSO step.
 *
 * @package  10up-experience
 */

namespace TenUpExperience\SSO;

/**
 * A failed SSO step. The message is a short reason code, never a secret.
 */
class SsoException extends \Exception {
}
