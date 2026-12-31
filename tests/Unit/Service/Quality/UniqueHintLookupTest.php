<?php

/**
 * Unit tests for UniqueHintLookup.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Quality
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Quality;

use Error;
use OCA\OpenRegister\Service\Quality\UniqueHintLookup;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Quality\UniqueHintLookup::class)]
final class UniqueHintLookupTest extends TestCase {

	public function testTheValueAndReferencesAreCarriedWithoutCoercion(): void {
		$lookup = new UniqueHintLookup('email', 'a@example.test', 12, 'person');

		$this->assertSame('email', $lookup->property);
		$this->assertSame('a@example.test', $lookup->value);
		$this->assertSame(12, $lookup->register);
		$this->assertSame('person', $lookup->schema);
	}//end testTheValueAndReferencesAreCarriedWithoutCoercion()

	public function testNumericStringsStayStringsAndNullStaysNull(): void {
		$lookup = new UniqueHintLookup('code', null, '12', '7');

		$this->assertNull($lookup->value);
		$this->assertSame('12', $lookup->register);
		$this->assertSame('7', $lookup->schema);
	}//end testNumericStringsStayStringsAndNullStaysNull()

	public function testAScalarValueKeepsItsType(): void {
		$this->assertSame(0, (new UniqueHintLookup('n', 0, 1, 2))->value);
		$this->assertFalse((new UniqueHintLookup('flag', false, 1, 2))->value);
	}//end testAScalarValueKeepsItsType()

	public function testTheLookupCannotBeChangedAfterItIsBuilt(): void {
		$lookup = new UniqueHintLookup('email', 'a', 1, 2);

		$this->expectException(Error::class);
		$this->expectExceptionMessageMatches('/readonly/');

		$lookup->property = 'other';
	}//end testTheLookupCannotBeChangedAfterItIsBuilt()
}//end class
