<?php

/**
 * DeletedPurge — the permanent destruction of a soft-deleted object, one or in bulk.
 *
 * Judges a purge (archival record, trash membership, destroy right, retention clocks and the open
 * recovery window, in that order), records the destruction and deletes the row; also answers the
 * destruction preview of one stored row.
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
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Deletion\DeletionWindowQuery;
use OCA\OpenRegister\Service\Deletion\DestructionRefusedException;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * The purge steps of the deleted controller, bound to one request.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */
final class DeletedPurge {
	/**
	 * Constructor.
	 *
	 * @param DeletedControllerServices $services The deleted controller services.
	 * @param IRequest                  $request  The request, read for the `force` waiver.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly DeletedControllerServices $services,
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * Destroy one soft-deleted object, every refusal in front, and record it; `force` waives the open window.
	 *
	 * @param ObjectEntity $object The full stored row.
	 *
	 * @return JSONResponse The destruction record, or the refusal naming its rule.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function destroyFound(ObjectEntity $object): JSONResponse {
		// An archival record is refused BEFORE the trash check, so a caller
		// holding a live archival record is told the record is immutable
		// rather than "not deleted yet". Then a purge only empties the
		// trash, never a live object.
		$refusal = $this->refuseUndestroyable(object: $object);
		if ($refusal !== null) {
			return $refusal;
		}

		$purge = $this->purgeRequestFor(object: $object);

		// The right, both retention clocks and the open recovery window each
		// refuse in turn, naming the rule that refused.
		$refusal = $this->refuseDestruction(purge: $purge);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->performDestruction(purge: $purge);
	}//end destroyFound()

	/**
	 * The purge of one stored row: its schema, its recovery window and the caller's `force` waiver.
	 *
	 * @param ObjectEntity $object The full stored row.
	 *
	 * @return PurgeRequest The purge to judge and perform.
	 */
	private function purgeRequestFor(ObjectEntity $object): PurgeRequest {
		$schema = $this->services->access->authorizer->resolveSchema(object: $object);

		return new PurgeRequest(
			object: $object,
			schema: $schema,
			window: $this->services->store->deletion->window->windowOf(query: new DeletionWindowQuery(object: $object, schema: $schema)),
			force: filter_var($this->request->getParam('force', false), FILTER_VALIDATE_BOOLEAN)
		);
	}//end purgeRequestFor()

	/**
	 * The stored row of an object, deleted or not, with every column.
	 *
	 * @param string $uuid The id or uuid.
	 *
	 * @return ObjectEntity
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function fullDeletedRow(string $uuid): ObjectEntity {
		return $this->services->store->objectEntityMapper->find(identifier: $uuid, register: null, schema: null, includeDeleted: true);
	}//end fullDeletedRow()

	/**
	 * Refuse a purge of an object that is not a destroyable trash row.
	 *
	 * Two refusals, in order: an archival record is immutable, and a purge only
	 * empties the trash so a row that is not soft-deleted is never destroyed.
	 * `getDeleted() === null` never answered the trash question — the property
	 * defaults to `[]` and a live row keeps that default — so the check goes
	 * through ObjectEntity::isSoftDeleted().
	 *
	 * @param ObjectEntity $object The object being purged.
	 *
	 * @return JSONResponse|null The refusal, or null when the purge may proceed.
	 *
	 * @spec openspec/specs/archival-annotation-vocabulary/spec.md
	 */
	private function refuseUndestroyable(ObjectEntity $object): ?JSONResponse {
		$refusal = $this->services->access->authorizer->archivalRefusal(object: $object);
		if ($refusal !== null) {
			return new JSONResponse(
				data: $refusal->toResponseBody(),
				statusCode: 403
			);
		}

		if ($object->isSoftDeleted() === false) {
			return self::notDeletedRefusal();
		}

		return null;
	}//end refuseUndestroyable()

	/**
	 * The 400 refusal of a purge of an object that is not in the trash.
	 *
	 * @return JSONResponse The refusal.
	 */
	private static function notDeletedRefusal(): JSONResponse {
		return new JSONResponse(
			data: [
				'error' => 'Object is not deleted',
			],
			statusCode: 400
		);
	}//end notDeletedRefusal()

