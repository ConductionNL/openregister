<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rules
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rules;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Rules\TransitionDocument;
use OCA\OpenRegister\Service\Rules\ValidatedWrite;
use OCA\OpenRegister\Service\Rules\WriteVerdictSide;
use PHPUnit\Framework\TestCase;

/**
 * A recorded verdict names the side of the write its validation's condition turned on.
 */
class WriteVerdictSideTest extends TestCase {

	/**
	 * The declarations: one validation reads the prior value, one reads only the new one.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private const DECLARED = [
		'locked' => ['condition' => ['==' => [['var' => '$before.status'], 'closed']]],
		'titled' => ['condition' => ['!!' => [['var' => 'title']]]],
	];

	/**
	 * A side over the given document, for a write on an empty schema.
	 *
	 * @param array<string, mixed>|null $before The prior object, null on a create.
	 *
	 * @return WriteVerdictSide The side.
	 */
	private function side(?array $before): WriteVerdictSide {
		$document = (new TransitionDocument())->build(after: ['title' => 'A', 'status' => 'open'], before: $before);
		$write    = new ValidatedWrite(object: new ObjectEntity(), schema: new Schema());

		return new WriteVerdictSide(write: $write, document: $document);
	}//end side()

	/**
	 * An unevaluable entry turned on nothing.
	 *
	 * @return void
	 */
	public function testAnUnevaluableEntryTurnsOnNothing(): void {
		$entry = ['validation' => 'locked', 'unevaluable' => true];

		$this->assertNull(actual: $this->side(before: ['status' => 'closed'])->of(entry: $entry, declared: self::DECLARED));
	}//end testAnUnevaluableEntryTurnsOnNothing()

	/**
	 * A condition that reads the prior value turned on the transition when the object changed.
	 *
	 * @return void
	 */
	public function testAPriorReadingConditionOnAChangeTurnsOnTheTransition(): void {
		$side = $this->side(before: ['title' => 'A', 'status' => 'closed']);

		$this->assertSame(expected: 'transition', actual: $side->of(entry: ['validation' => 'locked'], declared: self::DECLARED));
	}//end testAPriorReadingConditionOnAChangeTurnsOnTheTransition()

	/**
	 * A condition that reads the prior value turned on nothing changing when the object is the same.
	 *
	 * @return void
	 */
	public function testAPriorReadingConditionOnAnUnchangedObjectSaysUnchanged(): void {
		$side = $this->side(before: ['title' => 'A', 'status' => 'open']);

		$this->assertSame(expected: 'unchanged', actual: $side->of(entry: ['validation' => 'locked'], declared: self::DECLARED));
	}//end testAPriorReadingConditionOnAnUnchangedObjectSaysUnchanged()

	/**
	 * A condition that reads only the new value, or a create, turned on the new value.
	 *
	 * @return void
	 */
	public function testAConditionOnTheNewValueOrACreateTurnsOnAfter(): void {
		$update = $this->side(before: ['title' => 'B', 'status' => 'closed']);
		$create = $this->side(before: null);

		$this->assertSame(expected: 'after', actual: $update->of(entry: ['validation' => 'titled'], declared: self::DECLARED));
		$this->assertSame(expected: 'after', actual: $create->of(entry: ['validation' => 'locked'], declared: self::DECLARED));
		$this->assertSame(expected: 'after', actual: $update->of(entry: ['validation' => 'undeclared'], declared: self::DECLARED));
	}//end testAConditionOnTheNewValueOrACreateTurnsOnAfter()

	/**
	 * The side carries the write it was built for.
	 *
	 * @return void
	 */
	public function testTheSideCarriesItsWrite(): void {
		$write = new ValidatedWrite(object: new ObjectEntity(), schema: new Schema());

		$this->assertSame(expected: $write, actual: (new WriteVerdictSide(write: $write, document: []))->write);
	}//end testTheSideCarriesItsWrite()
}//end class
