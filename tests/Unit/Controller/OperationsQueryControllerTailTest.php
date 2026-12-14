<?php

/**
 * Tail test for OperationsQueryController: a named operation that errors is audited as an error.
 *
 * The operation name reaches the runner and the audit row unchanged, and a
 * result with errors none of which is a timeout is classified `error`.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/admin-query-console/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\OperationsQueryController;
use OCA\OpenRegister\Service\GraphQL\AdminQueryAudit;
use OCA\OpenRegister\Service\GraphQL\AdminQueryRequest;
use OCA\OpenRegister\Service\GraphQL\AdminQueryExport;
use OCA\OpenRegister\Service\GraphQL\AdminQueryRunner;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(OperationsQueryController::class)]
#[UsesClass(AdminQueryExport::class)]
#[UsesClass(AdminQueryRequest::class)]
final class OperationsQueryControllerTailTest extends TestCase {

	public function testANamedOperationThatErrorsIsAuditedAsAnErrorUnderItsName(): void {
		$params = ['query' => 'query Things { things { id } }', 'operationName' => 'Things'];
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key, $default = null) => ($params[$key] ?? $default));

		$result = [
			'data' => ['things' => null],
			'errors' => [['message' => 'Cannot query field', 'extensions' => ['code' => 'GRAPHQL_VALIDATION_FAILED']]],
			'extensions' => ['rows' => 0, 'truncated' => false, 'durationMs' => 2],
		];
		$runner = $this->createMock(AdminQueryRunner::class);
		$runner->expects($this->once())->method('run')->with('query Things { things { id } }', [], 'Things')->willReturn($result);
		$audit = $this->createMock(AdminQueryAudit::class);
		$audit->expects($this->once())->method('record')->with(
			'query.run',
			new AdminQueryRequest(query: 'query Things { things { id } }', variables: [], operation: 'Things'),
			['rows' => 0, 'truncated' => false, 'durationMs' => 2, 'outcome' => 'error']
		);

		$response = (new OperationsQueryController($request, $runner, new AdminQueryExport(), $audit))->run();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame($result, $response->getData());
	}
}
