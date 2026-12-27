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
	 * The lines written after a change, in order.
	 *
	 * @var list<string>
	 */
	private const SUMMARY = [
		'',
		'🎉 Embedding model tracking added successfully!',
		'',
		'📊 Summary:',
		'   • embedding_model column added to vectors table',
		'   • Index created for efficient model filtering',
		'',
		'✨ Features enabled:',
		'   • Track which model generated each vector',
		'   • Detect when embedding model changes',
		'   • Warn users to regenerate vectors after model change',
		'   • Selectively delete vectors by model',
		'',
		'⚠️  IMPORTANT:',
		'   • Existing vectors have NULL embedding_model',
		'   • New vectors will track their model automatically',
		'   • If you change embedding models, DELETE ALL VECTORS and re-vectorize',
		'',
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
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ISchemaWrapper|null {
		$schema = $schemaClosure();

		$output->info(message: '🏗️  Adding embedding model tracking to vectors...');

		if ($schema->hasTable('openregister_vectors') === false) {
			$output->warning(message: '  ⚠️  vectors table not found - skipping model tracking migration');
			return $schema;
		}

		$table   = $schema->getTable('openregister_vectors');
		$updated = $this->addColumn(table: $table, output: $output);
		$updated = $this->addIndex(table: $table, output: $output) || $updated;

		if ($updated === false) {
			$output->info(message: '');
			$output->info(message: 'ℹ️  No changes needed - embedding model tracking already configured');
			return $schema;
		}

		foreach (self::SUMMARY as $line) {
			$output->info(message: $line);
		}

		return $schema;
	}//end changeSchema()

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
		$table->addColumn(
			'embedding_model',
			Types::STRING,
			[
				'notnull' => false,
				'length' => 255,
				'default' => null,
				'comment' => 'Embedding model used to generate this vector',
			]
		);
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
