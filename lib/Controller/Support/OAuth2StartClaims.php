<?php

/**
 * OpenRegister OAuth2 Start Claims
 *
 * The claims a connection start reads from its request: the scopes, the
 * apps to grant, the name, the client, the credential it re-authorises, the
 * return and callback URLs, and the per-account host.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-starting-a-connection-returns-an-authorization-url-bound-to-the-caller
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use InvalidArgumentException;
use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use OCA\OpenRegister\Service\Credential\OAuth2ConnectionRepositoryInterface;
use OCA\OpenRegister\Service\Credential\OAuth2EndpointsInterface;
use OCA\OpenRegister\Service\Credential\OAuth2InstanceHostInterface;
use OCP\IRequest;

/**
 * Reads the request-named claims of an OAuth2 connection start.
 *
 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-starting-a-connection-returns-an-authorization-url-bound-to-the-caller
 */
final class OAuth2StartClaims {

	/**
	 * Constructor.
	 *
	 * @param IRequest                            $request      The start request.
	 * @param OAuth2ConnectionRepositoryInterface $connections  Answers which credentials the caller may manage.
	 * @param OAuth2EndpointsInterface            $endpoints    The return and callback URLs.
	 * @param OAuth2InstanceHostInterface         $instanceHost Validates a per-account host.
	 */
	public function __construct(
		private readonly IRequest $request,
		private readonly OAuth2ConnectionRepositoryInterface $connections,
		private readonly OAuth2EndpointsInterface $endpoints,
		private readonly OAuth2InstanceHostInterface $instanceHost,
	) {
	}//end __construct()

	/**
	 * Assemble the claims a state carries that the request names: scopes, apps,
	 * name, client, re-authorised credential and the return and callback URLs.
	 * The caller puts the user, provider, scope, organisation and host first.
	 *
	 * @param OAuth2StartRequest   $start    The initiating user and the provider identifier.
	 * @param array<string, mixed> $provider The catalogue provider entry.
	 *
	 * @return array<string, mixed> The request-named claims.
	 *
	 * @throws CredentialAccessDeniedException When the credential named for re-authorisation is not the caller's to manage.
	 *
	 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-starting-a-connection-returns-an-authorization-url-bound-to-the-caller
	 */
	public function claims(OAuth2StartRequest $start, array $provider): array {
		$clientRef = trim((string)$this->request->getParam('credentialRef', ''));
		$clientId = trim((string)$this->request->getParam('clientId', ''));
		$reauthorise = $this->reauthorisedCredential(uid: $start->uid);

		return [
			'sc' => $this->scopes(provider: $provider),
			'a' => $this->allowedApps(),
			'nm' => trim((string)$this->request->getParam('name', $start->providerId)),
			'cl' => $clientId,
			'cr' => $clientRef,
			'cid' => $reauthorise,
			'r' => $this->endpoints->safeReturnUrl(candidate: (string)$this->request->getParam('returnUrl', '')),
			'cb' => $this->endpoints->callbackUrl(),
		];
	}//end claims()

	/**
	 * The per-account host a start supplied, validated, or null when the provider has none.
	 *
	 * @param array<string, mixed> $provider The catalogue provider entry.
	 *
	 * @return string|null The normalised origin, or null.
	 *
	 * @throws InvalidArgumentException When the provider needs a host and none was supplied or it is unsafe.
	 *
	 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-a-per-account-host-is-pinned-at-mint-and-immutable-afterwards
	 */
	public function host(array $provider): ?string {
		if (trim((string)($provider['baseUrlFrom'] ?? '')) === '') {
			return null;
		}

		return $this->instanceHost->origin(candidate: (string)$this->request->getParam('instanceBaseUrl', ''));
	}//end host()

	/**
	 * The credential a start re-authorises, or an empty string; refused when the caller cannot manage it.
	 *
	 * @param string $uid The initiating user.
	 *
	 * @return string The credential id, or ''.
	 *
	 * @throws CredentialAccessDeniedException When the named credential is not manageable by the caller.
	 */
	private function reauthorisedCredential(string $uid): string {
		$reauthorise = trim((string)$this->request->getParam('credentialId', ''));
		if ($reauthorise !== '' && $this->connections->findManageable(credentialId: $reauthorise, uid: $uid) === null) {
			throw new CredentialAccessDeniedException(message: 'the credential named for re-authorisation is not manageable by this caller');
		}

		return $reauthorise;
	}//end reauthorisedCredential()

	/**
	 * The scopes a start requests, else the provider's default scopes, as strings.
	 *
	 * @param array<string, mixed> $provider The catalogue provider entry.
	 *
	 * @return list<string> The scopes.
	 */
	private function scopes(array $provider): array {
		$scopes = $this->request->getParam('scopes');
		if (is_array($scopes) === false || $scopes === []) {
			$scopes = ($provider['oauth2']['defaultScopes'] ?? []);
		}

		return array_values(array_map('strval', $scopes));
	}//end scopes()

	/**
	 * The app ids a start asked to grant the new connection to; anything that is not an app id is dropped.
	 *
	 * @return array<int, string> The app ids.
	 */
	private function allowedApps(): array {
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
