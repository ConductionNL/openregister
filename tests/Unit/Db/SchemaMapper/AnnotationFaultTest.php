<?php

/**
 * Unit tests for AnnotationFault: what a schema save found wrong with one annotation.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\SchemaMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\SchemaMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\SchemaMapper\AnnotationFault;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A fault is found only when the validator returned errors, and its log line joins their messages after the text.
 */
#[CoversClass(AnnotationFault::class)]
final class AnnotationFaultTest extends TestCase {

	public function testNoErrorsIsNoFault(): void {
		$this->assertFalse((new AnnotationFault(family: 'hinge', errors: [], text: 'Hinge is invalid'))->found());
	}//end testNoErrorsIsNoFault()

	public function testTheLogLineIsTheTextThenEveryMessage(): void {
		$fault = new AnnotationFault(
			family: 'x-openregister-merge',
			errors: [['message' => 'strategy is unknown.'], ['message' => 'field is missing.']],
			text: 'Merge is invalid and was ignored'
		);

		$this->assertTrue($fault->found());
		$this->assertSame('Merge is invalid and was ignored: strategy is unknown. field is missing.', $fault->message());
		$this->assertSame('x-openregister-merge', $fault->family);
		$this->assertCount(2, $fault->errors);
	}//end testTheLogLineIsTheTextThenEveryMessage()
}//end class
