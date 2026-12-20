<?php

/**
 * SlugBackfillFailure — the console lines that say why a slug backfill could not finish.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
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
 *
 * @spec openspec/specs/object-lifecycle/spec.md#requirement-occ-openregisterbackfill-slugs-must-fill-missing-slugs-idempotently-and-must-not-silently-change-duplicates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Command;

use InvalidArgumentException;
use OCA\OpenRegister\Exception\SlugBackfillWriteException;
use Throwable;

/**
 * Turns what the slug backfill threw into the lines the command prints.
 *
 * @category Command
 * @package  OCA\OpenRegister\Command
 *
 * @spec openspec/specs/object-lifecycle/spec.md#requirement-occ-openregisterbackfill-slugs-must-fill-missing-slugs-idempotently-and-must-not-silently-change-duplicates
 */
final class SlugBackfillFailure {

	/**
	 * The lines reporting why the backfill could not finish.
	 *
	 * @param Throwable $error What the backfill threw.
	 *
	 * @return list<string> The lines to print.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-occ-openregisterbackfill-slugs-must-fill-missing-slugs-idempotently-and-must-not-silently-change-duplicates
	 */
	public function lines(Throwable $error): array {
		return match (true) {
			$error instanceof InvalidArgumentException => ['<error>' . $error->getMessage() . '</error>'],
			$error instanceof SlugBackfillWriteException => $this->partialWriteLines(error: $error),
			default => ['<error>The slug backfill failed: ' . $error->getMessage() . '</error>'],
		};
	}//end lines()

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
