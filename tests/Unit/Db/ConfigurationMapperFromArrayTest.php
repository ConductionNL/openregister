<?php

/**
 * ConfigurationMapper::createFromArray() and ::updateFromArray() direct.
 *
 * A new configuration starts at version 0.0.1 and carries the given fields; an
 * update without a version bumps the patch number of the stored one (1.0.0 when
 * it had none), an update with a version keeps it, and the stored row is looked
 * up across organisations. Persisting is the mapper's own insert/update, stubbed.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\ConfigurationMapper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * From-array create and update, without a database.
 */
#[CoversClass(\OCA\OpenRegister\Db\ConfigurationMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\Configuration::class)]
#[UsesClass(\OCA\OpenRegister\Db\HydrationKey::class)]
final class ConfigurationMapperFromArrayTest extends TestCase {

	/**
	 * A mapper whose insert, update and find are stubbed.
	 *
	 * @return ConfigurationMapper&MockObject The mapper.
	 */
	private function mapper(): ConfigurationMapper {
		return $this->getMockBuilder(className: ConfigurationMapper::class)
			->disableOriginalConstructor()
			->onlyMethods(['insert', 'update', 'find'])
			->getMock();
	}//end mapper()

	/**
	 * A stored configuration at the given version.
	 *
	 * @param string|null $version The stored version.
	 *
	 * @return Configuration The configuration.
	 */
	private function stored(?string $version): Configuration {
		$config = new Configuration();
		$config->setTitle('Zaken');
		$config->setVersion($version);
		return $config;
	}//end stored()

	/**
	 * A new configuration is inserted at 0.0.1 with the given fields.
	 *
	 * @return void
	 */
	public function testCreateInsertsAtFirstVersionWithTheFields(): void {
		$mapper = $this->mapper();
		$mapper->expects($this->once())->method('insert')
			->with($this->callback(callback: static function (Configuration $config): bool {
				return $config->getVersion() === '0.0.1'
					&& $config->getTitle() === 'Meldingen'
					&& $config->getApp() === 'dossiq';
			}))
			->willReturnArgument(0);

		$created = $mapper->createFromArray(data: ['title' => 'Meldingen', 'application' => 'dossiq']);

		self::assertSame(expected: 'Meldingen', actual: $created->getTitle());
	}//end testCreateInsertsAtFirstVersionWithTheFields()

	/**
	 * A version in the data wins over the starting version.
	 *
	 * @return void
	 */
	public function testCreateKeepsAGivenVersion(): void {
		$mapper = $this->mapper();
		$mapper->method('insert')->willReturnArgument(0);

		self::assertSame(expected: '2.1.0', actual: $mapper->createFromArray(data: ['title' => 'Meldingen', 'version' => '2.1.0'])->getVersion());
	}//end testCreateKeepsAGivenVersion()

	/**
	 * An update without a version bumps the stored patch number and finds the row across organisations.
	 *
	 * @return void
	 */
	public function testUpdateWithoutVersionBumpsThePatch(): void {
		$mapper = $this->mapper();
		$stored = $this->stored(version: '1.4.9');
		$mapper->expects($this->once())->method('find')->with(7, false)->willReturn($stored);
		$mapper->expects($this->once())->method('update')->with($stored)->willReturnArgument(0);

		$updated = $mapper->updateFromArray(id: 7, data: ['title' => 'Zaken en meldingen']);

		self::assertSame(expected: '1.4.10', actual: $updated->getVersion());
		self::assertSame(expected: 'Zaken en meldingen', actual: $updated->getTitle());
	}//end testUpdateWithoutVersionBumpsThePatch()

	/**
	 * A stored configuration without a version counts from 1.0.0.
	 *
	 * @return void
	 */
	public function testUpdateOfAnUnversionedRowStartsFromOneZeroZero(): void {
		$mapper = $this->mapper();
		$mapper->method('find')->willReturn($this->stored(version: null));
		$mapper->method('update')->willReturnArgument(0);

		self::assertSame(expected: '1.0.1', actual: $mapper->updateFromArray(id: 3, data: [])->getVersion());
	}//end testUpdateOfAnUnversionedRowStartsFromOneZeroZero()

	/**
	 * An update with a version keeps that version.
	 *
	 * @return void
	 */
	public function testUpdateWithVersionKeepsIt(): void {
		$mapper = $this->mapper();
		$mapper->method('find')->willReturn($this->stored(version: '1.4.9'));
		$mapper->method('update')->willReturnArgument(0);

		self::assertSame(expected: '3.0.0', actual: $mapper->updateFromArray(id: 3, data: ['version' => '3.0.0'])->getVersion());
	}//end testUpdateWithVersionKeepsIt()
}//end class
