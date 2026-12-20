<?php

/**
 * SystemOperationAdmission — the preconditions of a sessionless credential use and the identity it acts as.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Credential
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

namespace OCA\OpenRegister\Service\Credential;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialBrokerStoreInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\SystemOperationContext;
use OCA\OpenRegister\Service\WriteCause;
use Throwable;

/**
 * Admits a sessionless use only with no user session, inside a system operation, for an
 * app on the credential's `allowedApps`, and names the credential's owner (personal scope,
 * an enabled account) or its organisation (organisation scope) as the acting identity.
 * The broker's own guards then run on the request this returns.
 *
 * @spec openspec/changes/sessionless-inject-resolve/specs/credential-broker/spec.md#requirement-a-sessionless-credential-use-runs-only-inside-a-system-operation
 */
class SystemOperationAdmission {
	/**
	 * The catalogue provider whose secret resolves to a minted token, never to a webhook key.
	 *
	 * @var string
	 */
	private const GITHUB_APP_PROVIDER = 'github-app';

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objects    Reads the credential's owner and organisation.
	 * @param CredentialPrincipals      $principals The session (present refuses) and the user lookup (owner enabled).
	 */
	public function __construct(private readonly ObjectOperationsInterface $objects, private readonly CredentialPrincipals $principals) {
	}//end __construct()

	/**
	 * The broker request for a sessionless use, acting as the credential's owner or organisation.
	 *
	 * @param SystemOperationAudit $audit The call; its acting identity is filled in here.
	 *
	 * @return InjectableSecretRequest
	 *
	 * @throws SystemOperationRefusal When a precondition of the sessionless path fails.
	 *
	 * @spec openspec/changes/sessionless-inject-resolve/specs/credential-broker/spec.md#requirement-a-sessionless-credential-use-runs-only-inside-a-system-operation
	 */
	public function admit(SystemOperationAudit $audit): InjectableSecretRequest {
		$this->assertSessionlessSystemOperation(audit: $audit);
		$credential = $this->find(credentialId: $audit->credentialId);
		$data       = self::usableBy(audit: $audit, data: $credential->jsonSerialize());

		if (($data['scope'] ?? '') !== 'organisation') {
			$audit->actingIdentity = $this->enabledOwner(credential: $credential);
			return new InjectableSecretRequest($audit->credentialId, $audit->appId, $audit->actingIdentity, null);
		}

		$organisation = (string)($data['organisation'] ?? '');
		if ($organisation === '') {
			throw new SystemOperationRefusal(reason: 'organisation credential has no organisation');
		}

		$audit->actingIdentity = 'organisation:' . $organisation;
		return new InjectableSecretRequest($audit->credentialId, $audit->appId, null, $organisation);
	}//end admit()

	/**
	 * Refuse an app not on the credential's allowedApps, and a GitHub App installation credential as a webhook key.
	 *
	 * @param SystemOperationAudit $audit The call.
	 * @param array<string, mixed> $data  The credential's data.
	 *
	 * @return array<string, mixed> The same data.
	 *
	 * @throws SystemOperationRefusal When the credential may not be used this way.
	 */
	private static function usableBy(SystemOperationAudit $audit, array $data): array {
		$allowed = ($data['allowedApps'] ?? []);
		if (is_array($allowed) === false || in_array($audit->appId, $allowed, true) === false) {
			throw new SystemOperationRefusal(reason: 'app not in allowedApps');
		}

		if ($audit->forWebhook === true && ($data['provider'] ?? '') === self::GITHUB_APP_PROVIDER) {
			throw new SystemOperationRefusal(reason: 'a GitHub App installation credential holds no webhook key');
		}

		return $data;
	}//end usableBy()

	/**
	 * Refuse unless a credential and app are named, no user is signed in and a system operation is active.
	 *
	 * @param SystemOperationAudit $audit The call.
	 *
	 * @return void
	 *
	 * @throws SystemOperationRefusal When a precondition fails.
	 */
	private function assertSessionlessSystemOperation(SystemOperationAudit $audit): void {
		if (trim($audit->appId) === '' || trim($audit->credentialId) === '') {
			throw new SystemOperationRefusal(reason: 'no credential or calling app named');
		}

		if ($this->principals->userSession->getUser() !== null) {
			throw new SystemOperationRefusal(reason: 'a user session is present; the session rules apply');
		}

		if ($this->isSystemOperation() === false) {
			throw new SystemOperationRefusal(reason: 'not inside a system operation');
		}
	}//end assertSessionlessSystemOperation()

	/**
	 * Whether the call runs inside {@see SystemOperationContext::run()}; the one place this class reads the scope.
	 *
	 * @return bool
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SystemOperationContext is a static scope holder on this branch.
	 */
	protected function isSystemOperation(): bool {
		return SystemOperationContext::isActive();
	}//end isSystemOperation()

	/**
	 * The owner of a personal credential, when that account exists and is enabled.
	 *
	 * @param ObjectEntity $credential The credential.
	 *
	 * @return string The owner uid.
	 *
	 * @throws SystemOperationRefusal When the owner is missing, unknown or disabled.
	 */
	private function enabledOwner(ObjectEntity $credential): string {
		$owner = (string)$credential->getOwner();
		$user  = null;
		if ($owner !== '') {
			$user = $this->principals->userManager?->get($owner);
		}

		if ($user === null || $user->isEnabled() === false) {
			throw new SystemOperationRefusal(reason: 'the credential owner is unknown or disabled');
		}

		return $owner;
	}//end enabledOwner()

	/**
	 * The credential object, looked up without tenant or RBAC filters: there is no session to scope by.
	 *
	 * @param string $credentialId The credential uuid.
	 *
	 * @return ObjectEntity
	 *
	 * @throws SystemOperationRefusal When the credential does not exist or the lookup fails.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) WriteCause is the request-scoped write-cause stack, as in the broker.
	 */
	private function find(string $credentialId): ObjectEntity {
		try {
			$options    = new ObjectFindOptions(register: CredentialBrokerStoreInterface::REGISTER, schema: CredentialBrokerStoreInterface::SCHEMA);
			$credential = WriteCause::asLookup(fn () => $this->objects->find(id: $credentialId, options: $options, _rbac: false, _multitenancy: false));
		} catch (Throwable) {
			$credential = null;
		}

		if ($credential instanceof ObjectEntity === false) {
			throw new SystemOperationRefusal(reason: 'credential not found');
		}

		return $credential;
	}//end find()
}//end class
