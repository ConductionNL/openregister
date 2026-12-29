<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Files\Service\File\ManualEntityService;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Golden test for the ManualEntityService constructor: which injected dependency ends up in which
 * property, compared with fixtures/manual-entity-service-constructor-properties-golden.json. Set UPDATE_GOLDEN=1 to rewrite it.
 *
 * Every dependency is a double named after its constructor parameter; a final class
 * among the parameters (a dependency bundle) is built for real from doubles in turn.
 */
class ManualEntityServiceConstructorGoldenTest extends TestCase {
	private const FIXTURE = __DIR__ . '/fixtures/manual-entity-service-constructor-properties-golden.json';

	/** @var array<string, object> */
	private array $doubles = [];

	public function testEveryDependencyLandsInTheSameProperty(): void {
		$service = new ManualEntityService(...$this->argumentsFor(ManualEntityService::class));

		$landed = $this->landedIn(object: $service, prefix: '');

		ksort($landed);
		if (getenv('UPDATE_GOLDEN') === '1') {
			file_put_contents(self::FIXTURE, json_encode($landed, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
			$this->addToAssertionCount(1);
			return;
		}

		$this->assertSame(json_decode((string)file_get_contents(self::FIXTURE), true), $landed);
	}//end testEveryDependencyLandsInTheSameProperty()

	/**
	 * Which double each property holds, following the flow's own collaborators by their property path.
	 *
	 * @param object $object The object to read.
	 * @param string $prefix The property path of the object.
	 *
	 * @return array<string, string>
	 */
	private function landedIn(object $object, string $prefix): array {
		$landed = [];
		foreach ((new ReflectionClass($object))->getProperties() as $property) {
			if ($property->isStatic() === true || $property->isInitialized($object) === false) {
				continue;
			}

			$value  = $property->getValue($object);
			$source = array_search($value, $this->doubles, true);
			if ($source !== false) {
				$landed[$prefix . $property->getName()] = $source;
				continue;
			}

			if (is_object($value) === true && str_starts_with($value::class, 'OCA\\OpenRegister\\Files\\Service\\File\\ManualEntity') === true) {
				$landed += $this->landedIn(object: $value, prefix: $prefix . $property->getName() . '.');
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
			$type = ltrim((string)$parameter->getType(), '?');
			if (class_exists($type) === true && (new ReflectionClass($type))->isFinal() === true) {
				$arguments[] = new $type(...$this->argumentsFor($type));
				continue;
			}

			// A nested bundle can name a dependency the same way (rootFolder): share the one double.
			if (isset($this->doubles[$parameter->getName()]) === true && $this->doubles[$parameter->getName()] instanceof $type) {
				$arguments[] = $this->doubles[$parameter->getName()];
				continue;
			}

			$double = $this->createMock($type);
			$this->doubles[$parameter->getName()] = $double;
			$arguments[] = $double;
		}

		return $arguments;
	}//end argumentsFor()
}//end class
