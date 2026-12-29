<?php

/**
 * OpenRegister LinkedRetentionConflictFinder
 *
 * The linked records that make destroying a destruction list's entries a conflict.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

use OCA\OpenRegister\Db\MagicMapper\RelationBatchLookup;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use Throwable;

/**
 * Compares each entry of a destruction list with the records linked to it.
 *
 * Outgoing links are the entry's own `relations`, read in one batch. Incoming
 * links come from one batched relation query per referencing schema for the
 * whole list, never one per entry. At most 50 links each way are examined per
 * entry; an entry with more is marked truncated. A linked record on the same
 * list is not a conflict: it goes with the entry. Lookups run without RBAC and
 * multitenancy, as the retention pass does.
 *
 * @spec openspec/changes/retention-linked-destruction-conflict/specs/archival-destruction-workflow/spec.md#requirement-a-destruction-list-names-the-linked-records-its-entries-clash-with
 */
class LinkedRetentionConflictFinder {

	/**
	 * Links examined per entry and direction.
	 *
	 * @var int
	 */
	public const MAX_LINKS = 50;

	public const KEPT_PERMANENTLY = 'linked-kept-permanently';

	public const KEPT_LONGER = 'linked-kept-longer';

	public const DATE_UNKNOWN = 'linked-date-unknown';

	public const ON_HOLD = 'linked-on-hold';

	public const DERIVES_DATE = 'linked-derives-date-from-this';

	/**
	 * Archive configurations by schema id, read once per call.
	 *
	 * @var array<array-key, array<string, mixed>>
	 */
	private array $archives = [];

	/**
	 * Constructor.
	 *
	 * @param ObjectReaderInterface       $objects    Reads linked records, outgoing in one batch, incoming per schema.
	 * @param SchemaMapperInterface       $schemas    Reads a linked record's archive configuration.
	 * @param LegalHoldService            $holds      Says whether a retention block carries an active hold.
	 * @param ArchiveActionDateCalculator $dates      Says which derivation methods follow a relation.
	 */
	public function __construct(
		private readonly ObjectReaderInterface $objects,
		private readonly SchemaMapperInterface $schemas,
		private readonly LegalHoldService $holds,
		private readonly ArchiveActionDateCalculator $dates,
	) {
	}//end __construct()

	/**
	 * The conflicts of every entry on a list.
	 *
	 * @param array<int, ObjectEntity>      $entries     The records on the list.
	 * @param array<int, ReferencingSchema> $referencing The schemas whose records can point at them.
	 *
	 * @return array<string, array{conflicts: array<int, array<string, mixed>>, truncated: bool}> By entry uuid.
	 *
	 * @spec openspec/changes/retention-linked-destruction-conflict/specs/archival-destruction-workflow/spec.md#requirement-a-destruction-list-names-the-linked-records-its-entries-clash-with
	 */
	public function forList(array $entries, array $referencing): array {
		$this->archives = [];
		$onList = array_fill_keys(array_map(static fn (ObjectEntity $entry): string => (string) $entry->getUuid(), $entries), true);
		$incoming = $this->incomingLinks(uuids: array_keys($onList), referencing: $referencing);

		$result = [];
		foreach ($entries as $entry) {
			$uuid = (string) $entry->getUuid();
			$offList = [
				'incoming' => $this->offList(links: ($incoming[$uuid] ?? []), onList: $onList),
				'outgoing' => $this->outgoingOff(entry: $entry, onList: $onList),
			];
			$result[$uuid] = $this->entryConflicts(entry: $entry, offList: $offList);
		}

		return $result;
	}//end forList()

