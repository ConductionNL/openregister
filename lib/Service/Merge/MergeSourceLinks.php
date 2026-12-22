<?php

/**
 * OpenRegister MergeSourceLinks
 *
 * Snapshots and relinks the source-record links of the merged-away object.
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

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * Snapshots and relinks the source-record links of the merged-away object.
 *
 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.1
 */
class MergeSourceLinks {

	/**
	 * Wire collaborators.
	 *
	 * @param MergeSchemaConfig $schemaConfig Collaborator.
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.1
	 */
	public function __construct(
		private readonly MergeSchemaConfig $schemaConfig,
	) {
	}//end __construct()

	/**
	 * Build the pre-merge snapshot for both objects (pure — no I/O beyond the
	 * data already resolved on the passed-in entities): golden record,
	 * provenance, status, and the losing object's linked source-record owner.
	 *
	 * @param ObjectEntity $from The object being merged away.
	 * @param ObjectEntity $into The surviving object.
	 *
	 * @return array<string, mixed> The snapshot.
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.1
	 */
	public function buildSnapshot(ObjectEntity $from, ObjectEntity $into): array {
		$fromUuid = (string)$from->getUuid();
		$intoUuid = (string)$into->getUuid();

		$objects = [];
		foreach ([$fromUuid => $from, $intoUuid => $into] as $uuid => $entity) {
			$data = $entity->getObject();
			$objects[$uuid] = $data;
		}

		return ['objects' => $objects, 'sourceLinks' => $this->snapshotSourceLinks(from: $from)];
	}//end buildSnapshot()

	/**
	 * The losing object's source links for the snapshot; none when its schema has no source-link field.
	 *
	 * @param ObjectEntity $from The object being merged away.
	 *
	 * @return array<int|string, mixed> The source links.
	 */
	private function snapshotSourceLinks(ObjectEntity $from): array {
		$config          = $this->schemaConfig->getMergeConfig(schema: $this->schemaConfig->loadSchema(object: $from));
		$sourceLinkField = (string)($config['sourceLinkField'] ?? '');
		if ($sourceLinkField === '') {
			return [];
		}

		return $this->sourceLinksOf(from: $from, sourceLinkField: $sourceLinkField);
	}//end snapshotSourceLinks()

	/**
	 * Map each source record the losing object links in `sourceLinkField` to that object's uuid.
	 *
	 * @param ObjectEntity $from            The object being merged away.
	 * @param string       $sourceLinkField The field holding its linked source records.
	 *
	 * @return array<string, string> Source uuid to the losing object's uuid.
	 */
	private function sourceLinksOf(ObjectEntity $from, string $sourceLinkField): array {
		$raw = ($from->getObject()[$sourceLinkField] ?? []);
		if (is_array($raw) === false) {
			return [];
		}

		$fromUuid    = (string)$from->getUuid();
		$sourceLinks = [];
		foreach ($raw as $entry) {
			$sourceUuid = $this->sourceUuidOf(entry: $entry);
			if ($sourceUuid !== '') {
				$sourceLinks[$sourceUuid] = $fromUuid;
			}
		}

		return $sourceLinks;
	}//end sourceLinksOf()

	/**
	 * Relink the losing object's source records onto the survivor's
	 * `sourceLinkField`, returning the updated survivor payload + count.
	 *
	 * Both payloads are read as loaded; the field holding the linked source
	 * records is the merge annotation's `sourceLinkField`.
	 *
	 * @param MergePair $pair Both objects and the `x-openregister-merge` annotation.
	 *
	 * @return array{intoData: array<string, mixed>, count: int}
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.3
	 */
	public function relinkSourceRecords(MergePair $pair): array {
		$intoData        = $pair->intoObject->getObject();
		$sourceLinkField = (string)($pair->config['sourceLinkField'] ?? '');
		$fromSources     = $this->loserSourceLinks(pair: $pair, sourceLinkField: $sourceLinkField);
		if ($fromSources === null) {
			return ['intoData' => $intoData, 'count' => 0];
		}

		$intoSources = ($intoData[$sourceLinkField] ?? []);
		if (is_array($intoSources) === false) {
			$intoSources = [];
		}

		$merged = array_values(array_unique(array_merge($intoSources, $fromSources), SORT_REGULAR));
		$intoData[$sourceLinkField] = $merged;

		return ['intoData' => $intoData, 'count' => count($fromSources)];
	}//end relinkSourceRecords()

	/**
	 * The losing object's source links, or null when there is no source-link field or it holds no list.
	 *
	 * @param MergePair $pair            The pair.
	 * @param string    $sourceLinkField The merge config's source-link field.
	 *
	 * @return array<int|string, mixed>|null The links.
	 */
	private function loserSourceLinks(MergePair $pair, string $sourceLinkField): ?array {
		if ($sourceLinkField === '') {
			return null;
		}

		$fromSources = ($pair->fromObject->getObject()[$sourceLinkField] ?? []);
		if (is_array($fromSources) === false) {
			return null;
		}

		return $fromSources;
	}//end loserSourceLinks()

	/**
	 * Resolve a source-record entry's own uuid (for the snapshot's
	 * `sourceLinks` map), from either an embedded record or a plain
	 * uuid/id reference string.
	 *
	 * @param mixed $entry Source-record entry.
	 *
	 * @return string Resolved uuid, or empty when unresolvable.
	 */
	private function sourceUuidOf($entry): string {
		if (is_string($entry) === true) {
			return $entry;
		}

		if (is_array($entry) === true) {
			return (string)($entry['id'] ?? ($entry['uuid'] ?? ''));
		}

		return '';
	}//end sourceUuidOf()
}//end class
