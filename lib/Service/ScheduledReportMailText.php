<?php

/**
 * OpenRegister Scheduled Report Mail Text
 *
 * The strings of a scheduled report's delivery mail, in the owner's language.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/specs/scheduled-report-jobs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCP\IL10N;

/**
 * Renders the delivery mail's strings with the owner's translator, or as the
 * English source when there is none, so the mail still goes out.
 *
 * @spec openspec/changes/archive/2026-12-05-platform-provided-capabilities/tasks.md#2.5
 */
final class ScheduledReportMailText {

	/**
	 * Constructor.
	 *
	 * @param IL10N|null $l10n The owner's translator; null writes the English source.
	 */
	public function __construct(
		private readonly ?IL10N $l10n
	) {
	}//end __construct()

	/**
	 * A mail string in the translator's language, or the English source without one.
	 *
	 * @param string             $text       The English source, with printf placeholders.
	 * @param array<int, string> $parameters The values.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-12-05-platform-provided-capabilities/tasks.md#2.5
	 */
	public function line(string $text, array $parameters): string {
		if ($this->l10n !== null) {
			return (string)$this->l10n->t($text, $parameters);
		}

		return vsprintf($text, $parameters);
	}//end line()

	/**
	 * The line saying how many rows the report delivered, in the translator's language,
	 * or the English source without one.
	 *
	 * @param int    $rowCount   The exported row count.
	 * @param string $reportName The report's name.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-12-05-platform-provided-capabilities/tasks.md#2.5
	 */
	public function delivered(int $rowCount, string $reportName): string {
		if ($this->l10n !== null) {
			return (string)$this->l10n->n(
				'Your scheduled report "%s" ran and delivered %n row.',
				'Your scheduled report "%s" ran and delivered %n rows.',
				$rowCount,
				[$reportName]
			);
		}

		$form = 'Your scheduled report "%s" ran and delivered %n rows.';
		if ($rowCount === 1) {
			$form = 'Your scheduled report "%s" ran and delivered %n row.';
		}

		return sprintf(str_replace('%n', (string)$rowCount, $form), $reportName);
	}//end delivered()
}//end class
