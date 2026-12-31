<?php

/**
 * The date window of a report template: a template whose date property is
 * `none` renders without one.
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
 * @spec openspec/changes/report-template-without-date-window/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;

/**
 * Refuses the period options a section without a date window cannot answer.
 *
 * Objects without a date of their own (ledger lines that a fiscal period id
 * selects, for example) are counted whatever their creation date when the
 * template, or the section, names `none` as its date property. Comparing with
 * an earlier period, several years beside each other and a series per
 * interval all need a date, so such a section refuses them before anything is
 * read.
 *
 * @spec openspec/changes/report-template-without-date-window/specs/rapportage-bi-export/spec.md
 */
final class ReportDateWindow {

	/**
	 * The date property value that turns the window off.
	 */
	public const NONE = 'none';

	/**
	 * The section options that need a date window.
	 */
	private const DATED_OPTIONS = ['compareWithPreviousPeriod', 'compareWithPreviousYear', 'years', 'interval'];

	/**
	 * Refuse a section without a date window that asks for a dated option.
	 *
	 * @param array<string, mixed> $template The template.
	 * @param array<string, mixed> $section  The section.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the section has no date window and asks for a dated option or is a series.
	 *
	 * @spec openspec/changes/report-template-without-date-window/specs/rapportage-bi-export/spec.md
	 */
	public static function assertSection(array $template, array $section): void {
		$asked = self::datedOptions(section: $section);
		if ($asked === [] || self::hasNoWindow(template: $template, section: $section) === false) {
			return;
		}

		throw new InvalidArgumentException(
			sprintf('Section %s: `%s` needs a date property; the template has `dateField` none', (string)($section['key'] ?? ''), $asked[0])
		);
	}//end assertSection()

	/**
	 * The dated options a section asks for, a series section first.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return list<string>
	 */
	private static function datedOptions(array $section): array {
		$asked = array_values(array_filter(self::DATED_OPTIONS, static fn (string $option): bool => self::isAsked(section: $section, option: $option)));
		if ((string)($section['type'] ?? '') === 'series') {
			array_unshift($asked, 'series section');
		}

		return $asked;
	}//end datedOptions()

	/**
	 * Whether the section counts without a date window.
	 *
	 * @param array<string, mixed> $template The template.
	 * @param array<string, mixed> $section  The section.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/report-template-without-date-window/specs/rapportage-bi-export/spec.md
	 */
	public static function hasNoWindow(array $template, array $section): bool {
		$field = ($section['dateField'] ?? null);
		if (is_string($field) === false || $field === '') {
			$field = ($template['dateField'] ?? null);
		}

		return $field === self::NONE;
	}//end hasNoWindow()

	/**
	 * Whether a section asks for an option: present and not false or empty;
	 * `years: 1` is the default and asks for nothing.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param string               $option  The option.
	 *
	 * @return bool
	 */
	private static function isAsked(array $section, string $option): bool {
		$value = ($section[$option] ?? null);
		if ($option === 'years' && $value === 1) {
			// One year is the default and compares nothing.
			return false;
		}

		return $value !== null && $value !== false && $value !== '';
	}//end isAsked()
}//end class
