<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Files\Service\File\ObjectFileMigration;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Golden test for the ObjectFileMigration constructor: which injected dependency ends up in which
 * property, compared with fixtures/object-file-migration-constructor-properties-golden.json. Set UPDATE_GOLDEN=1 to rewrite it.
 *
 * Every dependency is a double named after its constructor parameter; a final class
 * among the parameters (a dependency bundle) is built for real from doubles in turn.
 */
class ObjectFileMigrationConstructorGoldenTest extends TestCase {
	private const FIXTURE = __DIR__ . '/fixtures/object-file-migration-constructor-properties-golden.json';

	/** @var array<string, object> */
	private array $doubles = [];

	public function testEveryDependencyLandsInTheSameProperty(): void {
		$service = new ObjectFileMigration(...$this->argumentsFor(ObjectFileMigration::class));

		$landed = [];
		foreach ((new ReflectionClass(ObjectFileMigration::class))->getProperties() as $property) {
			if ($property->isStatic() === true || $property->isInitialized($service) === false) {
				continue;
			}

			$landed += $this->landedIn(name: $property->getName(), value: $property->getValue($service));
		}

		ksort($landed);
		if (getenv('UPDATE_GOLDEN') === '1') {
			file_put_contents(self::FIXTURE, json_encode($landed, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
			$this->addToAssertionCount(1);
			return;
		}

		$this->assertSame(json_decode((string)file_get_contents(self::FIXTURE), true), $landed);
	}//end testEveryDependencyLandsInTheSameProperty()

	/**
	 * Which doubles a property holds: the double itself, or the doubles a bundle carries in its public properties.
	 *
	 * @param string $name  The property name.
	 * @param mixed  $value The property value.
	 *
	 * @return array<string, string> Property path to the constructor parameter it came from.
	 */
	private function landedIn(string $name, mixed $value): array {
		$source = array_search($value, $this->doubles, true);
		if ($source !== false) {
			return [$name => $source];
		}

		if (is_object($value) === false) {
			return [];
		}

		$landed = [];
		foreach ((new ReflectionClass($value))->getProperties(\ReflectionProperty::IS_PUBLIC) as $inner) {
			$source = array_search($inner->getValue($value), $this->doubles, true);
			if ($source !== false) {
				$landed[$name . '.' . $inner->getName()] = $source;
			}
		}

		return $landed;
	}//end landedIn()

	/**
	 * The constructor arguments of a class, bundles built for real and the rest doubled.
	 *
	 * @param string $class The class to build arguments for.
	 *
	 * @return array<int, object>
	 */
	private function argumentsFor(string $class): array {
		$arguments = [];
		foreach ((new ReflectionMethod($class, '__construct'))->getParameters() as $parameter) {
			$type = (string)$parameter->getType();
			if (class_exists($type) === true && (new ReflectionClass($type))->isFinal() === true) {
				$arguments[] = new $type(...$this->argumentsFor($type));
				continue;
			}

			$double = $this->createMock(ltrim($type, '?'));
			$this->doubles[$parameter->getName()] = $double;
			$arguments[] = $double;
		}

		return $arguments;
	}//end argumentsFor()
}//end class
