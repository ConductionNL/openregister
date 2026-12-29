<?php

/**
 * Signs the RS256 JWT a GitHub App presents to mint an installation token.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Credential
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-a-github-app-credential-resolves-to-a-short-lived-installation-token
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;


/**
 * Builds and signs a GitHub App JWT: `iss` = the App id, back-dated one minute for
 * clock drift and valid nine minutes (GitHub allows at most ten).
 *
 * It holds no key: the private key is passed in for one signature and dropped.
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-a-github-app-credential-resolves-to-a-short-lived-installation-token
 */
final class GitHubAppJwt {

	/**
	 * Lifetime of the App JWT, in seconds (GitHub allows at most ten minutes).
	 */
	public const TTL = 540;

	/**
	 * Back-dating of the JWT's `iat`, in seconds, for clock drift (GitHub's own advice).
	 */
	public const SKEW = 60;

	/**
	 * Constructor.
	 *
	 * @param GitHubAppCredentialDocument $document Refuses the credential, with the reason in the log.
	 */
	public function __construct(
		private readonly GitHubAppCredentialDocument $document,
	) {
	}//end __construct()

	/**
	 * Sign the App's compact RS256 JWT.
	 *
	 * @param string $appId        The GitHub App id, the JWT's issuer.
	 * @param string $privateKey   The App's PEM private key.
	 * @param int    $now          The current time.
	 * @param string $credentialId The credential uuid, for the refusal's log line.
	 *
	 * @return string The compact JWT.
	 *
	 * @throws CredentialAccessDeniedException When the private key cannot be read or cannot sign;
	 *                                         the log line says which, never the key.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-github-app-credential-resolves-to-a-short-lived-installation-token
	 */
	public function sign(string $appId, string $privateKey, int $now, string $credentialId): string {
		$input = $this->signingInput(appId: $appId, now: $now);
		$key   = openssl_pkey_get_private($privateKey);
		if ($key === false) {
			$this->document->refuse(reason: 'privateKey cannot be read', credentialId: $credentialId);
		}

		$signature = '';
		if (openssl_sign($input, $signature, $key, OPENSSL_ALGO_SHA256) === false) {
			$this->document->refuse(reason: 'privateKey cannot sign', credentialId: $credentialId);
		}

		return $input . '.' . self::base64Url(value: $signature);
	}//end sign()

	/**
	 * The JWT's encoded header and claims, the part that is signed.
	 *
	 * @param string $appId The App id.
	 * @param int    $now   The current time.
	 *
	 * @return string The header and payload, dot-joined.
	 */
	private function signingInput(string $appId, int $now): string {
		$header = ['alg' => 'RS256', 'typ' => 'JWT'];
		$claims = [
			'iat' => $now - self::SKEW,
			'exp' => $now + self::TTL,
			'iss' => $appId,
		];

		return self::base64Url(value: (string)json_encode($header)) . '.' . self::base64Url(value: (string)json_encode($claims));
	}//end signingInput()

	/**
	 * Base64url without padding.
	 *
	 * @param string $value The bytes to encode.
	 *
	 * @return string
	 */
	private static function base64Url(string $value): string {
		return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
	}//end base64Url()
}//end class
