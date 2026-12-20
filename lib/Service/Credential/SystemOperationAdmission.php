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
use OCA\OpenRegister\Service\WriteCause;
use OCP\IUserManager;
use OCP\IUserSession;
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
	 * @param ObjectOperationsInterface $objects     Reads the credential's owner and organisation.
	 * @param IUserSession              $userSession A present session refuses the use.
	 * @param IUserManager              $userManager Confirms the owner exists and is enabled.
	 * @param CredentialSystemScope     $systemScope Whether a system operation is active.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly IUserSession $userSession,
		private readonly IUserManager $userManager,
		private readonly CredentialSystemScope $systemScope,
	) {
	}//end __construct()

	/**
	 * The broker request for a sessionless use, acting as the credential's owner or organisation.
	 *
	 * @param SystemOperationAudit $audit      The call; its acting identity is filled in here.
	 * @param bool                 $forWebhook Whether the secret is used to verify a webhook.
	 *
	 * @return InjectableSecretRequest
	 *
	 * @throws SystemOperationRefusal When a precondition of the sessionless path fails.
	 *
	 * @spec openspec/changes/sessionless-inject-resolve/specs/credential-broker/spec.md#requirement-a-sessionless-credential-use-runs-only-inside-a-system-operation
	 */
	public function admit(SystemOperationAudit $audit, bool $forWebhook): InjectableSecretRequest {
		$this->assertSessionlessSystemOperation(audit: $audit);

		$credential = $this->find(credentialId: $audit->credentialId);
		$data       = $credential->jsonSerialize();
		$allowed    = ($data['allowedApps'] ?? []);
		if (is_array($allowed) === false || in_array($audit->appId, $allowed, true) === false) {
			throw new SystemOperationRefusal(reason: 'app not in allowedApps');
		}

		if ($forWebhook === true && ($data['provider'] ?? '') === self::GITHUB_APP_PROVIDER) {
			throw new SystemOperationRefusal(reason: 'a GitHub App installation credential holds no webhook key');
		}

		if (($data['scope'] ?? '') === 'organisation') {
			$organisation = (string)($data['organisation'] ?? '');
			if ($organisation === '') {
				throw new SystemOperationRefusal(reason: 'organisation credential has no organisation');
			}

			$audit->actingIdentity = 'organisation:' . $organisation;
			return new InjectableSecretRequest($audit->credentialId, $audit->appId, null, $organisation);
		}

		$owner = $this->enabledOwner(credential: $credential);
		$audit->actingIdentity = $owner;

		return new InjectableSecretRequest($audit->credentialId, $audit->appId, $owner, null);
	}//end admit()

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

		if ($this->userSession->getUser() !== null) {
			throw new SystemOperationRefusal(reason: 'a user session is present; the session rules apply');
		}

		if ($this->systemScope->isActive() === false) {
			throw new SystemOperationRefusal(reason: 'not inside a system operation');
		}
	}//end assertSessionlessSystemOperation()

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
			$user = $this->userManager->get($owner);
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
			$credential = WriteCause::asLookup(fn () => $this->objects->find(
				id: $credentialId,
				options: new ObjectFindOptions(
					register: CredentialBrokerStoreInterface::REGISTER,
					schema: CredentialBrokerStoreInterface::SCHEMA
				),
				_rbac: false,
				_multitenancy: false
			));
		} catch (Throwable) {
			$credential = null;
		}

		if ($credential instanceof ObjectEntity === false) {
			throw new SystemOperationRefusal(reason: 'credential not found');
		}

		return $credential;
	}//end find()
}//end class
