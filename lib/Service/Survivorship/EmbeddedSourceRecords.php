<?php

/**
 * OpenRegister EmbeddedSourceRecords
 *
 * The embedded mode of SourceRecordResolver: a master's source records are the
 * entries of its own sourceLinkField, inline records kept as they are and uuids
 * resolved RBAC- and tenant-scoped.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Survivorship
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Survivorship;

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\WriteCause;
use Throwable;

/**
 * The source records a master's own payload names, for SourceRecordResolver's embedded mode.
 *
 * @spec openspec/changes/archive/2026-10-05-mdm-reverse-fk-source-resolution/tasks.md#2.1
 */
final class EmbeddedSourceRecords {

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objectService Object lookup, RBAC + tenant scoped.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objectService,
	) {
	}//end __construct()

	/**
	 * Embedded mode (default): the records the master payload's sourceLinkField names; none when the config names no field.
	 *
	 * @param array<string, mixed> $data   Master object payload.
	 * @param array<string, mixed> $config Survivorship/merge config.
	 *
	 * @return array<int, array<string, mixed>> Resolved source-record payloads.
	 *
	 * @spec openspec/changes/archive/2026-10-05-mdm-reverse-fk-source-resolution/tasks.md#2.1
	 */
	public function of(array $data, array $config): array {
		$sourceLinkField = (string)($config['sourceLinkField'] ?? '');
		if ($sourceLinkField === '') {
			return [];
		}

		return $this->resolveEmbedded(data: $data, sourceLinkField: $sourceLinkField);
	}//end of()

	/**
	 * Embedded resolution: the field holds an array of already-embedded source
	 * records and/or uuid strings referencing objects elsewhere in the
	 * register (resolved via ObjectService::find, RBAC + tenant scoped).
	 * Unresolvable entries are skipped.
	 *
	 * @param array<string, mixed> $data Master object payload.
	 * @param string $sourceLinkField Field holding the linked source records.
	 *
	 * @return array<int, array<string, mixed>> Resolved source-record payloads.
	 *
	 * @spec openspec/changes/archive/2026-10-05-mdm-reverse-fk-source-resolution/tasks.md#2.1
	 */
	private function resolveEmbedded(array $data, string $sourceLinkField): array {
		$raw = ($data[$sourceLinkField] ?? null);
		if (is_array($raw) === false) {
			return [];
		}

		$records = [];
		foreach ($raw as $entry) {
			$record = $this->embeddedRecord(entry: $entry);
			if ($record !== null) {
				$records[] = $record;
			}
		}

		return $records;
	}//end resolveEmbedded()

	/**
	 * One embedded entry as a source record: an inline record as-is, a uuid
	 * string resolved, anything else skipped.
	 *
	 * @param mixed $entry One entry of the source link field (untrusted).
	 *
	 * @return array<string, mixed>|null The record, or null when skipped or unresolvable.
	 *
	 * @spec openspec/changes/archive/2026-10-05-mdm-reverse-fk-source-resolution/tasks.md#2.1
	 */
	private function embeddedRecord(mixed $entry): ?array {
		if (is_array($entry) === true) {
			return $entry;
		}

		if (is_string($entry) === true && $entry !== '') {
			return $this->resolveReference(uuid: $entry);
		}

		return null;
	}//end embeddedRecord()

	/**
	 * Resolve a single uuid reference to its payload, RBAC + tenant scoped.
	 *
	 * @param string $uuid Referenced object's uuid/id.
	 *
	 * @return array<string, mixed>|null Resolved payload, or null on lookup failure.
	 *
	 * @spec openspec/changes/archive/2026-10-05-mdm-reverse-fk-source-resolution/tasks.md#2.1
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) (new WriteCause())->asLookup() is the ambient audit-cause frame; there is no instance to inject.
	 */
	private function resolveReference(string $uuid): ?array {
		try {
			$entity = (new WriteCause())->asLookup(fn () => $this->objectService->find(id: $uuid, _rbac: true, _multitenancy: true));
		} catch (Throwable) {
			return null;
		}

		if ($entity === null) {
			return null;
		}

		return ($entity->getObject() ?? []);
	}//end resolveReference()
}//end class
