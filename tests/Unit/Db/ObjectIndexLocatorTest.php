<?php

/**
 * Unit tests for ObjectIndexLocator, the read side of the object index.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\ObjectIndexLocator;
use OCA\OpenRegister\Db\ObjectIndexMapper;
use OCP\IAppConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Whether reads may trust the index, and the empty batch lookup.
 */
class ObjectIndexLocatorTest extends TestCase {

	/**
	 * The completeness flag and the reads switch, and what isReadable() answers for them.
	 *
	 * @return array<string, array{0: string, 1: string, 2: bool}>
	 */
	public static function flags(): array {
		return [
			'complete, reads on'     => ['1', '1', true],
			'complete, reads off'    => ['1', '0', false],
			'incomplete, reads on'   => ['0', '1', false],
			'incomplete, reads off'  => ['0', '0', false],
		];
	}//end flags()

	/**
	 * Reads trust the index only when it is complete and not switched off.
	 *
	 * @param string $complete The completeness flag.
	 * @param string $reads    The reads switch.
	 * @param bool   $expected Whether reads may trust the index.
	 *
	 * @return void
	 */
	#[DataProvider('flags')]
	public function testReadableOnlyWhenCompleteAndSwitchedOn(string $complete, string $reads, bool $expected): void {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnMap([
			['openregister', ObjectIndexMapper::COMPLETE_KEY, '0', false, $complete],
			['openregister', ObjectIndexMapper::READS_KEY, '1', false, $reads],
		]);

		$locator = new ObjectIndexLocator(db: $this->createMock(IDBConnection::class), appConfig: $config);

		$this->assertSame($expected, $locator->isReadable());
	}//end testReadableOnlyWhenCompleteAndSwitchedOn()

	/**
	 * A config that cannot be read makes the index untrusted instead of failing the read.
	 *
	 * @return void
	 */
	public function testAConfigFailureMeansNotReadable(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willThrowException(new RuntimeException('config down'));

		$locator = new ObjectIndexLocator(db: $this->createMock(IDBConnection::class), appConfig: $config);

		$this->assertFalse($locator->isReadable());
	}//end testAConfigFailureMeansNotReadable()

	/**
	 * An empty batch finds nothing and asks the database nothing.
	 *
	 * @return void
	 */
	public function testAnEmptyBatchQueriesNothing(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->never())->method('getQueryBuilder');

		$locator = new ObjectIndexLocator(db: $db, appConfig: $this->createMock(IAppConfig::class));

		$this->assertSame([], $locator->locateUuids(uuids: [], includeDeleted: false, registerIdScope: null));
	}//end testAnEmptyBatchQueriesNothing()
}//end class
