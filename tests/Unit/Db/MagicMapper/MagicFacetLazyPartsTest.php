<?php

/**
 * Unit tests for MagicFacetLazyParts.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicFacetLazyParts;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Both parts default to none and are kept as given.
 */
class MagicFacetLazyPartsTest extends TestCase {

	/**
	 * Without arguments there is no container and no column set.
	 *
	 * @return void
	 */
	public function testDefaultsAreNone(): void {
		$parts = new MagicFacetLazyParts();

		$this->assertNull($parts->container);
		$this->assertNull($parts->tableColumns);
	}//end testDefaultsAreNone()

	/**
	 * The container and the column set are kept, and the column set answers as given.
	 *
	 * @return void
	 */
	public function testKeepsTheContainerAndTheColumnSet(): void {
		$container = $this->createMock(ContainerInterface::class);
		$parts     = new MagicFacetLazyParts(
			container: $container,
			tableColumns: static fn (string $table): array => [$table => true]
		);

		$this->assertSame($container, $parts->container);
		$this->assertSame(['t' => true], ($parts->tableColumns)('t'));
	}//end testKeepsTheContainerAndTheColumnSet()
}//end class
