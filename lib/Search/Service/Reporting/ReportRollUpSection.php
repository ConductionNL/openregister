<?php

/**
 * Reads a roll-up section's tree and rolls the section's groups up along it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/report-hierarchy-rollup/specs/rapportage-bi-export/spec.md#requirement-a-grouped-report-section-may-roll-up-along-a-parent-relation
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;
use OCP\IL10N;

/**
 * The tree side of a `rollUp` section: reads its nodes with the caller's
 * rights and hands them, with the amounts the section grouped, to ReportRollUp.
 *
 * @spec openspec/changes/report-hierarchy-rollup/specs/rapportage-bi-export/spec.md#requirement-a-grouped-report-section-may-roll-up-along-a-parent-relation
 */
class ReportRollUpSection {

	/**
	 * Wire the reader.
	 *
	 * @param ReportRowReader $reader Reads the tree's nodes with the caller's rights.
	 * @param IL10N           $l10n   Translates the caption of the group without a value.
	 */
	public function __construct(
		private readonly ReportRowReader $reader,
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The `rollUp` block of a section, refused when it is malformed.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return array<string, mixed>|null The block, or null when the section does not roll up.
	 *
	 * @throws InvalidArgumentException When `rollUp` is not an object, names no `key`, has a `sign` other than 1 or -1,
	 *                                   or is combined with `columnBy` or `minGroupSize`.
	 *
	 * @spec openspec/changes/report-hierarchy-rollup/specs/rapportage-bi-export/spec.md#requirement-a-grouped-report-section-may-roll-up-along-a-parent-relation
	 */
	public static function config(array $section): ?array {
		$rollUp = ($section['rollUp'] ?? null);
		if ($rollUp === null) {
			return null;
		}

		if (self::namesKey(rollUp: $rollUp) === false) {
			throw new InvalidArgumentException('A `rollUp` MUST be an object naming the node property `key`');
		}

		self::assertSign(rollUp: $rollUp);
		self::assertTextOptions(rollUp: $rollUp);

		if (self::shapesGroups(section: $section) === true) {
			throw new InvalidArgumentException('A `rollUp` section cannot also have `columnBy` or `minGroupSize`');
		}

		return $rollUp;
	}//end config()

	/**
	 * Refuse a `rollUp.sign` that is not 1 or -1.
	 *
	 * @param array<string, mixed> $rollUp The `rollUp` block.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the sign is any other value.
	 */
	private static function assertSign(array $rollUp): void {
		if (in_array(($rollUp['sign'] ?? 1), [1, -1], true) === false) {
			throw new InvalidArgumentException('A `rollUp` `sign` MUST be 1 or -1');
		}
	}//end assertSign()

	/**
	 * Refuse a `parent`, `label` or `totalLabel` that is set but not a string, naming the option.
	 *
	 * @param array<string, mixed> $rollUp The `rollUp` block.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When one of them is not a string.
	 */
	private static function assertTextOptions(array $rollUp): void {
		foreach (['parent', 'label', 'totalLabel'] as $option) {
			if (isset($rollUp[$option]) === true && is_string($rollUp[$option]) === false) {
				throw new InvalidArgumentException(sprintf('A `rollUp` option `%s` MUST be a string', $option));
			}
		}
	}//end assertTextOptions()

	/**
	 * Whether a `rollUp` block is an object that names a non-empty node property `key`.
	 *
	 * @param mixed $rollUp The block.
	 *
	 * @return bool True when it does.
	 */
	private static function namesKey(mixed $rollUp): bool {
		return is_array($rollUp) === true && is_string($rollUp['key'] ?? null) === true && $rollUp['key'] !== '';
	}//end namesKey()

	/**
	 * Whether a section pivots or suppresses its groups, which a roll-up cannot be combined with:
	 * subtotals would add up a hidden small group.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return bool True when it has `columnBy` or `minGroupSize`.
	 */
	private static function shapesGroups(array $section): bool {
		return isset($section['columnBy']) === true || isset($section['minGroupSize']) === true;
	}//end shapesGroups()

	/**
	 * The section's groups rolled up along its tree.
	 *
	 * @param array<string, mixed> $request `source` (where the section counts), `rollUp` (its block) and `groups` (amounts by node key).
	 *
	 * @return list<array{key: string, label: string, level: int, value: float}> The roll-up rows.
	 *
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller may not read the tree's schema or fields.
	 *
	 * @spec openspec/changes/report-hierarchy-rollup/specs/rapportage-bi-export/spec.md#requirement-a-grouped-report-section-may-roll-up-along-a-parent-relation
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportRollUp::rows() is a pure function over the tree and the amounts.
	 */
	public function rows(array $request): array {
		$rollUp  = $request['rollUp'];
		$amounts = [];
		foreach ($request['groups'] as $group) {
			$amounts[(string)($group['key'] ?? '')] = $group['value'] ?? null;
		}

		$nodes = $this->nodes(source: $request['source'], rollUp: $rollUp);
		$rows  = ReportRollUp::rows(tree: ['nodes' => $nodes, 'amounts' => $amounts], options: self::optionsOf(rollUp: $rollUp));

		return $this->captioned(rows: $rows, totalLabel: (string)($rollUp['totalLabel'] ?? $this->l10n->t('Total')));
	}//end rows()

	/**
	 * The roll-up options: the node sign, the sign rules (an object, else none) and the depth limit.
	 *
	 * @param array<string, mixed> $rollUp The `rollUp` block.
	 *
	 * @return array{sign: mixed, signs: array<string, mixed>, depth: mixed}
	 */
	private static function optionsOf(array $rollUp): array {
		$signs = ($rollUp['signs'] ?? []);
		if (is_array($signs) === false) {
			$signs = [];
		}

		return ['sign' => ($rollUp['sign'] ?? 1), 'signs' => $signs, 'depth' => ($rollUp['depth'] ?? null)];
	}//end optionsOf()

	/**
	 * The rows with their translated captions: the total row's and the root for amounts without a group value.
	 *
	 * @param list<array{key: string, label: string, level: int, value: float}> $rows       The roll-up rows.
	 * @param string                                                            $totalLabel The total row's caption.
	 *
	 * @return list<array{key: string, label: string, level: int, value: float}>
	 */
	private function captioned(array $rows, string $totalLabel): array {
		foreach ($rows as $at => $row) {
			if ($row['level'] === 0) {
				// The total row's caption is the template's own, else the translated default.
				$rows[$at]['label'] = $totalLabel;
			} else if ($row['key'] === '') {
				// Amounts booked on objects without a value for the group-by property.
				$rows[$at]['label'] = $this->l10n->t('(no value)');
			}
		}

		return $rows;
	}//end captioned()

	/**
	 * The tree's nodes as `{key, parent, label}`, read with the caller's rights.
	 *
	 * @param ReportSectionSource  $source Where the section counts; the tree defaults to it.
	 * @param array<string, mixed> $rollUp The `rollUp` block.
	 *
	 * @return list<array{key: string, parent: string, label: string}>
	 */
	private function nodes(ReportSectionSource $source, array $rollUp): array {
		$fields = array_values(array_filter([$rollUp['key'], ($rollUp['parent'] ?? 'parent'), ($rollUp['label'] ?? null)], 'is_string'));
		[$register, $schema] = $this->reader->pair(
			registerRef: (string)($rollUp['register'] ?? $source->register),
			schemaRef: (string)($rollUp['schema'] ?? $source->schema)
		);

		$nodes = [];
		foreach ($this->reader->rows(register: $register, schema: $schema, filter: self::filterOf(rollUp: $rollUp), fields: $fields) as $row) {
			$nodes[] = self::node(row: $row, fields: $fields);
		}

		return $nodes;
	}//end nodes()

	/**
	 * The filter that narrows the tree's nodes; anything but an object is no filter.
	 *
	 * @param array<string, mixed> $rollUp The `rollUp` block.
	 *
	 * @return array<string, mixed> The filter.
	 */
	private static function filterOf(array $rollUp): array {
		$filter = ($rollUp['filters'] ?? []);
		if (is_array($filter) === false) {
			return [];
		}

		return $filter;
	}//end filterOf()

	/**
	 * One read object as a node: its key, parent and label by the configured fields.
	 *
	 * @param array<string, mixed> $row    The object as read.
	 * @param list<string>         $fields The key, parent and (optional) label fields.
	 *
	 * @return array{key: string, parent: string, label: string}
	 */
	private static function node(array $row, array $fields): array {
		return [
			'key' => self::text(value: ($row[$fields[0]] ?? null)),
			'parent' => self::text(value: ($row[$fields[1]] ?? null)),
			'label' => self::text(value: ($row[($fields[2] ?? $fields[0])] ?? null)),
		];
	}//end node()

	/**
	 * A node property as text: a scalar as is, a relation object by its id or uuid, anything else empty.
	 *
	 * @param mixed $value The property value.
	 *
	 * @return string The text.
	 */
	private static function text(mixed $value): string {
		if (is_array($value) === true) {
			$value = ($value['id'] ?? $value['uuid'] ?? null);
		}

		if (is_scalar($value) === true) {
			return (string)$value;
		}

		return '';
	}//end text()
}//end class
