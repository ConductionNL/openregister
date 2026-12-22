<?php

/**
 * OpenRegister Schema Import — ImportBatchResult value object.
 *
 * Count in, count out: what a batch import was asked for, and what it created, updated, skipped and dropped, each with a reason.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category ValueObject
 * @package  OCA\OpenRegister\Service\SchemaImport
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

namespace OCA\OpenRegister\Service\SchemaImport;

/**
 * The result of one batch import. A batch of twelve that lands eleven says so, and names the one.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-004
 */
final class ImportBatchResult {
	/**
	 * Constructor.
	 *
	 * @param int                               $requested The number of references the batch was asked to import.
	 * @param array<int, array<string, mixed>>  $created   Created schemas: reference, slug, id.
	 * @param array<int, array<string, mixed>>  $updated   Updated schemas: reference, slug, id.
	 * @param array<int, array<string, string>> $skipped   Skipped references: reference, reason.
	 * @param array<int, array<string, string>> $dropped   Refused references: reference, reason and, when known, path.
	 */
	public function __construct(
		public readonly int $requested,
		public readonly array $created = [],
		public readonly array $updated = [],
		public readonly array $skipped = [],
		public readonly array $dropped = [],
	) {
	}//end __construct()

	/**
	 * The HTTP status: 200 when everything landed, 207 when only part did, 422 when nothing did.
	 *
	 * @return int The status code.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-004
	 */
	public function httpStatus(): int {
		$landed = (count($this->created) + count($this->updated));
		if ($this->skipped === [] && $this->dropped === []) {
			return 200;
		}

		if ($landed === 0) {
			return 422;
		}

		return 207;
	}//end httpStatus()

	/**
	 * The result as the import endpoint answers it.
	 *
	 * @return array<string, mixed> requested, created, updated, skipped and dropped.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-004
	 */
	public function toArray(): array {
		return [
			'requested' => $this->requested,
			'created' => $this->created,
			'updated' => $this->updated,
			'skipped' => $this->skipped,
			'dropped' => $this->dropped,
		];
	}//end toArray()
}//end class
