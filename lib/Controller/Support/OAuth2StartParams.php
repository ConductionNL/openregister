<?php

/**
 * OpenRegister OAuth2 start parameters
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use InvalidArgumentException;
use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use OCA\OpenRegister\Service\Credential\OAuth2ConnectionRepositoryInterface;
use OCA\OpenRegister\Service\Credential\OAuth2InstanceHostInterface;
use OCP\IRequest;

/**
 * What an OAuth2 start request asks for: scopes, apps, a per-account host and a credential to re-authorise.
 *
 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-starting-a-connection-returns-an-authorization-url-bound-to-the-caller
 */
final class OAuth2StartParams {

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The start request.
	 */
	public function __construct(private readonly IRequest $request) {
	}//end __construct()

	/**
	 * The credential a start re-authorises, or an empty string; refused when the caller cannot manage it.
	 *
	 * @param string                              $uid         The initiating user.
	 * @param OAuth2ConnectionRepositoryInterface $connections Finds the credentials the caller may manage.
	 *
	 * @return string The credential id, or ''.
	 *
	 * @throws CredentialAccessDeniedException When the named credential is not manageable by the caller.
	 *
	 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-starting-a-connection-returns-an-authorization-url-bound-to-the-caller
	 */
	public function reauthorised(string $uid, OAuth2ConnectionRepositoryInterface $connections): string {
		$reauthorise = trim((string)$this->request->getParam('credentialId', ''));
		if ($reauthorise !== '' && $connections->findManageable(credentialId: $reauthorise, uid: $uid) === null) {
			throw new CredentialAccessDeniedException(message: 'the credential named for re-authorisation is not manageable by this caller');
		}

		return $reauthorise;
	}//end reauthorised()

	/**
	 * The scopes a start requests, else the provider's default scopes, as strings.
	 *
	 * @param array<string, mixed> $provider The catalogue provider entry.
	 *
	 * @return list<string> The scopes.
	 *
	 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-starting-a-connection-returns-an-authorization-url-bound-to-the-caller
	 */
	public function scopes(array $provider): array {
		$scopes = $this->request->getParam('scopes');
		if (is_array($scopes) === false || $scopes === []) {
			$scopes = ($provider['oauth2']['defaultScopes'] ?? []);
		}

		return array_values(array_map('strval', $scopes));
	}//end scopes()

	/**
	 * The per-account host a start supplied, validated, or null when the provider has none.
	 *
	 * @param array<string, mixed>        $provider     The catalogue provider entry.
	 * @param OAuth2InstanceHostInterface $instanceHost Validates and normalises the host.
	 *
	 * @return string|null The normalised origin, or null.
	 *
	 * @throws InvalidArgumentException When the provider needs a host and none was supplied or it is unsafe.
	 *
	 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-a-per-account-host-is-pinned-at-mint-and-immutable-afterwards
	 */
	public function host(array $provider, OAuth2InstanceHostInterface $instanceHost): ?string {
		if (trim((string)($provider['baseUrlFrom'] ?? '')) === '') {
			return null;
		}

		return $instanceHost->origin(candidate: (string)$this->request->getParam('instanceBaseUrl', ''));
	}//end host()

	/**
	 * The app ids a start asked to grant the new connection to.
	 *
	 * @return array<int, string> The app ids.
	 *
	 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-starting-a-connection-returns-an-authorization-url-bound-to-the-caller
	 */
	public function allowedApps(): array {
		$apps = $this->request->getParam('allowedApps', []);
		if (is_array($apps) === false) {
			return [];
		}

		$normalised = [];
		foreach ($apps as $app) {
			$candidate = trim((string)$app);
			if ($candidate !== '' && preg_match('/^[a-z0-9_-]+$/', $candidate) === 1) {
				$normalised[] = $candidate;
			}
		}

		return $normalised;
	}//end allowedApps()
}//end class
