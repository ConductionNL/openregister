<?php

/**
 * ProcessingLogSubjectTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\ProcessingLog
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\ProcessingLog;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Db\ProcessingLog\ProcessingLogSubject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A processing-log subject is open, matching every subject, only when it names neither a type nor a value.
 */
#[CoversClass(\OCA\OpenRegister\Db\ProcessingLog\ProcessingLogSubject::class)]
class ProcessingLogSubjectTest extends TestCase {

	public function testNeitherTypeNorValueIsOpen(): void {
		$this->assertTrue((new ProcessingLogSubject())->isOpen());
	}//end testNeitherTypeNorValueIsOpen()

	public function testATypeOrAValueNarrowsIt(): void {
		$this->assertFalse((new ProcessingLogSubject(type: 'bsn'))->isOpen());
		$this->assertFalse((new ProcessingLogSubject(value: '123456782'))->isOpen());
		$this->assertFalse((new ProcessingLogSubject(type: 'bsn', value: '123456782'))->isOpen());
		$this->assertFalse((new ProcessingLogSubject(type: ''))->isOpen());
	}//end testATypeOrAValueNarrowsIt()
}//end class
