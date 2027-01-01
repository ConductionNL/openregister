<?php

/**
 * Five small mappers against the tables the app's migrations create.
 *
 * Their golden tests pin the query shape on a mocked query builder, which accepts
 * any column name and any ordering. These tests run the readers and writers as SQL
 * against the migrated tables: analytics series by key, configuration deployments
 * by uuid and newest first, export profiles by uuid and owner, migration packs by
 * slug, and task projection state per task and surface.
 *
 * It needs a Nextcloud server's classes for the migrated tables, like the other
 * MigratedSqliteDatabase tests, so it runs in CI and not in a bare clone.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\AnalyticsSeriesMapper;
use OCA\OpenRegister\Db\ConfigurationDeployment;
use OCA\OpenRegister\Db\ConfigurationDeploymentMapper;
use OCA\OpenRegister\Db\ExportProfile;
use OCA\OpenRegister\Db\ExportProfileMapper;
use OCA\OpenRegister\Db\MigrationPack;
use OCA\OpenRegister\Db\MigrationPackMapper;
use OCA\OpenRegister\Db\TaskProjectionState;
use OCA\OpenRegister\Db\TaskProjectionStateMapper;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\AnalyticsSeriesMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\ConfigurationDeploymentMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\ExportProfileMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\MigrationPackMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\TaskProjectionStateMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\AnalyticsSeries::class)]
#[UsesClass(\OCA\OpenRegister\Db\ConfigurationDeployment::class)]
#[UsesClass(\OCA\OpenRegister\Db\ExportProfile::class)]
#[UsesClass(\OCA\OpenRegister\Db\MigrationPack::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskProjectionState::class)]
#[UsesClass(\OCA\OpenRegister\Db\LinkColumn::class)]
#[UsesTrait(\OCA\OpenRegister\Db\SelectByColumnTrait::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\HydrationKey::class)]
class SmallMappersMigratedTest extends TestCase {

	private MigratedSqliteDatabase $database;

	protected function setUp(): void {
		$this->database = new MigratedSqliteDatabase(
			$this,
			[
				'openregister_analytics_series',
				'openregister_config_deployments',
				'openregister_export_profiles',
				'openregister_migration_packs',
				'openregister_task_projections',
			]
		);
	}//end setUp()

	/**
	 * A series is found by its key; an unknown key answers null.
	 *
	 * @return void
	 */
	public function testAnalyticsSeriesFindByKey(): void {
		foreach (['visits', 'cases'] as $key) {
			$this->database->insert(
				'openregister_analytics_series',
				[
					'series_key' => $key,
					'title'      => 'Series ' . $key,
					'chart_type' => 'line',
					'created_by' => 'ines',
					'created_at' => '2026-12-01 09:00:00',
					'updated_at' => '2026-12-01 09:00:00',
				]
			);
		}

		$mapper = new AnalyticsSeriesMapper(db: $this->database->idbConnection());

		$this->assertSame('Series cases', $mapper->findByKey(seriesKey: 'cases')?->getTitle());
		$this->assertNull($mapper->findByKey(seriesKey: 'none'));
	}//end testAnalyticsSeriesFindByKey()

	/**
	 * A new deployment gets a uuid, the applied state, a deploy time and its change count.
	 *
	 * @return void
	 */
	public function testConfigurationDeploymentCreateFillsIdentityAndCount(): void {
		$mapper = new ConfigurationDeploymentMapper(db: $this->database->idbConnection());

		$created = $mapper->createFromArray(
			[
				'name'       => 'First',
				'deployedBy' => 'ines',
				'changes'    => [['op' => 'add'], ['op' => 'remove']],
			]
		);

		$read = $mapper->findByUuid(uuid: (string) $created->getUuid());
		$this->assertSame('First', $read->getName());
		$this->assertSame(ConfigurationDeployment::STATE_APPLIED, $read->getState());
		$this->assertSame(2, $read->getChangeCount());
		$this->assertNotNull($read->getDeployedAt());
		$this->assertSame(36, strlen((string) $read->getUuid()));
	}//end testConfigurationDeploymentCreateFillsIdentityAndCount()

	/**
	 * Given values for uuid, state and deploy time are kept.
	 *
	 * @return void
	 */
	public function testConfigurationDeploymentCreateKeepsGivenIdentity(): void {
		$mapper = new ConfigurationDeploymentMapper(db: $this->database->idbConnection());

		$mapper->createFromArray(
			[
				'uuid'       => '11111111-1111-4111-8111-111111111111',
				'name'       => 'Rollback',
				'state'      => ConfigurationDeployment::STATE_ROLLED_BACK,
				'deployedAt' => new DateTime('2026-11-01 08:00:00'),
			]
		);

		$read = $mapper->findByUuid(uuid: '11111111-1111-4111-8111-111111111111');
		$this->assertSame(ConfigurationDeployment::STATE_ROLLED_BACK, $read->getState());
		$this->assertSame('2026-11-01', $read->getDeployedAt()?->format('Y-m-d'));
		$this->assertSame(0, $read->getChangeCount());
	}//end testConfigurationDeploymentCreateKeepsGivenIdentity()

	/**
	 * The history comes back newest first, capped by the limit; an unknown uuid throws.
	 *
	 * @return void
	 */
	public function testConfigurationDeploymentHistoryNewestFirst(): void {
		$mapper = new ConfigurationDeploymentMapper(db: $this->database->idbConnection());
		foreach (['one', 'two', 'three'] as $name) {
			$mapper->createFromArray(['name' => $name]);
		}

		$names = static fn (array $rows): array => array_map(
			static fn (ConfigurationDeployment $row): ?string => $row->getName(),
			$rows
		);

		$this->assertSame(['three', 'two', 'one'], $names($mapper->findHistory()));
		$this->assertSame(['three', 'two'], $names($mapper->findHistory(limit: 2)));

		$this->expectException(DoesNotExistException::class);
		$mapper->findByUuid(uuid: 'missing');
	}//end testConfigurationDeploymentHistoryNewestFirst()

	/**
	 * Export profiles by id, uuid, owner (in id order) and all.
	 *
	 * @return void
	 */
	public function testExportProfileReaders(): void {
		$rows = [
			['uuid' => 'p-1', 'owner' => 'ines', 'name' => 'Ines one'],
			['uuid' => 'p-2', 'owner' => 'karel', 'name' => 'Karel one'],
			['uuid' => 'p-3', 'owner' => 'ines', 'name' => 'Ines two'],
		];
		foreach ($rows as $row) {
			$this->database->insert(
				'openregister_export_profiles',
				$row + [
					'register_id' => 1,
					'schema_id'   => 2,
					'value_mode'  => ExportProfile::MODE_STORED,
					'format'      => 'csv',
					'created_at'  => '2026-12-01 09:00:00',
					'updated_at'  => '2026-12-01 09:00:00',
				]
			);
		}

		$mapper = new ExportProfileMapper(db: $this->database->idbConnection());
		$uuids  = static fn (array $profiles): array => array_map(
			static fn (ExportProfile $profile): ?string => $profile->getUuid(),
			$profiles
		);

		$this->assertSame(['p-1', 'p-3'], $uuids($mapper->findByOwner(owner: 'ines')));
		$this->assertSame([], $mapper->findByOwner(owner: 'nobody'));
		$this->assertSame(['p-1', 'p-2', 'p-3'], $uuids($mapper->findAll()));

		$second = $mapper->findByUuid(uuid: 'p-2');
		$this->assertSame('Karel one', $second->getName());
		$this->assertSame('p-2', $mapper->find(id: (int) $second->getId())->getUuid());

		$this->expectException(DoesNotExistException::class);
		$mapper->findByUuid(uuid: 'p-none');
	}//end testExportProfileReaders()

	/**
	 * Migration packs by id, slug and all.
	 *
	 * @return void
	 */
	public function testMigrationPackReaders(): void {
		foreach (['zaaksysteem', 'decos'] as $slug) {
			$this->database->insert(
				'openregister_migration_packs',
				[
					'pack_slug'     => $slug,
					'name'          => 'Pack ' . $slug,
					'source_format' => 'csv',
					'version'       => '1.0.0',
					'definition'    => '{}',
					'builtin'       => false,
					'created_at'    => '2026-12-01 09:00:00',
					'updated_at'    => '2026-12-01 09:00:00',
				]
			);
		}

		$mapper = new MigrationPackMapper(db: $this->database->idbConnection());

		$decos = $mapper->findByPackSlug(packSlug: 'decos');
		$this->assertSame('Pack decos', $decos->getName());
		$this->assertSame('decos', $mapper->find(id: (int) $decos->getId())->getPackSlug());
		$this->assertSame(
			['zaaksysteem', 'decos'],
			array_map(static fn (MigrationPack $pack): ?string => $pack->getPackSlug(), $mapper->findAll())
		);

		$this->expectException(DoesNotExistException::class);
		$mapper->findByPackSlug(packSlug: 'none');
	}//end testMigrationPackReaders()

	/**
	 * State is saved once per task and surface, read back, then updated in place.
	 *
	 * @return void
	 */
	public function testTaskProjectionStateSaveAndFind(): void {
		$mapper = new TaskProjectionStateMapper(db: $this->database->idbConnection());

		$this->assertNull($mapper->findForTask(taskUuid: 'task-1'));

		$state = new TaskProjectionState();
		$state->setTaskUuid('task-1');
		$state->setSurface(TaskProjectionState::SURFACE_CALDAV);
		$state->setAssignee('ines');
		$state->setRenderedHash('hash-1');
		$state->setRenderedAt(new DateTime('2026-12-01 09:00:00'));
		$saved = $mapper->save(state: $state);
		$this->assertNotNull($saved->getId());

		$other = new TaskProjectionState();
		$other->setTaskUuid('task-1');
		$other->setSurface('other');
		$other->setRenderedHash('hash-other');
		$other->setRenderedAt(new DateTime('2026-12-01 09:00:00'));
		$mapper->save(state: $other);

		$read = $mapper->findForTask(taskUuid: 'task-1');
		$this->assertSame('hash-1', $read?->getRenderedHash());
		$this->assertSame('hash-other', $mapper->findForTask(taskUuid: 'task-1', surface: 'other')?->getRenderedHash());

		$read->setRenderedHash('hash-2');
		$mapper->save(state: $read);

		$this->assertSame('hash-2', $mapper->findForTask(taskUuid: 'task-1')?->getRenderedHash());
		$this->assertSame($saved->getId(), $mapper->findForTask(taskUuid: 'task-1')?->getId());
	}//end testTaskProjectionStateSaveAndFind()
}//end class
