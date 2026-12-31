<?php

/**
 * RegisterDeleteGuardTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Db\MagicMapper\StatisticsScope;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterDeleteGuard;
use OCA\OpenRegister\Exception\ValidationException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * A register with objects still attached cannot be deleted; an empty register can.
 */
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ValidationException::class)]
#[CoversClass(\OCA\OpenRegister\Db\RegisterDeleteGuard::class)]
class RegisterDeleteGuardTest extends TestCase {

	/**
	 * A guard whose object mapper reports these statistics, recording the scopes it was asked about.
	 *
	 * @param array<string, mixed>       $stats  The statistics.
	 * @param array<int, StatisticsScope> $scopes The scopes asked about, filled in by reference.
	 *
	 * @return RegisterDeleteGuard
	 */
	private function guard(array $stats, array &$scopes): RegisterDeleteGuard {
		$mapper = $this->createMock(MagicMapperInterface::class);
		$mapper->method('getStatistics')->willReturnCallback(
			static function (StatisticsScope $scope) use ($stats, &$scopes): array {
				$scopes[] = $scope;
				return $stats;
			}
		);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(MagicMapperInterface::class)->willReturn($mapper);

		return new RegisterDeleteGuard(container: $container);
	}//end guard()

	/**
	 * A register with this id.
	 *
	 * @param int $id The id.
	 *
	 * @return Register
	 */
	private static function register(int $id): Register {
		$register = new Register();
		$register->setId($id);

		return $register;
	}//end register()

	public function testAnEmptyRegisterMayBeDeleted(): void {
		$scopes = [];
		$this->guard(stats: ['total' => 0], scopes: $scopes)->assertNoObjectsAttached(entity: self::register(7));

		$this->assertCount(1, $scopes);
		$this->assertSame(7, $scopes[0]->registerId);
		$this->assertNull($scopes[0]->schemaId);
	}//end testAnEmptyRegisterMayBeDeleted()

	public function testStatisticsWithoutATotalCountAsEmpty(): void {
		$scopes = [];
		$this->guard(stats: [], scopes: $scopes)->assertNoObjectsAttached(entity: self::register(7));

		$this->assertCount(1, $scopes);
	}//end testStatisticsWithoutATotalCountAsEmpty()

	public function testARegisterWithObjectsCannotBeDeleted(): void {
		$scopes = [];
		$guard  = $this->guard(stats: ['total' => 3], scopes: $scopes);

		$this->expectException(ValidationException::class);
		$this->expectExceptionMessage('Cannot delete register: objects are still attached.');

		$guard->assertNoObjectsAttached(entity: self::register(9));
	}//end testARegisterWithObjectsCannotBeDeleted()
}//end class