	/**
	 * One entry's conflicts with the records off the list that it links to or that link to it.
	 *
	 * @param ObjectEntity $entry   The record on the list.
	 * @param array{incoming: array<int, ObjectEntity>, outgoing: array<int, string>} $offList The linked records off the list.
	 *
	 * @return array{conflicts: array<int, array<string, mixed>>, truncated: bool}
	 *
	 * @spec openspec/changes/retention-linked-destruction-conflict/specs/archival-destruction-workflow/spec.md#requirement-a-destruction-list-names-the-linked-records-its-entries-clash-with
	 */
	private function entryConflicts(ObjectEntity $entry, array $offList): array {
		$incoming = $offList['incoming'];
		$outgoing = $offList['outgoing'];

		return [
			'conflicts' => array_merge(
				$this->conflictsOf(entry: $entry, links: ['direction' => 'incoming', 'records' => array_slice($incoming, 0, self::MAX_LINKS)]),
				$this->conflictsOf(
					entry: $entry,
					links: ['direction' => 'outgoing', 'records' => $this->loaded(uuids: array_slice($outgoing, 0, self::MAX_LINKS))]
				)
			),
			'truncated' => (count($incoming) > self::MAX_LINKS || count($outgoing) > self::MAX_LINKS),
		];
	}//end entryConflicts()

	/**
	 * The uuids an entry points at that are not on the list themselves.
	 *
	 * @param ObjectEntity       $entry  The record on the list.
	 * @param array<string, true> $onList The uuids on the list, as keys.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/retention-linked-destruction-conflict/specs/archival-destruction-workflow/spec.md#requirement-a-destruction-list-names-the-linked-records-its-entries-clash-with
	 */
	private function outgoingOff(ObjectEntity $entry, array $onList): array {
		return array_values(array_filter($this->relationUuids(object: $entry), static fn (string $target): bool => isset($onList[$target]) === false));
	}//end outgoingOff()

	/**
	 * The records pointing at any entry, grouped by the entry they point at; one query per referencing schema.
	 *
	 * @param array<int, string>            $uuids       The entries' uuids.
	 * @param array<int, ReferencingSchema> $referencing The schemas whose records can point at them.
	 *
	 * @return array<string, array<int, ObjectEntity>>
	 */
	private function incomingLinks(array $uuids, array $referencing): array {
		$byEntry = [];
		if ($uuids === []) {
			return $byEntry;
		}

		foreach ($referencing as $source) {
			foreach ($this->linksFrom(source: $source, uuids: $uuids) as $target => $links) {
				$byEntry[$target] = array_replace(($byEntry[$target] ?? []), $links);
			}
		}

		return $this->withFullRecords(byEntry: $byEntry, onList: $uuids);
	}//end incomingLinks()

	/**
	 * The records of one referencing schema that point at any entry, grouped by the entry and keyed by their uuid.
	 *
	 * Records the schema's archive configuration on the way, for the conflict checks.
	 *
	 * @param ReferencingSchema  $source The schema whose records can point at the entries.
	 * @param array<int, string> $uuids  The entries' uuids.
	 *
	 * @return array<string, array<string, ObjectEntity>>
	 *
	 * @spec openspec/changes/retention-linked-destruction-conflict/specs/archival-destruction-workflow/spec.md#requirement-a-destruction-list-names-the-linked-records-its-entries-clash-with
	 */
	private function linksFrom(ReferencingSchema $source, array $uuids): array {
		$byEntry = [];
		$found   = $this->objects->findByRelationBatchIn(
			ref: new RegisterSchemaRef(register: $source->registerId, schema: (int) $source->schema->getId()),
			lookup: new RelationBatchLookup(uuids: $uuids, fieldName: $source->fieldName, additionalFieldNames: $source->additionalFieldNames)
		);
		foreach ($found as $linked) {
			$this->archives[(string) $source->schema->getId()] = $source->schema->getArchive();
			foreach (array_intersect($uuids, $this->pointedAt(linked: $linked, source: $source)) as $target) {
				$byEntry[$target][(string) $linked->getUuid()] = $linked;
			}
		}

		return $byEntry;
	}//end linksFrom()

