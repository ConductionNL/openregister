<?php

/**
 * CorrectionWrite checks a sent correction, saves it over the stored record and returns its context.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\CorrectionRefusedException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Object\Correction;
use OCA\OpenRegister\Service\Object\CorrectionTarget;
use OCA\OpenRegister\Service\Object\CorrectionWrite;
use PHPUnit\Framework\TestCase;

/**
 * Tests for CorrectionWrite.
 */
class CorrectionWriteTest extends TestCase {

	/**
	 * A correction as sent on reg/sch/obj-1.
	 *
	 * @param string $reason The reason given.
	 * @param array  $values The values sent.
	 *
	 * @return Correction
	 */
	private static function sent(string $reason, array $values): Correction {
		return new Correction(target: new CorrectionTarget(register: 'reg', schema: 'sch', id: 'obj-1'), reason: $reason, values: $values);
	}//end sent()

	/**
	 * The checked values are merged over the stored ones and saved; the context names the reason, actor and changes.
	 *
	 * @return void
	 */
	public function testACorrectionIsSavedOverTheStoredRecord(): void {
		$existing = new ObjectEntity();
		$existing->setUuid('u-1');
		$existing->setObject(['name' => 'Old', 'size' => 3]);
		$saved   = new ObjectEntity();
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->once())->method('setRegister')->with('reg');
		$objects->expects($this->once())->method('setSchema')->with('sch');
		$objects->method('findSilent')->willReturn($existing);
		$objects->expects($this->once())->method('saveObject')->with(
			['name' => 'New', 'size' => 3, 'id' => 'u-1', 'colour' => 'red'],
			$this->callback(
				static fn (ObjectSaveOptions $options): bool => $options->target->register === 'reg'
					&& $options->target->schema === 'sch'
					&& $options->uuid === 'u-1'
			)
		)->willReturn($saved);

		$written = (new CorrectionWrite(objectService: $objects))->apply(
			actor: 'bob',
			sent: self::sent(
				reason: '  typo ',
				values: ['name' => 'New', 'colour' => 'red', '@self' => [], '_x' => 1, 'id' => 9, 'uuid' => 'z', 'register' => 1, 'schema' => 2]
			)
		);

		$this->assertSame($saved, $written['object']);
		$this->assertSame(
			[
				'correction' => [
					'reason' => 'typo',
					'right' => 'object.correct',
					'actor' => 'bob',
					'fields' => ['name' => ['old' => 'Old', 'new' => 'New'], 'colour' => ['old' => null, 'new' => 'red']],
				],
			],
			$written['context']
		);
	}//end testACorrectionIsSavedOverTheStoredRecord()

	/**
	 * A blank reason is refused before anything is read or saved.
	 *
	 * @return void
	 */
	public function testABlankReasonIsRefused(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->never())->method('findSilent');
		$objects->expects($this->never())->method('saveObject');

		$this->expectException(CorrectionRefusedException::class);
		$this->expectExceptionMessage('A correction needs a reason.');
		(new CorrectionWrite(objectService: $objects))->apply(actor: 'bob', sent: self::sent(reason: '   ', values: ['name' => 'New']));
	}//end testABlankReasonIsRefused()

	/**
	 * Only system keys sent: nothing is left to correct, so it is refused.
	 *
	 * @return void
	 */
	public function testNothingToCorrectIsRefused(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->never())->method('saveObject');

		$this->expectException(CorrectionRefusedException::class);
		$this->expectExceptionMessage('at least one value');
		(new CorrectionWrite(objectService: $objects))->apply(actor: 'bob', sent: self::sent(reason: 'typo', values: ['@self' => [], 'id' => 1]));
	}//end testNothingToCorrectIsRefused()
}//end class
