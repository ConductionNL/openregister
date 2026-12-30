<?php

/**
 * BaseImportRollbackStamp: who rolls a whole-base import back, and when.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * The user and the moment of a base-import rollback, and the record it leaves in the job report.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
 */
final class BaseImportRollbackStamp {

	/**
	 * Constructor.
	 *
	 * @param string            $uid Who rolls the import back.
	 * @param DateTimeImmutable $at  When.
	 */
	public function __construct(
		public readonly string $uid,
		public readonly DateTimeImmutable $at,
	) {
	}//end __construct()

	/**
	 * The `report.rolledBack` entry for a delete result.
	 *
	 * @param array<string, mixed> $result The delete result, with `deleted_uuids` and `skipped_uuids`.
	 *
	 * @return array{at: string, by: string, deleted: int, skipped: int} The entry.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	public function record(array $result): array {
		return [
			'at'      => $this->at->format(DateTimeInterface::ATOM),
			'by'      => $this->uid,
			'deleted' => count((array) ($result['deleted_uuids'] ?? [])),
			'skipped' => count((array) ($result['skipped_uuids'] ?? [])),
		];
	}//end record()
}//end class