	/**
	 * The incoming links with each record read in full, in one batch.
	 *
	 * The row the relation query hands back is not the whole record: on a
	 * magic table it comes without the retention block, and a link judged on
	 * an empty retention reads as `linked-date-unknown` when it is in fact
	 * kept permanently. The outgoing side already reads its links through
	 * findMultiple(); the incoming side does the same, and keeps the row it
	 * has for a record the batch does not return.
	 *
	 * @param array<string, array<string, ObjectEntity>> $byEntry The links, by entry uuid and then by link uuid.
	 * @param array<int, string>                         $onList  The entries' uuids: links on the list are not read again.
	 *
	 * @return array<string, array<int, ObjectEntity>>
	 *
	 * @spec openspec/changes/retention-linked-destruction-conflict/specs/archival-destruction-workflow/spec.md#requirement-a-destruction-list-names-the-linked-records-its-entries-clash-with
	 */
	private function withFullRecords(array $byEntry, array $onList): array {
		// A link on the list itself is dropped afterwards; it needs no read.
		$uuids = array_diff_key($this->linkUuids(byEntry: $byEntry), array_fill_keys($onList, true));
		$full  = $this->byUuid(records: $this->loaded(uuids: array_keys($uuids)));

		$result = [];
		foreach ($byEntry as $target => $links) {
			foreach ($links as $uuid => $row) {
				$result[$target][] = ($full[(string) $uuid] ?? $row);
			}
		}

		return $result;
	}//end withFullRecords()

	/**
	 * The uuids of every link, as keys.
	 *
	 * @param array<string, array<string, ObjectEntity>> $byEntry The links, by entry uuid and then by link uuid.
	 *
	 * @return array<string, bool>
	 */
	private function linkUuids(array $byEntry): array {
		$uuids = [];
		foreach ($byEntry as $links) {
			foreach (array_keys($links) as $uuid) {
				$uuids[(string) $uuid] = true;
			}
		}

		return $uuids;
	}//end linkUuids()

	/**
	 * Records keyed by their uuid.
	 *
	 * @param array<int, ObjectEntity> $records The records.
	 *
	 * @return array<string, ObjectEntity>
	 */
	private function byUuid(array $records): array {
		$full = [];
		foreach ($records as $record) {
			$full[(string) $record->getUuid()] = $record;
		}

		return $full;
	}//end byUuid()

	/**
	 * The records with the given uuids, in one batch.
	 *
	 * @param array<int, string> $uuids The uuids.
	 *
	 * @return array<int, ObjectEntity>
	 */
	private function loaded(array $uuids): array {
		if ($uuids === []) {
			return [];
		}

		// Every stored column: the plain batch fills only the name, register,
		// schema and data, and a conflict is decided on the retention block.
		return $this->objects->findStoredAcrossAllMagicTables(uuids: $uuids);
	}//end loaded()

	/**
	 * The links that are not themselves on the list.
	 *
	 * @param array<int, ObjectEntity> $links  The links.
	 * @param array<string, bool>      $onList The uuids on the list.
	 *
	 * @return array<int, ObjectEntity>
	 */
	private function offList(array $links, array $onList): array {
		return array_values(
			array_filter(
				$links,
				static fn (ObjectEntity $link): bool => isset($onList[(string) $link->getUuid()]) === false
			)
		);
	}//end offList()

	/**
	 * The conflicts between an entry and its links in one direction.
	 *
	 * @param ObjectEntity                                                  $entry The entry.
	 * @param array{direction: string, records: array<int, ObjectEntity>} $links The direction (`incoming` or `outgoing`)
	 *                                                                           and the links, at most the cap.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function conflictsOf(ObjectEntity $entry, array $links): array {
		$conflicts = [];
		$direction = $links['direction'];
		foreach ($links['records'] as $linked) {
			$kind = $this->kindOf(entry: $entry, linked: $linked);
			if ($kind === null) {
				continue;
			}

			$conflicts[] = ['kind' => $kind, 'direction' => $direction] + self::linkFacts(linked: $linked);
		}

		return $conflicts;
	}//end conflictsOf()

	/**
	 * What a conflict row says about the linked record itself.
	 *
	 * @param ObjectEntity $linked The linked record.
	 *
	 * @return array<string, mixed> Its uuid, title, schema, archive nomination and archive date.
	 */
	private static function linkFacts(ObjectEntity $linked): array {
		$retention = ($linked->getRetention() ?? []);
		return [
			'uuid' => (string) $linked->getUuid(),
			'title' => $linked->getName(),
			'schema' => $linked->getSchema(),
			'archiefnominatie' => ($retention['archiefnominatie'] ?? null),
			'archiefactiedatum' => ($retention['archiefactiedatum'] ?? null),
		];
	}//end linkFacts()

