<?php

/**
 * Seventy-two migrations, from October 2024 to December 2026, whose step only adds columns
 * (and sometimes indexes) to tables an earlier step created.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20241019205009;
use OCA\OpenRegister\Migration\Version1Date20241128221000;
use OCA\OpenRegister\Migration\Version1Date20250102000001;
use OCA\OpenRegister\Migration\Version1Date20250115230511;
use OCA\OpenRegister\Migration\Version1Date20250123120000;
use OCA\OpenRegister\Migration\Version1Date20250125000000;
use OCA\OpenRegister\Migration\Version1Date20250607093617;
use OCA\OpenRegister\Migration\Version1Date20250723110323;
use OCA\OpenRegister\Migration\Version1Date20250813140000;
use OCA\OpenRegister\Migration\Version1Date20250830130000;
use OCA\OpenRegister\Migration\Version1Date20250831120000;
use OCA\OpenRegister\Migration\Version1Date20250831130000;
use OCA\OpenRegister\Migration\Version1Date20250901120000;
use OCA\OpenRegister\Migration\Version1Date20250902140000;
use OCA\OpenRegister\Migration\Version1Date20250902150000;
use OCA\OpenRegister\Migration\Version1Date20251102130000;
use OCA\OpenRegister\Migration\Version1Date20251103130000;
use OCA\OpenRegister\Migration\Version1Date20251105140000;
use OCA\OpenRegister\Migration\Version1Date20251106000001;
use OCA\OpenRegister\Migration\Version1Date20251107140000;
use OCA\OpenRegister\Migration\Version1Date20251107160000;
use OCA\OpenRegister\Migration\Version1Date20251114120000;
use OCA\OpenRegister\Migration\Version1Date20251115000000;
use OCA\OpenRegister\Migration\Version1Date20251201120000;
use OCA\OpenRegister\Migration\Version1Date20251202000000;
use OCA\OpenRegister\Migration\Version1Date20251216110000;
use OCA\OpenRegister\Migration\Version1Date20251220000000;
use OCA\OpenRegister\Migration\Version1Date20260118000000;
use OCA\OpenRegister\Migration\Version1Date20260306120000;
use OCA\OpenRegister\Migration\Version1Date20260308000000;
use OCA\OpenRegister\Migration\Version1Date20260308120000;
use OCA\OpenRegister\Migration\Version1Date20260318120000;
use OCA\OpenRegister\Migration\Version1Date20260322100000;
use OCA\OpenRegister\Migration\Version1Date20260325000000;
use OCA\OpenRegister\Migration\Version1Date20260325120000;
use OCA\OpenRegister\Migration\Version1Date20260326100000;
use OCA\OpenRegister\Migration\Version1Date20260430140000;
use OCA\OpenRegister\Migration\Version1Date20260430180000;
use OCA\OpenRegister\Migration\Version1Date20260502120000;
use OCA\OpenRegister\Migration\Version1Date20260520120000;
use OCA\OpenRegister\Migration\Version1Date20260603000000;
use OCA\OpenRegister\Migration\Version1Date20260614100000;
use OCA\OpenRegister\Migration\Version1Date20260704120000;
use OCA\OpenRegister\Migration\Version1Date20260707000000;
use OCA\OpenRegister\Migration\Version1Date20260712130000;
use OCA\OpenRegister\Migration\Version1Date20260714000000;
use OCA\OpenRegister\Migration\Version1Date20260724000000;
use OCA\OpenRegister\Migration\Version1Date20260728000000;
use OCA\OpenRegister\Migration\Version1Date20260730120000;
use OCA\OpenRegister\Migration\Version1Date20260805000000;
use OCA\OpenRegister\Migration\Version1Date20260805100000;
use OCA\OpenRegister\Migration\Version1Date20260810120000;
use OCA\OpenRegister\Migration\Version1Date20260818090000;
use OCA\OpenRegister\Migration\Version1Date20260901123000;
use OCA\OpenRegister\Migration\Version1Date20260907100000;
use OCA\OpenRegister\Migration\Version1Date20260907170000;
use OCA\OpenRegister\Migration\Version1Date20260916114500;
use OCA\OpenRegister\Migration\Version1Date20260916225200;
use OCA\OpenRegister\Migration\Version1Date20260918101500;
use OCA\OpenRegister\Migration\Version1Date20260918171500;
use OCA\OpenRegister\Migration\Version1Date20260918183000;
use OCA\OpenRegister\Migration\Version1Date20260918223000;
use OCA\OpenRegister\Migration\Version1Date20260918233000;
use OCA\OpenRegister\Migration\Version1Date20260930110000;
use OCA\OpenRegister\Migration\Version1Date20261009150000;
use OCA\OpenRegister\Migration\Version1Date20261010090000;
use OCA\OpenRegister\Migration\Version1Date20261023090000;
use OCA\OpenRegister\Migration\Version1Date20261028180000;
use OCA\OpenRegister\Migration\Version1Date20261111150000;
use OCA\OpenRegister\Migration\Version1Date20261211141500;
use OCA\OpenRegister\Migration\Version1Date20261214070000;
use OCA\OpenRegister\Migration\Version1Date20261221120000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Each step adds exactly its columns and indexes to a table that lacks them, adds nothing on a
 * second run, and skips a table that does not exist instead of failing on it.
 *
 * The steps are run with a plain schema closure, which a TargetedMigrationStep hands straight to
 * the step's own change. The schema is a small stateful fake: what the step adds is there for
 * its later checks, and a column or index added twice, or a missing table read, is recorded so
 * a test fails on it.
 *
 * @covers \OCA\OpenRegister\Migration\Version1Date20241019205009
 * @covers \OCA\OpenRegister\Migration\Version1Date20241128221000
 * @covers \OCA\OpenRegister\Migration\Version1Date20250102000001
 * @covers \OCA\OpenRegister\Migration\Version1Date20250115230511
 * @covers \OCA\OpenRegister\Migration\Version1Date20250123120000
 * @covers \OCA\OpenRegister\Migration\Version1Date20250125000000
 * @covers \OCA\OpenRegister\Migration\Version1Date20250607093617
 * @covers \OCA\OpenRegister\Migration\Version1Date20250723110323
 * @covers \OCA\OpenRegister\Migration\Version1Date20250813140000
 * @covers \OCA\OpenRegister\Migration\Version1Date20250830130000
 * @covers \OCA\OpenRegister\Migration\Version1Date20250831120000
 * @covers \OCA\OpenRegister\Migration\Version1Date20250831130000
 * @covers \OCA\OpenRegister\Migration\Version1Date20250901120000
 * @covers \OCA\OpenRegister\Migration\Version1Date20250902140000
 * @covers \OCA\OpenRegister\Migration\Version1Date20250902150000
 * @covers \OCA\OpenRegister\Migration\Version1Date20251102130000
 * @covers \OCA\OpenRegister\Migration\Version1Date20251103130000
 * @covers \OCA\OpenRegister\Migration\Version1Date20251105140000
 * @covers \OCA\OpenRegister\Migration\Version1Date20251106000001
 * @covers \OCA\OpenRegister\Migration\Version1Date20251107140000
 * @covers \OCA\OpenRegister\Migration\Version1Date20251107160000
 * @covers \OCA\OpenRegister\Migration\Version1Date20251114120000
 * @covers \OCA\OpenRegister\Migration\Version1Date20251115000000
 * @covers \OCA\OpenRegister\Migration\Version1Date20251201120000
 * @covers \OCA\OpenRegister\Migration\Version1Date20251202000000
 * @covers \OCA\OpenRegister\Migration\Version1Date20251216110000
 * @covers \OCA\OpenRegister\Migration\Version1Date20251220000000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260118000000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260306120000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260308000000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260308120000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260318120000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260322100000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260325000000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260325120000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260326100000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260430140000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260430180000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260502120000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260520120000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260603000000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260614100000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260704120000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260707000000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260712130000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260714000000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260724000000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260728000000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260730120000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260805000000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260805100000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260810120000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260818090000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260901123000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260907100000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260907170000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260916114500
 * @covers \OCA\OpenRegister\Migration\Version1Date20260916225200
 * @covers \OCA\OpenRegister\Migration\Version1Date20260918101500
 * @covers \OCA\OpenRegister\Migration\Version1Date20260918171500
 * @covers \OCA\OpenRegister\Migration\Version1Date20260918183000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260918223000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260918233000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260930110000
 * @covers \OCA\OpenRegister\Migration\Version1Date20261009150000
 * @covers \OCA\OpenRegister\Migration\Version1Date20261010090000
 * @covers \OCA\OpenRegister\Migration\Version1Date20261023090000
 * @covers \OCA\OpenRegister\Migration\Version1Date20261028180000
 * @covers \OCA\OpenRegister\Migration\Version1Date20261111150000
 * @covers \OCA\OpenRegister\Migration\Version1Date20261211141500
 * @covers \OCA\OpenRegister\Migration\Version1Date20261214070000
 * @covers \OCA\OpenRegister\Migration\Version1Date20261221120000
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
class AddColumnMigrationsTest extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Tables of the fake schema: name => [columns, indexes].
	 *
	 * @var array<string, array{columns: list<string>, indexes: list<string>}>
	 */
	private array $tables = [];

	/**
	 * Mistakes the step made: a column or index added twice, a missing table read, a table created.
	 *
	 * @var list<string>
	 */
	private array $mistakes = [];

	/**
	 * Older steps that read their table without checking it exists: an earlier step of the same
	 * release always creates it, so the missing-table case does not apply to them.
	 *
	 * @var list<string>
	 */
	private const READ_WITHOUT_CHECK = [
		'Version1Date20241019205009',
		'Version1Date20241128221000',
		'Version1Date20250115230511',
		'Version1Date20250607093617',
	];

	/**
	 * Per step: the class and the tables it changes, each with the columns it adds (in order)
	 * and the indexes it adds.
	 *
	 * @return array<string, array{0: class-string<SimpleMigrationStep>, 1: array<string, array{0: list<string>, 1: list<string>}>}>
	 */
	public static function steps(): array {
		return [
			'Version1Date20241019205009' => [
				Version1Date20241019205009::class,
				[
					'openregister_sources' => [
						['uuid', 'version'],
						['openregister_sources_uuid_index'],
					],
					'openregister_schemas' => [
						['uuid'],
						['openregister_schemas_uuid_index'],
					],
					'openregister_registers' => [
						['uuid', 'version'],
						['openregister_registers_uuid_index'],
					],
					'openregister_objects' => [
						['version'],
						[],
					],
				],
			],
			'Version1Date20241128221000' => [
				Version1Date20241128221000::class,
				[
					'openregister_objects' => [
						['uri', 'files', 'relations'],
						[],
					],
				],
			],
			'Version1Date20250102000001' => [
				Version1Date20250102000001::class,
				[
					'openregister_organisations' => [
						['active'],
						[],
					],
				],
			],
			'Version1Date20250115230511' => [
				Version1Date20250115230511::class,
				[
					'openregister_objects' => [
						['locked', 'owner', 'authorization', 'folder'],
						[],
					],
					'openregister_registers' => [
						['folder'],
						[],
					],
				],
			],
			'Version1Date20250123120000' => [
				Version1Date20250123120000::class,
				[
					'openregister_organisations' => [
						['active'],
						[],
					],
				],
			],
			'Version1Date20250125000000' => [
				Version1Date20250125000000::class,
				[
					'openregister_webhooks' => [
						['configuration'],
						[],
					],
				],
			],
			'Version1Date20250607093617' => [
				Version1Date20250607093617::class,
				[
					'openregister_audit_trails' => [
						['expires'],
						[],
					],
				],
			],
			'Version1Date20250723110323' => [
				Version1Date20250723110323::class,
				[
					'openregister_organisations' => [
						['is_default'],
						[],
					],
				],
			],
			'Version1Date20250813140000' => [
				Version1Date20250813140000::class,
				[
					'openregister_objects' => [
						['slug'],
						[],
					],
				],
			],
			'Version1Date20250830130000' => [
				Version1Date20250830130000::class,
				[
					'openregister_objects' => [
						['schema_version'],
						[],
					],
				],
			],
			'Version1Date20250831120000' => [
				Version1Date20250831120000::class,
				[
					'openregister_search_trails' => [
						['size'],
						[],
					],
				],
			],
			'Version1Date20250831130000' => [
				Version1Date20250831130000::class,
				[
					'openregister_objects' => [
						['expires'],
						[],
					],
				],
			],
			'Version1Date20250901120000' => [
				Version1Date20250901120000::class,
				[
					'openregister_objects' => [
						['summary'],
						[],
					],
				],
			],
			'Version1Date20250902140000' => [
				Version1Date20250902140000::class,
				[
					'openregister_objects' => [
						[],
						['objects_organisation_idx', 'objects_published_idx', 'objects_depublished_idx', 'objects_owner_idx'],
					],
				],
			],
			'Version1Date20250902150000' => [
				Version1Date20250902150000::class,
				[
					'openregister_schemas' => [
						['facets'],
						[],
					],
				],
			],
			'Version1Date20251102130000' => [
				Version1Date20251102130000::class,
				[
					'openregister_applications' => [
						['groups'],
						[],
					],
				],
			],
			'Version1Date20251103130000' => [
				Version1Date20251103130000::class,
				[
					'openregister_organisations' => [
						['authorization'],
						[],
					],
					'openregister_applications' => [
						['authorization'],
						[],
					],
				],
			],
			'Version1Date20251105140000' => [
				Version1Date20251105140000::class,
				[
					'openregister_configurations' => [
						['source_type', 'source_url', 'local_version', 'remote_version', 'last_checked', 'auto_update', 'notification_groups', 'github_repo', 'github_branch', 'github_path', 'schemas', 'objects', 'uuid', 'app', 'organisation'],
						['openregister_config_source_type_idx', 'openregister_config_app_idx'],
					],
				],
			],
			'Version1Date20251106000001' => [
				Version1Date20251106000001::class,
				[
					'openregister_agents' => [
						['request_quota', 'token_quota', 'groups'],
						[],
					],
				],
			],
			'Version1Date20251107140000' => [
				Version1Date20251107140000::class,
				[
					'openregister_configurations' => [
						['views', 'agents', 'sources', 'applications'],
						[],
					],
				],
			],
			'Version1Date20251107160000' => [
				Version1Date20251107160000::class,
				[
					'openregister_file_texts' => [
						['uuid'],
						['file_texts_uuid_idx'],
					],
				],
			],
			'Version1Date20251114120000' => [
				Version1Date20251114120000::class,
				[
					'openregister_schemas' => [
						['all_of', 'one_of', 'any_of'],
						[],
					],
				],
			],
			'Version1Date20251115000000' => [
				Version1Date20251115000000::class,
				[
					'openregister_configurations' => [
						['is_local', 'sync_enabled', 'sync_interval', 'last_sync_date', 'sync_status', 'openregister'],
						[],
					],
				],
			],
			'Version1Date20251201120000' => [
				Version1Date20251201120000::class,
				[
					'openregister_views' => [
						['organisation'],
						['views_organisation_index'],
					],
				],
			],
			'Version1Date20251202000000' => [
				Version1Date20251202000000::class,
				[
					'openregister_schemas' => [
						['published', 'depublished'],
						[],
					],
					'openregister_registers' => [
						['published', 'depublished'],
						[],
					],
				],
			],
			'Version1Date20251216110000' => [
				Version1Date20251216110000::class,
				[
					'openregister_webhook_logs' => [
						['request_body'],
						[],
					],
				],
			],
			'Version1Date20251220000000' => [
				Version1Date20251220000000::class,
				[
					'openregister_registers' => [
						['configuration'],
						[],
					],
				],
			],
			'Version1Date20260118000000' => [
				Version1Date20260118000000::class,
				[
					'openregister_organisations' => [
						['active'],
						[],
					],
				],
			],
			'Version1Date20260306120000' => [
				Version1Date20260306120000::class,
				[
					'openregister_schemas' => [
						['hooks'],
						[],
					],
				],
			],
			'Version1Date20260308000000' => [
				Version1Date20260308000000::class,
				[
					'openregister_configurations' => [
						['mappings'],
						[],
					],
				],
			],
			'Version1Date20260308120000' => [
				Version1Date20260308120000::class,
				[
					'openregister_webhooks' => [
						['mapping'],
						[],
					],
				],
			],
			'Version1Date20260318120000' => [
				Version1Date20260318120000::class,
				[
					'openregister_registers' => [
						['languages'],
						[],
					],
				],
			],
			'Version1Date20260322100000' => [
				Version1Date20260322100000::class,
				[
					'openregister_audit_trails' => [
						['hash', 'previous_hash'],
						['idx_audit_hash'],
					],
				],
			],
			'Version1Date20260325000000' => [
				Version1Date20260325000000::class,
				[
					'openregister_objects' => [
						['tmlo'],
						[],
					],
				],
			],
			'Version1Date20260325120000' => [
				Version1Date20260325120000::class,
				[
					'openregister_files' => [
						['description', 'category', 'locked_by', 'locked_at', 'lock_expires', 'download_count'],
						[],
					],
				],
			],
			'Version1Date20260326100000' => [
				Version1Date20260326100000::class,
				[
					'openregister_registers' => [
						['_mail', '_contacts', '_notes', '_todos', '_calendar', '_talk', '_deck'],
						[],
					],
					'openregister_schemas' => [
						['_mail', '_contacts', '_notes', '_todos', '_calendar', '_talk', '_deck'],
						[],
					],
					'openregister_organisations' => [
						['_mail', '_contacts', '_notes', '_todos', '_calendar', '_talk', '_deck'],
						[],
					],
				],
			],
			'Version1Date20260430140000' => [
				Version1Date20260430140000::class,
				[
					'openregister_registers' => [
						['type'],
						['idx_registers_type'],
					],
				],
			],
			'Version1Date20260430180000' => [
				Version1Date20260430180000::class,
				[
					'openregister_entity_relations' => [
						['register_id', 'schema_id', 'object_uuid'],
						['idx_relations_register_schema', 'idx_relations_object_uuid'],
					],
				],
			],
			'Version1Date20260502120000' => [
				Version1Date20260502120000::class,
				[
					'openregister_audit_trails' => [
						['import_job_id'],
						['idx_audit_trails_import_job_id'],
					],
				],
			],
			'Version1Date20260520120000' => [
				Version1Date20260520120000::class,
				[
					'openregister_translations' => [
						['source_language'],
						['idx_translations_source_lang'],
					],
				],
			],
			'Version1Date20260603000000' => [
				Version1Date20260603000000::class,
				[
					'openregister_entity_relations' => [
						['bases'],
						[],
					],
				],
			],
			'Version1Date20260614100000' => [
				Version1Date20260614100000::class,
				[
					'openregister_sources' => [
						['sync_enabled', 'sync_schedule', 'sync_interval', 'last_sync_date', 'last_sync_status', 'last_sync_token', 'auth_type', 'auth_config', 'mapping_id', 'target_register', 'target_schema', 'conflict_strategy', 'delete_strategy', 'batch_size'],
						['sources_sync_enabled_idx'],
					],
				],
			],
			'Version1Date20260704120000' => [
				Version1Date20260704120000::class,
				[
					'openregister_conversations' => [
						['owner'],
						[],
					],
				],
			],
			'Version1Date20260707000000' => [
				Version1Date20260707000000::class,
				[
					'openregister_audit_trails' => [
						[],
						['idx_audit_register_schema'],
					],
				],
			],
			'Version1Date20260712130000' => [
				Version1Date20260712130000::class,
				[
					'openregister_audit_trails' => [
						['tool_id', 'params_digest', 'result_summary'],
						['idx_audit_trails_tool_id'],
					],
				],
			],
			'Version1Date20260714000000' => [
				Version1Date20260714000000::class,
				[
					'openregister_scheduled_reports' => [
						['delivery_mode', 'recipients'],
						[],
					],
				],
			],
			'Version1Date20260724000000' => [
				Version1Date20260724000000::class,
				[
					'openregister_views' => [
						['presentation'],
						[],
					],
				],
			],
			'Version1Date20260728000000' => [
				Version1Date20260728000000::class,
				[
					'openregister_applications' => [
						['user_quota', 'group_quota'],
						[],
					],
				],
			],
			'Version1Date20260730120000' => [
				Version1Date20260730120000::class,
				[
					'openregister_flow_runs' => [
						[],
						['or_flowrun_org_status_idx'],
					],
				],
			],
			'Version1Date20260805000000' => [
				Version1Date20260805000000::class,
				[
					'openregister_audit_trails' => [
						['purged_at'],
						['or_audit_purged_at_idx'],
					],
				],
			],
			'Version1Date20260805100000' => [
				Version1Date20260805100000::class,
				[
					'openregister_flows' => [
						['status', 'status_message', 'last_run_uuid', 'last_run_status', 'last_run_message', 'last_run_at'],
						[],
					],
				],
			],
			'Version1Date20260810120000' => [
				Version1Date20260810120000::class,
				[
					'openregister_flows' => [
						['annotations'],
						[],
					],
				],
			],
			'Version1Date20260818090000' => [
				Version1Date20260818090000::class,
				[
					'openregister_flows' => [
						['application_slug'],
						['or_flow_app_slug_idx'],
					],
				],
			],
			'Version1Date20260901123000' => [
				Version1Date20260901123000::class,
				[
					'openregister_flow_runs' => [
						[],
						['or_flowrun_org_subject_idx'],
					],
				],
			],
			'Version1Date20260907100000' => [
				Version1Date20260907100000::class,
				[
					'openregister_flow_versions' => [
						['semver', 'semver_source'],
						[],
					],
					'openregister_flows' => [
						['semver', 'semver_source'],
						[],
					],
				],
			],
			'Version1Date20260907170000' => [
				Version1Date20260907170000::class,
				[
					'openregister_flow_runs' => [
						['subjects'],
						[],
					],
				],
			],
			'Version1Date20260916114500' => [
				Version1Date20260916114500::class,
				[
					'openregister_notification_history' => [
						[],
						['or_notif_hist_status_idx'],
					],
				],
			],
			'Version1Date20260916225200' => [
				Version1Date20260916225200::class,
				[
					'openregister_audit_trails' => [
						['consumer'],
						['or_audit_consumer_idx'],
					],
				],
			],
			'Version1Date20260918101500' => [
				Version1Date20260918101500::class,
				[
					'openregister_tasks' => [
						['kind'],
						['or_tasks_kind'],
					],
				],
			],
			'Version1Date20260918171500' => [
				Version1Date20260918171500::class,
				[
					'openregister_audit_trails' => [
						['cause', 'cause_run'],
						['or_audit_cause'],
					],
				],
			],
			'Version1Date20260918183000' => [
				Version1Date20260918183000::class,
				[
					'openregister_views' => [
						['shared_with'],
						[],
					],
				],
			],
			'Version1Date20260918223000' => [
				Version1Date20260918223000::class,
				[
					'openregister_flow_timers' => [
						['roll_to_working_day', 'unrolled_at', 'rolled_by'],
						[],
					],
					'openregister_flow_timer_events' => [
						['unrolled_at', 'rolled_by'],
						[],
					],
				],
			],
			'Version1Date20260918233000' => [
				Version1Date20260918233000::class,
				[
					'openregister_views' => [
						['alert', 'alert_state', 'alert_evaluated_at'],
						['idx_or_view_alert_due'],
					],
				],
			],
			'Version1Date20260930110000' => [
				Version1Date20260930110000::class,
				[
					'openregister_schemas' => [
						['draft'],
						[],
					],
				],
			],
			'Version1Date20261009150000' => [
				Version1Date20261009150000::class,
				[
					'openregister_export_profiles' => [
						['retention_days'],
						[],
					],
				],
			],
			'Version1Date20261010090000' => [
				Version1Date20261010090000::class,
				[
					'openregister_tasks' => [
						['blocked_by'],
						['or_tasks_blocked_by'],
					],
				],
			],
			'Version1Date20261023090000' => [
				Version1Date20261023090000::class,
				[
					'openregister_organisations' => [
						['user_quota', 'object_quota', 'object_quota_schema'],
						[],
					],
				],
			],
			'Version1Date20261028180000' => [
				Version1Date20261028180000::class,
				[
					'openregister_email_links' => [
						['sender_name'],
						[],
					],
				],
			],
			'Version1Date20261111150000' => [
				Version1Date20261111150000::class,
				[
					'openregister_federated_shares' => [
						['expires_at'],
						[],
					],
				],
			],
			'Version1Date20261211141500' => [
				Version1Date20261211141500::class,
				[
					'openregister_flows' => [
						['pins'],
						[],
					],
				],
			],
			'Version1Date20261214070000' => [
				Version1Date20261214070000::class,
				[
					'openregister_verwerkingsactiviteiten' => [
						['special_categories', 'special_categories_basis', 'legitimate_interest_assessment'],
						[],
					],
				],
			],
			'Version1Date20261221120000' => [
				Version1Date20261221120000::class,
				[
					'openregister_flows' => [
						['slug', 'configuration'],
						['or_flows_org_app_slug', 'or_flows_configuration'],
					],
				],
			],
		];
	}//end steps()

	/**
	 * The steps that check their table exists before they read it.
	 *
	 * @return array<string, array{0: class-string<SimpleMigrationStep>, 1: array<string, array{0: list<string>, 1: list<string>}>}>
	 */
	public static function stepsThatCheckTheirTable(): array {
		return array_diff_key(self::steps(), array_flip(self::READ_WITHOUT_CHECK));
	}//end stepsThatCheckTheirTable()

	/**
	 * A table that lacks the step's columns gets exactly those columns, in order, and its indexes.
	 *
	 * @param class-string<SimpleMigrationStep> $class The step.
	 * @param array<string, array{0: list<string>, 1: list<string>}> $tables The tables it changes.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/unit-test-coverage/tasks.md
	 */
	#[DataProvider('steps')]
	public function testATableWithoutTheColumnsGetsThem(string $class, array $tables): void {
		foreach (array_keys($tables) as $name) {
			$this->tables[$name] = ['columns' => ['id'], 'indexes' => []];
		}

		$this->runStep($class);

		foreach ($tables as $name => [$columns, $indexes]) {
			$this->assertSame(array_merge(['id'], $columns), $this->tables[$name]['columns'], $name);
			$this->assertEqualsCanonicalizing($indexes, $this->tables[$name]['indexes'], $name);
		}

		$this->assertSame([], $this->mistakes);
	}//end testATableWithoutTheColumnsGetsThem()

	/**
	 * Run a second time, the step adds nothing.
	 *
	 * @param class-string<SimpleMigrationStep> $class The step.
	 * @param array<string, array{0: list<string>, 1: list<string>}> $tables The tables it changes.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/unit-test-coverage/tasks.md
	 */
	#[DataProvider('steps')]
	public function testASecondRunAddsNothing(string $class, array $tables): void {
		foreach (array_keys($tables) as $name) {
			$this->tables[$name] = ['columns' => ['id'], 'indexes' => []];
		}

		$this->runStep($class);
		$after = $this->tables;
		$this->runStep($class);

		$this->assertSame($after, $this->tables);
		$this->assertSame([], $this->mistakes);
	}//end testASecondRunAddsNothing()

	/**
	 * Without its tables the step reads, creates and adds nothing.
	 *
	 * @param class-string<SimpleMigrationStep> $class The step.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/unit-test-coverage/tasks.md
	 */
	#[DataProvider('stepsThatCheckTheirTable')]
	public function testAMissingTableIsSkipped(string $class): void {
		$this->runStep($class);

		$this->assertSame([], $this->tables);
		$this->assertSame([], $this->mistakes);
	}//end testAMissingTableIsSkipped()

	/**
	 * Runs the step against the fake schema, with a plain closure.
	 *
	 * @param class-string<SimpleMigrationStep> $class The step.
	 *
	 * @return void
	 */
	private function runStep(string $class): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(fn (string $name): bool => isset($this->tables[$name]));
		$schema->method('createTable')->willReturnCallback(
			function (string $name) {
				$this->mistakes[] = 'created ' . $name;
				$this->tables[$name] = ['columns' => [], 'indexes' => []];
				return $this->fakeTable($name);
			}
		);
		$schema->method('getTable')->willReturnCallback(
			function (string $name) {
				if (isset($this->tables[$name]) === false) {
					$this->mistakes[] = 'read missing ' . $name;
					$this->tables[$name] = ['columns' => [], 'indexes' => []];
				}

				return $this->fakeTable($name);
			}
		);

		/** @var SimpleMigrationStep $step */
		$step = new $class();
		$step->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []);
	}//end runStep()

	/**
	 * A table mock that reads and writes the fake schema's state for one table.
	 *
	 * @param string $name The table.
	 *
	 * @return \PHPUnit\Framework\MockObject\MockObject
	 */
	private function fakeTable(string $name) {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(fn (string $column): bool => in_array($column, $this->tables[$name]['columns'], true));
		$table->method('hasIndex')->willReturnCallback(fn (string $index): bool => in_array($index, $this->tables[$name]['indexes'], true));
		$table->method('addColumn')->willReturnCallback(
			function (string $column) use ($name) {
				if (in_array($column, $this->tables[$name]['columns'], true) === true) {
					$this->mistakes[] = 'column twice ' . $name . '.' . $column;
				}

				$this->tables[$name]['columns'][] = $column;
				return $this->createColumnMock();
			}
		);
		$addIndex = function (?string $index) use ($name, $table) {
			if (in_array((string)$index, $this->tables[$name]['indexes'], true) === true) {
				$this->mistakes[] = 'index twice ' . $name . '.' . $index;
			}

			$this->tables[$name]['indexes'][] = (string)$index;
			return $table;
		};
		$table->method('addIndex')->willReturnCallback(fn (array $columns, ?string $index = null) => $addIndex($index));
		$table->method('addUniqueIndex')->willReturnCallback(fn (array $columns, ?string $index = null) => $addIndex($index));

		return $table;
	}//end fakeTable()
}//end class
