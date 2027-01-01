<?php

/**
 * Tests for the refusals the reference check raises.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

use OCA\OpenRegister\Service\Object\SaveObject\ReferenceCheck;
use OCA\OpenRegister\Service\Object\SaveObject\ReferenceRefusals;
use OCA\OpenRegister\Service\Object\SaveObject\SaveCallFrame;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;

/**
 * ReferenceRefusals builds each refusal with the 422 code and the reference it names.
 */
final class ReferenceRefusalsTest extends TestCase {

	/**
	 * A reference from `owner` to a person in register 7, declared against schema `person`.
	 *
	 * @return ReferenceCheck
	 */
	private static function check(): ReferenceCheck {
		$check = new ReferenceCheck();
		$check->propertyName     = 'owner';
		$check->uuid             = 'uuid-1';
		$check->schemaRef        = 'person';
		$check->register         = '7';
		$check->targetSchemaSlug = 'natural-person';
		return $check;
	}//end check()

	/**
	 * A cycle names the referenced object and lists each frame as schema, uuid and register.
	 *
	 * @return void
	 */
	public function testCircularListsTheCycle(): void {
		$refusal = (new ReferenceRefusals())->circular(
			check: self::check(),
			cycle: [
				new SaveCallFrame(schemaSlug: 'person', uuid: 'uuid-1', register: '7'),
				new SaveCallFrame(schemaSlug: 'case', uuid: 'uuid-2', register: null),
			]
		);

		self::assertSame(expected: 422, actual: $refusal->getCode());
		self::assertSame(expected: 'uuid-1', actual: $refusal->getReferencedUuid());
		self::assertSame(expected: 'person', actual: $refusal->getTargetSchemaSlug());
		self::assertSame(
			expected: [
				['schema' => 'person', 'uuid' => 'uuid-1', 'register' => '7'],
				['schema' => 'case', 'uuid' => 'uuid-2', 'register' => null],
			],
			actual: $refusal->getCycle()
		);
	}//end testCircularListsTheCycle()

	/**
	 * A broken reference names the declared schema reference.
	 *
	 * @return void
	 */
	public function testBrokenNamesTheDeclaredSchema(): void {
		$refusal = (new ReferenceRefusals())->broken(check: self::check());

		self::assertSame(expected: 422, actual: $refusal->getCode());
		self::assertSame(expected: 'owner', actual: $refusal->getPropertyName());
		self::assertSame(expected: 'uuid-1', actual: $refusal->getReferencedUuid());
		self::assertSame(expected: 'person', actual: $refusal->getTargetSchemaSlug());
		self::assertSame(expected: '7', actual: $refusal->getTargetRegister());
	}//end testBrokenNamesTheDeclaredSchema()

	/**
	 * A missing object names the resolved target schema and keeps the lookup failure as its cause.
	 *
	 * @return void
	 */
	public function testMissingNamesTheTargetAndKeepsTheCause(): void {
		$cause   = new DoesNotExistException('not found');
		$refusal = (new ReferenceRefusals())->missing(check: self::check(), cause: $cause);

		self::assertSame(expected: 422, actual: $refusal->getCode());
		self::assertSame(expected: 'natural-person', actual: $refusal->getTargetSchemaSlug());
		self::assertSame(expected: $cause, actual: $refusal->getPrevious());
	}//end testMissingNamesTheTargetAndKeepsTheCause()
}//end class
