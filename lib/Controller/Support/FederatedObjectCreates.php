<?php

/**
 * FederatedObjectCreates: the object create of the federation controller.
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
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SaveActor;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Saves a new object through a read-write share and keeps it only inside the sharing organisation.
 *
 * @spec openspec/specs/federation-scope-enforcement/spec.md
 */
final class FederatedObjectCreates {
	/**
	 * The update and delete writes, for removing a misplaced object.
	 *
	 * @var FederatedObjectChanges
	 */
	private readonly FederatedObjectChanges $changes;

	/**
	 * Renders a saved object for the share (it keeps no state of its own).
	 *
	 * @var FederatedShareReach
	 */
	private readonly FederatedShareReach $reach;

	/**
	 * Constructor.
	 *
	 * @param FederationControllerServices $services The federation controller services.
	 * @param LoggerInterface              $logger   Logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly FederationControllerServices $services,
		private readonly LoggerInterface $logger,
	) {
		$this->changes = new FederatedObjectChanges(services: $services);
		$this->reach   = new FederatedShareReach(services: $services);
	}//end __construct()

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
		return $this->services->objectService->saveObject(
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
	 * @param array<string, mixed> $data  The request body without the token and route.
	 *
	 * @return ObjectEntity|null The saved object, or null when it landed elsewhere and was removed.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md
	 */
	public function saveNewObjectInPlace(FederatedShare $share, array $data): ?ObjectEntity {
		$saved = $this->saveNewObject(share: $share, data: $this->newObjectPayload(share: $share, data: $data));
		if ($saved->getOrganisation() !== $share->getOrganisation()) {
			$this->removeMisplacedObject(saved: $saved, share: $share);
			return null;
		}

		return $saved;
	}//end saveNewObjectInPlace()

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
	public function createdResponse(FederatedShare $share, array $data): JSONResponse {
		try {
			$saved = $this->saveNewObjectInPlace(share: $share, data: $data);
		} catch (Throwable $e) {
			$this->logger->error('[Federation] create object failed: ' . $e->getMessage());
			return new JSONResponse(data: ['error' => 'Could not create object'], statusCode: Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		if ($saved === null) {
			return new JSONResponse(data: ['error' => 'Could not create object'], statusCode: Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new JSONResponse(data: $this->reach->rendered(share: $share, object: $saved), statusCode: Http::STATUS_CREATED);
	}//end createdResponse()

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
			$this->changes->deleteInShare(share: $share, uuid: (string)$saved->getUuid());
		} catch (Throwable $e) {
			$this->logger->error('[Federation] could not remove a misplaced object: ' . $e->getMessage());
		}
	}//end removeMisplacedObject()
}//end class
