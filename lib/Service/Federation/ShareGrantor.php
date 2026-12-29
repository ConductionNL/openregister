<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The signed-in user who grants a federated share: who they are, which organisation they act for,
 * and whether they hold the rights the share hands out.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Federation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/federation-scope-enforcement/spec.md#requirement-a-share-never-grants-more-than-its-creator-holds-req-fse-005
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Federation;

use OCA\OpenRegister\Kernel\Contracts\Core\FederatedShareInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\FederationShareGrantorInterface;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use OCA\OpenRegister\Service\Rbac\SchemaManageGate;
use OCP\IUserSession;

/**
 * A token is served without access control, so it may only hand out what its creator holds.
 *
 * - An object-scope read share needs the creator's own read of that object.
 * - Every other share (a whole register, schema or query, or any read-write share) needs the
 *   right to manage the schema, or the register for a register share. Reading a schema is not
 *   enough: conditional rules and per-object rules limit a reader record by record, and a token
 *   serves every record of its scope.
 *
 * @spec openspec/specs/federation-scope-enforcement/spec.md#requirement-a-share-never-grants-more-than-its-creator-holds-req-fse-005
 */
class ShareGrantor implements ShareGrantorInterface, FederationShareGrantorInterface {

	/**
	 * Constructor.
	 *
	 * @param IUserSession        $userSession         The caller.
	 * @param OrganisationServiceInterface $organisationService The caller's active organisation.
	 * @param SchemaManageGate    $manageGate          Who may manage a schema or register.
	 * @param ShareTargets        $targets             The share's targets, as serving resolves them.
	 */
	public function __construct(
		private readonly IUserSession $userSession,
		private readonly OrganisationServiceInterface $organisationService,
		private readonly SchemaManageGate $manageGate,
		private readonly ShareTargets $targets,
	) {
	}//end __construct()

	/**
	 * The signed-in user's id, or null without a session.
	 *
	 * @return string|null The user id.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md#requirement-a-share-never-grants-more-than-its-creator-holds-req-fse-005
	 */
	#[\Override]
	public function userId(): ?string {
		return $this->userSession->getUser()?->getUID();
	}//end userId()

	/**
	 * The uuid of the organisation the caller acts for, or null when there is none.
	 *
	 * @return string|null The organisation uuid.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md#requirement-a-share-never-grants-more-than-its-creator-holds-req-fse-005
	 */
	#[\Override]
	public function organisation(): ?string {
		return $this->organisationService->getActiveOrganisation()?->getUuid();
	}//end organisation()

	/**
	 * Why the caller may not grant this share, or null when they hold every right it hands out.
	 *
	 * @param FederatedShareInterface $share The share to grant, or one already granted.
	 *
	 * @return string|null The refusal, naming the right that is missing.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md#requirement-a-share-never-grants-more-than-its-creator-holds-req-fse-005
	 */
	#[\Override]
	public function refusal(FederatedShareInterface $share): ?string {
		if ($this->userId() === null) {
			return 'Sharing needs a signed-in user';
		}

		return $this->scopeRefusal(share: $share);
	}//end refusal()

	/**
	 * Why a signed-in caller may not grant this share, by the share's scope.
	 *
	 * @param FederatedShareInterface $share The share to grant, or one already granted.
	 *
	 * @return string|null The refusal, naming the right that is missing.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md#requirement-a-share-never-grants-more-than-its-creator-holds-req-fse-005
	 */
	private function scopeRefusal(FederatedShareInterface $share): ?string {
		if ($share->getScope() === 'register') {
			return $this->registerRefusal(share: $share);
		}

		if ($share->getScope() === 'object' && $share->getPermissions() === 'read') {
			return $this->objectReadRefusal(share: $share);
		}

		return $this->schemaRefusal(share: $share);
	}//end scopeRefusal()

	/**
	 * Why the caller may not grant a share that needs the schema's manage right.
	 *
	 * A schema share and an object share that writes both need it.
	 *
	 * @param FederatedShareInterface $share The share to grant, or one already granted.
	 *
	 * @return string|null The refusal, or null when the caller manages the schema.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md#requirement-a-share-never-grants-more-than-its-creator-holds-req-fse-005
	 */
	private function schemaRefusal(FederatedShareInterface $share): ?string {
		$schema = $this->targets->schema(share: $share);
		if ($schema === null || $this->manageGate->mayManage(schema: $schema) === false) {
			return 'This share needs the right to manage its schema';
		}

		return null;
	}//end schemaRefusal()

