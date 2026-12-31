<?php

/**
 * NamedActor: the actor a caller names for an audit entry.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\AuditTrail
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\AuditTrail;

use Error;
use OCA\OpenRegister\Db\AuditTrail\NamedActor;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * An actor named for an audit entry holds its id and name, and names nobody by default.
 */
#[CoversClass(NamedActor::class)]
final class NamedActorTest extends TestCase {

	/**
	 * Without arguments the actor names nobody, so the entry falls back to its own actor.
	 *
	 * @return void
	 */
	public function testWithoutArgumentsNoActorIsNamed(): void {
		$actor = new NamedActor();

		$this->assertNull(actual: $actor->id);
		$this->assertNull(actual: $actor->name);
	}//end testWithoutArgumentsNoActorIsNamed()

	/**
	 * The id and name it was given are held as given, and either may be left out alone.
	 *
	 * @return void
	 */
	public function testTheIdAndNameAreHeldAsGiven(): void {
		$both = new NamedActor(id: 'alice', name: 'Alice de Vries');
		$this->assertSame(expected: 'alice', actual: $both->id);
		$this->assertSame(expected: 'Alice de Vries', actual: $both->name);

		$idOnly = new NamedActor(id: 'system');
		$this->assertSame(expected: 'system', actual: $idOnly->id);
		$this->assertNull(actual: $idOnly->name);

		$nameOnly = new NamedActor(name: 'pseudonym-7');
		$this->assertNull(actual: $nameOnly->id);
		$this->assertSame(expected: 'pseudonym-7', actual: $nameOnly->name);
	}//end testTheIdAndNameAreHeldAsGiven()

	/**
	 * The named actor cannot be changed after it is built.
	 *
	 * @return void
	 */
	public function testTheActorCannotBeChangedAfterConstruction(): void {
		$actor = new NamedActor(id: 'alice');

		$this->expectException(exception: Error::class);
		$this->expectExceptionMessage(message: 'readonly');

		// @phpstan-ignore-next-line assign.readOnlyProperty
		$actor->id = 'mallory';
	}//end testTheActorCannotBeChangedAfterConstruction()
}//end class
