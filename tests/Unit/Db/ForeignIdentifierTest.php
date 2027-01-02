<?php

/**
 * ForeignIdentifierTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use DateTime;
use OCA\OpenRegister\Db\ForeignIdentifier;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A foreign identifier serialises as issuer, value, the object it identifies and its creation time.
 */
#[CoversClass(\OCA\OpenRegister\Db\ForeignIdentifier::class)]
class ForeignIdentifierTest extends TestCase {

	public function testItSerialisesItsFieldsWithTheObjectUnderObject(): void {
		$identifier = new ForeignIdentifier();
		$identifier->setIssuer('kvk');
		$identifier->setValue('12345678');
		$identifier->setObjectUuid('7f0c2a52-1c39-4e43-9a43-5d7c1a2b3c4d');
		$identifier->setCreated(new DateTime('2026-12-28T10:15:00+00:00'));

		$this->assertSame(
			[
				'issuer'  => 'kvk',
				'value'   => '12345678',
				'object'  => '7f0c2a52-1c39-4e43-9a43-5d7c1a2b3c4d',
				'created' => '2026-12-28T10:15:00+00:00',
			],
			$identifier->jsonSerialize()
		);
	}//end testItSerialisesItsFieldsWithTheObjectUnderObject()

	public function testAnEmptyIdentifierSerialisesAsNulls(): void {
		$this->assertSame(
			['issuer' => null, 'value' => null, 'object' => null, 'created' => null],
			(new ForeignIdentifier())->jsonSerialize()
		);
	}//end testAnEmptyIdentifierSerialisesAsNulls()

	public function testTheColumnsAreTyped(): void {
		$this->assertSame(
			['id' => 'integer', 'objectUuid' => 'string', 'issuer' => 'string', 'value' => 'string', 'created' => 'datetime'],
			(new ForeignIdentifier())->getFieldTypes()
		);
	}//end testTheColumnsAreTyped()
}//end class
