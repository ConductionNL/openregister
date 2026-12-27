<?php

/**
 * OpenRegister ReadableTrailBatch
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Audit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Audit;

use Closure;
use OCA\OpenRegister\Db\AuditTrail;

/**
 * One batch of candidate audit rows, redacted per object on first need.
 *
 * The readable audit list walks a batch of up to 200 rows to fill a page of
 * (by default) 20. Redacting an object's rows reads its schema, access rules
 * and history, a few milliseconds per object; redacting every object of the
 * batch up front cost 100+ ms for rows the page never took. This batch
 * redacts an object's rows the first time the walk reaches one of them, and
 * keeps the answer for its other rows. The rows that are redacted, and how,
 * are exactly what redacting the whole batch gave: the same located object
 * and the same rows of the batch go to the same redaction.
 *
 * It never leaves ReadableAuditTrailLister.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-is-readable-within-a-callers-own-scope
 */
final class ReadableTrailBatch {

	/**
	 * The redacted rows so far, by batch index.
	 *
	 * @var array<int, array>
	 */
	private array $rows = [];

	/**
	 * The object uuids already redacted (or found unreadable).
	 *
	 * @var array<string, true>
	 */
	private array $settled = [];

	/**
	 * Constructor.
	 *
	 * @param array<int, AuditTrail>   $batch   The candidate rows, by batch index.
	 * @param array<string, list<int>> $groups  The batch indices of the rows, by the object uuid they point at.
	 * @param array<string, mixed>     $located The live objects the batch points at, by uuid; a missing uuid is unreadable.
	 * @param Closure                  $redact  fn(mixed $object, array<int, AuditTrail> $entries): array<int, array>,
	 *                                          an object's redacted rows by batch index, empty when they cannot all be read.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-is-readable-within-a-callers-own-scope
	 */
	public function __construct(
		private readonly array $batch,
		private readonly array $groups,
		private readonly array $located,
		private readonly Closure $redact,
	) {
	}//end __construct()

	/**
	 * The redacted row at a batch index, or null when the caller may not read it.
	 *
	 * @param int $index The batch index.
	 *
	 * @return array|null The row as the caller is given it; null for an unreadable row.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-is-readable-within-a-callers-own-scope
	 */
	public function row(int $index): array|null {
		$entry = ($this->batch[$index] ?? null);
		if ($entry instanceof AuditTrail === false) {
			return null;
		}

		$uuid = $entry->getObjectUuid();
		if ($uuid === null || $uuid === '') {
			return null;
		}

		if (isset($this->settled[$uuid]) === false) {
			$this->settled[$uuid] = true;
			$this->rows += $this->objectRows(uuid: $uuid);
		}

		return ($this->rows[$index] ?? null);
	}//end row()

	/**
	 * One object's redacted rows of the batch, by batch index; empty when it was not located.
	 *
	 * @param string $uuid The object uuid.
	 *
	 * @return array<int, array> The redacted rows.
	 */
	private function objectRows(string $uuid): array {
		if (array_key_exists($uuid, $this->located) === false) {
			return [];
		}

		$indices = ($this->groups[$uuid] ?? []);
		$entries = array_intersect_key($this->batch, array_flip($indices));

		return ($this->redact)($this->located[$uuid], $entries);
	}//end objectRows()
}//end class
