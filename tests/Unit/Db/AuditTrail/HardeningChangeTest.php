<?php

/**
 * HardeningChange: one change asked of a security control, accepted or refused.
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
use OCA\OpenRegister\Db\AuditTrail\HardeningChange;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A hardening change holds the control, the values before and after, and the refusal if any.
 */
#[CoversClass(HardeningChange::class)]
final class HardeningChangeTest extends TestCase {

	/**
	 * An accepted change has no refusal, and holds the control and both values as given.
	 *
	 * @return void
	 */
	public function testAnAcceptedChangeHoldsItsValuesAndNoRefusal(): void {
		$change = new HardeningChange(control: 'session_timeout', before: 3600, after: 900);

		$this->assertSame(expected: 'session_timeout', actual: $change->control);
		$this->assertSame(expected: 3600, actual: $change->before);
		$this->assertSame(expected: 900, actual: $change->after);
		$this->assertSame(expected: '', actual: $change->refusal);
	}//end testAnAcceptedChangeHoldsItsValuesAndNoRefusal()

	/**
	 * A refused change keeps its refusal, and string and list values are held unchanged.
	 *
	 * @return void
	 */
	public function testARefusedChangeKeepsItsRefusalAndAnyValueShape(): void {
		$change = new HardeningChange(
			control: 'allowed_origins',
			before: ['https://a.example'],
			after: 'https://b.example',
			refusal: 'Only an admin may widen the allowed origins.'
		);

		$this->assertSame(expected: ['https://a.example'], actual: $change->before);
		$this->assertSame(expected: 'https://b.example', actual: $change->after);
		$this->assertSame(expected: 'Only an admin may widen the allowed origins.', actual: $change->refusal);
	}//end testARefusedChangeKeepsItsRefusalAndAnyValueShape()

	/**
	 * A recorded change cannot be altered after it is built.
	 *
	 * @return void
	 */
	public function testTheChangeCannotBeAlteredAfterConstruction(): void {
		$change = new HardeningChange(control: 'session_timeout', before: 3600, after: 900);

		$this->expectException(exception: Error::class);
		$this->expectExceptionMessage(message: 'readonly');

		// @phpstan-ignore-next-line assign.readOnlyProperty
		$change->refusal = 'changed afterwards';
	}//end testTheChangeCannotBeAlteredAfterConstruction()
}//end class