	/**
	 * Which conflict a linked record is, if any; the most binding one wins.
	 *
	 * @param ObjectEntity $entry  The entry to be destroyed; its archive date is compared with the link's.
	 * @param ObjectEntity $linked The linked record.
	 *
	 * @return string|null The kind, or null when the link is no conflict.
	 */
	private function kindOf(ObjectEntity $entry, ObjectEntity $linked): ?string {
		$retention = ($linked->getRetention() ?? []);
		$kind      = $this->retentionKind(retention: $retention);
		if ($kind !== null) {
			return $kind;
		}

		if ($this->derivesDateFrom(linked: $linked, entry: $entry) === true) {
			return self::DERIVES_DATE;
		}

		return $this->dateKind(
			linkedDate: ($retention['archiefactiedatum'] ?? null),
			entryDate: (($entry->getRetention() ?? [])['archiefactiedatum'] ?? null)
		);
	}//end kindOf()

	/**
	 * The conflict a linked record's own retention makes: under an active hold, or kept permanently.
	 *
	 * @param array<string, mixed> $retention The linked record's retention.
	 *
	 * @return string|null The kind, or null when its retention alone is no conflict.
	 */
	private function retentionKind(array $retention): ?string {
		if ($this->holds->hasActiveHoldFromRetention($retention) === true) {
			return self::ON_HOLD;
		}

		if (($retention['archiefnominatie'] ?? null) === 'bewaren') {
			return self::KEPT_PERMANENTLY;
		}

		return null;
	}//end retentionKind()

	/**
	 * Which conflict the archive dates make: the link's date is unknown, or later than the entry's.
	 *
	 * @param mixed $linkedDate The linked record's archive date.
	 * @param mixed $entryDate  The entry's archive date.
	 *
	 * @return string|null The kind, or null when the dates are no conflict.
	 */
	private function dateKind(mixed $linkedDate, mixed $entryDate): ?string {
		if (is_string($linkedDate) === false || $linkedDate === '') {
			return self::DATE_UNKNOWN;
		}

		if ($this->outlives(linkedDate: $linkedDate, entryDate: $entryDate) === true) {
			return self::KEPT_LONGER;
		}

		return null;
	}//end dateKind()

	/**
	 * Whether the linked record's archive date lies after the entry's known one.
	 *
	 * @param string $linkedDate The linked record's archive date.
	 * @param mixed  $entryDate  The entry's archive date.
	 *
	 * @return bool
	 */
	private function outlives(string $linkedDate, mixed $entryDate): bool {
		return is_string($entryDate) === true && $entryDate !== '' && strtotime($linkedDate) > strtotime($entryDate);
	}//end outlives()

	/**
	 * Whether a linked record's schema derives its date through a relation that points at the entry.
	 *
	 * @param ObjectEntity $linked The linked record.
	 * @param ObjectEntity $entry  The entry.
	 *
	 * @return bool
	 */
	private function derivesDateFrom(ObjectEntity $linked, ObjectEntity $entry): bool {
		$archive = $this->archiveOf(schemaId: (string) $linked->getSchema());
		if ($this->usesRelationMethod(archive: $archive) === false) {
			return false;
		}

		$relation = $this->sourceRelationOf(archive: $archive);
		if ($relation === null) {
			return false;
		}

		$value = ($linked->getObject()[$relation] ?? null);
		$pointed = array_map('strval', (array) $value);

		return in_array((string) $entry->getUuid(), $pointed, true);
	}//end derivesDateFrom()

