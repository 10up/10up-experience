# Fueled SSO: OpenID Connect client

This file is the wire contract between 10up Experience and the Fueled SSO service. The provider build must match it. Spec: PRD-08.6.01 (client) and PRD-10.2.01 (provider) in `fueled-sso-proxy/requirements`.

Code: `includes/classes/SSO/`.

| Class | Job |
|-------|-----|
| `Config` | Constants, base URL, login settings, redirect URI |
| `Url` | `site` normalization, origin checks, query building |
| `Http` | `wp_remote_request()` with an explicit timeout and `redirection => 0` |
| `Discovery` | Discovery document and key set, validated and cached |
| `ClientStore` | Stored client, secret, and last error |
| `Registration` | Registration (RFC 7591) and status read |
| `ProtocolSelector` | OpenID Connect or `/auth`, chosen before the browser leaves |
| `LoginState` | `state`, `nonce`, PKCE verifier, bound to the browser, single use |
| `OidcLogin` | Authorization request, callback, token call |
| `IdTokenValidator` | ID token checks |
| `LegacyAuth` | `/auth` start URL and verify call |
| `UserProvisioner` | 1.18.0 user rules plus `sub` |

## Constants

| Constant | Default | Meaning |
|----------|---------|---------|
| `TENUPSSO_BASE_URL` | `https://sso.fueled.dev` | Issuer and base URL. A trailing slash is removed. |
| `TENUPSSO_PROXY_URL` | `https://sso.fueled.dev/auth` | `/auth` URL. When `TENUPSSO_BASE_URL` is not defined and this host is `sso.fueled.dev` or `sso-stage.fueled.dev`, its origin is the base URL. |
| `TENUPSSO_DISABLE_OIDC` | not defined | `true` always uses `/auth`. |
| `TENUPSSO_DISABLE`, `TENUPSSO_DISALLOW_ALL_DIRECT_LOGIN`, `TENUPSSO_DEFAULT_ROLE`, `TENUPSSO_GRANT_SUPER_ADMIN`, option `tenup_allow_sso` | as 1.18.0 | Same meaning on both protocols. |

## Protocol choice, on each "Sign in with Fueled" click

1. `TENUPSSO_DISABLE_OIDC` is true: `/auth`.
2. PHP is older than 8.0 or OpenSSL is missing: `/auth`. The bundled JWT library needs PHP 8.0.
3. Discovery fails or is not valid: `/auth`. The next login tries again.
4. No stored client, or the stored client has another redirect URI or issuer, or no secret: register. A failure uses `/auth`, and registration for the same redirect URI waits one hour.
5. A stored client is checked at `GET {registration_endpoint}/{client_id}` at most once each 15 minutes when not `approved`, and once a day when `approved`. A failed read keeps the known status and still counts as a check. HTTP 401 deletes the stored client and uses `/auth`; the next login registers again.
6. `client_status` is `approved`: OpenID Connect. `pending` or any other value: `/auth`.

The choice happens before the redirect. A failure after the browser leaves ends with "Login failed." and never switches protocol.

## Discovery

`GET {base}/.well-known/openid-configuration`, timeout 5 s, no redirects, `Accept: application/json`. Accepted only on HTTP 200 with a JSON object. Cached in a transient for 24 hours.

Fields read:

| Field | Rule |
|-------|------|
| `issuer` | Required. Must equal the base URL byte for byte. |
| `authorization_endpoint`, `token_endpoint`, `jwks_uri`, `registration_endpoint` | Required. Same origin (scheme, host, port) as `issuer`. No fragment. |
| `userinfo_endpoint` | Optional. Same origin when present. Not called. |
| `id_token_signing_alg_values_supported` | When present, must contain `RS256`. |
| `code_challenge_methods_supported` | When present, must contain `S256`. |
| `response_types_supported` | When present, must contain `code`. |

