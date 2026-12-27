<?php

/**
 * The flow subject lookup loads a flow's subject object without the guards, and answers null when it cannot.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Flow\FlowSubjectLookup;
use OCA\OpenRegister\Tests\Unit\Support\FindCallShape;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Service\Flow\FlowSubjectLookup
 * @uses   \OCA\OpenRegister\Service\WriteCause
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 */
class FlowSubjectLookupTest extends TestCase {

	/** @var array<int, array<string, mixed>> */
	private array $finds = [];

	private int $containerCalls = 0;

	private function lookup(mixed $answer): FlowSubjectLookup {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturnCallback(
			function (...$args) use ($answer) {
				$this->finds[] = $args;
				if ($answer instanceof \Throwable) {
					throw $answer;
				}

				return $answer;
			}
		);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use ($objects) {
				$this->containerCalls++;
				$this->assertSame(ObjectOperationsInterface::class, $id);

				return $objects;
			}
		);

		return new FlowSubjectLookup($container);
	}

	private static function ref(): ObjectRef {
		return new ObjectRef(register: 'reg-a', schema: 'schema-b', id: 'obj-1');
	}

	public function testAFoundObjectIsReturned(): void {
		$object = new ObjectEntity();

		$this->assertSame($object, $this->lookup($object)->find(self::ref()));
		$this->assertCount(1, $this->finds);
	}

	public function testSomethingThatIsNotAnObjectEntityIsNull(): void {
		$this->assertNull($this->lookup(['id' => 'obj-1'])->find(self::ref()));
		$this->assertNull($this->lookup(null)->find(self::ref()));
	}

	public function testALookupThatThrowsIsNull(): void {
		$this->assertNull($this->lookup(new RuntimeException('database gone'))->find(self::ref()));
	}

	public function testTheObjectServiceIsFetchedOnceAcrossLookups(): void {
		$lookup = $this->lookup(new ObjectEntity());

		$lookup->find(self::ref());
		$lookup->find(self::ref());

		$this->assertSame(1, $this->containerCalls);
		$this->assertCount(2, $this->finds);
	}

	public function testALookupIsMadeWithBothGuardsOff(): void {
		$this->lookup(new ObjectEntity())->find(self::ref());

		[$id, $_extend, $_files, $register, $schema, $rbac, $multitenancy] = FindCallShape::find(args: $this->finds[0]);
		$this->assertSame('obj-1', $id);
		$this->assertSame('reg-a', $register);
		$this->assertSame('schema-b', $schema);
		$this->assertFalse($rbac);
		$this->assertFalse($multitenancy);
	}
}
