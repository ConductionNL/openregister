<?php

/**
 * Shared machinery for the bulk actions that write properties on an object.
 *
 * Both built-in actions end in the same place: a merge patch over one object,
 * made by the actor who created the job. What differs between them is what
 * they declare, and declaration is the point (D-6, D-7).
 *
 * @category BulkAction
 * @package  OCA\OpenRegister\BulkAction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BulkAction;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;

/**
 * A bulk action that writes a set of properties on each member.
 */
abstract class AbstractPropertyWriteAction implements ReversibleBulkActionInterface {

	/**
	 * How long a property write stays undoable, in seconds.
	 *
	 * Seven days: long enough that the mistake is noticed on the next working
	 * day, short enough that the recorded prior values are not a second copy
	 * of the register (D-2).
	 *
	 * @var int
	 */
	public const REVERSAL_WINDOW = 604800;

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objectService The object write path.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		protected readonly ObjectOperationsInterface $objectService,
		protected readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The properties this action would write on the given object.
	 *
	 * @param array<string, mixed> $parameters The job's parameters.
	 *
	 * @return array<string, mixed> The merge patch.
	 */
	abstract protected function patchFor(array $parameters): array;

	/**
	 * The reason given when every target property already holds its value.
	 *
	 * @return string The skip reason.
	 */
	abstract protected function alreadyThereReason(): string;

	/**
	 * Rehearse or make the write.
	 *
	 * @param BulkStep $step The member, the job's parameters, rehearsal or commit, and the actor.
	 *
	 * @return BulkActionResult What happened, or what would happen.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) BulkActionResult's named
	 * constructors are its only constructor: the class is immutable and its
	 * private __construct exists so an outcome cannot be built without
	 * saying which of the four it is.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	public function apply(BulkStep $step): BulkActionResult {
		$patch = $this->patchFor(parameters: $step->parameters);
		$current = $step->object->getObject();

		if ($this->wouldChangeNothing(patch: $patch, current: $current) === true) {
			return BulkActionResult::skipped(reason: $this->alreadyThereReason());
		}

		if ($step->commit === false) {
			return BulkActionResult::applied();
		}

		return $this->write(step: $step, patch: $patch);
	}//end apply()

	/**
	 * Write the patch on the step's object.
	 *
	 * @param BulkStep             $step  The member and the actor.
	 * @param array<string, mixed> $patch The merge patch.
	 *
	 * @return BulkActionResult Applied, or failed with the write's error.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) BulkActionResult's named constructors are its only constructor.
	 */
	private function write(BulkStep $step, array $patch): BulkActionResult {
		try {
			$this->objectService->patchObject(patch: self::stepPatch(step: $step, patch: $patch));
		} catch (\Throwable $exception) {
			return $this->writeFailed(object: $step->object, exception: $exception);
		}

		return BulkActionResult::applied();
	}//end write()

	/**
	 * The patch of one step's object, made as the job's actor.
	 *
	 * @param BulkStep             $step  The step: the object and the actor.
	 * @param array<string, mixed> $patch The property values to write.
	 *
	 * @return ObjectPatch The patch.
	 */
	private static function stepPatch(BulkStep $step, array $patch): ObjectPatch {
		$object = $step->object;

		return new ObjectPatch(
			objectId: (string)$object->getUuid(),
			data: $patch,
			target: new ObjectFindTarget(register: $object->getRegister(), schema: $object->getSchema()),
			currentUser: $step->actor
		);
	}//end stepPatch()

	/**
	 * Log a failed write and turn it into a failed outcome.
	 *
	 * @param ObjectEntity $object    The object the write was for.
	 * @param \Throwable   $exception Why the write failed.
	 *
	 * @return BulkActionResult The failed outcome, carrying the error message.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) BulkActionResult's named constructors are its only constructor.
	 */
	private function writeFailed(ObjectEntity $object, \Throwable $exception): BulkActionResult {
		$this->logger->warning(
			message: '[BulkAction] Write failed for object',
			context: [
				'action' => $this->getId(),
				'object' => $object->getUuid(),
				'error' => $exception->getMessage(),
			]
		);

		return BulkActionResult::failed(message: $exception->getMessage());
	}//end writeFailed()

	/**
	 * How long after the job runs a reversal is still accepted, in seconds.
	 *
	 * @return int The window, in seconds.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	#[\Override]
	public function getReversalWindow(): int {
		return self::REVERSAL_WINDOW;
	}//end getReversalWindow()

	/**
	 * What this action would change on one object, and what it would change it from.
	 *
	 * Only the keys of the patch, never a snapshot of the object (D-2). A key
	 * the object does not carry is recorded as a null prior value, so the
	 * reversal clears it rather than leaving the action's value behind.
	 *
	 * @param ObjectEntity         $object     The object to act on.
	 * @param array<string, mixed> $parameters The job's parameters.
	 *
	 * @return array{prior: array<string, mixed>, applied: array<string, mixed>} The plan.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	#[\Override]
	public function reversalPlanFor(ObjectEntity $object, array $parameters): array {
		$patch = $this->patchFor(parameters: $parameters);
		$current = $object->getObject();

		$prior = [];
		foreach (array_keys($patch) as $key) {
			$prior[$key] = ($current[$key] ?? null);
		}

		return [
			self::PLAN_PRIOR => $prior,
			self::PLAN_APPLIED => $patch,
		];
	}//end reversalPlanFor()

	/**
	 * Whether every property in the patch already holds its target value.
	 *
	 * @param array<string, mixed> $patch The merge patch.
	 * @param array<string, mixed> $current The object's current data.
	 *
	 * @return bool True when the write would change nothing.
	 */
	protected function wouldChangeNothing(array $patch, array $current): bool {
		foreach ($patch as $key => $value) {
			if (array_key_exists($key, $current) === false) {
				return false;
			}

			if ($current[$key] !== $value) {
				return false;
			}
		}

		return true;
	}//end wouldChangeNothing()
}//end class
