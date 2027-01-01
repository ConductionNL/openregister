<?php

/**
 * The admin query console's runner: it refuses a writing document before it
 * runs, and otherwise executes bounded.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\GraphQL
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\GraphQL;

use GraphQL\Error\Error;
use OCA\OpenRegister\Exception\ReadOnlyQueryException;
use OCA\OpenRegister\Search\Service\GraphQL\BoundedRun;
use OCA\OpenRegister\Search\Service\GraphQL\GraphQLRequest;
use OCA\OpenRegister\Search\Service\GraphQL\GraphQLService;
use OCA\OpenRegister\Service\GraphQL\AdminQueryRunner;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/admin-query-console/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Service\GraphQL\AdminQueryRunner::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ReadOnlyQueryException::class)]
class AdminQueryRunnerTest extends TestCase {

	/** @var GraphQLService&MockObject */
	private GraphQLService $graphql;

	/** @var AdminQueryRunner */
	private AdminQueryRunner $runner;

	protected function setUp(): void {
		$this->graphql = $this->createMock(GraphQLService::class);
		$this->runner = new AdminQueryRunner($this->graphql);
	}//end setUp()

	public function testAReadOnlyQueryRunsBoundedAtAThousandRowsAndThirtySeconds(): void {
		$bound = null;
		$this->graphql->expects($this->once())->method('executeBounded')
			->willReturnCallback(
				function (GraphQLRequest $request, BoundedRun $bounded) use (&$bound): array {
					$bound = $bounded;
					$this->assertSame('{ things { id } }', $request->query);
					return ['data' => ['x' => []], 'extensions' => ['rows' => 0, 'truncated' => false, 'durationMs' => 2]];
				}
			);

		$before = microtime(true);
		$result = $this->runner->run('{ things { id } }');
		$after = microtime(true);

		$this->assertSame(['rows' => 0, 'truncated' => false, 'durationMs' => 2], $result['extensions']);
		$this->assertSame(1000, $bound->clampFirst(PHP_INT_MAX), 'the run is capped at a thousand rows');
		// The deadline lies between thirty seconds after the call started and thirty seconds after it returned.
		$bound->assertWithinDeadline(static fn (): float => $before + 29.999);
		$this->expectException(Error::class);
		$bound->assertWithinDeadline(static fn (): float => $after + 30.001);
	}//end testAReadOnlyQueryRunsBoundedAtAThousandRowsAndThirtySeconds()

	/**
	 * A mutation is refused before the schema runs any resolver.
	 *
	 * @spec openspec/specs/admin-query-console/spec.md#scenario-a-mutation-is-refused-before-it-runs
	 */
	public function testAMutationIsRefusedAndNeverReachesTheSchema(): void {
		$this->graphql->expects($this->never())->method('executeBounded');

		$this->expectException(ReadOnlyQueryException::class);
		$this->expectExceptionMessage('mutation is not allowed');

		$this->runner->run('mutation { createThing(input: {}) { id } }');
	}//end testAMutationIsRefusedAndNeverReachesTheSchema()

	public function testASubscriptionIsRefusedToo(): void {
		$this->graphql->expects($this->never())->method('executeBounded');

		$this->expectException(ReadOnlyQueryException::class);
		$this->expectExceptionMessage('subscription is not allowed');

		$this->runner->run('subscription { thingChanged { id } }');
	}//end testASubscriptionIsRefusedToo()

	public function testAWritingOperationIsRefusedEvenBesideAQuery(): void {
		$this->graphql->expects($this->never())->method('executeBounded');

		$this->expectException(ReadOnlyQueryException::class);

		$this->runner->run('query Read { a { id } } mutation Write { b(input: {}) { id } }');
	}//end testAWritingOperationIsRefusedEvenBesideAQuery()

	public function testAMalformedDocumentIsRefusedAsReadOnly(): void {
		$this->graphql->expects($this->never())->method('executeBounded');

		$this->expectException(ReadOnlyQueryException::class);
		$this->expectExceptionMessage('could not be read');

		$this->runner->run('{ this is not graphql');
	}//end testAMalformedDocumentIsRefusedAsReadOnly()

	public function testTheRunnerPassesTheVariablesAndOperationThroughAndReturnsTheResultVerbatim(): void {
		$this->graphql->method('executeBounded')
			->with(
				$this->callback(static fn (GraphQLRequest $request): bool => $request->query === 'query Q($s: String) { things(status: $s) { id } }' && $request->variables === ['s' => 'open'] && $request->operationName === 'Q'),
				$this->callback(static fn (BoundedRun $bounded): bool => $bounded->clampFirst(PHP_INT_MAX) === 1000)
			)
			->willReturn(['data' => ['things' => []], 'extensions' => ['rows' => 0, 'truncated' => true, 'durationMs' => 9]]);

		$result = $this->runner->run('query Q($s: String) { things(status: $s) { id } }', ['s' => 'open'], 'Q');

		$this->assertTrue($result['extensions']['truncated']);
	}//end testTheRunnerPassesTheVariablesAndOperationThroughAndReturnsTheResultVerbatim()
}//end class
