<?php

/**
 * Unit test for MoveFitVerdicts.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-an-object-can-move-between-registers-and-schemas-without-changing-identity
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\MoveFitVerdicts;
use Opis\JsonSchema\Errors\ValidationError;
use Opis\JsonSchema\Info\DataInfo;
use Opis\JsonSchema\ValidationResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Object\MoveFitVerdicts::class)]
class MoveFitVerdictsTest extends TestCase {

	/**
	 * The verdict builder under test.
	 *
	 * @var MoveFitVerdicts
	 */
	private MoveFitVerdicts $verdicts;

	protected function setUp(): void {
		$this->verdicts = new MoveFitVerdicts();
	}

	public function testUncheckableDoesNotFitAndSaysWhy(): void {
		$verdict = $this->verdicts->uncheckable(error: new RuntimeException('validator down'));

		self::assertSame(
			expected: ['fits' => false, 'errors' => ['The target schema could not be checked, so nothing was moved: validator down']],
			actual: $verdict
		);
	}

	public function testAValidResultFits(): void {
		self::assertSame(
			expected: ['fits' => true, 'errors' => []],
			actual: $this->verdicts->verdictOf(result: new ValidationResult(null))
		);
	}

	public function testAFailedResultListsOneSentencePerSubError(): void {
		$top = $this->error(message: 'summary', path: [], subErrors: [
			$this->error(message: 'is required', path: ['address', 'city']),
			$this->error(message: 'must be a date', path: []),
			$this->error(message: '', path: []),
		]);

		$verdict = $this->verdicts->verdictOf(result: new ValidationResult($top));

		self::assertFalse(condition: $verdict['fits']);
		self::assertSame(expected: ['address/city: is required', 'must be a date', 'invalid'], actual: $verdict['errors']);
	}

	public function testAFailedResultWithoutSubErrorsUsesTheSummary(): void {
		$top = $this->error(message: 'the data must match', path: ['name']);

		self::assertSame(
			expected: ['name: the data must match'],
			actual: $this->verdicts->verdictOf(result: new ValidationResult($top))['errors']
		);
	}

	/**
	 * A stand-in for an opis validation error.
	 *
	 * @param string $message   The message.
	 * @param array  $path      The data path.
	 * @param array  $subErrors The sub-errors.
	 *
	 * @return ValidationError
	 */
	private function error(string $message, array $path, array $subErrors=[]): ValidationError {
		$error = $this->createMock(originalClassName: ValidationError::class);
		$error->method('message')->willReturn($message);
		$error->method('subErrors')->willReturn($subErrors);
		$info = $this->createMock(originalClassName: DataInfo::class);
		$info->method('path')->willReturn($path);
		$error->method('data')->willReturn($info);

		return $error;
	}
}
