<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\ObjectStateWriteException;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Service\Object\FileWriteGuard;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The object access port refuses a file write exactly as FileWriteGuard does.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\PermissionHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\FileWriteGuard::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ObjectStateWriteException::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ObjectStateMarker::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
final class PermissionHandlerFileWritableTest extends TestCase {

	/**
	 * The handler as the port: the guard needs none of its collaborators.
	 *
	 * @return ObjectAccessInterface
	 */
	private function access(): ObjectAccessInterface {
		return (new ReflectionClass(PermissionHandler::class))->newInstanceWithoutConstructor();
	}

	/**
	 * An object, optionally archived or frozen.
	 *
	 * @param string|null $state 'archived', 'frozen' or null.
	 *
	 * @return ObjectEntity
	 */
	private static function object(?string $state): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('9b1d0c2e-4a6f-4c1b-8f0e-2d3c4b5a6e7f');
		match ($state) {
			'archived' => $object->setArchived(['at' => '2026-01-01T00:00:00+00:00']),
			'frozen' => $object->setFrozen(['at' => '2026-01-01T00:00:00+00:00']),
			default => null,
		};

		return $object;
	}

	public function testAWritableObjectPasses(): void {
		$this->access()->assertFileWritable(object: self::object(null));
		$this->addToAssertionCount(1);
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function heldStates(): array {
		return ['archived' => ['archived'], 'frozen' => ['frozen']];
	}

	#[DataProvider('heldStates')]
	public function testAHeldObjectIsRefusedInTheGuardsWords(string $state): void {
		$expected = (new FileWriteGuard())->refusalFor(object: self::object($state));
		$this->assertNotNull($expected);

		try {
			$this->access()->assertFileWritable(object: self::object($state));
			$this->fail('A ' . $state . ' object must refuse a file write.');
		} catch (ObjectStateWriteException $e) {
			$this->assertSame($expected->getMessage(), $e->getMessage());
			$this->assertSame(get_class($expected), get_class($e));
		}
	}
}
