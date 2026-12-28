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
use OCA\OpenRegister\Migration\Version1Date20261113140000;
use OCA\OpenRegister\Migration\Version1Date20261113200100;
use OCA\OpenRegister\Migration\Version1Date20261113200000;
use OCA\OpenRegister\Migration\Version1Date20261113190000;
use OCA\OpenRegister\Migration\Version1Date20261113140200;
use OCA\OpenRegister\Migration\Version1Date20261113120000;
use OCA\OpenRegister\Migration\Version1Date20261113100000;
use OCA\OpenRegister\Migration\Version1Date20261112000000;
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
			'text disclosures'                 => [Version1Date20261113140000::class, ['openregister_text_disclosures']],
			'mail headers'                     => [Version1Date20261113200100::class, ['openregister_mail_headers']],
			'text signatures'                  => [Version1Date20261113200000::class, ['openregister_text_signatures']],
			'scheduled messages'               => [Version1Date20261113190000::class, ['openregister_scheduled_messages']],
			'object drafts'                    => [Version1Date20261113140200::class, ['openregister_object_drafts']],
			'automation records'               => [Version1Date20261113120000::class, ['openregister_automation_records']],
			'file digests'                     => [Version1Date20261113100000::class, ['openregister_file_digests']],
			'config bindings'                  => [Version1Date20261112000000::class, ['openregister_config_bindings']],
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
