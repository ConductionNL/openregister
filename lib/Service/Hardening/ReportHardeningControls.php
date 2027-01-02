<?php

/**
 * A report section over the instance's hardening controls, as the hardening report reads them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Hardening
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/hardening-report-engine-template/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-list-the-instances-hardening-controls
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Hardening;

use OCA\OpenRegister\Service\Rbac\AdminGateInterface;
use InvalidArgumentException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Search\Service\Reporting\ReportHardeningControlsSource;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionRun;

/**
 * Lists or counts the hardening controls in force at the render moment; the template's period does not apply.
 *
 * The controls are live platform settings, so they are read where they are and
 * never copied into a register (REQ-IHC-006: a copy could drift from the value
 * the platform enforces).
 *
 * @spec openspec/changes/hardening-report-engine-template/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-list-the-instances-hardening-controls
 */
class ReportHardeningControls implements ReportHardeningControlsSource {
	/**
	 * The control fields a section may filter on.
	 *
	 * @var array<int, string>
	 */
	public const FILTER_FIELDS = ['meetsFloor', 'state', 'category', 'source', 'id'];

	/**
	 * The section types a hardening-controls template may have.
	 *
	 * @var array<int, string>
	 */
	public const SECTION_TYPES = ['rows', 'total'];

	/**
	 * The fields of a control row, in the hardening report's order.
	 *
	 * @var array<int, string>
	 */
	public const ROW_FIELDS = ['id', 'title', 'category', 'source', 'unit', 'value', 'floor', 'comparator', 'state', 'meetsFloor', 'note'];

	/**
	 * Constructor.
	 *
	 * @param HardeningReportServiceInterface $hardening Reads the controls, with the value in force and the floor beside it.
	 * @param AdminGateInterface     $admin     Says whether the signed-in caller is an administrator.
	 */
	public function __construct(
		private readonly HardeningReportServiceInterface $hardening,
		private readonly AdminGateInterface $admin,
	) {
	}//end __construct()

	/**
	 * A section's data: the control rows, or the number of controls that pass the filters.
	 *
	 * @param ReportSectionRun $run The section and its filters; the period is ignored.
	 *
	 * @return array<string, mixed> `{groups: [], table: {columns, rows}}` for a rows section, one row per control with
	 *                              its values in ROW_FIELDS order (an unknown value stays null, `note` is empty when unset); `{groups: [{key, value}]}`
	 *                              for a total section.
	 *
	 * @throws NotAuthorizedException When the reader is not an administrator.
	 * @throws InvalidArgumentException When the section type or a filter field is not one the controls have, or the section is grouped.
	 *
	 * @spec openspec/changes/hardening-report-engine-template/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-list-the-instances-hardening-controls
	 */
	#[\Override]
	public function data(ReportSectionRun $run): array {
		$this->assertAdministrator();
		$type = self::sectionType(run: $run);
		$rows = $this->filtered(filters: $run->source->filter);
		if ($type === 'total') {
			return ['groups' => [['key' => (string)($run->section['title'] ?? 'Total'), 'value' => count($rows)]]];
		}

		return ['groups' => [], 'table' => ['columns' => self::ROW_FIELDS, 'rows' => self::table(rows: $rows)]];
	}//end data()

	/**
	 * The section's type, refused when it is not one the controls can render.
	 *
	 * @param ReportSectionRun $run The section run.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When the section type is not one of SECTION_TYPES, or the section is grouped.
	 */
	private static function sectionType(ReportSectionRun $run): string {
		$type = $run->type();
		if (in_array(needle: $type, haystack: self::SECTION_TYPES, strict: true) === false) {
			throw new InvalidArgumentException(
				sprintf('A hardeningControls section MUST be one of: %s; `%s` is not', implode(', ', self::SECTION_TYPES), $type)
			);
		}

		if (($run->section['groupBy'] ?? null) !== null && $run->section['groupBy'] !== '') {
			throw new InvalidArgumentException('A hardeningControls section cannot be grouped; remove its `groupBy`');
		}

		return $type;
	}//end sectionType()

	/**
	 * The rows as value lists in ROW_FIELDS order.
	 *
	 * @param array<int, array<string, mixed>> $rows The control rows.
	 *
	 * @return array<int, array<int, mixed>>
	 */
	private static function table(array $rows): array {
		return array_map(
			static fn (array $row): array => array_map(
				static fn (string $field): mixed => self::cell(row: $row, field: $field),
				self::ROW_FIELDS
			),
			$rows
		);
	}//end table()

	/**
	 * A row's value of a field: null stays null (an unknown reading), a field the row lacks is empty.
	 *
	 * @param array<string, mixed> $row   The control row.
	 * @param string               $field The field.
	 *
	 * @return mixed
	 */
	private static function cell(array $row, string $field): mixed {
		if (array_key_exists($field, $row) === false) {
			return '';
		}

		return $row[$field];
	}//end cell()

	/**
	 * Refuse a reader who is not an administrator.
	 *
	 * @return void
	 *
	 * @throws NotAuthorizedException When nobody is signed in or the user is not an administrator.
	 */
	private function assertAdministrator(): void {
		if ($this->admin->isAdmin() === false) {
			throw new NotAuthorizedException(message: 'Only an administrator may read the hardening controls.');
		}
	}//end assertAdministrator()

	/**
	 * The control rows that match every filter, in catalogue order.
	 *
	 * @param array<string, mixed> $filters Field to wanted value.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws InvalidArgumentException When a filter names a field the controls do not have.
	 */
	private function filtered(array $filters): array {
		foreach (array_keys($filters) as $field) {
			if (in_array(needle: $field, haystack: self::FILTER_FIELDS, strict: true) === false) {
				throw new InvalidArgumentException(
					sprintf('A hardeningControls filter MUST name one of: %s; `%s` is not', implode(', ', self::FILTER_FIELDS), $field)
				);
			}
		}

		$rows = array_map(static fn (HardeningControl $control): array => $control->jsonSerialize(), $this->hardening->controls());

		return array_values(array_filter($rows, static fn (array $row): bool => self::matches(row: $row, filters: $filters)));
	}//end filtered()

	/**
	 * Whether a row has every filter's value.
	 *
	 * @param array<string, mixed> $row     The control row.
	 * @param array<string, mixed> $filters Field to wanted value.
	 *
	 * @return bool
	 */
	private static function matches(array $row, array $filters): bool {
		foreach ($filters as $field => $wanted) {
			if (self::sameValue(value: ($row[$field] ?? null), wanted: $wanted) === false) {
				return false;
			}
		}

		return true;
	}//end matches()

	/**
	 * Whether a row value equals a filter's wanted value: a boolean field reads the wanted value as a boolean, others compare as text.
	 *
	 * @param mixed $value  The row's value.
	 * @param mixed $wanted The filter's value.
	 *
	 * @return bool
	 */
	private static function sameValue(mixed $value, mixed $wanted): bool {
		if (is_bool($value) === true) {
			return $value === filter_var($wanted, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
		}

		return (string)$value === (string)$wanted;
	}//end sameValue()
}//end class
