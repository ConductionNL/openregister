<?php

/**
 * Vector Embedding Model Tracking Migration
 *
 * This migration adds embedding_model column to track which model was used
 * to generate each vector. This is critical for detecting when embedding models
 * change and vectors need to be regenerated.
 *
 * Changes:
 * - openregister_vectors: ADD embedding_model column (string, nullable)
 * - openregister_vectors: ADD index on embedding_model for filtering
 *
 * Use Cases:
 * - Detect when embedding model has changed
 * - Warn users that vectors need regeneration
 * - Filter vectors by model for selective deletion
 * - Track model usage and migration status
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2025 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use Doctrine\DBAL\Schema\Table;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\ITable;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Migration to add embedding model tracking to vectors
 *
 * When embedding models change, all existing vectors become invalid
 * because they were created with different model weights/dimensions.
 * This migration adds tracking to detect and manage model changes.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 */
class Version1Date20251111000000 extends SimpleMigrationStep {

	/**
	 * The JSON file beside this migration that holds the summary lines printed once the column is in place.
	 */
	private const DATA_FILE = __DIR__ . '/embedding-model-summary.json';

	/**
	 * The column options of vectors.embedding_model.
	 */
	private const EMBEDDING_MODEL_OPTIONS = [
		'notnull' => false,
		'length'  => 255,
		'default' => null,
		'comment' => 'Embedding model used to generate this vector',
	];

	/**
	 * Add embedding_model column to vectors table
	 *
	 * @param IOutput $output Migration output interface
	 * @param Closure $schemaClosure Schema closure
	 * @param array $options Migration options
	 *
	 * @return ISchemaWrapper|null Updated schema or null if no changes
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();

		$output->info(message: '🏗️  Adding embedding model tracking to vectors...');

		if ($schema->hasTable('openregister_vectors') === false) {
			$output->warning(message: '  ⚠️  vectors table not found - skipping model tracking migration');
			return $schema;
		}

		if ($this->addColumnAndIndex(table: $schema->getTable('openregister_vectors'), output: $output) === false) {
			$output->info(message: '');
			$output->info(message: 'ℹ️  No changes needed - embedding model tracking already configured');
			return $schema;
		}

		$this->printSummary(output: $output);

		return $schema;
	}//end changeSchema()

	/**
	 * Add the column and then the index; both are attempted whatever the first answers.
	 *
	 * @param mixed   $table  The table: Doctrine's Table before Nextcloud 35, ITable from 35 on, so it carries no type hint.
	 * @param IOutput $output Migration output
	 *
	 * @return bool True when either one changed the table.
	 */
	private function addColumnAndIndex($table, IOutput $output): bool {
		$added = $this->addColumn(table: $table, output: $output);
		return $this->addIndex(table: $table, output: $output) || $added;
	}//end addColumnAndIndex()

	/**
	 * Print the migration's summary lines.
	 *
	 * @param IOutput $output Migration output
	 *
	 * @return void
	 */
	private function printSummary(IOutput $output): void {
		foreach ((new MigrationData())->read(file: self::DATA_FILE)['summary'] as $line) {
			$output->info(message: $line);
		}
	}//end printSummary()

	/**
	 * Add the embedding_model column (the model that generated each vector), or report that it exists.
	 *
	 * @param ITable|Table $table  The vectors table: Doctrine's Table before Nextcloud 35, ITable from 35 on, so it carries no type hint.
	 * @param IOutput      $output Output interface.
	 *
	 * @return bool Whether the column was added.
	 */
	private function addColumn($table, IOutput $output): bool {
		if ($table->hasColumn('embedding_model') === true) {
			$output->info(message: '  ℹ️  vectors.embedding_model column already exists');
			return false;
		}

		$output->info(message: '  📝 Adding vectors.embedding_model column');
		$table->addColumn('embedding_model', Types::STRING, self::EMBEDDING_MODEL_OPTIONS);
		$output->info(message: '    ✅ vectors.embedding_model column added');

		return true;
	}//end addColumn()

	/**
	 * Add the index on embedding_model.
	 *
	 * The existence check runs again after the add, as it always has, so a fresh add also reports the index as existing.
	 *
	 * @param ITable|Table $table  The vectors table (see addColumn() for the missing type hint).
	 * @param IOutput      $output Output interface.
	 *
	 * @return bool Whether the index was added.
	 */
	private function addIndex($table, IOutput $output): bool {
		$added = false;
		if ($table->hasIndex('embedding_model_idx') === false) {
			$output->info(message: '  📝 Adding index on embedding_model column');

			$table->addIndex(['embedding_model'], 'embedding_model_idx');

			$output->info(message: '    ✅ Index on embedding_model column added');
			$added = true;
		}

		if ($table->hasIndex('embedding_model_idx') === true) {
			$output->info(message: '  ℹ️  Index on embedding_model column already exists');
		}

		return $added;
	}//end addIndex()

	/**
	 * Post-schema change operations
	 *
	 * @param IOutput $output Migration output interface
	 * @param Closure $schemaClosure Schema closure
	 * @param array $options Migration options
	 *
	 * @return void
	 */
	#[\Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$output->info(message: '');
		$output->info('📖 Migration Notes:');
		$output->info(message: '   • All new vectors will automatically track their embedding model');
		$output->info(message: '   • Existing vectors (NULL model) are assumed to use current config');
		$output->info(message: '   • System will warn if model changes and vectors exist');
		$output->info('   • Use "Clear All Embeddings" action to remove vectors after model change');
		$output->info(message: '');
		$output->info(message: '✅ Migration completed successfully');
	}//end postSchemaChange()
}//end class
