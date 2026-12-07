<?php

/**
 * The grant rows of one object while they are assembled.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-an-object-lists-its-grants-with-their-origin/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

/**
 * One object's rows, folded per principal and origin, and the record the matcher reads.
 *
 * A rule row keeps the widest level among the rules folded into it.
 *
 * Built per call by {@see ObjectGrantsReport::rowsFor()} and never shared.
 *
 * @spec openspec/changes/archive/2026-12-05-an-object-lists-its-grants-with-their-origin/specs/rbac-scopes/spec.md
 */
final class GrantRowSet {
	/**
	 * How wide each level a rule can be written at reaches, narrowest first.
	 *
	 * @var array<string, int>
	 */
	private const LEVEL_WIDTH = ['object' => 0, 'schema' => 1, 'register' => 2];

	/**
	 * The record as the matcher reads it.
	 *
	 * @var array<string, mixed>
	 */
	public readonly array $envelope;

	/**
	 * The rows so far, keyed by what folds them together.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $rows = [];

	/**
	 * Start an empty set for one record.
	 *
	 * @param array<string, mixed> $envelope The record as the matcher reads it.
	 *
	 * @spec openspec/changes/archive/2026-12-05-an-object-lists-its-grants-with-their-origin/specs/rbac-scopes/spec.md
	 */
	public function __construct(array $envelope) {
		$this->envelope = $envelope;
	}//end __construct()

	/**
	 * The rows, in the order they were first added.
	 *
	 * @return array<string, array<string, mixed>> The rows.
	 *
	 * @spec openspec/changes/archive/2026-12-05-an-object-lists-its-grants-with-their-origin/specs/rbac-scopes/spec.md
	 */
	public function rows(): array {
		return $this->rows;
	}//end rows()

	/**
	 * Fold a row into the one with the same principal and origin.
	 *
	 * A share, inherited or owner row also keeps its level, role and ancestor
	 * apart. A rule row is one per principal: rules written for the same
	 * principal at the object, schema and register level fold into one row
	 * that carries the widest level, and the role of the entry at that level.
	 * The verbs and the matched properties are merged. A folded row is relative
	 * only when every entry behind it is.
	 *
	 * @param array<string, mixed> $row The row to fold in.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-an-object-lists-its-grants-with-their-origin/specs/rbac-scopes/spec.md
	 */
	public function fold(array $row): void {
		$key = self::keyOf(row: $row);

		if (isset($this->rows[$key]) === false) {
			$this->rows[$key] = self::withRuleId(row: $row);
			return;
		}

		$kept = $this->rows[$key];
		if ($row['origin'] === ObjectGrantsReport::ORIGIN_RULE) {
			$kept = self::widestOf(kept: $kept, row: $row);
		}

		$kept['verbs'] = array_values(array_unique(array_merge($kept['verbs'], $row['verbs'])));
		$kept['matchedOn'] = array_values(array_unique(array_merge($kept['matchedOn'], $row['matchedOn'])));
		$kept['relative'] = ($kept['relative'] === true && $row['relative'] === true);
		$this->rows[$key] = self::withRuleId(row: $kept);
	}//end fold()

	/**
	 * The kept rule row with the level and role of whichever of the two reaches widest.
	 *
	 * On an equal level the kept row's role stays, unless it has none.
	 *
	 * @param array<string, mixed> $kept The row folded so far.
	 * @param array<string, mixed> $row  The rule row being folded in.
	 *
	 * @return array<string, mixed> The kept row with its level and role settled.
	 */
	private static function widestOf(array $kept, array $row): array {
		$keptWidth = self::LEVEL_WIDTH[$kept['level']] ?? 0;
		$rowWidth = self::LEVEL_WIDTH[$row['level']] ?? 0;

		if ($rowWidth > $keptWidth || ($rowWidth === $keptWidth && $kept['role'] === null)) {
			$kept['level'] = $row['level'];
			$kept['role'] = $row['role'];
		}

		return $kept;
	}//end widestOf()

	/**
	 * A rule row with its id built from its level, principal and role; any other row as given.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return array<string, mixed> The row.
	 */
	private static function withRuleId(array $row): array {
		if ($row['origin'] === ObjectGrantsReport::ORIGIN_RULE) {
			$parts = ['rule', $row['level'], $row['principal']['type'], $row['principal']['id'], $row['role']];
			$row['id'] = implode(':', array_filter($parts, static fn ($part) => $part !== null));
		}

		return $row;
	}//end withRuleId()

	/**
	 * Take one verb out of every row naming a principal, and drop rows left empty.
	 *
	 * @param array{0: string, 1: string} $principal The principal's type and id.
	 * @param string                      $action    The verb an enforcing deny removes.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-an-object-lists-its-grants-with-their-origin/specs/rbac-scopes/spec.md
	 */
	public function strip(array $principal, string $action): void {
		[$type, $principalId] = $principal;
		foreach ($this->rows as $key => $row) {
			if ($row['principal']['type'] !== $type || $row['principal']['id'] !== $principalId) {
				continue;
			}

			$this->rows[$key]['verbs'] = array_values(array_diff($row['verbs'], [$action]));
			if ($this->rows[$key]['verbs'] === []) {
				unset($this->rows[$key]);
			}
		}
	}//end strip()

	/**
	 * What folds two rows together.
	 *
	 * A rule row folds on its principal alone, whatever level or role it was
	 * written at; every other row also on its level, role and ancestor.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string The fold key.
	 */
	private static function keyOf(array $row): string {
		if ($row['origin'] === ObjectGrantsReport::ORIGIN_RULE) {
			return implode("\0", [$row['origin'], $row['principal']['type'], $row['principal']['id']]);
		}

		return implode(
			"\0",
			[
				$row['origin'],
				$row['level'],
				(string)$row['role'],
				$row['principal']['type'],
				$row['principal']['id'],
				(string)($row['inheritedFrom']['uuid'] ?? ''),
			]
		);
	}//end keyOf()
}//end class
