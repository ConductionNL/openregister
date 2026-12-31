<?php

/**
 * Tests for the per-save verdict of a single-object save.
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
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);


namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

use OCA\OpenRegister\Service\Object\SaveObject\SaveVerdict;
use PHPUnit\Framework\TestCase;

/**
 * A fresh SaveVerdict holds no outcome and is not previewing.
 */
class SaveVerdictTest extends TestCase {
	/**
	 * A new verdict starts empty and keeps what is written to it.
	 *
	 * @return void
	 */
	public function testStartsEmptyAndKeepsWhatIsWritten(): void {
		$verdict = new SaveVerdict();
		self::assertNull(actual: $verdict->outcome);
		self::assertFalse(condition: $verdict->previewing);

		$verdict->outcome    = 'unchanged';
		$verdict->previewing = true;
		self::assertSame(expected: 'unchanged', actual: $verdict->outcome);
		self::assertTrue(condition: $verdict->previewing);
	}//end testStartsEmptyAndKeepsWhatIsWritten()
}//end class
