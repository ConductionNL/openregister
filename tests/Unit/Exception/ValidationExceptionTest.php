<?php

declare(strict_types=1);

/**
 * ValidationException Unit Tests.
 *
 * The exception carries the structured validation error it was built with, next to its message,
 * code and previous exception.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Exception
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */

namespace OCA\OpenRegister\Tests\Unit\Exception;

use OCA\OpenRegister\Exception\ValidationException;
use Opis\JsonSchema\Errors\ValidationError;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Tests for ValidationException.
 */
class ValidationExceptionTest extends TestCase {

	/**
	 * The errors passed to the constructor come back as the same instance, with the message, code and previous.
	 *
	 * @return void
	 */
	public function testCarriesTheStructuredErrors(): void {
		$errors   = $this->createMock(ValidationError::class);
		$previous = new RuntimeException('schema failed');

		$exception = new ValidationException('Object is invalid', 422, $previous, $errors);

		$this->assertSame($errors, $exception->getErrors());
		$this->assertSame('Object is invalid', $exception->getMessage());
		$this->assertSame(422, $exception->getCode());
		$this->assertSame($previous, $exception->getPrevious());
	}//end testCarriesTheStructuredErrors()

	/**
	 * Without errors the exception carries none, and the code defaults to zero.
	 *
	 * @return void
	 */
	public function testWithoutErrors(): void {
		$exception = new ValidationException('Object is invalid');

		$this->assertNull($exception->getErrors());
		$this->assertSame(0, $exception->getCode());
		$this->assertNull($exception->getPrevious());
	}//end testWithoutErrors()
}//end class
