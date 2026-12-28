<?php

/**
 * OpenRegister EntityRelationDecisionNotices
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCA\OpenRegister\Kernel\Contracts\EntityEvents\RecordEventsInterface;
use OCA\OpenRegister\Kernel\Contracts\RelationDecisionUpdate;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * What a decision-metadata write tells the outside: the event for listeners, and
 * the log line when the write or the dispatch fails.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
final class EntityRelationDecisionNotices {
	/**
	 * Constructor.
	 *
	 * @param RecordEventsInterface $entityEvents Announces the decision-metadata write to listeners.
	 * @param LoggerInterface       $logger       Structured log sink.
	 */
	public function __construct(
		private readonly RecordEventsInterface $entityEvents,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Tell listeners a relation's decision metadata changed.
	 *
	 * Downstream apps subscribe here (DocuDesk's publication-clearance-via-
	 * anonymise change creates a publicationConsent record whenever
	 * skipAnonymization flips false to true, so the 28-day Woo clock starts at
	 * decision time). A dispatch or listener failure MUST NOT roll back the
	 * persisted change: it is logged and the write stands, same contract as audit.
	 *
	 * @param EntityRelation         $relation The stored relation.
	 * @param DecisionMetadataChange $change   The change that was stored.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function announce(EntityRelation $relation, DecisionMetadataChange $change): void {
		try {
			$this->entityEvents->entityRelationDecisionUpdated(
				update: new RelationDecisionUpdate(relation: $relation, changedFields: $change->changedFields, actingUser: $change->actingUser)
			);
		} catch (Throwable $dispatchError) {
			$message = '[EntityRelationMapper] Failed to dispatch EntityRelationDecisionUpdatedEvent';
			$this->logger->error(message: $message, context: self::failureContext(change: $change, error: $dispatchError));
		}
	}//end announce()

	/**
	 * Log a decision-metadata write that failed and was rolled back.
	 *
	 * @param DecisionMetadataChange $change The change being stored.
	 * @param Throwable              $error  The failure.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function writeFailed(DecisionMetadataChange $change, Throwable $error): void {
		$message = '[EntityRelationMapper] Transactional decision-metadata write failed, rolled back';
		$this->logger->error(message: $message, context: self::failureContext(change: $change, error: $error));
	}//end writeFailed()

	/**
	 * The log context of a failure: the relation, the changed keys and the error message.
	 *
	 * @param DecisionMetadataChange $change The change being stored.
	 * @param Throwable              $error  The failure.
	 *
	 * @return array<string, mixed> The log context.
	 */
	private static function failureContext(DecisionMetadataChange $change, Throwable $error): array {
		return [
			'file' => __FILE__,
			'line' => __LINE__,
			'relation_id' => (int)$change->relation->getId(),
			'changedKeys' => array_keys($change->changedFields),
			'error' => $error->getMessage(),
		];
	}//end failureContext()
}//end class
