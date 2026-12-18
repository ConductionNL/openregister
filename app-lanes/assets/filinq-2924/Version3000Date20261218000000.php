<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Migration;

use Closure;
use OCA\Filinq\Repair\RenameCollidingSchemaSlugs;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Renames filinq's colliding schema slugs before the register import.
 *
 * A migration, not a repair step: Nextcloud boots the app (and with it the register
 * import) before it runs any of the app's repair steps, pre-migration included, but
 * runs the app's migrations before that boot.
 */
class Version3000Date20261218000000 extends SimpleMigrationStep {
	/**
	 * @param RenameCollidingSchemaSlugs $rename The slug rename.
	 */
	public function __construct(
		private readonly RenameCollidingSchemaSlugs $rename,
	) {
	}

	/**
	 * @param IOutput $output
	 * @param Closure(): ISchemaWrapper $schemaClosure
	 * @param array $options
	 */
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$this->rename->run($output);
	}
}
