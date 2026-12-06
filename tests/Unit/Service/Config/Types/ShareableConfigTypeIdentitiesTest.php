<?php

/**
 * The shareable config types name themselves as published bundles expect.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Config\Types
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Config\Types;

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Config\IShareableConfigType;
use OCA\OpenRegister\Service\Config\Types\ConfigSetShareableConfigType;
use OCA\OpenRegister\Service\Config\Types\FlowShareableConfigType;
use OCA\OpenRegister\Service\Config\Types\GenericObjectShareableConfigType;
use OCA\OpenRegister\Service\Config\Types\RegisterSchemaShareableConfigType;
use OCA\OpenRegister\Service\Config\Types\ShareableTypeIdentity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;

/**
 * getId, getDisplayName and getTopic of every shareable config type, called directly.
 *
 * The id and topic travel inside published bundles and store listings, so they are pinned here.
 *
 * @spec openspec/specs/federated-config-sharing/spec.md
 */
class ShareableConfigTypeIdentitiesTest extends TestCase {
	/**
	 * @param class-string $class
	 */
	private function built(string $class): object {
		$arguments = [];
		foreach ((new ReflectionClass($class))->getConstructor()?->getParameters() ?? [] as $parameter) {
			$type = $parameter->getType();
			if (($type instanceof ReflectionNamedType) === false || $type->isBuiltin() === true) {
				$this->fail($class.' takes an argument this test cannot build: $'.$parameter->getName());
			}

			$name = $type->getName();
			$arguments[] = (new ReflectionClass($name))->isFinal() === true ? $this->built($name) : $this->createMock($name);
		}

		return new $class(...$arguments);
	}

	/**
	 * @return array<string, array{0: class-string<IShareableConfigType>, 1: string, 2: string, 3: string}>
	 */
	public static function fixedTypes(): array {
		return [
			'configuration set'   => [ConfigSetShareableConfigType::class, 'openregister.configset', 'Configuration set', 'openregister-configset'],
			'flows'               => [FlowShareableConfigType::class, 'openregister.flows', 'Flows', 'openregister-flow'],
			'registers & schemas' => [RegisterSchemaShareableConfigType::class, 'openregister.registers', 'Registers & schemas', 'openregister-register'],
		];
	}

	/**
	 * @param class-string<IShareableConfigType> $class
	 */
	#[DataProvider('fixedTypes')]
	public function testAFixedTypeNamesItself(string $class, string $id, string $name, string $topic): void {
		$type = $this->built($class);

		$this->assertInstanceOf(IShareableConfigType::class, $type);
		$this->assertSame([$id, $name, $topic], [$type->getId(), $type->getDisplayName(), $type->getTopic()]);
	}

	public function testAGenericObjectTypeNamesItselfByItsIdentity(): void {
		$type = new GenericObjectShareableConfigType(
			$this->createMock(ObjectOperationsInterface::class),
			new ShareableTypeIdentity('nldesign.theme', 'NL Design theme', 'nldesign-theme'),
			'themes',
			'theme'
		);

		$this->assertSame(['nldesign.theme', 'NL Design theme', 'nldesign-theme'], [$type->getId(), $type->getDisplayName(), $type->getTopic()]);
	}

	public function testNoTwoFixedTypesShareAnIdOrTopic(): void {
		$types = array_map(fn (array $row): IShareableConfigType => $this->built($row[0]), self::fixedTypes());

		$ids = array_map(static fn (IShareableConfigType $t): string => $t->getId(), $types);
		$topics = array_map(static fn (IShareableConfigType $t): string => $t->getTopic(), $types);
		$this->assertSame(array_values(array_unique($ids)), array_values($ids));
		$this->assertSame(array_values(array_unique($topics)), array_values($topics));
	}
}
