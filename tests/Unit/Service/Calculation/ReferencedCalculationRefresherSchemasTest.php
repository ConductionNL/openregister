<?php

/**
 * ReferencedCalculationRefresher and IdentifierMatchService: lookups that throw degrade to the slower path or to no link.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Calculation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Service\Calculation\ReferencedCalculationRefresher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Calculation\ReferencedCalculationRefresher::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class ReferencedCalculationRefresherSchemasTest extends TestCase {

	/**
	 * A bulk read that throws falls back to reading each schema; ones that are not found are left out.
	 *
	 * @return void
	 */
	public function testAFailingBulkReadFallsBackToOneByOne(): void {
		$seven = new Schema();
		$seven->setId(7);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects($this->once())->method('findMultipleOptimized')->willThrowException(new RuntimeException('too many ids'));
		$schemas->expects($this->exactly(2))->method('find')->willReturnCallback(
			static function (int|string $id) use ($seven): Schema {
				if ((string) $id === '7') {
					return $seven;
				}

				throw new RuntimeException('gone');
			}
		);
		$catalog = $this->createMock(SchemaCatalogInterface::class);
		$catalog->method('schemas')->willReturn($schemas);

		$refresher = new ReferencedCalculationRefresher($catalog, $this->createMock(ContainerInterface::class), $this->createMock(LoggerInterface::class));

		$this->assertSame([$seven], (new ReflectionMethod(ReferencedCalculationRefresher::class, 'everyRegisterSchema'))->invoke($refresher, [7, 'missing']));
	}//end testAFailingBulkReadFallsBackToOneByOne()
}//end class