	/**
	 * Refuse a destruction that the right, the clocks or the window forbid.
	 *
	 * Three refusals, in order: DESTROYING IS A RIGHT, NOT AN ADMIN CHECK, so a
	 * caller lacking it is refused with the rule named; A HOLD OUTRANKS BOTH
	 * CLOCKS, and two clocks that disagree refuse rather than pick a winner in
	 * silence; and THE WINDOW IS A REFUSAL, NOT DECORATION — inside it the
	 * object can still come back, so destroying it needs the window waived
	 * explicitly and the refusal says how long is left.
	 *
	 * @param PurgeRequest $purge The object, its schema, its recovery window and the caller's waiver.
	 *
	 * @return JSONResponse|null The refusal, or null when the destruction may proceed.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	private function refuseDestruction(PurgeRequest $purge): ?JSONResponse {
		$object = $purge->object;
		$refusal = $this->services->store->deletion->destroyRight->refusalFor(object: $object, schema: $purge->schema);
		if ($refusal !== null) {
			return $this->destructionRefused(refusal: $refusal);
		}

		$clockRefusal = $this->services->store->deletion->clock->refusalFor(object: $object);
		if ($clockRefusal !== null) {
			return $this->destructionRefused(refusal: $clockRefusal);
		}

		if ($purge->windowRefuses() === true) {
			return self::windowOpenRefusal(purge: $purge);
		}

		return null;
	}//end refuseDestruction()

	/**
	 * The 409 refusal of a destruction inside the open recovery window, naming how long is left.
	 *
	 * @param PurgeRequest $purge The purge whose window refuses.
	 *
	 * @return JSONResponse The refusal with the window.
	 */
	private static function windowOpenRefusal(PurgeRequest $purge): JSONResponse {
		return new JSONResponse(
			data: [
				'error' => 'DESTRUCTION_REFUSED',
				'rule' => 'recovery-window-open',
				'message' => 'This object can still be restored until '
					. $purge->window->destroyableFrom()->format('Y-m-d') . '. Destroying it before then '
					. 'requires the window to be waived explicitly.',
				'deletionWindow' => $purge->window->toArray(),
			],
			statusCode: 409
		);
	}//end windowOpenRefusal()

	/**
	 * Preview the scope, record the destruction, then carry it out.
	 *
	 * The record is written before the object is deleted, so a crash between
	 * them leaves an over-recorded destruction rather than an unrecorded one. A
	 * scope this instance cannot honour refuses before anything is touched.
	 *
	 * @param PurgeRequest $purge The object, its schema, its recovery window and the caller's waiver.
	 *
	 * @return JSONResponse The destruction record, or the scope refusal.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	private function performDestruction(PurgeRequest $purge): JSONResponse {
		try {
			$record = $this->destructionSteps()->scopeAndRecordDestruction(purge: $purge);
		} catch (DestructionRefusedException $e) {
			return $this->destructionRefused(refusal: $e);
		}

		// Permanently delete the object. The record above is already
		// written, so a crash here leaves an over-recorded destruction
		// rather than an unrecorded one.
		$this->services->store->objectEntityMapper->delete($purge->object);

		return new JSONResponse(
			data: [
				'success' => true,
				'message' => 'Object permanently deleted',
				'destruction' => $record,
			]
		);
	}//end performDestruction()

	/**
	 * The destruction preview of one stored row, or the refusal of the destroy right.
	 *
	 * @param ObjectEntity $object The stored row.
	 *
	 * @return JSONResponse The preview, the window and both clocks, or the refusal.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function destructionPreviewOf(ObjectEntity $object): JSONResponse {
		$schema = $this->services->access->authorizer->resolveSchema(object: $object);

		$refusal = $this->services->store->deletion->destroyRight->refusalFor(object: $object, schema: $schema);
		if ($refusal !== null) {
			return $this->destructionRefused(refusal: $refusal);
		}

		return $this->destructionSteps()->destructionPreviewResponse(object: $object, schema: $schema);
	}//end destructionPreviewOf()

	/**
	 * Permanently delete each found row of a bulk destroy.
	 *
	 * @param ObjectEntity[] $objects The slim rows the lookup found.
	 *
	 * @return integer How many were deleted; every other row failed.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function destroyEach(array $objects): int {
		$deleted = 0;
		foreach ($objects as $object) {
			if ($this->destroyedInBatch(object: $object) === true) {
				$deleted++;
			}
		}

		return $deleted;
	}//end destroyEach()

	/**
	 * Destroy one row of a bulk destroy: the delete right, then every refusal of the single route.
	 *
	 * The lookup's rows are slim: each is read in full first.
	 *
	 * @param ObjectEntity $object The slim row the lookup found.
	 *
	 * @return boolean Whether it was deleted; a refusal or failure of any kind counts as not.
	 */
	private function destroyedInBatch(ObjectEntity $object): bool {
		try {
			$full = $this->fullDeletedRow(uuid: (string)$object->getUuid());
			if ($this->services->access->authorizer->userMayActOnDeletedObject(object: $full, action: 'delete') === false) {
				return false;
			}

			return $this->destroyFound(object: $full)->getStatus() === 200;
		} catch (\Exception $e) {
			return false;
		}
	}//end destroyedInBatch()

	/**
	 * The answer to a destruction the rules refuse: the refusal's body under its status.
	 *
	 * @param DestructionRefusedException $refusal The refusal.
	 *
	 * @return JSONResponse
	 */
	private function destructionRefused(DestructionRefusedException $refusal): JSONResponse {
		return new JSONResponse(
			data: $refusal->toResponseBody(),
			statusCode: $refusal->getStatusCode()
		);
	}//end destructionRefused()

	/**
	 * The destruction record steps.
	 *
	 * @return DeletedDestructionSteps The steps.
	 */
	private function destructionSteps(): DeletedDestructionSteps {
		return new DeletedDestructionSteps(services: $this->services);
	}//end destructionSteps()
}//end class
