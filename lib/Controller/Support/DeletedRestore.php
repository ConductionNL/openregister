<?php

/**
 * DeletedRestore — restoring soft-deleted objects.
 *
 * The restore pipeline of the deleted controller: refuse what is not deleted or may not be
 * restored, restore (with its cascade), record the restore and answer with the recovery window
 * it was restored within. A bulk restore and the restore preview run the same checks.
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreRefusedException;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreResult;
use OCA\OpenRegister\Service\Deletion\DeletionWindowInterface;
use OCA\OpenRegister\Service\Deletion\DeletionWindowQuery;
use OCP\AppFramework\Http\JSONResponse;

/**
 * The restore pipeline of the deleted controller.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */
final class DeletedRestore {
	/**
	 * Constructor.
	 *
	 * @param DeletedControllerServices $services The deleted controller services.
	 * @param DeletedRestoreSteps $steps The restore and audit steps for this request.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly DeletedControllerServices $services,
		private readonly DeletedRestoreSteps $steps,
	) {
	}//end __construct()

	/**
	 * Restore one soft-deleted object, the caller's update right in front, and record it.
	 *
	 * @param ObjectEntity $object The full stored row.
	 *
	 * @return JSONResponse The outcome: 200, or 400 when not deleted, 403 without the right
	 *                      (on the object or on one of its cascade), 409 over the cascade cap.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function restoreFound(ObjectEntity $object): JSONResponse {
		$refusal = $this->restoreRefusal(object: $object);
		if ($refusal !== null) {
			return $refusal;
		}

		$window = $this->windowOfObject(object: $object);

		$result = $this->steps->runRestore(object: $object);
		if ($result instanceof JSONResponse) {
			return $result;
		}

		// A restore is one act, and it is recorded with its actor. Without
		// this the trail shows an object deleted and then, without
		// explanation, present again.
		$this->steps->recordRestore(object: $object, window: $window, extra: $this->steps->restoreCounts(result: $result));
		$this->steps->recordDependantRestores(object: $object, result: $result);

		return new JSONResponse(data: self::restoredData(window: $window, result: $result));
	}//end restoreFound()

	/**
	 * The recovery window of a stored row, under its own schema.
	 *
	 * @param ObjectEntity $object The stored row.
	 *
	 * @return DeletionWindowInterface|null The window, or null when none applies.
	 */
	private function windowOfObject(ObjectEntity $object): ?DeletionWindowInterface {
		return $this->services->store->deletion->window->windowOf(
			query: new DeletionWindowQuery(object: $object, schema: $this->services->access->authorizer->resolveSchema(object: $object))
		);
	}//end windowOfObject()

	/**
	 * Why this object may not be restored by the caller, or null when it may:
	 * 400 when it is not deleted, 403 without the update right (restoring is a write).
	 *
	 * @param ObjectEntity $object The stored row.
	 *
	 * @return JSONResponse|null The refusal, or null.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	private function restoreRefusal(ObjectEntity $object): ?JSONResponse {
		if ($object->isSoftDeleted() === false) {
			return new JSONResponse(data: ['error' => 'Object is not deleted'], statusCode: 400);
		}

		if ($this->services->access->authorizer->userMayActOnDeletedObject(object: $object, action: 'update') === false) {
			return new JSONResponse(data: ['error' => 'User does not have permission to restore this object'], statusCode: 403);
		}

		return null;
	}//end restoreRefusal()

	/**
	 * The body of a successful restore: the window it was restored within and the cascade outcome.
	 *
	 * @param DeletionWindowInterface|null $window The deletion window, when known.
	 * @param CascadeRestoreResult|null    $result The cascade outcome, null when restored alone.
	 *
	 * @return array<string, mixed> The body.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	private static function restoredData(?DeletionWindowInterface $window, ?CascadeRestoreResult $result): array {
		$data = [
			'success' => true,
			'message' => 'Object restored successfully',
		];
		if ($window !== null) {
			$data['restoredWithin'] = $window->toArray();
		}

		if ($result !== null) {
			$data += $result->toArray();
		}

		return $data;
	}//end restoredData()

	/**
	 * The restore preview of one stored row, or why the caller may not restore it.
	 *
	 * @param ObjectEntity $object The stored row.
	 *
	 * @return JSONResponse The plan, `cascadeKnown: false` without the cascade service, or the refusal.
	 *
	 * @throws CascadeRestoreRefusedException Over the cascade cap.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function previewFound(ObjectEntity $object): JSONResponse {
		$refusal = $this->restoreRefusal(object: $object);
		if ($refusal !== null) {
			return $refusal;
		}

		$cascadeRestore = $this->services->store->deletion->cascadeRestore;
		if ($cascadeRestore === null) {
			return new JSONResponse(data: ['root' => (string)$object->getUuid(), 'cascadeKnown' => false]);
		}

		return new JSONResponse(data: $cascadeRestore->preview(root: $object)->toArray());
	}//end previewFound()

	/**
	 * Restore each found row of a bulk restore.
	 *
	 * @param ObjectEntity[] $objects The slim rows the lookup found.
	 *
	 * @return integer How many were restored; every other row failed.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function restoreEach(array $objects): int {
		$restored = 0;
		foreach ($objects as $object) {
			if ($this->restoredInBatch(object: $object) === true) {
				$restored++;
			}
		}

		return $restored;
	}//end restoreEach()

	/**
	 * Restore one row of a bulk restore, the way the single route does.
	 *
	 * The lookup's rows are slim: each is read in full and restored as the single route does.
	 *
	 * @param ObjectEntity $object The slim row the lookup found.
	 *
	 * @return boolean Whether it was restored; a failure of any kind counts as not.
	 */
	private function restoredInBatch(ObjectEntity $object): bool {
		try {
			return $this->restoreFound(object: $this->services->store->objectEntityMapper->find(
				identifier: (string)$object->getUuid(),
				register: null,
				schema: null,
				includeDeleted: true
			))->getStatus() === 200;
		} catch (\Exception $e) {
			return false;
		}
	}//end restoredInBatch()

}//end class
