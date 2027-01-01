<?php

/**
 * Characterisation of which message ids the RFC message-id column stores.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec exclude characterisation of an existing column guard; no requirement owns it
 */
declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\RfcMessageIdColumn;
use PHPUnit\Framework\TestCase;

/**
 * A message id is stored as it is when it fits the column, and as null when it is missing or too long.
 */
final class RfcMessageIdColumnTest extends TestCase {

	/**
	 * An id that fits, up to the column's length, is stored unchanged.
	 *
	 * @return void
	 */
	public function testAnIdThatFitsIsStoredUnchanged(): void {
		$this->assertSame(expected: '<abc@example.org>', actual: RfcMessageIdColumn::storable(messageId: '<abc@example.org>'));

		$longest = str_repeat('a', RfcMessageIdColumn::MAX_LENGTH);
		$this->assertSame(expected: $longest, actual: RfcMessageIdColumn::storable(messageId: $longest));
	}//end testAnIdThatFitsIsStoredUnchanged()

	/**
	 * A missing, empty or too long id is stored as null, never cut short.
	 *
	 * @return void
	 */
	public function testAMissingEmptyOrTooLongIdIsNull(): void {
		$this->assertNull(actual: RfcMessageIdColumn::storable(messageId: null));
		$this->assertNull(actual: RfcMessageIdColumn::storable(messageId: ''));
		$this->assertNull(actual: RfcMessageIdColumn::storable(messageId: str_repeat('a', RfcMessageIdColumn::MAX_LENGTH + 1)));
	}//end testAMissingEmptyOrTooLongIdIsNull()

	/**
	 * The length is counted in bytes, so a multibyte id over 255 bytes is null.
	 *
	 * @return void
	 */
	public function testTheLengthIsCountedInBytes(): void {
		$this->assertNull(actual: RfcMessageIdColumn::storable(messageId: str_repeat('é', 128)));
		$this->assertSame(expected: str_repeat('é', 127), actual: RfcMessageIdColumn::storable(messageId: str_repeat('é', 127)));
	}//end testTheLengthIsCountedInBytes()
}//end class
