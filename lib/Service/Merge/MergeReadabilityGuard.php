<?php

/**
 * OpenRegister MergeReadabilityGuard
 *
 * Refuses a merge that would touch a property the caller may not read:
 * MergeUnreadableProperties lists them, the attempt is audited on both
 * objects and MergeNotFullyReadableException is thrown. A schema without
 * property-level authorization is not checked.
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

use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\MergeNotFullyReadableException;
use OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The full-readability check before a merge preview or execution.
 *
 * @spec openspec/specs/mdm-merge/spec.md
 */
final class MergeReadabilityGuard {

	/**
	 * Wire collaborators.
	 *
	 * @param MergeUnreadableProperties $unreadable       Lists the properties of a pair the caller may not read.
	 * @param AuditTrailMapperInterface $auditTrailMapper Audit writer for a refused merge attempt.
	 * @param LoggerInterface           $logger           PSR logger.
	 */
	public function __construct(
		private readonly MergeUnreadableProperties $unreadable,
		private readonly AuditTrailMapperInterface $auditTrailMapper,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Refuse a merge whose objects carry properties the caller may not read.
	 *
	 * THE FAILURE THIS CLOSES IS SILENT. `loadReadable()` reads through the
	 * rendering path, and rendering STRIPS properties field-level security says
	 * the caller may not read. So before this guard a handler without the
	 * medical domain could merge two client records and the medical field
	 * simply was not in the payload the merge worked from: no error, no
	 * warning, and a domain quietly decided by somebody who could not see it.
	 *
	 * The check therefore reads the objects UNRENDERED — row-level RBAC still
	 * applies, so an object the caller cannot open at all is still refused
	 * upstream — and compares what they actually carry against what the caller
	 * may read. The refusal names the properties and never their values.
	 *
	 * @param MergePair $pair The object that would be merged away, the one that
	 *                        would survive, and the schema both are read under.
	 *
	 * @return void
	 *
	 * @throws MergeNotFullyReadableException When either object carries an unreadable property.
	 *
	 * @spec openspec/specs/mdm-merge/spec.md#requirement-a-merge-is-refused-when-the-merger-cannot-read-everything-being-merged-req-dmd-002
	 */
	public function guardFullyReadable(MergePair $pair): void {
		$schema = $pair->schema;
		if ($schema === null || (new PropertyAuthorization())->hasAny(properties: $schema->getProperties()) === false) {
			return;
		}

		$unreadable = $this->unreadable->unreadableInPair(pair: $pair, schema: $schema);
		if (count($unreadable) === 0) {
			return;
		}

		// Recorded on BOTH objects: a supervisor looking at either record has
		// to be able to see that somebody tried to merge it and was refused,
		// and an attempt recorded only on the loser is invisible from the one
		// that survived.
		$this->auditAttemptedMerge(pair: $pair, properties: $unreadable);

		throw new MergeNotFullyReadableException(
			message: sprintf('This merge touches properties you may not read: %s.', implode(', ', $unreadable)),
			properties: $unreadable
		);
	}//end guardFullyReadable()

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
	private function auditAttemptedMerge(MergePair $pair, array $properties): void {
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
					action: MergeService::MERGE_REFUSED_ACTION,
					context: $context
				)
			);
		} catch (Throwable $e) {
			$this->logger->warning('[MergeService] attempted-merge audit failed: ' . $e->getMessage());
		}
	}//end auditRefusalOn()
}//end class