	/**
	 * Whether an archive configuration derives its date through a relation.
	 *
	 * @param array<string, mixed> $archive The archive configuration.
	 *
	 * @return bool
	 */
	private function usesRelationMethod(array $archive): bool {
		$method = ($archive['afleidingswijze'] ?? null);

		return is_string($method) === true && $this->dates->isRelationMethod(afleidingswijze: $method) === true;
	}//end usesRelationMethod()

	/**
	 * The property an archive configuration derives its date from, or null when it names none.
	 *
	 * @param array<string, mixed> $archive The archive configuration.
	 *
	 * @return string|null
	 */
	private function sourceRelationOf(array $archive): ?string {
		$relation = ($archive['sourceRelation'] ?? null);
		if (is_string($relation) === false || $relation === '') {
			return null;
		}

		return $relation;
	}//end sourceRelationOf()

	/**
	 * A schema's archive configuration, read once per call; empty when it cannot be read.
	 *
	 * @param string $schemaId The schema id.
	 *
	 * @return array<string, mixed>
	 */
	private function archiveOf(string $schemaId): array {
		if ($schemaId === '') {
			return [];
		}

		if (array_key_exists($schemaId, $this->archives) === false) {
			try {
				$this->archives[$schemaId] = $this->schemas->find($schemaId, [], false, false)->getArchive();
			} catch (Throwable $e) {
				$this->archives[$schemaId] = [];
			}
		}

		return $this->archives[$schemaId];
	}//end archiveOf()

	/**
	 * The uuids a record found for a referencing schema points at.
	 *
	 * The batched query selects the record BY the referencing fields, and the
	 * record it hands back does not always carry its relations column (a
	 * magic-table row hydrated by that query comes back with it empty), so the
	 * values of those same fields are read as well as the relations. Without
	 * them a decision found because its `zaak` names the case was then matched
	 * to no entry, and the list showed no conflict.
	 *
	 * @param ObjectEntity      $linked The record the query returned.
	 * @param ReferencingSchema $source The schema and the fields it was found through.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/retention-linked-destruction-conflict/specs/archival-destruction-workflow/spec.md#requirement-a-destruction-list-names-the-linked-records-its-entries-clash-with
	 */
	private function pointedAt(ObjectEntity $linked, ReferencingSchema $source): array {
		$uuids = array_fill_keys($this->relationUuids(object: $linked), true);
		$data  = $linked->getObject();
		foreach ([$source->fieldName, ...$source->additionalFieldNames] as $field) {
			foreach ((array) ($data[$field] ?? []) as $value) {
				$uuid = $this->referencedUuid(value: $value);
				if ($uuid !== null) {
					$uuids[$uuid] = true;
				}
			}
		}

		return array_keys($uuids);
	}//end pointedAt()

	/**
	 * The uuid one field value references: the value itself, or the `uuid` or `id` of an object.
	 *
	 * @param mixed $value The field value.
	 *
	 * @return string|null The uuid, or null when the value names none.
	 */
	private function referencedUuid(mixed $value): ?string {
		if (is_array($value) === true) {
			$value = ($value['uuid'] ?? $value['id'] ?? null);
		}

		if (is_string($value) === true && $value !== '') {
			return $value;
		}

		return null;
	}//end referencedUuid()

	/**
	 * The uuids an object's relations column holds.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return array<int, string>
	 */
	private function relationUuids(ObjectEntity $object): array {
		$uuids = [];
		foreach (($object->getRelations() ?? []) as $value) {
			foreach ((array) $value as $uuid) {
				if (is_string($uuid) === true && $uuid !== '') {
					$uuids[$uuid] = true;
				}
			}
		}

		return array_keys($uuids);
	}//end relationUuids()
}//end class
