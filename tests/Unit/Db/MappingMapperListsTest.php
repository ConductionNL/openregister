<?php

/**
 * MappingMapper's reference read and its id/slug maps, on a migrated in-memory SQLite table.
 *
 * A reader in organisation org-1 sees that organisation's mappings and the
 * instance-wide ones (no organisation); the maps answer id => slug and
 * slug => id over what the reader sees, and leave the instance-wide rows out
 * when asked.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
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

use OCA\OpenRegister\Db\Mapping;
use OCA\OpenRegister\Db\MappingMapper;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\Tenancy\MapperTenancy;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\OpenRegister\Db\MappingMapper::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\Mapping::class)]
#[UsesClass(\OCA\OpenRegister\Db\Organisation::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\MapperTenancy::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\OrganisationFilterOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AdministratorCheck::class)]
#[UsesClass(\OCA\OpenRegister\Search\Db\ViewMapper::class)]
#[UsesTrait(\OCA\OpenRegister\Db\Tenancy\OrganisationFilterTrait::class)]
#[UsesTrait(\OCA\OpenRegister\Db\Tenancy\TenancyIdentityTrait::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\TenancyServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\MappingMapperServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\TenantedTable::class)]
final class MappingMapperListsTest extends TestCase {

	private const TABLE = 'openregister_mappings';

	/**
	 * The migrated in-memory database.
	 *
	 * @var MigratedSqliteDatabase
	 */
	private MigratedSqliteDatabase $database;

	protected function setUp(): void {
		$this->database = new MigratedSqliteDatabase(test: $this, tables: [self::TABLE]);

		$rows = [
			[1, 'zaak-naar-zgw', 'zgw-zaak', 'org-1'],
			[2, 'zaak-naar-csv', 'zgw-zaak', null],
			[3, 'besluit-naar-zgw', 'zgw-besluit', 'org-1'],
			[4, 'zaak-van-anderen', 'zgw-zaak', 'org-2'],
		];
		foreach ($rows as [$id, $slug, $reference, $organisation]) {
			$this->database->insert(
				self::TABLE,
				['id' => $id, 'uuid' => sprintf('mapping-%d', $id), 'slug' => $slug, 'name' => $slug, 'reference' => $reference, 'organisation' => $organisation]
			);
		}
	}//end setUp()

	private function mapper(): MappingMapper {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn(false);
		$groups->method('getUserGroupIds')->willReturn(['writers']);

		$organisation = new Organisation();
		$organisation->setUuid('org-1');
		$organisations = $this->createMock(OrganisationMapper::class);
		$organisations->method('getActiveOrganisationWithFallback')->willReturn('org-1');
		$organisations->method('findByUuid')->willReturn($organisation);
		$organisations->method('findParentChain')->willReturn([]);

		$caches = $this->createMock(ICacheFactory::class);
		$caches->method('createDistributed')->willReturn($this->createMock(ICache::class));

		return new MappingMapper(new \OCA\OpenRegister\Db\TenantedTable($this->database->idbConnection(), new MapperTenancy($this->database->idbConnection(), $organisations, $session, $groups)), new \OCA\OpenRegister\Db\MappingMapperServices($caches, new NullLogger()));
	}//end mapper()

	public function testFindByRefReadsTheReferencesMappingsTheReaderSees(): void {
		$found = array_map(static fn (Mapping $m): int => (int) $m->getId(), $this->mapper()->findByRef('zgw-zaak'));
		sort($found);

		$this->assertSame([1, 2], $found, 'org-2 owns mapping 4; mapping 3 has another reference');
		$this->assertSame([], $this->mapper()->findByRef('zgw-status'));
	}//end testFindByRefReadsTheReferencesMappingsTheReaderSees()

	public function testTheIdToSlugMapCoversWhatTheReaderSees(): void {
		$map = $this->mapper()->getIdToSlugMap();
		ksort($map);

		$this->assertSame([1 => 'zaak-naar-zgw', 2 => 'zaak-naar-csv', 3 => 'besluit-naar-zgw'], $map);
	}//end testTheIdToSlugMapCoversWhatTheReaderSees()

	public function testTheSlugToIdMapCoversWhatTheReaderSees(): void {
		$map = array_map('intval', $this->mapper()->getSlugToIdMap());
		ksort($map);

		$this->assertSame(['besluit-naar-zgw' => 3, 'zaak-naar-csv' => 2, 'zaak-naar-zgw' => 1], $map);
	}//end testTheSlugToIdMapCoversWhatTheReaderSees()

	public function testBothMapsLeaveTheInstanceWideMappingsOutWhenAsked(): void {
		$this->assertSame([1, 3], array_map('intval', array_values($this->sorted($this->mapper()->getSlugToIdMap(false)))));
		$ids = array_keys($this->mapper()->getIdToSlugMap(false));
		sort($ids);
		$this->assertSame([1, 3], array_map('intval', $ids));
	}//end testBothMapsLeaveTheInstanceWideMappingsOutWhenAsked()

	private function sorted(array $map): array {
		asort($map);

		return $map;
	}//end sorted()
}//end class
