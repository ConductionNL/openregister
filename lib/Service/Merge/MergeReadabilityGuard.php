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

use OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCA\OpenRegister\Service\PropertyAccessRequest;
use OCA\OpenRegister\Service\SchemaProperty;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\MergeNotFullyReadableException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\WriteCause;

/**
 * Refuses a merge whose objects carry properties the caller may not read.
 *
 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.1
 */
class MergeReadabilityGuard {

	/**
	 * Wire collaborators.
	 *
	 * @param MergeUnreadableProperties $unreadable Collaborator.
	 * @param MergeRefusalAudit $audit Collaborator.
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.1
	 */
	public function __construct(
		private readonly MergeUnreadableProperties $unreadable,
		private readonly MergeRefusalAudit $audit,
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

		$unreadable = $this->unreadableInPair(pair: $pair, schema: $schema);
		if (count($unreadable) === 0) {
			return;
		}

		// Recorded on BOTH objects: a supervisor looking at either record has
		// to be able to see that somebody tried to merge it and was refused,
		// and an attempt recorded only on the loser is invisible from the one
		// that survived.
		$this->audit->auditAttemptedMerge(pair: $pair, properties: $unreadable);

		throw new MergeNotFullyReadableException(
			message: sprintf('This merge touches properties you may not read: %s.', implode(', ', $unreadable)),
			properties: $unreadable
		);
	}//end guardFullyReadable()

	/**
	 * The properties either object of the pair carries that the caller may not read, sorted and unique.
	 *
	 * @param MergePair $pair   The pair.
	 * @param Schema    $schema The schema both are read under.
	 *
	 * @return array<int, string> Property names, never values.
	 */
	private function unreadableInPair(MergePair $pair, Schema $schema): array {
		$unreadable = array_merge(
			$this->unreadable->unreadablePropertiesOf(object: $pair->fromObject, schema: $schema),
			$this->unreadable->unreadablePropertiesOf(object: $pair->intoObject, schema: $schema)
		);

		$unreadable = array_values(array_unique($unreadable));
		sort($unreadable, SORT_STRING);

		return $unreadable;
	}//end unreadableInPair()

}//end class
