<?php

/**
 * OrganisationMapperMemoTest — the request-scoped active-organisation memo.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\Support\ConfigServices;
use OCA\OpenRegister\Tests\Unit\Support\AllEntityEvents;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Pins the per-request memoisation of getActiveOrganisationUuidForUser().
 *
 * The getter runs on the hot tenant-filter path (once per mapper query), so before the
 * memo a single object write issued ~1,000 identical preference reads. These tests assert
 * that the value comes from IConfig (whose per-request user cache core has usually
 * loaded already) with no SQL of the mapper's own, that repeated look-ups collapse to
 * one read, that distinct users are cached
 * independently, that a "no active organisation" (null) result is cached too, and that
 * writing through setActiveOrganisationForUser() keeps the memo coherent.
 */
#[CoversClass(\OCA\OpenRegister\Db\OrganisationMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\Support\ConfigServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Registers\ApplicationConfigurationEvents::class)]
#[UsesClass(\OCA\OpenRegister\Service\Registers\OrganisationSourceEvents::class)]
#[UsesClass(\OCA\OpenRegister\Service\Registers\RegisterSchemaEvents::class)]
#[UsesClass(\OCA\OpenRegister\Service\Registers\RelationFlowEvents::class)]
#[UsesClass(\OCA\OpenRegister\Service\Registers\EntityNarrowing::class)]
class OrganisationMapperMemoTest extends TestCase {

	/**
	 * Number of times the user configuration was read.
	 *
	 * @var int
	 */
	private int $selectCount = 0;

	/**
	 * The stored `active_organisation` preference, or false when unset.
	 *
	 * @var string|false
	 */
	private string|false $storedConfigValue = '286a9152-0000-0000-0000-000000000000';

	/**
	 * DB connection mock; the getter must never use it.
	 *
	 * @var IDBConnection&MockObject
	 */
	private IDBConnection&MockObject $db;

	/**
	 * User configuration mock whose every read counts and returns the stored preference.
	 *
	 * @var IConfig&MockObject
	 */
	private IConfig&MockObject $config;

	/**
	 * Wire a DB connection the getter must not touch and a counting user configuration.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->db = $this->createMock(IDBConnection::class);
		$this->db->expects($this->never())->method('getQueryBuilder');

		$this->config = $this->createMock(IConfig::class);
		$this->config->method('getUserValue')->willReturnCallback(
			function (string $userId, string $appName, string $key, mixed $default): mixed {
				$this->selectCount++;
				$this->assertSame(expected: ['openregister', 'active_organisation', ''], actual: [$appName, $key, $default]);
				if ($this->storedConfigValue === false) {
					return $default;
				}

				return $this->storedConfigValue;
			}
		);
	}//end setUp()

	/**
	 * Build the mapper under test against the counting user configuration.
	 *
	 * @return OrganisationMapper
	 */
	private function makeMapper(): OrganisationMapper {
		return new OrganisationMapper(
			$this->db,
			$this->createMock(LoggerInterface::class),
			new AllEntityEvents(dispatcher: $this->createMock(IEventDispatcher::class)),
			new ConfigServices($this->createMock(IAppConfig::class), $this->config)
		);
	}//end makeMapper()

	/**
	 * Repeated look-ups for the same user read the user configuration exactly once.
	 *
	 * @return void
	 */
	public function testRepeatedLookupsIssueOneQuery(): void {
		$mapper = $this->makeMapper();

		$first = $mapper->getActiveOrganisationUuidForUser('alice');
		for ($i = 0; $i < 50; $i++) {
			$mapper->getActiveOrganisationUuidForUser('alice');
		}

		$this->assertSame('286a9152-0000-0000-0000-000000000000', $first);
		$this->assertSame(1, $this->selectCount, '51 look-ups for one user must read the user configuration once');
	}//end testRepeatedLookupsIssueOneQuery()

	/**
	 * Distinct users are memoised independently (one query each).
	 *
	 * @return void
	 */
	public function testDistinctUsersAreCachedIndependently(): void {
		$mapper = $this->makeMapper();

		$mapper->getActiveOrganisationUuidForUser('alice');
		$mapper->getActiveOrganisationUuidForUser('bob');
		$mapper->getActiveOrganisationUuidForUser('alice');
		$mapper->getActiveOrganisationUuidForUser('bob');

		$this->assertSame(2, $this->selectCount, 'two distinct users must issue exactly two queries');
	}//end testDistinctUsersAreCachedIndependently()

	/**
	 * A "no active organisation" (null) result is cached and not re-queried.
	 *
	 * @return void
	 */
	public function testNullResultIsCached(): void {
		$this->storedConfigValue = false;
		$mapper = $this->makeMapper();

		$this->assertNull($mapper->getActiveOrganisationUuidForUser('carol'));
		$this->assertNull($mapper->getActiveOrganisationUuidForUser('carol'));
		$this->assertNull($mapper->getActiveOrganisationUuidForUser('carol'));

		$this->assertSame(1, $this->selectCount, 'a cached null must not read the user configuration again');
	}//end testNullResultIsCached()

	/**
	 * Writing through the setter updates the memo without a fresh read.
	 *
	 * @return void
	 */
	public function testSetterUpdatesTheMemo(): void {
		$mapper = $this->makeMapper();

		// Prime the memo (1 SELECT), then write a new value through the setter.
		$mapper->getActiveOrganisationUuidForUser('dave');
		$queriesAfterPrime = $this->selectCount;

		$mapper->setActiveOrganisationForUser('dave', 'new-org-uuid');

		// The subsequent read must return the written value from the memo — no new SELECT
		// for the getter itself.
		$selectsBeforeRead = $this->selectCount;
		$value = $mapper->getActiveOrganisationUuidForUser('dave');

		$this->assertSame('new-org-uuid', $value, 'the getter must reflect the in-request write');
		$this->assertSame($selectsBeforeRead, $this->selectCount, 'reading after a setter write must not read the configuration again');
		$this->assertGreaterThanOrEqual(1, $queriesAfterPrime);
	}//end testSetterUpdatesTheMemo()

	/**
	 * The setter writes through IConfig and never touches `preferences` with its own SQL.
	 *
	 * A raw INSERT left IConfig's per-request cache saying "absent", so a later
	 * setUserValue() in the same request inserted the row again; on PostgreSQL that
	 * duplicate key aborts the surrounding transaction.
	 *
	 * @return void
	 */
	public function testSetterWritesThroughUserConfig(): void {
		$written = [];
		$config  = $this->createMock(originalClassName: IConfig::class);
		$config->expects(matcher: $this->once())
			->method(constraint: 'setUserValue')
			->willReturnCallback(
				callback: function (mixed ...$arguments) use (&$written): void {
					$written = array_slice(array: $arguments, offset: 0, length: 4);
				}
			);

		$mapper = new OrganisationMapper(
			db: $this->db,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			entityEvents: new AllEntityEvents(dispatcher: $this->createMock(originalClassName: IEventDispatcher::class)),
			configs: new ConfigServices(appConfig: $this->createMock(originalClassName: IAppConfig::class), config: $config)
		);

		$mapper->setActiveOrganisationForUser(userId: 'erin', organisationUuid: 'org-uuid');

		$this->assertSame(expected: ['erin', 'openregister', 'active_organisation', 'org-uuid'], actual: $written);
		$this->assertSame(expected: 'org-uuid', actual: $mapper->getActiveOrganisationUuidForUser(userId: 'erin'));
	}//end testSetterWritesThroughUserConfig()
}//end class
