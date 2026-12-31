<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version002006000Date20251013000000;
use OCA\OpenRegister\Migration\Version1Date20250410070338;
use OCA\OpenRegister\Migration\Version1Date20251102160000;
use OCA\OpenRegister\Migration\Version1Date20251105150000;
use OCA\OpenRegister\Migration\Version1Date20251116000000;
use OCA\OpenRegister\Migration\Version1Date20260322000000;
use OCA\OpenRegister\Migration\Version1Date20260325000003;
use OCA\OpenRegister\Migration\Version1Date20261113140000;
use OCA\OpenRegister\Migration\Version1Date20261113200100;
use OCA\OpenRegister\Migration\Version1Date20261113200000;
use OCA\OpenRegister\Migration\Version1Date20261113190000;
use OCA\OpenRegister\Migration\Version1Date20261113140200;
use OCA\OpenRegister\Migration\Version1Date20261113120000;
use OCA\OpenRegister\Migration\Version1Date20261113100000;
use OCA\OpenRegister\Migration\Version1Date20261112000000;
use OCA\OpenRegister\Migration\Version1Date20261114100018;
use OCA\OpenRegister\Migration\Version1Date20261114100300;
use OCA\OpenRegister\Migration\Version1Date20261114141600;
use OCA\OpenRegister\Migration\Version1Date20261114170013;
use OCA\OpenRegister\Migration\Version1Date20261114180006;
use OCA\OpenRegister\Migration\Version1Date20261114181600;
use OCA\OpenRegister\Migration\Version1Date20261125110000;
use OCA\OpenRegister\Migration\Version1Date20260901180000;
use OCA\OpenRegister\Migration\Version1Date20260502190000;
use OCA\OpenRegister\Migration\Version1Date20260502200000;
use OCA\OpenRegister\Migration\Version1Date20260511120000;
use OCA\OpenRegister\Migration\Version1Date20260710000000;
use OCA\OpenRegister\Migration\Version1Date20260306000000;
use OCA\OpenRegister\Migration\Version1Date20260430120000;
use OCA\OpenRegister\Migration\Version1Date20260502130000;
use OCA\OpenRegister\Migration\Version1Date20260511100000;
use OCA\OpenRegister\Migration\Version1Date20260430160000;
use OCA\OpenRegister\Migration\Version1Date20261205140000;
use OCA\OpenRegister\Migration\Version1Date20261205150000;
use OCA\OpenRegister\Migration\Version1Date20261208230000;
use OCA\OpenRegister\Migration\Version1Date20261209030000;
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
			'document moves'                   => [Version1Date20261114100018::class, ['openregister_document_moves']],
			'custody'                          => [Version1Date20261114100300::class, ['openregister_custody']],
			'foreign ids'                      => [Version1Date20261114141600::class, ['openregister_foreign_ids']],
			'flow moments'                     => [Version1Date20261114170013::class, ['openregister_flow_moments']],
			'upload sessions'                  => [Version1Date20261114180006::class, ['openregister_upload_sessions']],
			'id scheme runs'                   => [Version1Date20261114181600::class, ['openregister_id_scheme_runs']],
			'entry closures'                   => [Version1Date20261125110000::class, ['openregister_entry_closures']],
			'task sequences'                   => [Version1Date20260901180000::class, ['openregister_task_sequences']],
			'configurations'                   => [Version1Date20250410070338::class, ['openregister_configurations']],
			'notification read state'          => [Version1Date20260502190000::class, ['openregister_notification_readstate']],
			'notification subscriptions'       => [Version1Date20260502200000::class, ['openregister_notification_subscriptions']],
			'notification dispatch log'        => [Version1Date20260511120000::class, ['openregister_notif_dispatch_log']],
			'federated shares'                 => [Version1Date20260710000000::class, ['openregister_federated_shares']],
			'tenant usage'                     => [Version1Date20260322000000::class, ['openregister_tenant_usage']],
			'workflow engines'                 => [Version1Date20260306000000::class, ['openregister_workflow_engines']],
			'translations'                     => [Version1Date20260430120000::class, ['openregister_translations']],
			'files'                            => [Version1Date20260502130000::class, ['openregister_files']],
			'tenant keys'                      => [Version1Date20260511100000::class, ['openregister_tenant_keys']],
			'processing activities'            => [Version1Date20260430160000::class, ['openregister_verwerkingsactiviteiten']],
			'search index'                     => [Version1Date20261205140000::class, ['openregister_search_index']],
			'object index'                     => [Version1Date20261205150000::class, ['openregister_object_index']],
			'audit tombstones'                 => [Version1Date20261208230000::class, ['openregister_audit_tombstones']],
			'import provenance'                => [Version1Date20261209030000::class, ['openregister_import_provenance']],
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
