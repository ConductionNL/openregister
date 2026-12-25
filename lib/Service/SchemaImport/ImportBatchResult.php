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
	 * Optional record keys and their defaults.
	 *
	 * @var array<string, mixed>
	 */
	private const DEFAULTS = ['created' => [], 'updated' => [], 'skipped' => [], 'dropped' => []];

	/**
	 * The number of references the batch was asked to import.
	 *
	 * @var int
	 */
	public readonly int $requested;

	/**
	 * Created schemas: reference, slug, id.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public readonly array $created;

	/**
	 * Updated schemas: reference, slug, id.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public readonly array $updated;

	/**
	 * Skipped references: reference, reason.
	 *
	 * @var array<int, array<string, string>>
	 */
	public readonly array $skipped;

	/**
	 * Refused references: reference, reason and, when known, path.
	 *
	 * @var array<int, array<string, string>>
	 */
	public readonly array $dropped;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $record The fields by name: requested, created, updated, skipped, dropped
	 *                                     (all but requested optional).
	 */
	public function __construct(array $record) {
		$record = $record + self::DEFAULTS;
		$this->requested = $record['requested'];
		$this->created = $record['created'];
		$this->updated = $record['updated'];
		$this->skipped = $record['skipped'];
		$this->dropped = $record['dropped'];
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
