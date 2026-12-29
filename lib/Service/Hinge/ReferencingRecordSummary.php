<?php

/**
 * ReferencingRecordSummary — how one referencing record is shown in the reverse view.
 *
 * Split out of {@see ReferencedByService} so the service keeps finding and
 * paging the referencing tables, and this class keeps the summary of each
 * record: its id, title, last update and the status its schema's
 * `x-openregister-lifecycle` field gives.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Hinge
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 *
 * @spec openspec/specs/linked-entity-types/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Hinge;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;

/**
 * Summarises the records that reference a hinge object.
 *
 * @spec openspec/specs/linked-entity-types/spec.md
 */
class ReferencingRecordSummary {

	/**
	 * Summarise the referencing records of a group, with the status its schema's lifecycle field gives.
	 *
	 * @param Schema         $schema  The group's schema.
	 * @param ObjectEntity[] $records The referencing records.
	 *
	 * @return array<int, array> The summaries, in order.
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	public function summarisedRecords(Schema $schema, array $records): array {
		$statusField = $this->resolveStatusField(schema: $schema);
		$results     = [];
		foreach ($records as $record) {
			$results[] = $this->summarise(record: $record, statusField: $statusField);
		}

		return $results;
	}//end summarisedRecords()

	/**
	 * Summarise one referencing record: what it is, where it stands, when it moved.
	 *
	 * @param ObjectEntity $record      The referencing record.
	 * @param string|null  $statusField The schema's declared lifecycle field, when it has one.
	 *
	 * @return array{id: string, title: string|null, status: string|null, updated: string|null}
	 *                                                                                         The summary.
	 */
	private function summarise(ObjectEntity $record, ?string $statusField): array {
		$status = null;
		if ($statusField !== null) {
			$status = $this->statusOf(record: $record, statusField: $statusField);
		}

		return [
			'id' => (string)$record->getUuid(),
			'title' => $record->getName(),
			'status' => $status,
			'updated' => $this->updatedOf(record: $record),
		];
	}//end summarise()

	/**
	 * When a record last moved, as an ISO 8601 timestamp.
	 *
	 * @param ObjectEntity $record The referencing record.
	 *
	 * @return string|null The timestamp, or null when the record has none.
	 */
	private function updatedOf(ObjectEntity $record): ?string {
		$updated = $record->getUpdated();
		if ($updated === null) {
			return null;
		}

		return $updated->format(\DateTimeInterface::ATOM);
	}//end updatedOf()

	/**
	 * The lifecycle status a record holds in its schema's status field.
	 *
	 * @param ObjectEntity $record      The referencing record.
	 * @param string       $statusField The schema's declared lifecycle field.
	 *
	 * @return string|null The status, or null when the record holds no scalar there.
	 */
	private function statusOf(ObjectEntity $record, string $statusField): ?string {
		$data = $record->getObject();
		if (is_scalar(($data[$statusField] ?? null)) === true) {
			return (string)$data[$statusField];
		}

		return null;
	}//end statusOf()

	/**
	 * The property a schema keeps its status in, from its lifecycle annotation.
	 *
	 * @param Schema $schema The referencing record's schema.
	 *
	 * @return string|null The status property name, or null when the schema declares none.
	 */
	private function resolveStatusField(Schema $schema): ?string {
		$annotation = (($schema->getConfiguration() ?? [])['x-openregister-lifecycle'] ?? null);
		if (is_array($annotation) === false) {
			return null;
		}

		$field = ($annotation['field'] ?? ($annotation['property'] ?? null));
		if (is_string($field) === false || $field === '') {
			return null;
		}

		return $field;
	}//end resolveStatusField()
}//end class
