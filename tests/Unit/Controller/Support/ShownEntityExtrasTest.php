<?php

/**
 * ShownEntity::resolvedExtras: the register, schema and extended objects a show asks for.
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

use OCA\OpenRegister\Controller\Support\ObjectShow;
use OCA\OpenRegister\Controller\Support\ShowServices;
use OCA\OpenRegister\Controller\Support\ShownEntity;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Object\CacheHandlerInterface;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * `_register`/`_registers` and `_schema`/`_schemas` add the entity keyed by its id; any extend adds the extended objects.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\ShownEntity::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectShow::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ShowServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register\RegisterJson::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register\RegisterSchemaIds::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\PropertySourceConfigShape::class)]
class ShownEntityExtrasTest extends TestCase {
	private function shown(mixed $extend, ?Register $register, ?Schema $schema, int $extendedCalls = 0): ShownEntity {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->exactly($extendedCalls))->method('getExtendedObjects')->willReturn(['u-2' => ['name' => 'Linked']]);
		$show = new ObjectShow(
			'u-1',
			[],
			['register' => 3, 'schema' => 8, 'registerEntity' => $register, 'schemaEntity' => $schema],
			new ShowServices($objects, $this->createMock(PermissionHandlerInterface::class), $this->createMock(CacheHandlerInterface::class))
		);
		return new ShownEntity($show, new ObjectEntity(), $extend);
	}

	private function register(): Register {
		$register = new Register();
		$register->setId(3);
		$register->setTitle('Zaken');

		return $register;
	}

	private function schema(): Schema {
		$schema = new Schema();
		$schema->setId(8);
		$schema->setTitle('Zaak');

		return $schema;
	}

	public function testNoExtendAddsNothing(): void {
		$shown = $this->shown(null, $this->register(), $this->schema());
		$this->assertSame([], $shown->extend);
		$this->assertSame([], $shown->resolvedExtras());
		$this->assertSame([], $this->shown('_register', $this->register(), $this->schema())->resolvedExtras());
	}

	public function testRegisterAndSchemaAreKeyedByTheirIds(): void {
		$extras = $this->shown(['_register', '_schemas'], $this->register(), $this->schema(), 1)->resolvedExtras();
		$this->assertSame(
			[
				'registers' => [3 => $this->register()->jsonSerialize()],
				'schemas'   => [8 => $this->schema()->jsonSerialize()],
				'objects'   => ['u-2' => ['name' => 'Linked']],
			],
			$extras
		);
	}

	public function testThePluralSpellingsAskTheSame(): void {
		$extras = $this->shown(['_registers', '_schema'], $this->register(), $this->schema(), 1)->resolvedExtras();
		$this->assertArrayHasKey('registers', $extras);
		$this->assertArrayHasKey('schemas', $extras);
	}

	public function testAMissingEntityIsAnEmptyMap(): void {
		$extras = $this->shown(['_register', '_schema'], null, null, 1)->resolvedExtras();
		$this->assertSame(['registers' => [], 'schemas' => [], 'objects' => ['u-2' => ['name' => 'Linked']]], $extras);
	}

	public function testAnyOtherExtendAddsOnlyTheExtendedObjects(): void {
		$extras = $this->shown(['owner'], $this->register(), $this->schema(), 1)->resolvedExtras();
		$this->assertSame(['objects' => ['u-2' => ['name' => 'Linked']]], $extras);
	}
}
