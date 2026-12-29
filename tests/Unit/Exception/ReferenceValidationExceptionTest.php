<?php

/**
 * Unit test for ReferenceValidationException.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Exception
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

namespace OCA\OpenRegister\Tests\Unit\Exception;

use OCA\OpenRegister\Exception\BrokenReference;
use OCA\OpenRegister\Exception\ReferenceValidationException;
use OCA\OpenRegister\Exception\ValidationException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 */
#[CoversClass(\OCA\OpenRegister\Exception\ReferenceValidationException::class)]
#[UsesClass(\OCA\OpenRegister\Exception\BrokenReference::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ValidationException::class)]
class ReferenceValidationExceptionTest extends TestCase {

	public function testWithoutAMessageItDescribesTheBrokenReference(): void {
		$error = new ReferenceValidationException(
			reference: new BrokenReference(propertyName: 'customer', referencedUuid: 'u-404', targetSchemaSlug: 'person', targetRegister: 'crm')
		);

		$this->assertInstanceOf(expected: ValidationException::class, actual: $error);
		$this->assertSame(expected: "Referenced object 'u-404' not found in schema 'person' for property 'customer'", actual: $error->getMessage());
		$this->assertSame(expected: 422, actual: $error->getCode());
		$this->assertSame(expected: 'customer', actual: $error->getPropertyName());
		$this->assertSame(expected: 'u-404', actual: $error->getReferencedUuid());
		$this->assertSame(expected: 'person', actual: $error->getTargetSchemaSlug());
		$this->assertSame(expected: 'crm', actual: $error->getTargetRegister());
	}

	public function testAGivenMessageWinsAndAnEmptyOneDoesNot(): void {
		$reference = new BrokenReference(propertyName: 'customer', referencedUuid: 'u-404', targetSchemaSlug: 'person');

		$this->assertSame(
			expected: 'The customer is gone.',
			actual: (new ReferenceValidationException(reference: $reference, message: 'The customer is gone.'))->getMessage()
		);
		$this->assertStringStartsWith(
			prefix: "Referenced object 'u-404'",
			string: (new ReferenceValidationException(reference: $reference, message: ''))->getMessage()
		);
	}

	public function testToArrayCarriesTheReferenceTheMessageAndTheCode(): void {
		$previous = new RuntimeException(message: 'lookup');
		$error    = new ReferenceValidationException(
			reference: new BrokenReference(propertyName: 'owner', referencedUuid: 'u-1', targetSchemaSlug: 'user'),
			message: 'Owner missing',
			code: 409,
			previous: $previous
		);

		$this->assertSame(
			expected: [
				'propertyName'     => 'owner',
				'referencedUuid'   => 'u-1',
				'targetSchemaSlug' => 'user',
				'targetRegister'   => null,
				'message'          => 'Owner missing',
				'code'             => 409,
			],
			actual: $error->toArray()
		);
		$this->assertSame(expected: $previous, actual: $error->getPrevious());
	}
}//end class
