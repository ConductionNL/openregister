<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\RefLoopGuard;
use Opis\JsonSchema\Errors\ValidationError;
use Opis\JsonSchema\KeywordValidator;
use Opis\JsonSchema\ValidationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The guard passes validation on to the next keyword, except when the same data place is
 * already being validated further up, which a `$ref` loop would otherwise recurse into forever.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\RefLoopGuard::class)]
class RefLoopGuardTest extends TestCase {

	public function testWithoutANextKeywordItPasses(): void {
		$this->assertNull((new RefLoopGuard())->validate($this->context(['a'])));
	}

	public function testTheNextKeywordsErrorIsReturned(): void {
		$error = $this->createMock(ValidationError::class);
		$next  = $this->createMock(KeywordValidator::class);
		$next->expects($this->once())->method('validate')->willReturn($error);

		$guard = new RefLoopGuard();
		$guard->setNext($next);

		$this->assertSame($error, $guard->validate($this->context(['a', 0])));
	}

	public function testAReentryAtTheSamePlaceIsCutButAnotherPlaceIsNot(): void {
		$guard   = new RefLoopGuard();
		$calls   = [];
		$error   = $this->createMock(ValidationError::class);
		$same    = $this->context(['items', 1]);
		$other   = $this->context(['items', 2]);
		$results = [];
		$next    = $this->createMock(KeywordValidator::class);
		$next->method('validate')->willReturnCallback(
			function (ValidationContext $context) use ($guard, $same, $other, $error, &$calls, &$results): ?ValidationError {
				$calls[] = $context->fullDataPath();
				if (count($calls) === 1) {
					$results['same']  = $guard->validate($same);
					$results['other'] = $guard->validate($other);
				}

				return $error;
			}
		);
		$guard->setNext($next);

		$this->assertSame($error, $guard->validate($same));
		$this->assertNull($results['same']);
		$this->assertSame($error, $results['other']);
		$this->assertSame([['items', 1], ['items', 2]], $calls);
	}

	public function testThePlaceIsReleasedAfterwardsEvenWhenTheNextKeywordThrows(): void {
		$next = $this->createMock(KeywordValidator::class);
		$next->expects($this->exactly(2))->method('validate')->willReturnOnConsecutiveCalls(
			$this->throwException(new \RuntimeException('broken keyword')),
			null
		);
		$guard = new RefLoopGuard();
		$guard->setNext($next);
		$place = $this->context(['a']);

		try {
			$guard->validate($place);
			$this->fail('The keyword error comes through.');
		} catch (\RuntimeException $e) {
			$this->assertSame('broken keyword', $e->getMessage());
		}

		$this->assertNull($guard->validate($place));
	}

	public function testPathsThatOnlyJoinTheSameAreDifferentPlaces(): void {
		$next = $this->createMock(KeywordValidator::class);
		$guard = new RefLoopGuard();
		$inner = null;
		$error = $this->createMock(ValidationError::class);
		$next->method('validate')->willReturnCallback(
			function () use ($guard, &$inner, $error): ValidationError {
				if ($inner === null) {
					$inner = $guard->validate($this->context(['a', 'b']));
				}

				return $error;
			}
		);
		$guard->setNext($next);

		$guard->validate($this->context(['a/b']));

		$this->assertSame($error, $inner);
	}

	/**
	 * A context double at the given data path.
	 *
	 * @param array<int, int|string> $path The full data path.
	 *
	 * @return ValidationContext The context.
	 */
	private function context(array $path): ValidationContext {
		$context = $this->createMock(ValidationContext::class);
		$context->method('fullDataPath')->willReturn($path);
		return $context;
	}
}
