<?php

/**
 * Unit test for ObjectValidationVerdict.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Contract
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

namespace OCA\OpenRegister\Tests\Unit\Contract;

use OCA\OpenRegister\Contract\ObjectValidationVerdict;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 */
#[CoversClass(\OCA\OpenRegister\Contract\ObjectValidationVerdict::class)]
class ObjectValidationVerdictTest extends TestCase {

	public function testAVerdictWithoutErrorsIsValid(): void {
		$verdict = new ObjectValidationVerdict();

		$this->assertTrue(condition: $verdict->isValid());
		$this->assertSame(expected: ['valid' => true, 'errors' => []], actual: $verdict->jsonSerialize());
	}

	public function testAVerdictWithErrorsIsInvalidAndCarriesThem(): void {
		$errors  = [['property' => 'name', 'message' => 'The name is required.']];
		$verdict = new ObjectValidationVerdict(errors: $errors);

		$this->assertFalse(condition: $verdict->isValid());
		$this->assertSame(expected: ['valid' => false, 'errors' => $errors], actual: $verdict->jsonSerialize());
		$this->assertSame(
			expected: '{"valid":false,"errors":[{"property":"name","message":"The name is required."}]}',
			actual: json_encode($verdict)
		);
	}
}//end class
