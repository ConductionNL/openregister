<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\LazySchemaCatalog;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * The lazy schema catalogue builds a mapper only when its accessor is called,
 * and hands out the container's instance.
 *
 * @spec exclude ADR-011 constructor aggregate, container plumbing with no behaviour of its own
 */
class LazySchemaCatalogTest extends TestCase {

	/**
	 * Constructing it asks the container for nothing.
	 *
	 * @return void
	 */
	public function testConstructingItBuildsNoMapper(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');

		$this->assertInstanceOf(SchemaCatalogInterface::class, new LazySchemaCatalog(container: $container));
	}//end testConstructingItBuildsNoMapper()

	/**
	 * Each accessor answers the container's mapper for its contract, and only that one.
	 *
	 * @return void
	 */
	public function testEachAccessorResolvesOnlyItsOwnMapper(): void {
		$registers = $this->createMock(RegisterMapperInterface::class);
		$schemas   = $this->createMock(SchemaMapperInterface::class);
		$tables    = $this->createMock(MagicMapperInterface::class);
		$asked     = [];
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(callback:
			static function (string $id) use (&$asked, $registers, $schemas, $tables) {
				$asked[] = $id;
				return [
					RegisterMapperInterface::class => $registers,
					SchemaMapperInterface::class   => $schemas,
					MagicMapperInterface::class    => $tables,
				][$id];
			}
		);
		$catalog = new LazySchemaCatalog(container: $container);

		$this->assertSame($schemas, $catalog->schemas());
		$this->assertSame([SchemaMapperInterface::class], $asked);
		$this->assertSame($registers, $catalog->registers());
		$this->assertSame($tables, $catalog->tables());
		$this->assertSame([SchemaMapperInterface::class, RegisterMapperInterface::class, MagicMapperInterface::class], $asked);
	}//end testEachAccessorResolvesOnlyItsOwnMapper()
}//end class
