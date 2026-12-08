<?php

/**
 * Asserts a hand-built factory supplies every optional object dependency.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost;

use PHPUnit\Framework\MockObject\MockObject;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionUnionType;

/**
 * A factory registered with registerService() overrides autowiring, so a
 * nullable constructor argument it leaves out is never supplied at all and
 * the service silently runs its "not wired" branch. That is how WebhookMapper
 * shipped without its interception cache, CacheHandler's name scope without
 * its group manager and app config, and ImportHandler without its schema
 * shape validator.
 *
 * The check reads the built service: for every nullable, object-typed
 * constructor parameter, the property of the same name must hold a value.
 * Many services take their dependencies in a parameter object (a class whose
 * constructor only promotes its arguments, such as CacheNameScopeSources or
 * ImportedSchemaShape); the check descends into each one the service holds. A
 * parameter that is left out on purpose goes on the caller's allow-list with
 * the reason.
 */
trait FactoryWiringAssertions {

	/**
	 * Fail when the built service, or a parameter object it holds, holds null for a nullable object dependency.
	 *
	 * @param object               $service    The service the factory built.
	 * @param array<string,string> $allowList  "Class::$param" => why the factory leaves it out.
	 * @param array<string,string> $properties "Class::$param" => the property that holds it, when its name differs.
	 *
	 * @return void
	 */
	private function assertFactorySuppliedEveryOptionalDependency(object $service, array $allowList=[], array $properties=[]): void {
		$this->assertWired(service: $service, allowList: $allowList, properties: $properties, seen: []);
	}//end assertFactorySuppliedEveryOptionalDependency()

	/**
	 * Check one object, then every parameter object it was handed.
	 *
	 * @param object               $service    The object.
	 * @param array<string,string> $allowList  "Class::$param" => why it is left out.
	 * @param array<string,string> $properties "Class::$param" => the property that holds it.
	 * @param array<int,true>      $seen       Object ids already checked.
	 *
	 * @return void
	 */
	private function assertWired(object $service, array $allowList, array $properties, array $seen): void {
		$seen[spl_object_id($service)] = true;
		$class       = new ReflectionClass(objectOrClass: $service);
		$constructor = $class->getConstructor();
		if ($constructor === null) {
			return;
		}

		foreach ($constructor->getParameters() as $parameter) {
			$key  = $class->getName() . '::$' . $parameter->getName();
			$name = ($properties[$key] ?? $parameter->getName());

			if ($this->isOptionalObjectDependency(parameter: $parameter) === true && array_key_exists($key, $allowList) === false) {
				$this->assertTrue(
					$class->hasProperty($name),
					$key . ' is optional but has no property $' . $name . ' to check; map it to the property that holds it, or allow-list it with a reason.'
				);

				$property = $class->getProperty($name);
				$this->assertTrue(
					$property->isInitialized($service) === true && $property->getValue($service) !== null,
					$key . ' is never supplied by its factory: a registerService() factory overrides autowiring, so an omitted argument stays null.'
				);
			}

		}//end foreach

		// Descend into every parameter object the service holds, whether it was
		// handed one or built one from its arguments (ImportHandler builds its
		// ImportedSchemaShape from SchemaImportSteps).
		foreach ($class->getProperties() as $property) {
			if ($property->isStatic() === true || $property->isInitialized($service) === false) {
				continue;
			}

			$held = $property->getValue($service);
			if (is_object($held) === true && isset($seen[spl_object_id($held)]) === false && $this->isParameterObject(object: $held) === true) {
				$seen[spl_object_id($held)] = true;
				$this->assertWired(service: $held, allowList: $allowList, properties: $properties, seen: $seen);
			}
		}
	}//end assertWired()

	/**
	 * Whether a constructor parameter is a nullable dependency on an object.
	 *
	 * @param ReflectionParameter $parameter The parameter.
	 *
	 * @return bool True for `?Foo $x`, `Foo|null $x` and `?Closure $x`.
	 */
	private function isOptionalObjectDependency(ReflectionParameter $parameter): bool {
		$type = $parameter->getType();
		if ($type === null || $type->allowsNull() === false) {
			return false;
		}

		$types = [$type];
		if ($type instanceof ReflectionUnionType) {
			$types = $type->getTypes();
		}

		foreach ($types as $member) {
			if ($member instanceof ReflectionNamedType && $member->isBuiltin() === false) {
				return true;
			}
		}

		return false;
	}//end isOptionalObjectDependency()

	/**
	 * Whether an object is one of the app's parameter objects, built by the factory.
	 *
	 * That is an app class, not a test double, whose constructor only promotes
	 * its arguments, every one of them set (a final class a test hands over
	 * unconstructed has none set and is not descended into).
	 *
	 * @param object $object The object.
	 *
	 * @return bool
	 */
	private function isParameterObject(object $object): bool {
		if ($object instanceof MockObject || str_starts_with(get_class($object), 'OCA\\OpenRegister\\') === false) {
			return false;
		}

		$constructor = (new ReflectionClass(objectOrClass: $object))->getConstructor();
		if ($constructor === null || $constructor->getNumberOfParameters() === 0) {
			return false;
		}

		foreach ($constructor->getParameters() as $parameter) {
			if ($parameter->isPromoted() === false) {
				return false;
			}

			$property = new \ReflectionProperty($object, $parameter->getName());
			if ($property->isInitialized($object) === false) {
				return false;
			}
		}

		return true;
	}//end isParameterObject()
}//end trait