Key set: `GET {jwks_uri}`, timeout 5 s, no redirects. JSON object with a `keys` list. Cached 24 hours. Read once more when the ID token `kid` is not in the cached set.

## Registration

`POST {registration_endpoint}`, timeout 5 s, no redirects.

Request headers: `Content-Type: application/json`, `Accept: application/json`.

Request body:

```json
{
  "redirect_uris": ["https://example.com/wp-login.php?action=10up-oidc"],
  "client_name": "Example Site",
  "software_id": "10up-experience",
  "software_version": "1.19.0",
  "token_endpoint_auth_method": "client_secret_basic",
  "grant_types": ["authorization_code"],
  "response_types": ["code"],
  "scope": "openid email profile"
}
```

- `redirect_uris[0]` is `wp_login_url()` with `action=10up-oidc` added by `add_query_arg()`. It is the exact string sent later as `redirect_uri`. The provider compares it exactly, query included.
- `client_name` is the site title, HTML entities decoded. When it is empty, the host.

Accepted answer: HTTP 201 (200 is also accepted) with a JSON object:

```json
{
  "client_id": "9b1f...",
  "client_secret": "s3cr3t...",
  "client_id_issued_at": 1765000000,
  "client_secret_expires_at": 0,
  "redirect_uris": ["https://example.com/wp-login.php?action=10up-oidc"],
  "token_endpoint_auth_method": "client_secret_basic",
  "grant_types": ["authorization_code"],
  "response_types": ["code"],
  "scope": "openid email profile",
  "client_status": "pending"
}
```

The client reads `client_id`, `client_secret`, and `client_status`, all required non-empty strings. When `redirect_uris` is present it must contain the sent redirect URI. Other fields are ignored. `client_status` is lowercased; the client acts on `approved` and `pending`.

Any other status, a body that is not a JSON object, or a missing field is a failed registration.

## Status read

`GET {registration_endpoint}/{client_id}` (for the provider: `{base}/oauth/register/{client_id}`), timeout 3 s, no redirects.

Headers: `Accept: application/json`, `Authorization: Basic base64(urlencode(client_id) ":" urlencode(client_secret))` (RFC 6749 section 2.3.1).

HTTP 200 with a JSON object holding `client_status` updates the stored status. HTTP 401 deletes the stored client. Anything else keeps the known status.

## Authorization request

Browser redirect to `authorization_endpoint` with these query parameters, in this order, encoded per RFC 3986:

| Parameter | Value |
|-----------|-------|
| `response_type` | `code` |
| `client_id` | stored client ID |
| `redirect_uri` | stored redirect URI |
| `scope` | `openid email profile` |
| `state` | base64url of 32 random bytes (43 characters) |
| `nonce` | base64url of 32 random bytes |
| `code_challenge` | base64url(SHA-256(verifier)), no padding |
| `code_challenge_method` | `S256` |
| `type` | the button's `type`, `10up` |
| `sso_version` | plugin version |
| `default_role` | `TENUPSSO_DEFAULT_ROLE` or `subscriber` |
| `direct_login_disabled` | `1` or `0` |
| `multisite` | `1` or `0` |
| `grant_super_admin` | `1` or `0` |

The PKCE verifier is base64url of 32 random bytes (43 characters).

Browser binding: the plugin stores `nonce`, verifier, client ID, issuer, redirect URI, and `redirect_to` in the transient `tenup_sso_oidc_state_{sha256(state)}` for 10 minutes. It sets the cookie `tenup_sso_oidc={sha256(state)}`, `Path=/`, `HttpOnly`, `SameSite=Lax`, `Secure` on https, for 10 minutes.

## Callback

`GET {redirect_uri}&code=...&state=...` (or `&error=...&state=...`).

1. Read and delete the stored state for `sha256(state)`. Then compare the cookie with `hash_equals`. Clear the cookie. A missing, used, expired, or foreign `state` fails.
2. `error` present: fail.
3. The stored client must still have the same client ID and issuer.

## Token request

