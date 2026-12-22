<?php

/**
 * FederatedShareWrites — the create, update and delete half of the federation controller.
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
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SaveActor;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Saves and deletes objects through a writable share, as the sharing organisation.
 *
 * @spec openspec/specs/federation-scope-enforcement/spec.md
 */
final class FederatedShareWrites {
	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objectService Object read and write service.
	 * @param FederatedShareReach       $reach         What a share reaches and how it renders a record.
	 * @param LoggerInterface           $logger        Logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objectService,
		private readonly FederatedShareReach $reach,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Save a new object the share admits and answer with it rendered, or with the failure.
	 *
	 * @param FederatedShare       $share The writable share the object is created through.
	 * @param array<string, mixed> $data  The request body without the token and route.
	 *
	 * @return JSONResponse 201 with the object, or 500.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md
	 */
	public function createdObjectResponse(FederatedShare $share, array $data): JSONResponse {
		try {
			$saved = $this->saveNewObjectInPlace(share: $share, data: $this->newObjectPayload(share: $share, data: $data));
		} catch (Throwable $e) {
			$this->logger->error('[Federation] create object failed: ' . $e->getMessage());

			return new JSONResponse(data: ['error' => 'Could not create object'], statusCode: Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		if ($saved === null) {
			return new JSONResponse(data: ['error' => 'Could not create object'], statusCode: Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new JSONResponse(data: $this->reach->rendered(share: $share, object: $saved), statusCode: Http::STATUS_CREATED);
	}//end createdObjectResponse()

	/**
	 * The create payload with the caller's identity stripped and the sharing organisation pinned.
	 *
	 * @param FederatedShare       $share The writable share.
	 * @param array<string, mixed> $data  The caller's payload, route params removed.
	 *
	 * @return array<string, mixed> The payload to save as a NEW object.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md
	 */
	private function newObjectPayload(FederatedShare $share, array $data): array {
		// 🔴 STRIP THE CALLER'S IDENTITY. This endpoint CREATES.
		//
		// `saveObject()` resolves its target from the payload:
		// `extractUuidAndNormalizeObject()` reads `@self.id` first, then `id`,
		// and treats a match as the uuid to UPDATE — PUT-semantically, so every
		// field the payload omits is NULLED.
		//
		// This path is `#[PublicPage]` and runs `_rbac: false`, so nothing
		// downstream would have refused it. A share grants the holder the right
		// to ADD objects; without this it also granted the right to overwrite
		// every existing object in the shared register/schema.
		//
		// The organisation pin below was already guarding the sibling half of
		// this — "a federated writer can never plant an object into another
		// organisation" — but `+` preserves the LEFT operand's keys, so a
		// caller-supplied `@self: {id: …}` survived the merge untouched.
		unset($data['id'], $data['uuid']);
		$self = (array)($data['@self'] ?? []);
		unset($self['id'], $self['uuid']);

		// Pin the object to the sharing organisation — a federated writer can
		// never plant an object into another organisation.
		//
		// ASSIGNED, not merged. This was `$self + ['organisation' => …]`, and
		// `+` keeps the LEFT operand's keys: a caller who supplied
		// `@self: {organisation: 'somebody-else'}` kept it, so the pin this
		// comment describes did not hold. The same `+` is what let a supplied
		// `@self.id` through. A pin has to overwrite, or it is a default.
		//
		// The payload's value alone is not the pin that holds: SaveObject only
		// honours `@self.organisation` from an admin or a verified member, and a
		// token request has no user, so it was dropped and the object landed in
		// the DEFAULT organisation. The pin that holds is SaveActor's trusted
		// organisation, which SaveObject applies to a new object whatever the
		// session. The check after the save refuses (and removes) anything that
		// still landed elsewhere.
		$self['organisation'] = $share->getOrganisation();
		$data['@self'] = $self;

		return $data;
	}//end newObjectPayload()

	/**
	 * Save a new object into the share's register and schema, as the sharing organisation.
	 *
	 * Runs without RBAC and without the organisation filter: the share is the
	 * authorisation, and SaveActor's trusted organisation is the pin that holds.
	 *
	 * @param FederatedShare       $share The writable share.
	 * @param array<string, mixed> $data  The payload from newObjectPayload().
	 *
	 * @return ObjectEntity The saved object.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md
	 */
	private function saveNewObject(FederatedShare $share, array $data): ObjectEntity {
		return $this->objectService->saveObject(
			object: $data,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $share->getRegister(), schema: $share->getSchema()),
				actor: new SaveActor(organisation: $share->getOrganisation())
			),
			_rbac: false,
			_multitenancy: false
		);
	}//end saveNewObject()

	/**
	 * Save a new object and keep it only when it landed in the share's organisation.
	 *
	 * @param FederatedShare       $share The writable share.
	 * @param array<string, mixed> $data  The payload from newObjectPayload().
	 *
	 * @return ObjectEntity|null The saved object, or null when it landed elsewhere and was removed.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md
	 */
	private function saveNewObjectInPlace(FederatedShare $share, array $data): ?ObjectEntity {
		$saved = $this->saveNewObject(share: $share, data: $data);
		if ($saved->getOrganisation() !== $share->getOrganisation()) {
			$this->removeMisplacedObject(saved: $saved, share: $share);
			return null;
		}

		return $saved;
	}//end saveNewObjectInPlace()

	/**
	 * Remove an object a token create stored outside the share's organisation.
	 *
	 * @param ObjectEntity   $saved The object the save returned.
	 * @param FederatedShare $share The share it was written through.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md
	 */
	private function removeMisplacedObject(ObjectEntity $saved, FederatedShare $share): void {
		$this->logger->error(
			'[Federation] a token create landed outside the share organisation; removing it',
			['share' => $share->getId(), 'expected' => $share->getOrganisation(), 'stored' => $saved->getOrganisation()]
		);
		try {
			$this->deleteInShare(share: $share, uuid: (string)$saved->getUuid());
		} catch (Throwable $e) {
			$this->logger->error('[Federation] could not remove a misplaced object: ' . $e->getMessage());
		}
	}//end removeMisplacedObject()

	/**
	 * Save the request's payload over the object a write target names, without RBAC or the organisation filter.
	 *
	 * @param array{share: FederatedShare, uuid: string} $target The target writableTarget() returned.
	 * @param array<string, mixed>                       $params The request parameters.
	 *
	 * @return ObjectEntity The saved object.
	 */
	public function updateInShare(array $target, array $params): ObjectEntity {
		$share = $target['share'];
		return $this->objectService->saveObject(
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
	 */
	public function deleteInShare(FederatedShare $share, string $uuid): bool {
		return $this->objectService->deleteObject(
			deletion: new ObjectDeletion(
				uuid: $uuid,
				target: new ObjectFindTarget(register: $share->getRegister(), schema: $share->getSchema()),
				reach: fn (string $id): bool => $id !== '' && $this->reach->reachableEntity(share: $share, id: $id) !== null
			),
			_rbac: false,
			_multitenancy: false
		);
	}//end deleteInShare()
}//end class
