<?php

/**
 * DeletedRestoreSteps — running a restore and writing its audit entries.
 *
 * Runs the (cascading, unless `cascade=false`) restore of a soft-deleted object and records an
 * `object.restored` audit entry for it and for every dependant restored with it.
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

use DateTime;
use OCA\OpenRegister\Db\AuditTrail\NamedActor;
use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEventOptions;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreRefusedException;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreResult;
use OCA\OpenRegister\Service\Deletion\DeletionWindowInterface;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * The restore steps of the deleted controller.
 */
final class DeletedRestoreSteps {
	/**
	 * Constructor.
	 *
	 * @param DeletedControllerServices $services The deleted controller services.
	 * @param IRequest $request The current request.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly DeletedControllerServices $services,
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * Restore the object, with its cascade when the cascade service is wired.
	 *
	 * @param ObjectEntity $object The soft-deleted row.
	 *
	 * @return CascadeRestoreResult|JSONResponse|null The cascade outcome, the refusal
	 *                                                 answer, or null when restored alone.
	 */
	public function runRestore(ObjectEntity $object): CascadeRestoreResult|JSONResponse|null {
		$cascadeRestore = $this->services->store->deletion->cascadeRestore;
		if ($cascadeRestore === null) {
			// Objects live in per-register/schema magic tables, so the restore goes through MagicMapper.
			$this->services->store->objectEntityMapper->restoreObject(uuid: (string)$object->getUuid());
			return null;
		}

		try {
			return $cascadeRestore->restore(root: $object, cascade: $this->cascadeRequested());
		} catch (CascadeRestoreRefusedException $refusal) {
			return new JSONResponse(data: ['error' => $refusal->getMessage()] + $refusal->details, statusCode: $refusal->status);
		}
	}//end runRestore()

	/**
	 * Whether the caller asked for the cascade, which is the default.
	 *
	 * `cascade: false` (or "false", "0", 0) restores the object alone, as before.
	 *
	 * @return bool True unless the request turned the cascade off.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	private function cascadeRequested(): bool {
		$cascade = $this->request->getParam('cascade', true);
		if (is_bool($cascade) === true) {
			return $cascade;
		}

		return in_array(strtolower(trim((string)$cascade)), ['false', '0', 'no', 'off'], true) === false;
	}//end cascadeRequested()

	/**
	 * The counts a cascade restore adds to the root's restore entry.
	 *
	 * @param CascadeRestoreResult|null $result The cascade outcome, null when restored alone.
	 *
	 * @return array<string, mixed> restored and relinked, or nothing.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function restoreCounts(?CascadeRestoreResult $result): array {
		if ($result === null) {
			return [];
		}

		$counts = $result->toArray();

		return ['restored' => $counts['restored'], 'relinked' => $counts['relinked']];
	}//end restoreCounts()

	/**
	 * Record the restore of each dependant a cascade brought back, naming the root.
	 *
	 * @param ObjectEntity              $object The restored root.
	 * @param CascadeRestoreResult|null $result The cascade outcome, null when restored alone.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function recordDependantRestores(ObjectEntity $object, ?CascadeRestoreResult $result): void {
		if ($result === null) {
			return;
		}

		foreach ($result->dependants as $dependant) {
			$this->recordRestore(object: $dependant, window: null, extra: ['restoredWith' => (string)$object->getUuid()]);
		}
	}//end recordDependantRestores()

	/**
	 * Record a restore with the actor who made it.
	 *
	 * Failure is logged into the response path rather than thrown: a restore
	 * that succeeded must not be reported as failed because its record could
	 * not be written. That is the opposite trade-off to a DESTRUCTION, which
	 * refuses when unrecordable, and the difference is that a restore is
	 * reversible and a destruction is not.
	 *
	 * @param ObjectEntity $object The object restored.
	 * @param DeletionWindowInterface|null $window The window it was restored inside.
	 * @param array<string, mixed> $extra Added context: the cascade's counts on the root, the root on a dependant.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function recordRestore(ObjectEntity $object, mixed $window, array $extra=[]): void {
		$actor = $this->restoringActor();
		$context = ['restoredBy' => $actor->id] + self::restoreContext(object: $object, window: $window) + $extra;

		try {
			$this->services->store->auditTrailMapper->recordObjectEvent(
				event: new ObjectAuditEvent(
					object: $object,
					action: 'object.restored',
					context: $context,
					options: new ObjectAuditEventOptions(actor: $actor)
				)
			);
		} catch (\Throwable $e) {
			// Swallowed on purpose, see the docblock.
		}
	}//end recordRestore()

	/**
	 * The actor a restore is recorded under: the signed-in user, or the system.
	 *
	 * @return NamedActor The actor's uid and display name.
	 */
	private function restoringActor(): NamedActor {
		$user = $this->services->access->userSession->getUser();
		if ($user === null) {
			return new NamedActor(id: 'system', name: 'System');
		}

		return new NamedActor(id: $user->getUID(), name: $user->getDisplayName());
	}//end restoringActor()

	/**
	 * The context of a restore record after its actor: when, which object and inside which window.
	 *
	 * @param ObjectEntity                 $object The object restored.
	 * @param DeletionWindowInterface|null $window The window it was restored inside.
	 *
	 * @return array<string, mixed> The record context, `restoredWithin` only with a window.
	 */
	private static function restoreContext(ObjectEntity $object, mixed $window): array {
		$context = [
			'restoredAt' => (new DateTime())->format(DateTime::ATOM),
			'objectUuid' => (string)$object->getUuid(),
		];
		if ($window !== null) {
			$context['restoredWithin'] = $window->toArray();
		}

		return $context;
	}//end restoreContext()
}//end class
