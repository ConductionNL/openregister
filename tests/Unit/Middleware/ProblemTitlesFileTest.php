<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Middleware;

use OCA\OpenRegister\Middleware\ProblemDetailsMiddleware;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The titles ProblemDetailsMiddleware reads from problem-titles.json: one HTTP
 * reason phrase per error status, keyed by the status as an integer.
 */
#[CoversClass(\OCA\OpenRegister\Middleware\ProblemDetailsMiddleware::class)]
class ProblemTitlesFileTest extends TestCase {

	/**
	 * @return array<int, string>
	 */
	private static function titles(): array {
		return (new ReflectionMethod(ProblemDetailsMiddleware::class, 'titles'))->invoke(null);
	}

	public function testEveryTitleIsKeyedByAnErrorStatus(): void {
		$this->assertCount(25, self::titles());
		foreach (self::titles() as $status => $title) {
			$this->assertIsInt($status);
			$this->assertGreaterThanOrEqual(400, $status);
			$this->assertLessThan(600, $status);
			$this->assertNotSame('', $title, (string) $status);
		}
	}

	public function testTheReasonPhrasesOfTheCommonStatuses(): void {
		$titles = self::titles();

		$this->assertSame('Not Found', $titles[404]);
		$this->assertSame('Unprocessable Content', $titles[422]);
		$this->assertSame('Too Many Requests', $titles[429]);
		$this->assertSame('Insufficient Storage', $titles[507]);
		$this->assertArrayNotHasKey(418, $titles);
	}
}
