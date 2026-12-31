<?php

/**
 * SourceMapper: create and update from an array, with the uuid fill and the patch-version bump.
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

use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Db\SourceMapper;
use OCA\OpenRegister\Db\Tenancy\MapperTenancy;
use OCA\OpenRegister\Kernel\Contracts\EntityEventsInterface;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * createFromArray() and updateFromArray(); insert() and update() have their own tests.
 */
#[CoversClass(\OCA\OpenRegister\Db\SourceMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\EmptyJsonHydration::class)]
#[UsesClass(\OCA\OpenRegister\Db\HydrationKey::class)]
#[UsesTrait(\OCA\OpenRegister\Db\JsonFieldsTrait::class)]
#[UsesClass(\OCA\OpenRegister\Db\Source::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\MapperTenancy::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\TenancyServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\SourceMapperServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\TenantedTable::class)]
final class SourceMapperArrayWritesTest extends TestCase {

	/**
	 * A mapper whose find/insert/update are stubbed: find answers $stored, the writes answer what they get.
	 *
	 * @param Source|null $stored The stored source.
	 *
	 * @return SourceMapper&MockObject
	 */
	private function mapper(?Source $stored=null): SourceMapper&MockObject {
		$mapper = $this->getMockBuilder(SourceMapper::class)
			->setConstructorArgs([new \OCA\OpenRegister\Db\TenantedTable($db = $this->createMock(IDBConnection::class), new MapperTenancy($db, $this->createMock(OrganisationMapper::class), $this->createMock(IUserSession::class), $this->createMock(IGroupManager::class))), new \OCA\OpenRegister\Db\SourceMapperServices($this->createMock(EntityEventsInterface::class), $this->createMock(IAppConfig::class))])
			->onlyMethods(['find', 'insert', 'update'])
			->getMock();
		$mapper->method('find')->willReturn($stored ?? new Source());
		$mapper->method('insert')->willReturnArgument(0);
		$mapper->method('update')->willReturnArgument(0);

		return $mapper;
	}//end mapper()

	/**
	 * A stored source at a version.
	 *
	 * @param string|null $version The version.
	 *
	 * @return Source
	 */
	private function stored(?string $version): Source {
		$source = new Source();
		$source->setId(3);
		$source->setVersion($version);

		return $source;
	}//end stored()

	public function testACreatedSourceGetsAUuidUnlessItBroughtOne(): void {
		$fresh = $this->mapper()->createFromArray(['title' => 'Gemeente API']);
		$given = $this->mapper()->createFromArray(['title' => 'Gemeente API', 'uuid' => 'src-1']);

		$this->assertSame('Gemeente API', $fresh->getTitle());
		$this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[0-9a-f]{4}-[0-9a-f]{12}$/', (string) $fresh->getUuid());
		$this->assertSame('src-1', $given->getUuid());
	}//end testACreatedSourceGetsAUuidUnlessItBroughtOne()

	public function testAnUpdateWithoutAVersionBumpsThePatchVersion(): void {
		$this->assertSame('2.3.5', $this->mapper($this->stored('2.3.4'))->updateFromArray(3, ['title' => 'Nieuw'])->getVersion());
		$this->assertSame('1.0.1', $this->mapper($this->stored(null))->updateFromArray(3, ['title' => 'Nieuw'])->getVersion(), 'no version counts as 1.0.0');
	}//end testAnUpdateWithoutAVersionBumpsThePatchVersion()

	public function testAnUpdateWithAVersionKeepsIt(): void {
		$updated = $this->mapper($this->stored('2.3.4'))->updateFromArray(3, ['title' => 'Nieuw', 'version' => '3.0.0']);

		$this->assertSame('3.0.0', $updated->getVersion());
		$this->assertSame('Nieuw', $updated->getTitle());
	}//end testAnUpdateWithAVersionKeepsIt()
}//end class
