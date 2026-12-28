<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version002006000Date20251013000000;
use OCA\OpenRegister\Migration\Version1Date20251102160000;
use OCA\OpenRegister\Migration\Version1Date20251105150000;
use OCA\OpenRegister\Migration\Version1Date20251116000000;
use OCA\OpenRegister\Migration\Version1Date20260325000003;
use OCA\OpenRegister\Migration\Version1Date20261114100018;
use OCA\OpenRegister\Migration\Version1Date20261114100300;
use OCA\OpenRegister\Migration\Version1Date20261114130000;
use OCA\OpenRegister\Migration\Version1Date20261114141600;
use OCA\OpenRegister\Migration\Version1Date20261114170013;
use OCA\OpenRegister\Migration\Version1Date20261114180006;
use OCA\OpenRegister\Migration\Version1Date20261114181600;
use OCA\OpenRegister\Tests\Support\MigrationShapeRecorderTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Table-creating migrations create exactly the tables recorded in their golden files.
 *
 * Each golden file under fixtures/golden/ was written from the migration before its table definitions
 * moved into a TableBlueprint. It holds, for an empty schema and for a schema that already has every
 * table, the shape of each created table (columns in order with type and options, primary key, indexes
 * with columns and uniqueness) and every output line.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
class TableMigrationGoldenTest extends TestCase {
	use MigrationShapeRecorderTrait;

	/**
	 * The migrations under test, with the tables each creates.
	 *
	 * @return array<string, array{0: class-string, 1: list<string>}>
	 */
	public static function migrations(): array {
		return [
			'file texts'                       => [Version002006000Date20251013000000::class, ['openregister_file_texts']],
			'agents'                           => [Version1Date20251102160000::class, ['openregister_agents']],
			'conversations and messages'       => [
				Version1Date20251105150000::class,
				['openregister_conversations', 'openregister_messages'],
			],
			'object texts, chunks and entities' => [
				Version1Date20251116000000::class,
				['openregister_object_texts', 'openregister_chunks', 'openregister_entities', 'openregister_entity_relations'],
			],
			'approval chains and steps'        => [
				Version1Date20260325000003::class,
				['openregister_approval_chains', 'openregister_approval_steps'],
			],
			'quality audits, runs and failures' => [
				Version1Date20261114130000::class,
				['openregister_quality_audits', 'openregister_quality_audit_runs', 'openregister_quality_audit_failures'],
			],
			'document moves'                   => [Version1Date20261114100018::class, ['openregister_document_moves']],
			'custody'                          => [Version1Date20261114100300::class, ['openregister_custody']],
			'foreign ids'                      => [Version1Date20261114141600::class, ['openregister_foreign_ids']],
			'flow moments'                     => [Version1Date20261114170013::class, ['openregister_flow_moments']],
			'upload sessions'                  => [Version1Date20261114180006::class, ['openregister_upload_sessions']],
			'id scheme runs'                   => [Version1Date20261114181600::class, ['openregister_id_scheme_runs']],
		];
	}

	#[DataProvider('migrations')]
	public function testTheMigrationCreatesTheRecordedTables(string $class, array $tables): void {
		$shape = [
			'empty'    => $this->recordMigrationShape(migration: new $class()),
			'existing' => $this->recordMigrationShape(migration: new $class(), existing: $tables),
		];

		$this->assertSame($tables, array_keys($shape['empty']['tables']));
		$this->assertSame([], $shape['existing']['tables']);
		$this->assertMatchesGoldenShape(shape: $shape, golden: self::golden(class: $class));
	}

	/**
	 * The golden file of a migration.
	 *
	 * @param string $class The migration class.
	 *
	 * @return string The path.
	 */
	private static function golden(string $class): string {
		return __DIR__ . '/fixtures/golden/' . substr($class, (int) strrpos($class, '\\') + 1) . '.json';
	}
}
