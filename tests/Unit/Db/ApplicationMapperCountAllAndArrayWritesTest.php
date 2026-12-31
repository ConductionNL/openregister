<?php

/**
 * ApplicationMapper: countAll() and the array writes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Db
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\Application;
use OCA\OpenRegister\Kernel\Contracts\Core\MapperTenancyInterface;
use OCA\OpenRegister\Db\ApplicationMapper;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Kernel\Contracts\EntityEventsInterface;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * countAll(), createFromArray() and updateFromArray(); the reads have ApplicationMapperReadsGoldenTest.
 */
#[CoversClass(\OCA\OpenRegister\Db\ApplicationMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\Application::class)]
#[UsesTrait(\OCA\OpenRegister\Db\HydrateEmptyJsonAsNullTrait::class)]
#[UsesClass(\OCA\OpenRegister\Db\HydrationKey::class)]
#[UsesTrait(\OCA\OpenRegister\Db\JsonFieldsTrait::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\TenancyServices::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\ApplicationMapperServices::class)]
final class ApplicationMapperCountAllAndArrayWritesTest extends TestCase {
	use RecordsQueries;

	/**
	 * What happened, in order.
	 *
	 * @var list<string>
	 */
	private array $steps = [];

	/**
	 * A mapper with the RBAC check, organisation filter and entity writes recorded.
	 *
	 * @param bool             $refuse Whether the RBAC check refuses.
	 * @param Application|null $stored What find() answers.
	 *
	 * @return ApplicationMapper&MockObject
	 */
	private function mapper(bool $refuse=false, ?Application $stored=null): ApplicationMapper&MockObject {
		$tenancy = $this->createMock(MapperTenancyInterface::class);
		$tenancy->method('forTable')->willReturnSelf();
		$mapper = $this->getMockBuilder(ApplicationMapper::class)
			->setConstructorArgs([$this->recordingDb(), new \OCA\OpenRegister\Db\ApplicationMapperServices($tenancy, $this->createMock(EntityEventsInterface::class))])
			->onlyMethods(['insert', 'update', 'find'])
			->getMock();
		$tenancy->method('verifyRbacPermission')->willReturnCallback(
			function (string $action, string $entityType) use ($refuse): void {
				$this->steps[] = 'rbac '.$action.' '.$entityType;
				if ($refuse === true) {
					throw new RuntimeException('refused');
				}
			}
		);
		$tenancy->method('applyOrganisationScope')->willReturnCallback(
			function (): void {
				$this->steps[] = 'organisation filter';
			}
		);
		$mapper->method('insert')->willReturnCallback(
			function (Application $app): Application {
				$this->steps[] = 'insert';
				return $app;
			}
		);
		$mapper->method('update')->willReturnCallback(
			function (Application $app): Application {
				$this->steps[] = 'update';
				return $app;
			}
		);
		$mapper->method('find')->willReturn($stored ?? new Application());

		return $mapper;
	}//end mapper()

	public function testCountAllCountsTheOrganisationsApplications(): void {
		$this->results[] = [['COUNT(*)' => '12']];

		$this->assertSame(12, $this->mapper()->countAll());
		$this->assertSame('select(COUNT(*)) from(openregister_applications) executeQuery()', $this->sql());
		$this->assertSame(['rbac read application', 'organisation filter'], $this->steps);
	}//end testCountAllCountsTheOrganisationsApplications()

	public function testARefusedCountSendsNoQuery(): void {
		try {
			$this->mapper(refuse: true)->countAll();
			$this->fail('The count was let through.');
		} catch (RuntimeException $e) {
			$this->assertSame('refused', $e->getMessage());
		}

		$this->assertSame([], $this->queries);
	}//end testARefusedCountSendsNoQuery()

	public function testCreateHydratesAndInserts(): void {
		$created = $this->mapper()->createFromArray(['name' => 'Zaken', 'description' => 'Zaakgericht werken']);

		$this->assertSame('Zaken', $created->getName());
		$this->assertSame('Zaakgericht werken', $created->getDescription());
		$this->assertSame(['insert'], $this->steps);
	}//end testCreateHydratesAndInserts()

	public function testUpdateHydratesTheStoredApplicationAndUpdatesIt(): void {
		$stored = new Application();
		$stored->setId(4);
		$stored->setName('Oud');
		$stored->setDescription('Blijft');

		$updated = $this->mapper(stored: $stored)->updateFromArray(4, ['name' => 'Nieuw']);

		$this->assertSame($stored, $updated);
		$this->assertSame('Nieuw', $updated->getName());
		$this->assertSame('Blijft', $updated->getDescription(), 'a field not given stays');
		$this->assertSame(['update'], $this->steps);
	}//end testUpdateHydratesTheStoredApplicationAndUpdatesIt()
}//end class
