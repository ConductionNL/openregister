<?php

/**
 * Give a fresh PostgreSQL instance the search extensions its migrations create.
 *
 * `pg_trgm` (Version1Date20260901000000) and `unaccent` with the
 * `openregister_fold()` wrapper (Version1Date20261113140300) are created in the
 * post-schema half of their migrations. Nextcloud runs the migrations of a
 * FRESH install schema-only, which skips every post-schema step, so a fresh
 * instance had neither: object search stayed accent-sensitive and the settings
 * page said "the unaccent extension could not be created", while the trigram
 * indexes were never built. This step runs those two post-schema steps
 * themselves, so their logic stays in one place. Both are idempotent and
 * degrade to a warning where the database role may not create an extension.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Repair
 * @package  OCA\OpenRegister\Repair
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

namespace OCA\OpenRegister\Repair;

use OCA\OpenRegister\Migration\Version1Date20260901000000;
use OCA\OpenRegister\Migration\Version1Date20261113140300;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Throwable;

/**
 * Runs the post-schema steps of the search extension migrations that a fresh install skips.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-object-search-ignores-accents-where-the-database-supports-it
 */
class PrepareSearchExtensions implements IRepairStep {

	/**
	 * Constructor.
	 *
	 * @param Version1Date20260901000000 $trigrams The step creating `pg_trgm`.
	 * @param Version1Date20261113140300 $folding  The step creating `unaccent` and `openregister_fold()`.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-object-search-ignores-accents-where-the-database-supports-it
	 */
	public function __construct(
		private readonly Version1Date20260901000000 $trigrams,
		private readonly Version1Date20261113140300 $folding,
	) {
	}//end __construct()

	/**
	 * The step's name.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-object-search-ignores-accents-where-the-database-supports-it
	 */
	#[\Override]
	public function getName(): string {
		return 'Create the search extensions (pg_trgm, unaccent) a fresh PostgreSQL install skipped';
	}//end getName()

	/**
	 * Run both post-schema steps; a failure of one never stops the other or the install.
	 *
	 * @param IOutput $output The repair output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-object-search-ignores-accents-where-the-database-supports-it
	 */
	#[\Override]
	public function run(IOutput $output): void {
		$noSchema = static fn () => null;
		foreach (['the trigram extension' => $this->trigrams, 'accent folding' => $this->folding] as $what => $step) {
			try {
				$step->postSchemaChange($output, $noSchema, []);
			} catch (Throwable $e) {
				$output->warning(sprintf('Could not prepare %s: %s', $what, $e->getMessage()));
			}
		}
	}//end run()
}//end class
