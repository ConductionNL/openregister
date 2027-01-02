<?php

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Deletion;

use OCA\OpenRegister\Service\Deletion\CascadeRestoreService;
use OCA\OpenRegister\Service\Deletion\DeletionServiceBundle;
use OCA\OpenRegister\Service\Deletion\DeletionWindowService;
use OCA\OpenRegister\Service\Deletion\DestroyRightService;
use OCA\OpenRegister\Service\Deletion\DestructionServices;
use OCA\OpenRegister\Service\Deletion\RetentionClockService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The destruction-pipeline bundle hands back exactly the collaborators it was built with.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Service\Deletion\DeletionServiceBundle::class)]
class DeletionServiceBundleTest extends TestCase {

	/**
	 * Each collaborator is the instance passed in, and cascade restore is off unless given.
	 *
	 * @return void
	 */
	public function testTheBundleKeepsEachCollaboratorAndCascadeRestoreIsOptional(): void {
		$window       = $this->createMock(DeletionWindowService::class);
		$destroyRight = $this->createMock(DestroyRightService::class);
		$clock        = $this->createMock(RetentionClockService::class);
		$destruction  = (new ReflectionClass(DestructionServices::class))->newInstanceWithoutConstructor();

		$bundle = new DeletionServiceBundle(window: $window, destroyRight: $destroyRight, clock: $clock, destruction: $destruction);

		$this->assertSame($window, $bundle->window);
		$this->assertSame($destroyRight, $bundle->destroyRight);
		$this->assertSame($clock, $bundle->clock);
		$this->assertSame($destruction, $bundle->destruction);
		$this->assertNull($bundle->cascadeRestore);
	}//end testTheBundleKeepsEachCollaboratorAndCascadeRestoreIsOptional()

	/**
	 * A given cascade restore service is kept, so a restore can bring back what a delete cascaded to.
	 *
	 * @return void
	 */
	public function testAGivenCascadeRestoreServiceIsKept(): void {
		$cascade = $this->createMock(CascadeRestoreService::class);

		$bundle = new DeletionServiceBundle(
			window: $this->createMock(DeletionWindowService::class),
			destroyRight: $this->createMock(DestroyRightService::class),
			clock: $this->createMock(RetentionClockService::class),
			destruction: (new ReflectionClass(DestructionServices::class))->newInstanceWithoutConstructor(),
			cascadeRestore: $cascade,
		);

		$this->assertSame($cascade, $bundle->cascadeRestore);
	}//end testAGivenCascadeRestoreServiceIsKept()
}//end class
