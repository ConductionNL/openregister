<?php

/**
 * Adds the `pins` column to `openregister_flows`.
 *
 * The author's pinned step output on the draft: a map of step id to the item
 * list that step stands for while the author works on the steps after it.
 * Only the dry run reads it; the document a live run walks never carries it.
 *
 * Nullable, no default, no backfill. NULL means "this flow pins nothing".
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-pins/spec.md#requirement-an-author-keeps-pinned-step-output-on-the-draft-req-pin-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;

/**
 * Adds the nullable JSON `pins` column to the flows table.
 *
 * @spec openspec/specs/flow-pins/spec.md#requirement-an-author-keeps-pinned-step-output-on-the-draft-req-pin-003
 */
class Version1Date20261211141500 extends TargetedMigrationStep {
	/**
	 * Add the column.
	 *
	 * @param IOutput $output        Migration output.
	 * @param Closure $schemaClosure Schema closure returning an ISchemaWrapper.
	 * @param array   $options       Migration options.
	 *
	 * @return ISchemaWrapper|null The schema, changed when the column was missing.
	 *
	 * @spec openspec/specs/flow-pins/spec.md#requirement-an-author-keeps-pinned-step-output-on-the-draft-req-pin-003
	 */
	#[\Override]
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		if ($schema->hasTable('openregister_flows') === false) {
			$output->info('openregister_flows does not exist yet; nothing to alter.');
			return $schema;
		}

		$table = $schema->getTable('openregister_flows');
		if ($table->hasColumn('pins') === true) {
			return $schema;
		}

		$table->addColumn('pins', Types::JSON, ['notnull' => false, 'default' => null]);

		return $schema;
	}//end changeTargetedSchema()
}//end class
