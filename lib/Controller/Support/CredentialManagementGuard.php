<?php

/**
 * OpenRegister Credential Management Guard
 *
 * The scope-aware guard that decides whether the caller may manage a credential.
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

use OCA\OpenRegister\Controller\CredentialController;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialBrokerStoreInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\WriteCause;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Throwable;

/**
 * Loads a credential and refuses it to a caller who may not manage it.
 *
 * Personal credentials are managed by their owner only; organisation
 * credentials by an administrator of their organisation. Every refusal is
 * the same 403, so "missing" and "not yours" cannot be told apart.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
final class CredentialManagementGuard {
	/**
	 * Constructor.
	 *
	 * @param CredentialControllerServices $services The credential controller services.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly CredentialControllerServices $services,
	) {
	}//end __construct()

	/**
	 * Load a credential and enforce the scope-aware management guard (D4).
	 *
	 * Personal (scope absent / `personal`): the per-object owner IDOR guard,
	 * UNCHANGED — the caller must be the credential `owner`. Organisation
	 * (`scope = organisation`): the caller must be an administrator of the
	 * credential's `organisation` (or a Nextcloud admin).
	 *
	 * @param string $id The credential UUID.
	 * @param string|null $uid The current user's UID (null when unauthenticated).
	 *
	 * @return ObjectEntity|JSONResponse The manageable entity, or a static error response.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) (new WriteCause())->asLookup() is the ambient audit-cause frame; there is no instance to inject.
	 */
	public function ensureManageable(string $id, ?string $uid): ObjectEntity|JSONResponse {
		if ($uid === null) {
			return new JSONResponse(['message' => 'Unauthorized'], Http::STATUS_UNAUTHORIZED);
		}

		$object = $this->loadCredential(id: $id);

		$refusal = $this->refuseManagement(object: $object, uid: $uid);
		if ($refusal !== null || $object === null) {
			return ($refusal ?? new JSONResponse(['message' => 'Forbidden'], Http::STATUS_FORBIDDEN));
		}

		return $object;
	}//end ensureManageable()

	/**
	 * Load a credential without RBAC (the management guard decides), or null when it does not load.
	 *
	 * @param string $id The credential UUID.
	 *
	 * @return ObjectEntity|null The credential, or null.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) (new WriteCause())->asLookup() is the ambient audit-cause frame; there is no instance to inject.
	 */
	private function loadCredential(string $id): ?ObjectEntity {
		try {
			return (new WriteCause())->asLookup(fn () => $this->services->vault->objectService->find(
				id: $id,
				options: new ObjectFindOptions(register: CredentialBrokerStoreInterface::REGISTER, schema: CredentialBrokerStoreInterface::SCHEMA),
				_rbac: false
			));
		} catch (Throwable $e) {
			return null;
		}
	}//end loadCredential()

	/**
	 * Refuse a credential the caller may not manage, with one uniform 403.
	 *
	 * Never distinguishes "missing" from "not yours". A row without a uuid is
	 * refused too, since its writes would have nothing to name it by.
	 *
	 * @param ObjectEntity|null $object The credential, or null when it did not load.
	 * @param string            $uid    The caller.
	 *
	 * @return JSONResponse|null The 403, or null when the caller may manage it.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function refuseManagement(ObjectEntity|null $object, string $uid): JSONResponse|null {
		if ($object === null || (string) $object->getUuid() === '') {
			return new JSONResponse(['message' => 'Forbidden'], Http::STATUS_FORBIDDEN);
		}

		if ($this->scopeOf(data: $object->getObject()) === CredentialController::SCOPE_ORGANISATION) {
			return $this->refuseOrganisationManagement(object: $object, uid: $uid);
		}

		// Personal — the per-object owner IDOR guard, unchanged.
		if ($object->getOwner() !== $uid) {
			return new JSONResponse(['message' => 'Forbidden'], Http::STATUS_FORBIDDEN);
		}

		return null;
	}//end refuseManagement()

	/**
	 * Refuse an organisation credential to anybody but an administrator of its organisation.
	 *
	 * @param ObjectEntity $object The organisation-scoped credential.
	 * @param string       $uid    The caller.
	 *
	 * @return JSONResponse|null The 403, or null when the caller administers the organisation.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function refuseOrganisationManagement(ObjectEntity $object, string $uid): ?JSONResponse {
		$organisation = (string)($object->getObject()['organisation'] ?? '');
		if ($organisation === '' || $this->services->tokens->organisationService->isOrganisationAdmin($organisation, $uid) === false) {
			return new JSONResponse(['message' => 'Forbidden'], Http::STATUS_FORBIDDEN);
		}

		return null;
	}//end refuseOrganisationManagement()

	/**
	 * Resolve a stored credential's scope from its property bag (absent ⇒ personal).
	 *
	 * @param array<string, mixed> $data The credential's property bag.
	 *
	 * @return string The scope (`personal`|`organisation`).
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function scopeOf(array $data): string {
		if ((string)($data['scope'] ?? CredentialController::SCOPE_PERSONAL) === CredentialController::SCOPE_ORGANISATION) {
			return CredentialController::SCOPE_ORGANISATION;
		}

		return CredentialController::SCOPE_PERSONAL;
	}//end scopeOf()
}//end class
