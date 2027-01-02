<?php

declare(strict_types=1);

/**
 * ObjectSourceRegistry lookup callers depend on its interface
 *
 * The object read, save, render and delete paths look providers up
 * through ObjectSourceRegistryInterface, so the concrete registry is named
 * only where it is wired and bound (openregister#16979). This
 * test pins that: it fails when a caller is typed against the concrete class
 * again, or when the interface stops declaring a method those callers use.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\ObjectSource
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 */

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

use OCA\OpenRegister\Service\Object\Collaborators\ObjectStorageServices;
use OCA\OpenRegister\Service\Object\DeletionDelegates;
use OCA\OpenRegister\Service\Object\GetObjectSources;
use OCA\OpenRegister\Service\Object\RenderReadExtensions;
use OCA\OpenRegister\Service\Object\SaveObject\SaveObjectRuntime;
use OCA\OpenRegister\Service\ObjectSource\ObjectSourceRegistry;
use OCA\OpenRegister\Service\ObjectSource\ObjectSourceRegistryInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;

/**
 * Every lookup caller of the object source registry types its interface.
 */
#[CoversNothing]
class ObjectSourceRegistryCallersTest extends TestCase {

	/**
	 * The callers and the constructor parameter that holds the registry.
	 *
	 * @return array<string, array{0: class-string, 1: string}>
	 */
	public static function callers(): array {
		return [
			'object storage services' => [ObjectStorageServices::class, 'objectSourceRegistry'],
			'deletion delegates'      => [DeletionDelegates::class, 'objectSourceRegistry'],
			'render read extensions'  => [RenderReadExtensions::class, 'objectSourceRegistry'],
			'get object sources'      => [GetObjectSources::class, 'objectSourceRegistry'],
			'save object runtime'     => [SaveObjectRuntime::class, 'objectSourceRegistry'],
		];
	}//end callers()

	/**
	 * The constructor parameter is typed against the interface, not the class.
	 *
	 * @param class-string $caller    The class that uses the registry.
	 * @param string       $parameter The constructor parameter holding it.
	 *
	 * @return void
	 */
	#[DataProvider('callers')]
	public function testCallerTypesTheInterface(string $caller, string $parameter): void {
		$constructor = (new ReflectionClass($caller))->getConstructor();
		$this->assertNotNull($constructor, $caller.' has no constructor.');

		$found = null;
		foreach ($constructor->getParameters() as $candidate) {
			if ($candidate->getName() === $parameter) {
				$found = $candidate;
			}
		}

		$this->assertNotNull($found, $caller.' has no constructor parameter $'.$parameter.'.');
		$type = $found->getType();
		$this->assertInstanceOf(ReflectionNamedType::class, $type);
		$this->assertSame(ObjectSourceRegistryInterface::class, $type->getName());
	}//end testCallerTypesTheInterface()

	/**
	 * The interface declares every method the callers invoke, and the class implements it.
	 *
	 * @return void
	 */
	public function testInterfaceDeclaresWhatCallersUse(): void {
		$interface = new ReflectionClass(ObjectSourceRegistryInterface::class);
		foreach (['get'] as $method) {
			$this->assertTrue($interface->hasMethod($method), 'The interface lacks '.$method.'().');
		}

		$this->assertTrue(is_subclass_of(ObjectSourceRegistry::class, ObjectSourceRegistryInterface::class));
		$this->assertSame(
			ObjectSourceRegistry::class,
			\OCA\OpenRegister\Service\CoreServiceBindings::bindings()[ObjectSourceRegistryInterface::class] ?? null
		);
	}//end testInterfaceDeclaresWhatCallersUse()
}//end class
