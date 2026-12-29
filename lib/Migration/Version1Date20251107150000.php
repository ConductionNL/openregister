<?php

/**
 * Create feedback table for storing user feedback on AI messages
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Create feedback table for storing user feedback on AI messages
 *
 * @spec openspec/specs/chat-ai/spec.md
 */
class Version1Date20251107150000 extends SimpleMigrationStep {
	/**
	 * The file that describes the feedback table.
	 *
	 * Besides an index per reference, `openregister_feedback_msg_user` finds the existing feedback of a
	 * user on a message.
	 *
	 * @var string
	 */
	private const TABLE_FILE = __DIR__ . '/feedback-table.json';

	/**
	 * Create feedback table for storing user feedback on AI messages
	 *
	 * @param IOutput $output Migration output interface
	 * @param Closure $schemaClosure Schema closure that returns ISchemaWrapper
	 * @param array<array-key, mixed> $options Migration options
	 *
	 * @return null|ISchemaWrapper Updated schema or null
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();
		if ($schema->hasTable('openregister_feedback') === true) {
			return $schema;
		}

		$table = (new MigrationData())->read(file: self::TABLE_FILE);
		(new TableBlueprint(columns: $table['columns'], indexes: $table['indexes']))->createIn(schema: $schema, tableName: 'openregister_feedback');

		return $schema;
	}//end changeSchema()
}//end class