`POST {token_endpoint}`, timeout 10 s, no redirects.

Headers: `Authorization: Basic ...` (as above), `Content-Type: application/x-www-form-urlencoded`, `Accept: application/json`.

Body: `grant_type=authorization_code&code={code}&redirect_uri={redirect_uri}&code_verifier={verifier}`.

Accepted: HTTP 200 with a JSON object holding a string `id_token`. Other fields (`access_token`, `token_type`, `expires_in`) are ignored. A non-200 answer with `"error": "invalid_client"` deletes the stored client (BR-010). Any other answer fails the login.

## ID token checks

Library: `firebase/php-jwt` 7.2.3, prefixed by Strauss to `TenUpExperience\Vendor\Firebase\JWT` in `vendor-prefixed/`.

1. Compact JWS with three non-empty parts and a JSON header.
2. Header `alg` is exactly `RS256`. `none`, `HS*`, `RS384`, `RS512`, and every other value fail before any key is used.
3. Header `kid` is a non-empty string, and the key set has a key with that `kid`, `kty` `RSA`, `use` `sig` or absent, `alg` `RS256` or absent. When none matches, the key set is read once more; still missing fails.
4. The RSA key has at least 2048 bits.
5. Signature checks with that key.
6. `iss` equals the stored issuer.
7. `aud` equals the client ID, or is a list that holds it. With more than one audience, `azp` must equal the client ID. When `azp` is present it must equal the client ID.
8. `exp` is present and `now - 60 < exp`.
9. `iat` is present and `iat <= now + 60`.
10. `nonce` equals the stored nonce (`hash_equals`).
11. `sub` is a non-empty string of at most 255 characters.
12. `email` is a valid email.
13. `email_verified` is boolean `true`.

Claims used: `sub`, `email`, `name` (display name), `given_name` (first name), `family_name` (last name). The userinfo endpoint is not called.

## User

- Find by user meta `10up-sso-sub` = `sub` first (exactly one match), then by the 1.18.0 email rules (`@get10up.com` to `@10up.com`, `@fueled.com` from an old `@get10up.com` or `@10up.com` user, with the email changed and no notification).
- A new user gets `TENUPSSO_DEFAULT_ROLE` or `subscriber`, meta `10up-sso = 1`, and on a network the 1.18.0 blog and super admin rules.
- `10up-sso-sub` is stored when the user has none. A different stored `sub` is kept.

## `/auth` protocol

Start: browser redirect to `{TENUPSSO_PROXY_URL}?action=10up-login&redirect={login URL}&type=10up&sso_version={version}`, as 1.18.0.

Verify: `GET {TENUPSSO_PROXY_URL}?action=10up-verify&email=&nonce=&site=&sso_version=&default_role=&direct_login_disabled=&multisite=&grant_super_admin=`, in this order, timeout 10 s, no redirects, `Accept: application/json`. `site` is `wp_login_url()` normalized to scheme, lowercase host, port, and path, with no query or fragment.

A login is accepted only on HTTP 200 with a JSON object where `verified` is boolean `true` and `email` is byte-equal to the sent email. The tests run every vector in `tests/php/fixtures/auth-contract-vectors.json` (copied from `sso-proxy-client/contract/vectors.json`).

## Stored data, per site

| Name | Kind | Autoload | Content |
|------|------|----------|---------|
| `tenup_sso_oidc_client` | option | yes | `client_id`, `issuer`, `redirect_uri`, `status`, `status_checked_at` |
| `tenup_sso_oidc_secret` | option | no | client secret |
| `tenup_sso_oidc_last_error` | option | no | `code` (`discovery_failed` or `registration_failed`), `time`, `redirect_uri` |
| `tenup_sso_oidc_discovery_{md5(base)}` | transient | | validated discovery fields, 24 h |
| `tenup_sso_oidc_jwks_{md5(jwks_uri)}` | transient | | key set, 24 h |
| `tenup_sso_oidc_state_{sha256(state)}` | transient | | login state, 10 min |

