<?php

/**
 * OpenRegister MergeReadabilityGuard
 *
 * Refuses a merge whose objects carry properties the caller may not read.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Merge
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Merge;

use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use Throwable;
use Psr\Log\LoggerInterface;

/**
 * Records a refused merge attempt on both objects' audit trails.
 *
 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.1
 */
class MergeRefusalAudit {

	/**
	 * Audit action recorded when a merge is refused.
	 *
	 * @var string
	 */
	public const ACTION = 'merge.refused';

	/**
	 * Wire collaborators.
	 *
	 * @param AuditTrailMapperInterface $auditTrailMapper Collaborator.
	 * @param LoggerInterface $logger Collaborator.
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.1
	 */
	public function __construct(
		private readonly AuditTrailMapperInterface $auditTrailMapper,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Record a refused merge on both objects' audit trails.
	 *
	 * Best-effort: the merge is refused either way, and an audit writer that
	 * is briefly unavailable must not turn a clean refusal into a 500.
	 *
	 * @param MergePair          $pair       The object that would have been merged away and the one that would have survived.
	 * @param array<int, string> $properties The properties that caused the refusal.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mdm-merge/spec.md#requirement-a-merge-is-refused-when-the-merger-cannot-read-everything-being-merged-req-dmd-002
	 */
	public function auditAttemptedMerge(MergePair $pair, array $properties): void {
		$context = [
			'from' => (string)$pair->fromObject->getUuid(),
			'into' => (string)$pair->intoObject->getUuid(),
			'refusedProperties' => $properties,
		];

		foreach ([$pair->fromObject, $pair->intoObject] as $subject) {
			$this->auditRefusalOn(subject: $subject, context: $context);
		}
	}//end auditAttemptedMerge()

	/**
	 * Record the refused merge on one object; a failing audit is logged, never thrown.
	 *
	 * @param ObjectEntity         $subject The object.
	 * @param array<string, mixed> $context Both uuids and the refused properties.
	 *
	 * @return void
	 */
	private function auditRefusalOn(ObjectEntity $subject, array $context): void {
		try {
			$this->auditTrailMapper->recordObjectEvent(
				event: new ObjectAuditEvent(
					object: $subject,
					action: self::ACTION,
					context: $context
				)
			);
		} catch (Throwable $e) {
			$this->logger->warning('[MergeService] attempted-merge audit failed: ' . $e->getMessage());
		}
	}//end auditRefusalOn()
}//end class
