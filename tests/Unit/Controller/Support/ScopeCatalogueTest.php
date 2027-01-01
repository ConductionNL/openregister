<?php

/**
 * Unit test for ScopeCatalogue.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ScopeCatalogue;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The registers and schemas a scope report covers, read without the caller's RBAC.
 */
#[CoversClass(ScopeCatalogue::class)]
final class ScopeCatalogueTest extends TestCase {

	/**
	 * The register mapper.
	 *
	 * @var RegisterMapperInterface&MockObject
	 */
	private RegisterMapperInterface&MockObject $registers;

	/**
	 * The schema mapper.
	 *
	 * @var SchemaMapperInterface&MockObject
	 */
	private SchemaMapperInterface&MockObject $schemas;

	protected function setUp(): void {
		$this->registers = $this->createMock(RegisterMapperInterface::class);
		$this->schemas   = $this->createMock(SchemaMapperInterface::class);
	}//end setUp()

	private function catalogue(): ScopeCatalogue {
		return new ScopeCatalogue($this->registers, $this->schemas);
	}//end catalogue()

	private static function register(int $id): Register {
		$register = new Register();
		$register->setId($id);
		return $register;
	}//end register()

	private static function schema(int $id): Schema {
		$schema = new Schema();
		$schema->setId($id);
		return $schema;
	}//end schema()

	public function testWithoutFiltersEveryRegisterAndSchemaIsCovered(): void {
		$this->registers->method('findAll')->willReturn([self::register(1), self::register(2)]);
		$this->schemas->expects($this->once())->method('findAll')->willReturn([self::schema(7)]);

		$scope = $this->catalogue()->resolve(['register' => null, 'schema' => '']);

		$this->assertSame([1, 2], array_map(static fn (Register $r): int => $r->getId(), $scope['registers']));
		$this->assertSame([7], array_map(static fn (Schema $s): int => $s->getId(), $scope['schemas']));
	}

	public function testAFilteredRegisterAndSchemaAreReadByTheirReference(): void {
		$this->registers->expects($this->once())->method('find')->willReturnCallback(static function (int|string $id): Register {
			self::assertSame('zaken', $id);
			return self::register(3);
		});
		$this->schemas->expects($this->once())->method('find')->willReturnCallback(static function (int|string $id): Schema {
			self::assertSame('9', $id);
			return self::schema(9);
		});

		$scope = $this->catalogue()->resolve(['register' => 'zaken', 'schema' => '9']);

		$this->assertSame(3, $scope['registers'][0]->getId());
		$this->assertSame(9, $scope['schemas'][0]->getId());
	}

	public function testAFilterThatCannotBeReadCoversNothing(): void {
		$this->registers->method('find')->willThrowException(new DoesNotExistException('no register'));
		$this->schemas->method('findAll')->willThrowException(new RuntimeException('db down'));

		$this->assertSame([], $this->catalogue()->registers('missing'));
		$this->assertSame([], $this->catalogue()->schemas(null));
	}

	public function testOnlyOneFilteredRegisterNarrows(): void {
		$catalogue = $this->catalogue();
		$one       = self::register(3);

		$this->assertSame($one, $catalogue->narrowedTo('zaken', [$one]));
		$this->assertNull($catalogue->narrowedTo(null, [$one]), 'all registers that happen to be one do not narrow');
		$this->assertNull($catalogue->narrowedTo('', [$one]));
		$this->assertNull($catalogue->narrowedTo('zaken', []));
		$this->assertNull($catalogue->narrowedTo('zaken', [$one, self::register(4)]));
	}

	public function testASchemaIsFoundOrNull(): void {
		$this->schemas->method('find')->willReturnCallback(static function (int|string $id): Schema {
			if ($id === 'gone') {
				throw new DoesNotExistException('gone');
			}

			if ($id === 'twice') {
				throw new MultipleObjectsReturnedException('twice');
			}

			return self::schema(5);
		});
		$catalogue = $this->catalogue();

		$this->assertSame(5, $catalogue->schema('5')?->getId());
		$this->assertNull($catalogue->schema('gone'));
		$this->assertNull($catalogue->schema('twice'));
	}
}//end class
