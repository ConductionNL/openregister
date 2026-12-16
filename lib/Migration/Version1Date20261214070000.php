<?php

/**
 * Adds the Art. 9 and legitimate-interest columns to `openregister_verwerkingsactiviteiten`.
 *
 * OR-PA-1: an activity carries a `specialCategories` flag with a mandatory
 * Art. 9 `specialCategoriesBasis` when set, and a `legitimateInterestAssessment`
 * when its legal basis is legitimate interest. Nullable, no backfill: an
 * existing activity reads as not processing special categories.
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
 * @spec openspec/specs/avg-verwerkingsregister/spec.md#requirement-processing-activities-must-be-art-301-complete-lifecycle-governed-and-versioned-via-the-audit-trail-or-pa-1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;

/**
 * Adds `special_categories`, `special_categories_basis` and `legitimate_interest_assessment`.
 *
 * @spec openspec/specs/avg-verwerkingsregister/spec.md#requirement-processing-activities-must-be-art-301-complete-lifecycle-governed-and-versioned-via-the-audit-trail-or-pa-1
 */
class Version1Date20261214070000 extends TargetedMigrationStep {

	/**
	 * The processing activities table.
	 */
	private const TABLE = 'openregister_verwerkingsactiviteiten';

	/**
	 * Add each column that is still missing.
	 *
	 * @param IOutput $output        Migration output.
	 * @param Closure $schemaClosure Schema closure returning an ISchemaWrapper.
	 * @param array   $options       Migration options.
	 *
	 * @return ISchemaWrapper|null The schema, changed when a column was missing.
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#requirement-processing-activities-must-be-art-301-complete-lifecycle-governed-and-versioned-via-the-audit-trail-or-pa-1
	 */
	#[\Override]
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		if ($schema->hasTable(self::TABLE) === false) {
			$output->info(self::TABLE.' does not exist yet; nothing to alter.');
			return $schema;
		}

		$table = $schema->getTable(self::TABLE);
		if ($table->hasColumn('special_categories') === false) {
			$table->addColumn('special_categories', Types::BOOLEAN, ['notnull' => false, 'default' => false]);
		}

		if ($table->hasColumn('special_categories_basis') === false) {
			$table->addColumn('special_categories_basis', Types::TEXT, ['notnull' => false, 'default' => null]);
		}

		if ($table->hasColumn('legitimate_interest_assessment') === false) {
			$table->addColumn('legitimate_interest_assessment', Types::TEXT, ['notnull' => false, 'default' => null]);
		}

		return $schema;
	}//end changeTargetedSchema()
}//end class
