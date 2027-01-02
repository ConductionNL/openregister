<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugHandler;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugSeedInterface;
use PHPUnit\Framework\TestCase;

/**
 * The seed import asks the container for ObjectSlugSeedInterface, and the container hands it
 * Core's ObjectSlugHandler.
 *
 * @spec exclude Container wiring of a port; the slug behaviour is covered by SeedSlugsTest.
 */
class ObjectSlugSeedBindingTest extends TestCase {

	public function testThePortIsBoundToTheHandler(): void {
		$this->assertSame(ObjectSlugHandler::class, CoreServiceBindings::bindings()[ObjectSlugSeedInterface::class] ?? null);
		$this->assertTrue(is_subclass_of(ObjectSlugHandler::class, ObjectSlugSeedInterface::class));
	}
}//end class
