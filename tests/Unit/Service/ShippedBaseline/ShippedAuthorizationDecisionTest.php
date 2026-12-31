<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ShippedAuthorizationDecision: an operation run through it knows which route
 * it came in by, only while it runs, and the authorization roots it replaced
 * are listed for that run alone.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ShippedBaseline;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\ShippedBaseline\ShippedAuthorizationDecision;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\ShippedBaseline\ShippedAuthorizationDecision::class)]
final class ShippedAuthorizationDecisionTest extends TestCase {

	public function testOutsideARunThereIsNoRouteAndNothingReplaced(): void {
		$decision = new ShippedAuthorizationDecision();

		$this->assertNull($decision->via());
		$this->assertSame([], $decision->replaced());
	}

	public function testTheRouteIsKnownOnlyWhileTheOperationRunsAndItsResultIsReturned(): void {
		$decision = new ShippedAuthorizationDecision();
		$seen     = null;

		$result = $decision->run('upgrade', function () use ($decision, &$seen) {
			$seen = $decision->via();
			return 42;
		});

		$this->assertSame('upgrade', $seen);
		$this->assertSame(42, $result);
		$this->assertNull($decision->via());
	}

	public function testANestedRunRestoresTheOuterRoute(): void {
		$decision = new ShippedAuthorizationDecision();
		$inside   = [];

		$decision->run('import', function () use ($decision, &$inside) {
			$decision->run('repair', function () use ($decision, &$inside) {
				$inside[] = $decision->via();
			});
			$inside[] = $decision->via();
		});

		$this->assertSame(['repair', 'import'], $inside);
		$this->assertNull($decision->via());
	}

	public function testTheRouteIsRestoredWhenTheOperationThrows(): void {
		$decision = new ShippedAuthorizationDecision();

		try {
			$decision->run('upgrade', static function (): void {
				throw new RuntimeException('failed');
			});
			$this->fail('The exception should reach the caller.');
		} catch (RuntimeException $exception) {
			$this->assertSame('failed', $exception->getMessage());
		}

		$this->assertNull($decision->via());
	}

	public function testReplacedRootsAreListedPerSchemaAndPathForTheLatestRunOnly(): void {
		$decision = new ShippedAuthorizationDecision();

		$decision->run('upgrade', static function () use ($decision): void {
			$decision->noteReplaced('cases', ['read', 'properties.secret']);
			$decision->noteReplaced('people', [7]);
		});

		$this->assertSame(
			[
				['schema' => 'cases', 'path' => 'read'],
				['schema' => 'cases', 'path' => 'properties.secret'],
				['schema' => 'people', 'path' => '7'],
			],
			$decision->replaced()
		);

		$decision->run('import', static function (): void {
		});

		$this->assertSame([], $decision->replaced());
	}
}
