<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core;

use OCA\OpenRegister\Kernel\Contracts\Core\SeedSlugPolicyInterface;
use OCA\OpenRegister\Service\Configuration\ConfigurationServiceFactories;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugHandler;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The configuration import reaches the slug rules through SeedSlugPolicyInterface, and the
 * container hands it Core's ObjectSlugHandler.
 *
 * @spec exclude Container wiring of a port; the slug behaviour is covered by SeedSlugsTest.
 */
class SeedSlugPolicyBindingTest extends TestCase {

	public function testTheHandlerImplementsThePort(): void {
		$this->assertTrue(is_subclass_of(ObjectSlugHandler::class, SeedSlugPolicyInterface::class));
	}

	public function testThePortIsBoundToTheHandler(): void {
		$this->assertSame(ObjectSlugHandler::class, CoreServiceBindings::BINDINGS[SeedSlugPolicyInterface::class] ?? null);
	}

	public function testTheImportSetterAsksForThePortNotTheHandler(): void {
		$setters = (new ReflectionClass(ConfigurationServiceFactories::class))->getConstants();
		$found   = null;
		foreach ($setters as $value) {
			if (is_array($value) === true && isset($value['setSlugHandler']) === true) {
				$found = $value['setSlugHandler'][0];
			}
		}

		$this->assertSame(SeedSlugPolicyInterface::class, $found);
	}
}//end class
