<?php

/**
 * Unit test for SchemaNotFoundException.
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

use Exception;
use OCA\OpenRegister\Exception\SchemaNotFoundException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 */
#[CoversClass(\OCA\OpenRegister\Exception\SchemaNotFoundException::class)]
class SchemaNotFoundExceptionTest extends TestCase {

	public function testTheMessageNamesTheSchemaAndTheCodeIs404(): void {
		$error = new SchemaNotFoundException(schemaSlugOrId: 'zaak');

		$this->assertSame(expected: "Schema not found: 'zaak'", actual: $error->getMessage());
		$this->assertSame(expected: 404, actual: $error->getCode());
		$this->assertNull(actual: $error->getPrevious());
	}

	public function testTheCodeAndThePreviousErrorAreKept(): void {
		$previous = new Exception(message: 'lookup failed');

		$error = new SchemaNotFoundException(schemaSlugOrId: '42', code: 410, previous: $previous);

		$this->assertSame(expected: "Schema not found: '42'", actual: $error->getMessage());
		$this->assertSame(expected: 410, actual: $error->getCode());
		$this->assertSame(expected: $previous, actual: $error->getPrevious());
	}
}//end class
