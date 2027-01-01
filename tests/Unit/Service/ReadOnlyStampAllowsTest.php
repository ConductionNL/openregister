<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\ReadOnlyStamp;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A read-only stamp allows exactly the fields its engine owns, on exactly its object, while the write runs.
 */
#[CoversClass(\OCA\OpenRegister\Service\ReadOnlyStamp::class)]
final class ReadOnlyStampAllowsTest extends TestCase {

	public function testAStampAllowsOnlyItsOwnFieldsOnItsOwnObjectDuringTheWrite(): void {
		$seen = ReadOnlyStamp::run(
			'object-1',
			['status'],
			static fn (): array => [
				ReadOnlyStamp::allows('object-1', 'status'),
				ReadOnlyStamp::allows('object-1', 'title'),
				ReadOnlyStamp::allows('object-2', 'status'),
				ReadOnlyStamp::allows(null, 'status'),
				ReadOnlyStamp::allows('', 'status'),
			]
		);

		$this->assertSame([true, false, false, false, false], $seen);
		$this->assertFalse(ReadOnlyStamp::allows('object-1', 'status'));
	}
}
