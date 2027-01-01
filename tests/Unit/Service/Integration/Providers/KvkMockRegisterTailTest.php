<?php

/**
 * KvkMockRegisterTailTest
 *
 * A blank KvK number reads nothing, and a stored company read back as an object
 * entity yields its data.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Service\Integration\Providers
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration\Providers;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Integration\Providers\KvkMockRegister;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Tail branches of KvkMockRegister::byNumber().
 */
#[CoversClass(KvkMockRegister::class)]
#[UsesClass(ObjectEntity::class)]
class KvkMockRegisterTailTest extends TestCase {

	/**
	 * A blank KvK number reads nothing at all.
	 *
	 * @return void
	 */
	public function testABlankNumberReadsNothing(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');

		$this->assertSame([], (new KvkMockRegister(container: $container))->byNumber(kvkNumber: '   '));
	}//end testABlankNumberReadsNothing()

	/**
	 * A company the object service answers as an entity in a results envelope is read through its data.
	 *
	 * @return void
	 */
	public function testAnEntityResultIsReadThroughItsData(): void {
		$entity = new ObjectEntity();
		$entity->setObject(['kvkNummer' => '87654321', 'naam' => 'Bakkerij Noord']);

		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('findAll')->willReturnCallback(
			static function (array $config) use ($entity): array {
				if ($config['filters']['schema'] === KvkMockRegister::SCHEMA) {
					return ['results' => [$entity, 'not a row']];
				}

				return ['results' => []];
			}
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(ObjectOperationsInterface::class)->willReturn($objects);

		$rows = (new KvkMockRegister(container: $container))->byNumber(kvkNumber: ' 87654321 ');

		$this->assertCount(1, $rows);
		$this->assertSame('87654321', $rows[0]['kvkNummer']);
		$this->assertSame('Bakkerij Noord', $rows[0]['naam']);
	}//end testAnEntityResultIsReadThroughItsData()
}//end class
