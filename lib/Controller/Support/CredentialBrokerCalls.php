<?php

/**
 * CredentialBrokerCalls — the brokered outbound call behind the credential broker endpoints.
 *
 * Verifies the signed app token (token endpoint) or the per-app session nonce (session
 * endpoint), forwards the call through the broker and maps every broker refusal to its
 * static answer. Also reads the non-secret connection metadata a create request carries.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use Closure;
use OCA\OpenRegister\Service\Credential\BrokerSessionNonce;
use OCA\OpenRegister\Service\Credential\BrokerTokenBinding;
use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use OCA\OpenRegister\Service\Credential\CredentialRelinkRequiredException;
use OCA\OpenRegister\Service\Credential\CredentialUpstreamException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Throwable;

/**
 * The request-bound broker call helpers of the credential controller.
 */
final class CredentialBrokerCalls {
	/**
	 * Constructor.
	 *
	 * @param CredentialControllerServices $services The credential controller services (tokens, vault, nonce).
	 * @param IRequest                     $request  The current request.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly CredentialControllerServices $services,
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * Verify the signed token for this exact call, then make the brokered request as its app.
	 *
	 * @param string                                             $id   The credential UUID.
	 * @param array{token: string, method: string, path: string} $call The token and the call it must be bound to.
	 *
	 * @return array `{status, headers, body}` from the upstream.
	 *
	 * @throws CredentialAccessDeniedException When the token names another credential.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function tokenBrokeredRequest(string $id, array $call): array {
		// Pass method+path so a request-bound token (harden-credential-token-binding)
		// is only accepted for the exact call it was minted for. Unbound tokens
		// ignore these (backward-compatible).
		$request = new BrokerTokenBinding(method: $call['method'], path: $call['path']);
		$claims  = $this->services->tokens->tokenService->verify(token: $call['token'], request: $request);
		if ($claims['credentialId'] !== $id) {
			throw new CredentialAccessDeniedException(message: 'token/credential mismatch');
		}

		return $this->services->vault->broker->request(
			credentialId: $id,
			appId: $claims['appId'],
			method: $call['method'],
			path: $call['path'],
			headers: (new CredentialRequestValues())->headers(value: $this->request->getParam('headers', [])),
			body: (new CredentialRequestValues())->body(value: $this->request->getParam('body'))
		);
	}//end tokenBrokeredRequest()

	/**
	 * Run one brokered call and map every broker refusal to its static answer.
	 *
	 * @param Closure(): array $call The brokered call.
	 *
	 * @return JSONResponse `{status, headers, body}` from the upstream, or 409 / 403 / 502.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function brokered(Closure $call): JSONResponse {
		try {
			$result = $call();
		} catch (CredentialRelinkRequiredException $e) {
			// A distinct status, because this is the one broker refusal a client can
			// actually act on: reconnect the account. It stays static about WHY, so
			// it is not an oracle for which guard or which provider error fired.
			return new JSONResponse(['message' => 'Credential must be reconnected'], Http::STATUS_CONFLICT);
		} catch (CredentialAccessDeniedException $e) {
			return new JSONResponse(['message' => 'Request not permitted'], Http::STATUS_FORBIDDEN);
		} catch (CredentialUpstreamException $e) {
			return new JSONResponse(['message' => 'Upstream request failed'], Http::STATUS_BAD_GATEWAY);
		} catch (Throwable $e) {
			return new JSONResponse(['message' => 'Request not permitted'], Http::STATUS_FORBIDDEN);
		}//end try

		return new JSONResponse($result);
	}//end brokered()

	/**
	 * Forward the session caller's request through the broker, as the body describes it.
	 *
	 * @param string $id    The credential UUID.
	 * @param string $appId The admitted calling app id.
	 *
	 * @return array `{status, headers, body}` from the upstream.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function sessionBrokerCall(string $id, string $appId): array {
		return $this->services->vault->broker->request(
			credentialId: $id,
			appId: $appId,
			method: (string)$this->request->getParam('method', 'GET'),
			path: (string)$this->request->getParam('path', ''),
			headers: (new CredentialRequestValues())->headers(value: $this->request->getParam('headers', [])),
			body: (new CredentialRequestValues())->body(value: $this->request->getParam('body'))
		);
	}//end sessionBrokerCall()

	/**
	 * Whether the call's per-app session nonce admits the app id it names (#2718).
	 *
	 * The nonce comes from the `X-OpenRegister-Broker-Nonce` header or the `appNonce`
	 * body field; the server minted it for the app whose page it rendered. A nonce
	 * that does not match refuses the call. A call without one is refused only when
	 * `broker_session_nonce_required` is on.
	 *
	 * @param string $appId The app id the body names.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function appNonceAdmits(string $appId): bool {
		$nonces = $this->services->platform->nonce;
		if ($nonces === null) {
			return true;
		}

		$nonce = trim($this->request->getHeader('X-OpenRegister-Broker-Nonce'));
		if ($nonce === '') {
			$nonce = trim((string)$this->request->getParam('appNonce', ''));
		}

		if ($nonce === '' && $nonces->required() === false) {
			return true;
		}

		return $this->verifiedAndLogged(nonces: $nonces, appId: $appId, nonce: $nonce);
	}//end appNonceAdmits()

	/**
	 * Verify a nonce for an app, logging the refusal when it does not admit it.
	 *
	 * An empty nonce (none sent while one is required) never verifies, so that
	 * refusal is logged too.
	 *
	 * @param BrokerSessionNonce $nonces The nonce helper.
	 * @param string             $appId  The app id the call named.
	 * @param string             $nonce  The nonce the call carried.
	 *
	 * @return bool Whether the nonce admits the app.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function verifiedAndLogged(BrokerSessionNonce $nonces, string $appId, string $nonce): bool {
		$admitted = $nonces->verify(appId: $appId, nonce: $nonce);
		if ($admitted === false) {
			$this->logRefusal(appId: $appId);
		}

		return $admitted;
	}//end verifiedAndLogged()

	/**
	 * Write the audit line for a session call refused by its nonce; never the nonce itself.
	 *
	 * @param string $appId The app id the refused call named.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function logRefusal(string $appId): void {
		$this->services->session->logger->warning(
			'[CredentialBroker] session request refused: the per-app nonce does not admit the app',
			[
				'credential' => (string)$this->request->getParam('id', ''),
				'app'        => $appId,
				'user'       => $this->services->session->userSession->getUser()?->getUID(),
			]
		);
	}//end logRefusal()

	/**
	 * Read the non-secret connection metadata a create request may carry.
	 *
	 * Only the keys an OAuth2 connection needs are read; everything else in the body
	 * is ignored here and dropped again by the broker's own allow-list, so the two
	 * layers agree by construction rather than by memory.
	 *
	 * @return array<string, mixed> The proposed metadata, unvalidated (the broker validates).
	 *
	 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-non-secret-connection-metadata-lives-on-the-credential-object
	 */
	public function connectionMetadataParams(): array {
		$metadata = [];
		$keys = ['kind', 'status', 'instanceBaseUrl', 'clientId', 'clientCredentialRef', 'custody', 'vaultAuthMethod', 'vaultRoleId', 'vaultMount'];
		foreach ($keys as $key) {
			$value = $this->request->getParam($key);
			if (is_string($value) === true && trim($value) !== '') {
				$metadata[$key] = trim($value);
			}
		}

		$vaultRef = $this->vaultRefParam();
		if ($vaultRef !== null) {
			$metadata['vaultRef'] = $vaultRef;
		}

		return $metadata;
	}//end connectionMetadataParams()

	/**
	 * Where an outside credential's secret lives, as the create request names it, or null.
	 *
	 * @return array{connection: string, path: string, key: string}|null The trimmed reference, or null when the body has none.
	 *
	 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-non-secret-connection-metadata-lives-on-the-credential-object
	 */
	private function vaultRefParam(): ?array {
		$vaultRef = $this->request->getParam('vaultRef');
		if (is_array($vaultRef) === false) {
			return null;
		}

		return [
			'connection' => trim((string)($vaultRef['connection'] ?? '')),
			'path' => trim((string)($vaultRef['path'] ?? '')),
			'key' => trim((string)($vaultRef['key'] ?? '')),
		];
	}//end vaultRefParam()
}//end class
