<?php

/**
 * FederatedObjectChanges: the update and delete writes of the federation controller.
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

use OCA\OpenRegister\Db\FederatedShare;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\ReferentialIntegrityException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Writes a shared object over its uuid, or deletes it, for a read-write share.
 *
 * @spec openspec/specs/federation-scope-enforcement/spec.md
 */
final class FederatedObjectChanges {
	/**
	 * What a share reaches.
	 *
	 * @var FederatedShareReach
	 */
	private readonly FederatedShareReach $reach;

	/**
	 * Constructor.
	 *
	 * @param FederationControllerServices $services The federation controller services.
	 *
	 * @return void
	 */
	public function __construct(private readonly FederationControllerServices $services) {
		$this->reach = new FederatedShareReach(services: $services);
	}//end __construct()

	/**
	 * Save the request's payload over the object a write target names, without RBAC or the organisation filter.
	 *
	 * @param array{share: FederatedShare, uuid: string} $target The target writableTarget() returned.
	 * @param array<string, mixed>                       $params The request parameters.
	 *
	 * @return ObjectEntity The saved object.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md
	 */
	public function updateInShare(array $target, array $params): ObjectEntity {
		$share = $target['share'];
		return $this->services->objectService->saveObject(
			object: $this->updatePayload(share: $share, params: $params),
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $share->getRegister(), schema: $share->getSchema()),
				uuid: $target['uuid']
			),
			_rbac: false,
			_multitenancy: false
		);
	}//end updateInShare()

	/**
	 * The update payload from the request, route params removed and the sharing organisation pinned.
	 *
	 * @param FederatedShare       $share  The writable share.
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return array<string, mixed> The payload to save over the addressed object.
	 */
	private function updatePayload(FederatedShare $share, array $params): array {
		$data = $params;
		unset($data['shareToken'], $data['id'], $data['_route']);
		// Assigned, as on create: `+` would keep a caller-supplied organisation.
		$self = (array)($data['@self'] ?? []);
		$self['organisation'] = $share->getOrganisation();
		$data['@self'] = $self;

		return $data;
	}//end updatePayload()

	/**
	 * Delete an object in the share's register and schema, cascading only to objects the share reaches.
	 *
	 * @param FederatedShare $share The writable share.
	 * @param string         $uuid  The uuid of the object to delete.
	 *
	 * @return bool Whether the object was deleted.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md
	 */
	public function deleteInShare(FederatedShare $share, string $uuid): bool {
		return $this->services->objectService->deleteObject(
			deletion: new ObjectDeletion(
				uuid: $uuid,
				target: new ObjectFindTarget(register: $share->getRegister(), schema: $share->getSchema()),
				reach: fn (string $id): bool => $id !== '' && $this->reach->reachableEntity(share: $share, id: $id) !== null
			),
			_rbac: false,
			_multitenancy: false
		);
	}//end deleteInShare()

	/**
	 * Why a federated delete was blocked by the objects it would change.
	 *
	 * @param ReferentialIntegrityException $refusal The refusal.
	 *
	 * @return string The message.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md
	 */
	public function blockedDeleteMessage(ReferentialIntegrityException $refusal): string {
		foreach ($refusal->getAnalysis()->blockers as $blocker) {
			if (($blocker['reason'] ?? null) === 'out_of_reach') {
				return 'The delete would change or remove objects outside this share, so it was not carried out.';
			}
		}

		return 'Other objects refer to this object, so it was not deleted.';
	}//end blockedDeleteMessage()
}//end class
