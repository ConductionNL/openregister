<?php

declare(strict_types=1);

/**
 * MandateSubject: what a mandate question is asked about, carried whole to the mandate check.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Value
 *
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-05-tasks-delegation-and-substitution/specs/flow-tasks/spec.md#requirement-a-delegate-must-hold-the-tasks-mandate
 */

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Value;

use OCA\OpenRegister\Kernel\Contracts\Value\MandateSubject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for MandateSubject.
 *
 * @spec openspec/changes/archive/2026-12-05-tasks-delegation-and-substitution/specs/flow-tasks/spec.md#requirement-a-delegate-must-hold-the-tasks-mandate
 */
#[CoversClass(MandateSubject::class)]
class MandateSubjectTest extends TestCase {

	/**
	 * The subject object, its register and the schema are kept as given.
	 *
	 * @return void
	 */
	public function testItKeepsTheObjectRegisterAndSchema(): void {
		$subject = new MandateSubject(objectUuid: 'obj-1', registerId: 4, schemaId: 12);

		$this->assertSame('obj-1', $subject->objectUuid);
		$this->assertSame(4, $subject->registerId);
		$this->assertSame(12, $subject->schemaId);
	}//end testItKeepsTheObjectRegisterAndSchema()

	/**
	 * A question that names nothing carries no object, register or schema.
	 *
	 * @return void
	 */
	public function testEveryPartDefaultsToNone(): void {
		$subject = new MandateSubject();

		$this->assertNull($subject->objectUuid);
		$this->assertNull($subject->registerId);
		$this->assertNull($subject->schemaId);
	}//end testEveryPartDefaultsToNone()
}//end class
