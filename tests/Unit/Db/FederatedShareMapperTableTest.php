<?php

/**
 * FederatedShareMapper's writes on the migrated federated-shares table (unit-test-coverage, Db mapper
 * handlers): insert(), update(), createFromArray() and updateFromArray() had no test against a table.
 * The organisation filter is FederatedShareMapperTenancyTest's; here it is passed through.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\FederatedShareMapper;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\Tenancy\MapperTenancy;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCA\OpenRegister\Tests\Unit\Db\Tenancy\RecordingMapperTenancy;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\FederatedShareMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\FederatedShare::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\HydrationKey::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\MapperTenancy::class)]
#[UsesClass(\OCA\OpenRegister\Tests\Unit\Db\Tenancy\RecordingMapperTenancy::class)]
#[UsesTrait(\OCA\OpenRegister\Db\Tenancy\OrganisationWriteGuardTrait::class)]
#[UsesTrait(\OCA\OpenRegister\Db\Tenancy\TenancyIdentityTrait::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\TenancyServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\TenantedTable::class)]
class FederatedShareMapperTableTest extends TestCase {

	private MigratedSqliteDatabase $database;

	private FederatedShareMapper $mapper;

	protected function setUp(): void {
		parent::setUp();
		$this->database = new MigratedSqliteDatabase(test: $this, tables: ['openregister_federated_shares']);
		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($key === 'defaultOrganisation' ? 'org-default' : $default)
		);

		// The filter itself is pinned in FederatedShareMapperTenancyTest: reads pass through here,
		// and organisation stamping runs on Core's real port.
		$tenancy = new RecordingMapperTenancy(
			inner: new MapperTenancy($this->database->idbConnection(), $this->createStub(OrganisationMapper::class), $this->createStub(IUserSession::class), $this->createStub(IGroupManager::class))
		);
		$this->mapper = new FederatedShareMapper(new \OCA\OpenRegister\Db\TenantedTable($this->database->idbConnection(), $tenancy), $appConfig);
	}//end setUp()

	/**
	 * The minimum an outgoing share carries.
	 *
	 * @return array<string, mixed>
	 */
	private static function share(): array {
		return ['direction' => 'outgoing', 'shareToken' => 'tok-1', 'remoteInstanceUrl' => 'https://partner.example', 'schema' => 'zaak'];
	}//end share()

	public function testACreatedShareGetsAUuidBothMomentsAndTheDefaultOrganisation(): void {
		$before = new DateTime('-1 second');

		$share = $this->mapper->createFromArray(self::share());

		$this->assertNotNull($share->getId());
		$this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', (string)$share->getUuid());
		$this->assertGreaterThanOrEqual($before, $share->getCreated());
		$this->assertGreaterThanOrEqual($before, $share->getUpdated());
		$this->assertSame('org-default', $share->getOrganisation());

		$read = $this->mapper->find((int)$share->getId());
		$this->assertSame($share->getUuid(), $read->getUuid());
		$this->assertSame('tok-1', $read->getShareToken());
		$this->assertSame('org-default', $read->getOrganisation());
	}//end testACreatedShareGetsAUuidBothMomentsAndTheDefaultOrganisation()

	public function testAGivenUuidIsKept(): void {
		$share = $this->mapper->createFromArray(['uuid' => '7a7a0000-0000-4000-8000-00000000fed1'] + self::share());

		$this->assertSame('7a7a0000-0000-4000-8000-00000000fed1', $share->getUuid());
	}//end testAGivenUuidIsKept()

	public function testUpdateFromArrayChangesTheStoredShareAndRefreshesUpdated(): void {
		$share = $this->mapper->createFromArray(self::share());
		$this->database->connection()->executeStatement(
			'UPDATE openregister_federated_shares SET updated = ? WHERE id = ?',
			['2026-01-01 00:00:00', $share->getId()]
		);

		$updated = $this->mapper->updateFromArray((int)$share->getId(), ['status' => 'revoked']);

		$this->assertSame('revoked', $updated->getStatus());
		$this->assertGreaterThan(new DateTime('2026-01-02'), $updated->getUpdated());
		$read = $this->mapper->find((int)$share->getId());
		$this->assertSame('revoked', $read->getStatus());
		$this->assertSame($share->getUuid(), $read->getUuid());
		$this->assertGreaterThan(new DateTime('2026-01-02'), $read->getUpdated());
	}//end testUpdateFromArrayChangesTheStoredShareAndRefreshesUpdated()
}//end class
