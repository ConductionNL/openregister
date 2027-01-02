<?php

/**
 * OpenRegister MergeReverser
 *
 * Reverses a merge within its reversal window: has MergeSnapshotRestorer
 * write the pre-merge snapshot back, marks the mergeOperation reversed and
 * dispatches the reversal ObjectsMergedEvent. Split out of MergeService,
 * which delegates reverseMerge, isReversible and reversalDeadline here.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Merge
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/mdm-merge/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Merge;

use DateInterval;
use DateTimeImmutable;
use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectsMergedEvent;
use OCP\EventDispatcher\IEventDispatcher;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Merge reversal within the reversal window.
 *
 * @spec openspec/specs/mdm-merge/spec.md
 */
final class MergeReverser {

	/**
	 * Fallback reversal window (days) when the annotation omits `reversalWindowDays`.
	 *
	 * @var int
	 */
	public const DEFAULT_REVERSAL_WINDOW_DAYS = 30;

	/**
	 * Wire collaborators.
	 *
	 * @param MergeObjectStore          $store           Reads and saves the mergeOperation row.
	 * @param MergeSnapshotRestorer     $restorer        Writes the pre-merge snapshot back.
	 * @param IEventDispatcher          $eventDispatcher Dispatcher used to fire the reversal `ObjectsMergedEvent`.
	 * @param LoggerInterface           $logger          PSR logger.
	 */
	public function __construct(
		private readonly MergeObjectStore $store,
		private readonly MergeSnapshotRestorer $restorer,
		private readonly IEventDispatcher $eventDispatcher,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Reverse a merge within the reversal window: restore both objects from
	 * `preMergeSnapshot` (golden record, provenance, status, source links),
	 * mark the operation reversed, and dispatch a reversal `ObjectsMergedEvent`.
	 * Rejected outside the window with no mutation.
	 *
	 * @param string $mergeOperationId Uuid of the `mergeOperation` row.
	 * @param string $reversedBy Acting user uid.
	 *
	 * @return array<string, mixed> The updated `mergeOperation` row.
	 *
	 * @throws RuntimeException When the operation is missing or no longer reversible.
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When the object store has no operation with this id.
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller may not read or write an object the reversal restores.
	 *
	 * @spec openspec/specs/mdm-merge/spec.md
	 *
	 */
	public function reverseMerge(string $mergeOperationId, string $reversedBy): array {
		$operationEntity    = $this->mergeOperation(mergeOperationId: $mergeOperationId);
		$operation          = $operationEntity->getObject();
		$keptReferenceEdits = $this->restorer->restoreSnapshot(snapshot: $this->restorableSnapshot(operation: $operation));

		// 4. Mark the operation reversed.
		$savedOperation = $this->markReversed(entity: $operationEntity, reversedBy: $reversedBy);

		$this->logger->info(
			'OpenRegister MDM: merge reversed',
			['operation' => $mergeOperationId, 'by' => $reversedBy]
		);

		$this->dispatchReversed(operation: $operation, mergeOperationId: $mergeOperationId);

		$result = $savedOperation->getObject();
		$result['id'] = $savedOperation->getUuid();
		$result['keptReferenceEdits'] = $keptReferenceEdits;

		return $result;
	}//end reverseMerge()

	/**
	 * The stored merge operation, read as a lookup.
	 *
	 * @param string $mergeOperationId The operation's uuid.
	 *
	 * @return ObjectEntity The operation.
	 *
	 * @throws RuntimeException When no such operation exists.
	 */
	private function mergeOperation(string $mergeOperationId): ObjectEntity {
		$operationEntity = $this->store->findOperation(mergeOperationId: $mergeOperationId);
		if ($operationEntity === null) {
			throw new RuntimeException('Merge operation not found.');
		}

		return $operationEntity;

	}//end mergeOperation()

	/**
	 * Announce that a merge was reversed, naming its survivor and the objects merged into it.
	 *
	 * @param array<string, mixed> $operation        The operation's payload.
	 * @param string               $mergeOperationId The operation's uuid.
	 *
	 * @return void
	 */
	private function dispatchReversed(array $operation, string $mergeOperationId): void {
		$this->eventDispatcher->dispatchTyped(
			new ObjectsMergedEvent(
				survivorUuid: (string)($operation['mergedIntoUuid'] ?? ''),
				mergedFromUuids: (array)($operation['mergedFromUuids'] ?? []),
				mergeOperationId: $mergeOperationId,
				isReversal: true
			)
		);

	}//end dispatchReversed()

	/**
	 * The pre-merge snapshot of a merge operation that may still be reversed.
	 *
	 * @param array<string, mixed> $operation The `mergeOperation` row.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws RuntimeException When the reversal window has expired or there is nothing to restore.
	 */
	private function restorableSnapshot(array $operation): array {
		if ($this->isReversible(operation: $operation) === false) {
			throw new RuntimeException('Reversal window has expired.');
		}

		$snapshot = ($operation['preMergeSnapshot'] ?? []);
		if (is_array($snapshot) === false || empty($snapshot['objects']) === true) {
			throw new RuntimeException('Merge operation has no restorable snapshot.');
		}

		return $snapshot;
	}//end restorableSnapshot()

	/**
	 * Mark a merge operation reversed (when, by whom, no longer reversible) and persist it.
	 *
	 * @param ObjectEntity $entity     The `mergeOperation` object.
	 * @param string       $reversedBy Acting user uid.
	 *
	 * @return ObjectEntity The saved operation.
	 */
	private function markReversed(ObjectEntity $entity, string $reversedBy): ObjectEntity {
		$operation = $entity->getObject();
		$operation['reversedAt'] = (new DateTimeImmutable())->format(DATE_ATOM);
		$operation['reversedBy'] = $reversedBy;
		$operation['reversible'] = false;
		$entity->setObject($operation);

		return $this->store->saveOperation(operation: $entity);
	}//end markReversed()

	/**
	 * Determine whether a `mergeOperation` is still reversible: `reversible`
	 * is true, `reversedAt` is unset, and the elapsed time since `mergedAt`
	 * does not exceed `reversalWindowDays`.
	 *
	 * @param array<string, mixed> $operation The mergeOperation row.
	 * @param string|null $asOf As-of timestamp (null = now).
	 *
	 * @return bool True when reversible and within the window.
	 *
	 * @spec openspec/specs/mdm-merge/spec.md
	 */
	public function isReversible(array $operation, ?string $asOf = null): bool {
		if (($operation['reversible'] ?? false) !== true) {
			return false;
		}

		$mergedAt = (string)($operation['mergedAt'] ?? '');
		if (self::isReversed(operation: $operation) === true || $mergedAt === '') {
			return false;
		}

		return self::withinReversalWindow(
			operation: $operation,
			asOf: ($asOf ?? (new DateTimeImmutable())->format(DATE_ATOM))
		);
	}//end isReversible()

	/**
	 * Whether a mergeOperation row already carries a `reversedAt`.
	 *
	 * @param array<string, mixed> $operation The mergeOperation row.
	 *
	 * @return bool True when reversedAt is set and not empty.
	 */
	private static function isReversed(array $operation): bool {
		return ($operation['reversedAt'] ?? '') !== '' && ($operation['reversedAt'] ?? null) !== null;
	}//end isReversed()

	/**
	 * The reversal window in days: the row's `reversalWindowDays` when numeric, else the default.
	 *
	 * @param array<string, mixed> $config A mergeOperation row or an `x-openregister-merge` annotation.
	 *
	 * @return int The window in days.
	 *
	 * @spec openspec/specs/mdm-merge/spec.md
	 */
	public static function reversalWindowDaysOf(array $config): int {
		if (is_numeric($config['reversalWindowDays'] ?? null) === true) {
			return (int)$config['reversalWindowDays'];
		}

		return self::DEFAULT_REVERSAL_WINDOW_DAYS;
	}//end reversalWindowDaysOf()

	/**
	 * Whether `asOf` falls on or before the row's `mergedAt` plus its reversal window.
	 *
	 * @param array<string, mixed> $operation The mergeOperation row; its mergedAt is set.
	 * @param string               $asOf      The moment to judge.
	 *
	 * @return bool False also when a timestamp cannot be parsed.
	 */
	private static function withinReversalWindow(array $operation, string $asOf): bool {
		$windowDays = self::reversalWindowDaysOf(config: $operation);
		try {
			$merged   = new DateTimeImmutable((string)$operation['mergedAt']);
			$current  = new DateTimeImmutable($asOf);
			$deadline = $merged->add(new DateInterval('P' . $windowDays . 'D'));
		} catch (Exception $e) {
			return false;
		}

		return $current <= $deadline;
	}//end withinReversalWindow()

	/**
	 * Compute the reversal deadline from a merge timestamp using the
	 * annotation's `reversalWindowDays` (falling back to the service
	 * constant), returned as an ISO date string.
	 *
	 * @param string $mergedAt Merge timestamp.
	 * @param array<string, mixed> $config `x-openregister-merge` annotation.
	 *
	 * @return string Reversal deadline (ISO date), or empty on parse error.
	 *
	 * @spec openspec/specs/mdm-merge/spec.md
	 */
	public function reversalDeadline(string $mergedAt, array $config = []): string {
		$windowDays = self::reversalWindowDaysOf(config: $config);

		try {
			$merged = new DateTimeImmutable($mergedAt);
		} catch (Exception $e) {
			return '';
		}

		return $merged->add(new DateInterval('P' . $windowDays . 'D'))->format('Y-m-d');
	}//end reversalDeadline()

}//end class
