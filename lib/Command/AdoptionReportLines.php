<?php

/**
 * Adoption report lines
 *
 * The lines AdoptLeafOrganisationsCommand writes to the console.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Command
 * @package  OCA\OpenRegister\Command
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

namespace OCA\OpenRegister\Command;

/**
 * Builds the console lines of an adoption run: the summary, a skipped row and the
 * dropped-properties phrase. Holds no state; split from AdoptLeafOrganisationsCommand.
 *
 * @category Command
 * @package  OCA\OpenRegister\Command
 */
final class AdoptionReportLines {
	/**
	 * The suffix a dry-run report line carries.
	 *
	 * @param bool $dryRun Whether nothing is written.
	 *
	 * @return string The suffix, empty when writing.
	 */
	public function dryRunSuffix(bool $dryRun): string {
		if ($dryRun === true) {
			return ' (dry run — nothing written)';
		}

		return '';
	}//end dryRunSuffix()

	/**
	 * The closing summary line.
	 *
	 * @param array{adopted:int, merged:int, skipped:int, failed:int} $tally  The run's tally.
	 * @param bool                                                    $dryRun Whether nothing was written.
	 *
	 * @return string The line to print.
	 *
	 * @spec openspec/changes/consolidate-organisation-on-or/specs/consolidated-organisation/spec.md#requirement-a-leaf-apps-organisations-are-adopted-not-re-created-req-org-106
	 */
	public function summaryLine(array $tally, bool $dryRun): string {
		return sprintf(
			'<info>Done. Adopted=%d (of which merged=%d), skipped=%d, failed=%d%s</info>',
			$tally['adopted'],
			$tally['merged'],
			$tally['skipped'],
			$tally['failed'],
			$this->dryRunSuffix(dryRun: $dryRun)
		);
	}//end summaryLine()

	/**
	 * Why a row is skipped before any matching: no uuid, or already adopted.
	 *
	 * @param string                              $uuid     The row's uuid.
	 * @param array<string, array<string, mixed>> $existing Organisations already on the instance.
	 *
	 * @return string|null The line to print, or null when the row is adopted.
	 *
	 * @spec openspec/changes/consolidate-organisation-on-or/specs/consolidated-organisation/spec.md#requirement-a-leaf-apps-organisations-are-adopted-not-re-created-req-org-106
	 */
	public function skipLine(string $uuid, array $existing): ?string {
		if ($uuid === '') {
			return '  <comment>SKIP a row with no uuid: it has no idempotency key.</comment>';
		}

		if (isset($existing[$uuid]) === true) {
			return sprintf('  <comment>SKIP %s: already adopted.</comment>', $uuid);
		}

		return null;
	}//end skipLine()

	/**
	 * "1 property has" or "<n> properties have".
	 *
	 * @param int $count The number of properties.
	 *
	 * @return string The phrase.
	 */
	public function propertiesPhrase(int $count): string {
		if ($count === 1) {
			return '1 property has';
		}

		return sprintf('%d properties have', $count);
	}//end propertiesPhrase()
}//end class
