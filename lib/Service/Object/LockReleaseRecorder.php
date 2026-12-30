<?php

/**
 * Lock Release Recorder
 *
 * Records what a lock release leaves behind: the run bookkeeping, the break
 * event and the unlock audit row.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\AuditTrail\AuditedChange;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditEntry;
use Psr\Log\LoggerInterface;

/**
 * Records a released lock: forgets the displaced run, writes the break event
 * when an administrator broke the lock, then writes the unlock audit row and log.
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
final class LockReleaseRecorder {
	/**
	 * Constructor.
	 *
	 * @param LockStores      $stores The stores the lock state is written through.
	 * @param LoggerInterface $logger PSR-3 logger.
	 */
	public function __construct(
		private readonly LockStores $stores,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Record one release, in this order: run bookkeeping, break event, unlock row.
	 *
	 * @param ObjectEntity $before    The object before the release.
	 * @param ObjectEntity $after     The released object.
	 * @param array        $displaced The holder and run the release displaced.
	 * @param bool         $isBreak   Whether an administrator broke the lock.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Mirrors the unlock request's break flag.
	 */
	public function record(ObjectEntity $before, ObjectEntity $after, array $displaced, bool $isBreak): void {
		if ($displaced['displacedRun'] !== null) {
			$this->stores->runLocks?->forget(runUuid: $displaced['displacedRun'], objectUuid: (string) $after->getUuid());
		}

		if ($isBreak === true) {
			$entry = new ObjectAuditEntry(object: $after, action: 'lock.broken', context: $displaced);
			$this->stores->auditTrailMapper->writeObjectEvent(entry: $entry);
		}

		$this->stores->auditTrailMapper->recordChange(change: new AuditedChange(old: $before, new: $after, action: 'unlock'));
		$this->logger->info(
			message: '[LockHandler] Object unlocked successfully',
			context: ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $after->getUuid()]
		);
	}//end record()
}//end class
