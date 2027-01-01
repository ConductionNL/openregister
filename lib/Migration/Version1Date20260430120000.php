<?php

/**
 * Migration creating the unified `openregister_translations` sidecar.
 *
 * One row per (object_uuid, property, language). Stores the
 * translated `value` denormalised from the JSONB property + the
 * workflow `status` + the `translator` uid. Single table answers
 * Decisions 1 (status), 3 (per-language search), and 4 (completeness)
 * from the register-i18n architecture pass.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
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

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Migration class creating the openregister_translations sidecar table.
 *
 * @spec openspec/specs/register-i18n/spec.md#requirement-objects-must-store-translations-per-translatable-property-as-language-keyed-json
 */
class Version1Date20260430120000 extends SimpleMigrationStep {
	/**
	 * The file that describes the translations table: one row per object, property and language (the unique slot index),
	 * the translated value as text, its workflow status and translator, and the language, status and object indexes.
	 *
	 * @var string
	 */
	private const TABLE_FILE = __DIR__ . '/translations-table.json';

	/**
	 * Apply the schema change for this migration.
	 *
	 * @param IOutput $output Migration output
	 * @param Closure $schemaClosure Schema closure
	 * @param array<string, mixed> $options Migration options
	 *
	 * @return null|ISchemaWrapper
	 *
	 * @spec openspec/specs/register-i18n/spec.md#requirement-objects-must-store-translations-per-translatable-property-as-language-keyed-json
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();

		if ($schema->hasTable(tableName: 'openregister_translations') === true) {
			return $schema;
		}

		$table = (new MigrationData())->read(file: self::TABLE_FILE);
		(new TableBlueprint(columns: $table['columns'], indexes: $table['indexes']))->createIn(
			schema: $schema,
			tableName: 'openregister_translations'
		);

		return $schema;
	}//end changeSchema()
}//end class
