<?php

/**
 * The per-integration link mappers find and delete one object's link by its key, on the migrated tables.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\AnalyticsLinkMapper;
use OCA\OpenRegister\Db\CollectiveLinkMapper;
use OCA\OpenRegister\Db\FlowLinkMapper;
use OCA\OpenRegister\Db\FormLinkMapper;
use OCA\OpenRegister\Db\MapLinkMapper;
use OCA\OpenRegister\Db\OpenProjectLinkMapper;
use OCA\OpenRegister\Db\PhotoLinkMapper;
use OCA\OpenRegister\Db\PollLinkMapper;
use OCA\OpenRegister\Db\TalkLinkMapper;
use OCA\OpenRegister\Db\XwikiLinkMapper;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\AnalyticsLinkMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\CollectiveLinkMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\FlowLinkMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\FormLinkMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\MapLinkMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\OpenProjectLinkMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\PhotoLinkMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\PollLinkMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\TalkLinkMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\XwikiLinkMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\LinkColumn::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\AnalyticsLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\MapLink::class)]
#[UsesTrait(\OCA\OpenRegister\Db\ObjectLinkTypesTrait::class)]
#[UsesClass(\OCA\OpenRegister\Db\PhotoLink::class)]
#[UsesTrait(\OCA\OpenRegister\Db\SelectByColumnTrait::class)]
#[UsesClass(\OCA\OpenRegister\Db\TalkLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\TypedFieldsJson::class)]
#[UsesTrait(\OCA\OpenRegister\Db\TypedFieldsJsonTrait::class)]
#[UsesClass(\OCA\OpenRegister\Db\OpenProjectLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\PollLink::class)]
final class ObjectKeyLinkMappersMigratedTest extends TestCase {

	/**
	 * Mapper class, table, key column, the kept key, another key, find method (null: none), delete method.
	 *
	 * @return array<string, array{0: class-string, 1: string, 2: string, 3: int|string, 4: int|string, 5: ?string, 6: string}>
	 */
	public static function mappers(): array {
		return [
			'analytics'   => [AnalyticsLinkMapper::class, 'openregister_analytics_links', 'report_id', 7, 8, 'findByObjectAndReport', 'deleteByObjectAndReport'],
			'collectives' => [CollectiveLinkMapper::class, 'openregister_collective_links', 'page_id', 7, 8, null, 'deleteByObjectAndPage'],
			'flow'        => [FlowLinkMapper::class, 'openregister_flow_links', 'operation_id', 7, 8, 'findByObjectAndOperation', 'deleteByObjectAndOperation'],
			'forms'       => [FormLinkMapper::class, 'openregister_form_links', 'form_id', 7, 8, null, 'deleteByObjectAndForm'],
			'maps'        => [MapLinkMapper::class, 'openregister_map_links', 'favorite_id', 7, 8, 'findByObjectAndFavorite', 'deleteByObjectAndFavorite'],
			'openproject' => [OpenProjectLinkMapper::class, 'openregister_openproject_links', 'work_package_id', 7, 8, 'findByObjectAndWorkPackage', 'deleteByObjectAndWorkPackage'],
			'photos'      => [PhotoLinkMapper::class, 'openregister_photo_links', 'album_id', 7, 8, 'findByObjectAndAlbum', 'deleteByObjectAndAlbum'],
			'polls'       => [PollLinkMapper::class, 'openregister_poll_links', 'poll_id', 7, 8, 'findByObjectAndPoll', 'deleteByObjectAndPoll'],
			'talk'        => [TalkLinkMapper::class, 'openregister_talk_links', 'room_token', 'room-a', 'room-b', 'findByObjectAndRoom', 'deleteByObjectAndRoom'],
			'xwiki'       => [XwikiLinkMapper::class, 'openregister_xwiki_links', 'page_reference', 'Main.Page', 'Main.Other', null, 'deleteByObjectAndPage'],
		];
	}//end mappers()

	/**
	 * A database holding links of two objects to two keys, with the mapper over it.
	 *
	 * @param string           $class  Mapper class.
	 * @param string           $table  Table.
	 * @param string           $column Key column.
	 * @param int|string       $kept   Key of the link the calls aim at.
	 * @param int|string       $other  Another key.
	 *
	 * @return array{0: object, 1: MigratedSqliteDatabase}
	 */
	private function seeded(string $class, string $table, string $column, int|string $kept, int|string $other): array {
		$database = new MigratedSqliteDatabase($this, [$table]);
		$database->insert($table, ['object_uuid' => 'obj-1', $column => $kept]);
		$database->insert($table, ['object_uuid' => 'obj-1', $column => $other]);
		$database->insert($table, ['object_uuid' => 'obj-2', $column => $kept]);

		return [new $class($database->idbConnection()), $database];
	}//end seeded()

	#[DataProvider('mappers')]
	public function testFindReturnsOnlyTheLinkOfThatObjectAndKey(string $class, string $table, string $column, int|string $kept, int|string $other, ?string $find, string $delete): void {
		if ($find === null) {
			$this->assertTrue(method_exists($class, $delete));
			return;
		}

		[$mapper] = $this->seeded($class, $table, $column, $kept, $other);

		$link = $mapper->$find('obj-1', $kept);
		$this->assertNotNull($link);
		$this->assertSame('obj-1', $link->getObjectUuid());
		$this->assertSame($kept, $link->jsonSerialize()[lcfirst(str_replace('_', '', ucwords($column, '_')))]);

		$this->assertNull($mapper->$find('obj-3', $kept));
	}//end testFindReturnsOnlyTheLinkOfThatObjectAndKey()

	#[DataProvider('mappers')]
	public function testDeleteRemovesOnlyTheLinkOfThatObjectAndKey(string $class, string $table, string $column, int|string $kept, int|string $other, ?string $find, string $delete): void {
		[$mapper, $database] = $this->seeded($class, $table, $column, $kept, $other);

		$this->assertSame(1, $mapper->$delete('obj-1', $kept));
		$this->assertSame(0, $mapper->$delete('obj-1', $kept));

		$left = $database->connection()->fetchAllAssociative("SELECT object_uuid, $column FROM $table ORDER BY object_uuid, $column");
		$this->assertSame(
			[['obj-1', (string) $other], ['obj-2', (string) $kept]],
			array_map(static fn (array $row): array => [$row['object_uuid'], (string) $row[$column]], $left)
		);
	}//end testDeleteRemovesOnlyTheLinkOfThatObjectAndKey()
}//end class
