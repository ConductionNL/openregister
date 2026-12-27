<?php

/**
 * The console report lines of the slug backfill command.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Command
 * @package  OCA\OpenRegister\Command
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Command;

use InvalidArgumentException;
use OCA\OpenRegister\Exception\SlugBackfillWriteException;
use Throwable;

/**
 * The summary line and the failure lines `occ openregister:backfill-slugs` prints.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class BackfillObjectSlugsReport {
	/**
	 * The summary counts of a run, in the order the summary line prints them.
	 *
	 * @var list<string>
	 */
	private const SUMMARY_COUNTS = ['scanned', 'assigned', 'collisions', 'unchanged', 'duplicates', 'skipped'];

	/**
	 * The closing summary line of a run.
	 *
	 * @param array $summary The run's counts.
	 * @param bool  $dryRun  Whether nothing was written.
	 *
	 * @return string The line to print.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) `dryRun` is the documented command option.
	 */
	public function summaryLine(array $summary, bool $dryRun): string {
		$dryRunNote = '';
		if ($dryRun === true) {
			$dryRunNote = ' (dry run — nothing written)';
		}

		$counts = array_map(static fn (string $key): mixed => $summary[$key], self::SUMMARY_COUNTS);

		return vsprintf(
			'<info>scanned=%d assigned=%d collisions=%d unchanged=%d duplicates=%d skipped=%d%s</info>',
			[...$counts, $dryRunNote]
		);
	}//end summaryLine()

	/**
	 * The lines explaining why the backfill could not finish.
	 *
	 * @param Throwable $error What the backfill threw.
	 *
	 * @return list<string> The lines to print.
	 */
	public function failureLines(Throwable $error): array {
		if ($error instanceof InvalidArgumentException) {
			return ['<error>' . $error->getMessage() . '</error>'];
		}

		if ($error instanceof SlugBackfillWriteException) {
			return $this->partialWriteLines(error: $error);
		}

		return ['<error>The slug backfill failed: ' . $error->getMessage() . '</error>'];
	}//end failureLines()

	/**
	 * The lines reporting a write that failed part-way.
	 *
	 * The chunks before the failing one stay written, are audited and evicted.
	 *
	 * @param SlugBackfillWriteException $error The failed write, with its applied and skipped counts.
	 *
	 * @return list<string> The lines to print.
	 */
	private function partialWriteLines(SlugBackfillWriteException $error): array {
		return [
			'<error>' . $error->getMessage() . '</error>',
			sprintf(
				'<error>applied=%d skipped=%d; run the command again to continue, it only touches what is left</error>',
				$error->getApplied(),
				$error->getSkipped()
			),
		];
	}//end partialWriteLines()
}//end class
