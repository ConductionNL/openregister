<?php

/**
 * The administrator's fields of a seed object keep their stored values.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Service\Configuration\AdministratorOwnedFields;
use PHPUnit\Framework\TestCase;

/**
 * Keeps marked properties as stored, refreshes everything else.
 */
class AdministratorOwnedFieldsTest extends TestCase {

	private const PROPERTIES = [
		'location' => ['type' => 'string'],
		'isEnabled' => ['type' => 'boolean', AdministratorOwnedFields::KEYWORD => true],
		'interval' => ['type' => 'integer', AdministratorOwnedFields::KEYWORD => true],
		'note' => ['type' => 'string', AdministratorOwnedFields::KEYWORD => 'yes'],
	];

	/**
	 * Only a property marked with literal true is the administrator's.
	 *
	 * @return void
	 */
	public function testOnlyPropertiesMarkedTrueAreTheAdministrators(): void {
		$this->assertSame(['isEnabled', 'interval'], (new AdministratorOwnedFields())->names(properties: self::PROPERTIES));
		$this->assertSame([], (new AdministratorOwnedFields())->names(properties: []));
	}//end testOnlyPropertiesMarkedTrueAreTheAdministrators()

	/**
	 * A stored value of a marked property wins; an unmarked property takes the shipped value.
	 *
	 * @return void
	 */
	public function testStoredAdministratorValuesWinOverTheShippedOnes(): void {
		$kept = (new AdministratorOwnedFields())->keep(
			shipped: ['location' => 'https://api.github.com/v2', 'isEnabled' => false, 'interval' => 3600, '@self' => ['version' => '1.0.1']],
			stored: ['location' => 'https://api.github.com', 'isEnabled' => true, 'interval' => 600],
			properties: self::PROPERTIES
		);

		$this->assertSame(
			['location' => 'https://api.github.com/v2', 'isEnabled' => true, 'interval' => 600, '@self' => ['version' => '1.0.1']],
			$kept
		);
	}//end testStoredAdministratorValuesWinOverTheShippedOnes()

	/**
	 * A marked property the stored object has no value for takes the shipped value.
	 *
	 * @return void
	 */
	public function testAMarkedFieldTheStoredObjectLacksArrives(): void {
		$kept = (new AdministratorOwnedFields())->keep(
			shipped: ['isEnabled' => false, 'interval' => 3600],
			stored: ['isEnabled' => null],
			properties: self::PROPERTIES
		);

		$this->assertSame(['isEnabled' => false, 'interval' => 3600], $kept);
	}//end testAMarkedFieldTheStoredObjectLacksArrives()
}//end class
