<?php

/**
 * Unit tests for EntityNarrowing: an entity is returned as the expected class or refused.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Registers
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Registers;

use ArrayObject;
use InvalidArgumentException;
use OCA\OpenRegister\Service\Registers\EntityNarrowing;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * narrow() passes a matching entity through and refuses any other.
 */
class EntityNarrowingTest extends TestCase {

	/**
	 * An instance of the class, or of a subclass or interface, comes back as the same object.
	 *
	 * @return void
	 */
	public function testMatchingEntityIsReturned(): void {
		$entity = new ArrayObject();

		$this->assertSame(expected: $entity, actual: (new EntityNarrowing())->narrow(entity: $entity, class: ArrayObject::class));
		$this->assertSame(expected: $entity, actual: (new EntityNarrowing())->narrow(entity: $entity, class: \Countable::class));
	}//end testMatchingEntityIsReturned()

	/**
	 * Another class is refused with a message naming both classes.
	 *
	 * @return void
	 */
	public function testOtherEntityIsRefused(): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'Expected ArrayObject, got stdClass.');

		(new EntityNarrowing())->narrow(entity: new stdClass(), class: ArrayObject::class);
	}//end testOtherEntityIsRefused()

}//end class
