<?php

/**
 * JourneyItemStamps: a journey write's stable uuid, and whether its object exists.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Form;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Form\FormSubmitter;
use OCA\OpenRegister\Service\Form\JourneyItemKey;
use OCA\OpenRegister\Service\Form\JourneyItemStamps;
use OCA\OpenRegister\Service\Form\JourneyStepCommit;
use OCA\OpenRegister\Service\Form\JourneyStepInput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Form\JourneyItemStamps::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Form\FormSubmitter::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Form\JourneyStepCommit::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Form\JourneyStepInput::class)]
final class JourneyItemStampsTest extends TestCase {

	/**
	 * A step of journey-1, step-2, with the given run reference.
	 *
	 * @param string|null $reference The run reference.
	 *
	 * @return JourneyStepCommit
	 */
	private static function step(?string $reference): JourneyStepCommit {
		return new JourneyStepCommit(
			input: new JourneyStepInput(journeyId: 'journey-1', stepId: 'step-2', answers: [], reference: $reference),
			writes: [],
			submitter: new FormSubmitter()
		);
	}//end step()

	/**
	 * Stamps whose objects are those in $present; any other id is missing, and 'boom' throws.
	 *
	 * @param list<string> $present The ids that exist.
	 *
	 * @return JourneyItemStamps
	 */
	private function stamps(array $present = []): JourneyItemStamps {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturnCallback(function (int|string $id) use ($present): ?ObjectEntity {
			if ($id === 'boom') {
				throw new RuntimeException('gone');
			}

			if (in_array($id, $present, true) === true) {
				return $this->createMock(ObjectEntity::class);
			}

			return null;
		});

		return new JourneyItemStamps(objects: $objects);
	}//end stamps()

	/**
	 * Without a run reference nothing is stamped.
	 *
	 * @return void
	 */
	public function testNoStampWithoutAReference(): void {
		$this->assertNull($this->stamps()->stamp(step: self::step(reference: null), key: new JourneyItemKey(name: 'line', index: 0)));
	}//end testNoStampWithoutAReference()

	/**
	 * The stamp is a version-8 uuid, the same for the same input and different per item and run.
	 *
	 * @return void
	 */
	public function testTheStampIsAStableVersion8Uuid(): void {
		$stamps = $this->stamps();
		$first  = $stamps->stamp(step: self::step(reference: 'run-1'), key: new JourneyItemKey(name: 'line', index: 0));

		$this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-8[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', (string)$first);
		$this->assertSame($first, $stamps->stamp(step: self::step(reference: 'run-1'), key: new JourneyItemKey(name: 'line', index: 0)));
		$this->assertNotSame($first, $stamps->stamp(step: self::step(reference: 'run-1'), key: new JourneyItemKey(name: 'line', index: 1)));
		$this->assertNotSame($first, $stamps->stamp(step: self::step(reference: 'run-1'), key: new JourneyItemKey(name: 'line')));
		$this->assertNotSame($first, $stamps->stamp(step: self::step(reference: 'run-2'), key: new JourneyItemKey(name: 'line', index: 0)));
	}//end testTheStampIsAStableVersion8Uuid()

	/**
	 * The stamp is derived from the journey, step, submitter, run, write name and item, so a
	 * stamp written before stays the same: an item by its index, a write that does not repeat as `once`.
	 *
	 * @return void
	 */
	public function testTheStampKeepsItsDerivation(): void {
		$stamps = $this->stamps();

		$this->assertSame('20552d49-822e-8321-a8f8-0aafd2acdf26', $stamps->stamp(step: self::step(reference: 'run-1'), key: new JourneyItemKey(name: 'line', index: 0)));
		$this->assertSame('21d00959-828d-8224-b9ef-0819b57889cc', $stamps->stamp(step: self::step(reference: 'run-1'), key: new JourneyItemKey(name: 'line')));
	}//end testTheStampKeepsItsDerivation()

	/**
	 * Kept means stamped and found; a failing find counts as missing.
	 *
	 * @return void
	 */
	public function testKeptAndExisting(): void {
		$stamps = $this->stamps(present: ['a', 'b']);

		$this->assertTrue($stamps->isKept(uuid: 'a'));
		$this->assertFalse($stamps->isKept(uuid: null));
		$this->assertFalse($stamps->isKept(uuid: 'boom'));
		$this->assertTrue($stamps->allExist(uuids: ['x' => 'a', 'y' => 'b']));
		$this->assertFalse($stamps->allExist(uuids: ['x' => 'a', 'y' => 'c']));
	}//end testKeptAndExisting()
}//end class
