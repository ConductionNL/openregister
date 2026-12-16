<?php

/**
 * PersonRegisterSource: the source shapes a register setting accepts, and the boost's numbers.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Anonymisation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-detection-knows-the-person/tasks.md#task-3.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

use OCA\OpenRegister\Service\Anonymisation\PersonRegisterSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PersonRegisterSource::class)]
class PersonRegisterSourceShapesTest extends TestCase {

	public function testASchemaSourceIsTrimmedAndDefaultsItsNameProperty(): void {
		$this->assertSame(
			['type' => 'schema', 'register' => 'brp', 'schema' => 'personen', 'nameProperty' => 'name'],
			PersonRegisterSource::placeRegister(value: ['type' => 'schema', 'register' => ' brp ', 'schema' => 'personen', 'nameProperty' => '  '])
		);
		$this->assertSame(
			['type' => 'schema', 'register' => 'brp', 'schema' => 'personen', 'nameProperty' => 'naam', 'purpose' => 'redactie'],
			PersonRegisterSource::personRegister(value: ['type' => 'schema', 'register' => 'brp', 'schema' => 'personen', 'nameProperty' => 'naam', 'purpose' => 'redactie'])
		);
	}

	public function testASchemaSourceWithoutRegisterOrSchemaIsNone(): void {
		$this->assertNull(PersonRegisterSource::placeRegister(value: ['type' => 'schema', 'register' => '', 'schema' => 'personen']));
		$this->assertNull(PersonRegisterSource::placeRegister(value: ['type' => 'schema', 'register' => 'brp']));
		$this->assertNull(PersonRegisterSource::placeRegister(value: ['type' => 'other', 'register' => 'brp', 'schema' => 'personen']));
		$this->assertNull(PersonRegisterSource::placeRegister(value: ['register' => 'brp', 'schema' => 'personen']));
		$this->assertNull(PersonRegisterSource::placeRegister(value: 'brp/personen'));
	}

	public function testAnAddressBookIsAPersonSourceOnlyWhenItIsNamed(): void {
		$this->assertSame(
			['type' => 'contacts', 'addressBook' => 'klanten', 'purpose' => 'redactie'],
			PersonRegisterSource::personRegister(value: ['type' => 'contacts', 'addressBook' => ' klanten ', 'purpose' => 'redactie'])
		);
		$this->assertNull(PersonRegisterSource::personRegister(value: ['type' => 'contacts', 'addressBook' => ' ', 'purpose' => 'redactie']));
	}

	public function testTheBoostTakesNumbersInItsRangeOnly(): void {
		$this->assertSame(1.0, PersonRegisterSource::boost(value: 1));
		$this->assertSame(0.3, PersonRegisterSource::boost(value: 0.3));
		$this->assertSame(PersonRegisterSource::DEFAULT_BOOST, PersonRegisterSource::boost(value: 0));
		$this->assertSame(PersonRegisterSource::DEFAULT_BOOST, PersonRegisterSource::boost(value: '-0.1'));
		$this->assertSame(PersonRegisterSource::DEFAULT_BOOST, PersonRegisterSource::boost(value: null));
		$this->assertSame(PersonRegisterSource::DEFAULT_BOOST, PersonRegisterSource::boost(value: true));
		$this->assertSame(PersonRegisterSource::DEFAULT_BOOST, PersonRegisterSource::boost(value: [0.5]));
	}
}