	/**
	 * Why the share's schema may not be federated, or null when it declares it may.
	 *
	 * A schema opts in with `configuration.federatable: true`; one that declares
	 * nothing is not federatable. Asked when a share is created, so an existing
	 * share keeps serving. A register share serves every schema in it, so every
	 * one of them must declare it.
	 *
	 * @param FederatedShareInterface $share The share to create.
	 *
	 * @return string|null The refusal.
	 *
	 * @spec openspec/specs/federation/spec.md#requirement-a-federated-share-declares-what-crosses-req-pcf-002
	 */
	#[\Override]
	public function federationRefusal(FederatedShareInterface $share): ?string {
		if ($share->getScope() === 'register') {
			return $this->registerShareRefusal(share: $share);
		}

		$schema = $this->targets->schema(share: $share);
		if ($schema === null || $schema->isFederatable() === false) {
			return 'This schema does not allow its objects to be shared with another instance';
		}

		return $this->fieldsRefusal(fields: $share->getFields(), properties: $schema->getProperties());
	}//end federationRefusal()

	/**
	 * Why a share's field list may not be served, or null when the schema defines every named field.
	 *
	 * @param mixed                $fields     The share's field list, or null.
	 * @param array<string, mixed> $properties The schema's properties, by name.
	 *
	 * @return string|null The refusal.
	 *
	 * @spec openspec/changes/federated-share-field-projection/specs/federation-scope-enforcement/spec.md#requirement-a-share-may-name-the-fields-it-serves-req-fse-006
	 */
	private function fieldsRefusal(mixed $fields, array $properties): ?string {
		if (is_array($fields) === false || $fields === []) {
			return null;
		}

		$unknown = array_diff($fields, array_keys($properties));
		if ($unknown !== []) {
			return 'This schema has no field named ' . (string)reset($unknown);
		}

		return null;
	}//end fieldsRefusal()

	/**
	 * Why a whole-register share may not be made: it names fields, which only a share on one schema can, or a schema refuses.
	 *
	 * @param FederatedShareInterface $share The register share to create.
	 *
	 * @return string|null The refusal.
	 *
	 * @spec openspec/changes/federated-share-field-projection/specs/federation-scope-enforcement/spec.md#requirement-a-share-may-name-the-fields-it-serves-req-fse-006
	 */
	private function registerShareRefusal(FederatedShareInterface $share): ?string {
		if (empty($share->getFields()) === false) {
			return 'A share that names its fields must be a share on one schema';
		}

		return $this->registerFederationRefusal(share: $share);
	}//end registerShareRefusal()

	/**
	 * Why a whole register may not be federated, or null when every schema in it declares it may.
	 *
	 * @param FederatedShareInterface $share The register share to create.
	 *
	 * @return string|null The refusal.
	 *
	 * @spec openspec/specs/federation/spec.md#requirement-a-federated-share-declares-what-crosses-req-pcf-002
	 */
	private function registerFederationRefusal(FederatedShareInterface $share): ?string {
		$schemas = $this->targets->registerSchemas(share: $share);
		if ($schemas === null) {
			return 'This register cannot be shared with another instance: it or one of its schemas could not be found';
		}

		foreach ($schemas as $schema) {
			if ($schema->isFederatable() === false) {
				return 'This register holds a schema that does not allow its objects to be shared with another instance';
			}
		}

		return null;
	}//end registerFederationRefusal()

	/**
	 * Why the caller may not change an existing share, or null when they may.
	 *
	 * An administrator always may, so a share whose register or schema has since gone can still be revoked.
	 *
	 * @param FederatedShareInterface $share The stored share.
	 *
	 * @return string|null The refusal.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md#requirement-a-share-never-grants-more-than-its-creator-holds-req-fse-005
	 */
	#[\Override]
	public function changeRefusal(FederatedShareInterface $share): ?string {
		if ($this->manageGate->callerIsAdministrator() === true) {
			return null;
		}

		return $this->refusal(share: $share);
	}//end changeRefusal()

	/**
	 * Why the caller may not share a whole register, or null when they manage it.
	 *
	 * @param FederatedShareInterface $share The register share.
	 *
	 * @return string|null The refusal.
	 */
	private function registerRefusal(FederatedShareInterface $share): ?string {
		$register = $this->targets->register(share: $share);
		if ($register === null || $this->manageGate->mayManageRegister(register: $register) === false) {
			return 'Sharing a whole register needs the right to manage that register';
		}

		return null;
	}//end registerRefusal()

	/**
	 * Why the caller may not share one object for reading, or null when they read it.
	 *
	 * @param FederatedShareInterface $share The object read share.
	 *
	 * @return string|null The refusal.
	 */
	private function objectReadRefusal(FederatedShareInterface $share): ?string {
		if ($this->targets->callerReadsObject(share: $share) === false) {
			return 'Sharing an object needs your own read of that object';
		}

		return null;
	}//end objectReadRefusal()
}//end class
