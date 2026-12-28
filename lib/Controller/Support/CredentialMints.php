<?php

/**
 * CredentialMints: the create half of the credential controller.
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

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialMint;
use OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialMintOptions;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Throwable;

/**
 * Reads a create request, gates the owning organisation and mints the credential.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
final class CredentialMints {
	/**
	 * The personal (owner-scoped) credential scope, the default when absent.
	 *
	 * @var string
	 */
	private const SCOPE_PERSONAL = 'personal';

	/**
	 * The organisation (membership-scoped) credential scope.
	 *
	 * @var string
	 */
	private const SCOPE_ORGANISATION = 'organisation';

	/**
	 * Constructor.
	 *
	 * @param CredentialControllerServices $services The credential controller services.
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
	 * Mint a credential for the caller from the create request.
	 *
	 * @param string $uid The caller.
	 *
	 * @return JSONResponse 201 with the credential metadata, or a static 400 / 403 / 500.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function mintFor(string $uid): JSONResponse {
		$mint = $this->requestedMint();
		if ($mint === null) {
			return new JSONResponse(['message' => 'Invalid credential request'], Http::STATUS_BAD_REQUEST);
		}

		// Organisation scope: resolve + admin-gate the owning organisation (D4). This is a
		// request/authz concern and stays here; the broker is handed the resolved value.
		$organisation = $this->organisationFor(scope: $mint['scope'], uid: $uid);
		if ($organisation instanceof JSONResponse) {
			return $organisation;
		}

		return $this->mint(mint: array_merge($mint, ['owner' => $uid, 'organisation' => $organisation]));
	}//end mintFor()

	/**
	 * The create request's mint arguments, or null when the request is invalid.
	 *
	 * Invalid is a blank name or a provider that is neither reviewed nor an admitted
	 * app-declared one.
	 *
	 * @return array<string, mixed>|null `{name, provider, allowedApps, secret, scope}`, or null.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-a-declared-provider-is-usable-only-by-the-app-that-declared-it
	 */
	private function requestedMint(): ?array {
		$name = trim((string)$this->request->getParam('name', ''));
		$provider = (string)$this->request->getParam('provider', '');
		$secret = $this->requestedSecret();
		$allowed = (new CredentialRequestValues())->allowedApps(value: $this->request->getParam('allowedApps', []));
		$scope = $this->requestedScope();

		$allowed = (new CredentialProviderAdmission(services: $this->services))->usableAllowedApps(provider: $provider, allowed: $allowed);
		if ($name === '' || $allowed === null) {
			return null;
		}

		return ['name' => $name, 'provider' => $provider, 'allowedApps' => $allowed, 'secret' => $secret, 'scope' => $scope];
	}//end requestedMint()

	/**
	 * The secret a create request carries, or null when it carries no string.
	 *
	 * @return string|null The secret, or null.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function requestedSecret(): ?string {
		$secret = $this->request->getParam('secret');
		if (is_string($secret) === false) {
			return null;
		}

		return $secret;
	}//end requestedSecret()

	/**
	 * The owning organisation of a create: none for personal, the gated one for organisation scope.
	 *
	 * @param string $scope The requested scope.
	 * @param string $uid   The caller.
	 *
	 * @return string|null|JSONResponse The organisation, null for personal, or the 400 / 403.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function organisationFor(string $scope, string $uid): string|null|JSONResponse {
		if ($scope !== self::SCOPE_ORGANISATION) {
			return null;
		}

		return (new CredentialOrganisationGate(services: $this->services, request: $this->request))->gatedOrganisation(uid: $uid);
	}//end organisationFor()

	/**
	 * Mint the credential through the broker and answer with its metadata.
	 *
	 * @param array<string, mixed> $mint The broker's mint arguments, by name, except the metadata.
	 *
	 * @return JSONResponse 201 with the credential metadata, or the static 400 / 500.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function mint(array $mint): JSONResponse {
		try {
			// The single mint path (metadata object + vault secret) lives in the broker so
			// an in-process caller can mint identically without an HTTP session.
			$saved = $this->services->vault->broker->mintCredential(
				mint: $this->credentialMint(mint: $mint),
				options: $this->mintOptions(mint: $mint)
			);
		} catch (InvalidArgumentException $invalid) {
			// A mint raises InvalidArgumentException for a well-formed request only
			// when it refuses it: a rejected instance host, or an outside-vault
			// credential with a secret or an unusable vault reference. That IS a bad
			// request rather than a server fault: 500 would read as "try again later".
			return new JSONResponse(['message' => 'Invalid credential request'], Http::STATUS_BAD_REQUEST);
		} catch (Throwable $e) {
			return new JSONResponse(['message' => 'Unable to create credential'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new JSONResponse($saved->jsonSerialize(), Http::STATUS_CREATED);
	}//end mint()

	/**
	 * The broker's mint value: name, provider, owner and the connection metadata.
	 *
	 * @param array<string, mixed> $mint The mint arguments, by name.
	 *
	 * @return CredentialMint The value.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function credentialMint(array $mint): CredentialMint {
		return new CredentialMint(
			name: $mint['name'],
			provider: $mint['provider'],
			owner: $mint['owner'],
			metadata: (new CredentialBrokerCalls(services: $this->services, request: $this->request))->connectionMetadataParams()
		);
	}//end credentialMint()

	/**
	 * The broker's mint options: allowedApps, secret, scope and organisation.
	 *
	 * @param array<string, mixed> $mint The mint arguments, by name.
	 *
	 * @return CredentialMintOptions The options.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function mintOptions(array $mint): CredentialMintOptions {
		return new CredentialMintOptions(
			allowedApps: $mint['allowedApps'],
			secret: $mint['secret'],
			scope: $mint['scope'],
			organisation: $mint['organisation']
		);
	}//end mintOptions()

	/**
	 * Resolve the requested scope from the request (body `scope` / query `scope`).
	 *
	 * Anything other than `organisation` (including absent) resolves to `personal`
	 * so the personal path is the safe default (design D1/D5).
	 *
	 * @return string The requested scope (`personal`|`organisation`).
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function requestedScope(): string {
		$scope = strtolower(trim((string)$this->request->getParam('scope', self::SCOPE_PERSONAL)));
		if ($scope === self::SCOPE_ORGANISATION) {
			return self::SCOPE_ORGANISATION;
		}

		return self::SCOPE_PERSONAL;
	}//end requestedScope()
}//end class