No code path logs or displays the secret, a code, a token, `state`, `nonce`, or the verifier.

## Filter

`tenup_sso_http_args( array $args, string $url )` changes the arguments of every SSO HTTP call. The plugin forces `redirection` to 0 and never lets the timeout grow. Use it for a local certificate authority.

## Local provider

The provider DDEV project is named `sso`, so it serves `https://sso.ddev.site`.

1. Let the WordPress container reach the provider through the DDEV router. In the WordPress project add `.ddev/docker-compose.sso.yaml`, then run `ddev restart`:

   ```yaml
   services:
     web:
       external_links:
         - "ddev-router:sso.ddev.site"
   ```

2. Point the plugin at the provider in `wp-config.php`:

   ```php
   define( 'TENUPSSO_BASE_URL', 'https://sso.ddev.site' );
   define( 'TENUPSSO_PROXY_URL', 'https://sso.ddev.site/auth' );
   ```

3. Trust the DDEV certificate authority. WordPress uses its own CA bundle, so add an mu-plugin on the local site only:

   ```php
   add_filter(
   	'tenup_sso_http_args',
   	function ( $args ) {
   		$args['sslcertificates'] = '/etc/ssl/certs/ca-certificates.crt';
   		return $args;
   	}
   );
   ```

4. Approve the host `scaffold.ddev.site` with a host pattern in the provider's `config/sso.php`, or in the console.
5. Clear the stored state when you switch providers: `wp option delete tenup_sso_oidc_client tenup_sso_oidc_secret tenup_sso_oidc_last_error` and `wp transient delete --all`.

## Tests

- `composer test`: PHPUnit, WordPress not needed (`tests/php`). RSA keys are generated in the tests.
- `wp eval-file wp-content/plugins/10up-experience/tests/wp-cli/oidc-smoke.php`: the full OpenID Connect path inside WordPress, with the provider faked through `pre_http_request`. It cleans up after itself.
- `composer prefix-namespaces` re-runs Strauss after a `firebase/php-jwt` update.

## Decisions that differ from the PRD

| Decision | Reason |
|----------|--------|
| `firebase/php-jwt` 7.2.3, not 6.x | Every 6.x release is under advisory CVE-2025-45769 (weak keys accepted, fixed in 7.0.0), and Composer refuses to install it by default. 7.x has the same PHP 8.0 floor and API. The client also refuses RSA keys under 2048 bits. |
| OpenID Connect needs PHP 8.0 | The plugin supports PHP 7.2. The JWT library needs 8.0. Older sites keep `/auth`, and the status line says why. |
| Strauss autoloader not loaded | Its Composer platform check stops the whole site on PHP below 8.0. The plugin autoloader loads `vendor-prefixed/firebase/php-jwt/src` on first use instead. |
| HTTP 401 on the status read deletes the stored client | The provider answers 401 to a wrong or revoked client. The stored client cannot work again, the same case as `invalid_client` in BR-010. Only 401 does this, so an edge block (403) never causes registration loops. |
| A failed status read counts as a check | BR-009 limits the reads. A provider outage then costs one read each interval, not one per login. |
| Status other than `approved` and `pending` uses `/auth` | The provider may add states such as `blocked`. The status line shows the value. |
| Discovery also checks the `*_supported` lists and `registration_endpoint` | A provider that cannot do RS256, S256, or registration cannot complete a login. Failing early keeps `/auth`. |
| `azp`, when present, must equal the client ID even with one audience | Stricter than the PRD. The provider always sets `azp` to the client ID. |
| The `/auth` start call does not carry the login settings | AC-015 names the verify call and the authorization call only. The start call keeps the 1.18.0 parameters. |
| A failed `/auth` verify redirects to the login page with no message | Same as 1.18.0 ("works as it does today"). |
| On a network, the status line on Network Settings shows the main site | The setting lives there in network mode. Each subsite registers its own client on its own first login. |
