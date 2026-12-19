<?php

/**
 * OpenRegister DecisionChangeNotifier
 *
 * Tells listeners an entity relation decision changed, and logs a failed decision write.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <dev@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCA\OpenRegister\Kernel\Contracts\EntityEvents\RecordEventsInterface;
use OCA\OpenRegister\Kernel\Contracts\RelationDecisionUpdate;
use Psr\Log\LoggerInterface;

/**
 * Dispatch of the decision-updated event and the failure log of a decision write.
 */
final class DecisionChangeNotifier {

	/**
	 * Constructor
	 *
	 * @param RecordEventsInterface $entityEvents Dispatches the decision-updated event
	 * @param LoggerInterface       $logger       The logger
	 *
	 * @return void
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
	 */
	public function notify(EntityRelation $relation, DecisionMetadataChange $change): void {
		try {
			$this->entityEvents->entityRelationDecisionUpdated(
				update: new RelationDecisionUpdate(relation: $relation, changedFields: $change->changedFields, actingUser: $change->actingUser)
			);
		} catch (\Throwable $dispatchError) {
			$message = '[EntityRelationMapper] Failed to dispatch EntityRelationDecisionUpdatedEvent';
			$this->logFailure(message: $message, change: $change, error: $dispatchError);
		}
	}//end notify()

	/**
	 * Log a failed decision-metadata write or dispatch with the relation and the changed keys.
	 *
	 * @param string                 $message The log message.
	 * @param DecisionMetadataChange $change  The change being stored.
	 * @param \Throwable             $error   The failure.
	 *
	 * @return void
	 */
	public function logFailure(string $message, DecisionMetadataChange $change, \Throwable $error): void {
		$this->logger->error(
			message: $message,
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'relation_id' => (int)$change->relation->getId(),
				'changedKeys' => array_keys($change->changedFields),
				'error' => $error->getMessage(),
			]
		);
	}//end logFailure()
}//end class
