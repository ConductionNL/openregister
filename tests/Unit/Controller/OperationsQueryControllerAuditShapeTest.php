<?php

/**
 * The admin query console's audit rows, pinned exactly: which action, query,
 * variables and operation each endpoint records, and the outcome array in
 * full and in order, for a clean run, a refused run, a download and both
 * refused downloads.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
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

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\OperationsQueryController;
use OCA\OpenRegister\Exception\ReadOnlyQueryException;
use OCA\OpenRegister\Service\GraphQL\AdminQueryAudit;
use OCA\OpenRegister\Service\GraphQL\AdminQueryRequest;
use OCA\OpenRegister\Service\GraphQL\AdminQueryExport;
use OCA\OpenRegister\Service\GraphQL\AdminQueryRunner;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/admin-query-console/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Controller\OperationsQueryController::class)]
#[UsesClass(\OCA\OpenRegister\Service\GraphQL\AdminQueryExport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Export\SpreadsheetCell::class)]
#[UsesClass(\OCA\OpenRegister\Exception\NoTabularResultException::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\CsvCell::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Service\GraphQL\AdminQueryRequest::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ReadOnlyQueryException::class)]
class OperationsQueryControllerAuditShapeTest extends TestCase {

	/** @var AdminQueryRunner&MockObject */
	private AdminQueryRunner $runner;

	/** @var AdminQueryAudit&MockObject */
	private AdminQueryAudit $audit;

	/** @var list<array<string, mixed>> */
	private array $rows = [];

	protected function setUp(): void {
		$this->runner = $this->createMock(AdminQueryRunner::class);
		$this->audit = $this->createMock(AdminQueryAudit::class);
		$this->audit->method('record')->willReturnCallback(
			function (string $action, AdminQueryRequest $request, array $outcome): void {
				$this->rows[] = [
					'action' => $action,
					'query' => $request->query,
					'variables' => $request->variables,
					'operation' => $request->operation,
					'outcome' => $outcome,
				];
			}
		);
	}//end setUp()

	/**
	 * A controller wired to a request answering the given params.
	 *
	 * @param array<string, mixed> $params The params getParam() answers.
	 *
	 * @return OperationsQueryController The controller.
	 */
	private function controller(array $params): OperationsQueryController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, $default = null) => ($params[$key] ?? $default)
		);

		return new OperationsQueryController($request, $this->runner, new AdminQueryExport(), $this->audit);
	}//end controller()

	public function testACleanRunPassesItsInputToTheRunnerAndAuditsItInFull(): void {
		$this->runner->expects($this->once())->method('run')
			->with('query Q { a }', ['x' => 1], 'Q')
			->willReturn(['data' => ['a' => 1], 'extensions' => ['rows' => '3', 'truncated' => 1, 'durationMs' => 7]]);

		$response = $this->controller(['query' => 'query Q { a }', 'variables' => ['x' => 1], 'operationName' => 'Q'])->run();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(
			[[
				'action' => 'query.run',
				'query' => 'query Q { a }',
				'variables' => ['x' => 1],
				'operation' => 'Q',
				'outcome' => ['rows' => 3, 'truncated' => true, 'durationMs' => 7, 'outcome' => 'ok'],
			]],
			$this->rows
		);
	}//end testACleanRunPassesItsInputToTheRunnerAndAuditsItInFull()

	public function testARefusedRunIsAuditedWithoutAFormat(): void {
		$this->runner->method('run')->willThrowException(new ReadOnlyQueryException('No.'));

		$response = $this->controller(['query' => 'mutation { x }', 'variables' => 'not-an-object', 'operationName' => ''])->run();

		$this->assertSame(['error' => 'READ_ONLY', 'message' => 'No.'], $response->getData());
		$this->assertSame(
			[[
				'action' => 'query.run',
				'query' => 'mutation { x }',
				'variables' => [],
				'operation' => null,
				'outcome' => ['rows' => 0, 'truncated' => false, 'durationMs' => 0, 'outcome' => 'read-only-refused'],
			]],
			$this->rows
		);
	}//end testARefusedRunIsAuditedWithoutAFormat()

	public function testADownloadIsAuditedWithItsFormatLast(): void {
		$this->runner->method('run')->willReturn(
			['data' => ['things' => [['id' => '1']]], 'extensions' => ['rows' => 1, 'truncated' => false, 'durationMs' => 2]]
		);

		$response = $this->controller(['query' => '{ things { id } }', 'format' => 'JSON', 'operationName' => 'T'])->export();

		$this->assertInstanceOf(DataDownloadResponse::class, $response);
		$this->assertMatchesRegularExpression('/^attachment; filename=query-\d{8}-\d{4}\.json$/', $response->getHeaders()['Content-Disposition']);
		$this->assertSame('application/json', $response->getHeaders()['Content-Type']);
		$this->assertSame(
			[[
				'action' => 'query.export',
				'query' => '{ things { id } }',
				'variables' => [],
				'operation' => 'T',
				'outcome' => ['rows' => 1, 'truncated' => false, 'durationMs' => 2, 'outcome' => 'ok', 'format' => 'json'],
			]],
			$this->rows
		);
	}//end testADownloadIsAuditedWithItsFormatLast()

	public function testAnUnknownFormatDownloadsCsv(): void {
		$this->runner->method('run')->willReturn(['data' => ['things' => [['id' => '1']]]]);

		$response = $this->controller(['query' => '{ things { id } }', 'format' => 'xml'])->export();

		$this->assertMatchesRegularExpression('/^attachment; filename=query-\d{8}-\d{4}\.csv$/', $response->getHeaders()['Content-Disposition']);
		$this->assertSame('text/csv', $response->getHeaders()['Content-Type']);
		$this->assertSame('csv', $this->rows[0]['outcome']['format']);
	}//end testAnUnknownFormatDownloadsCsv()

	public function testARefusedDownloadIsAuditedWithItsFormat(): void {
		$this->runner->method('run')->willThrowException(new ReadOnlyQueryException('No.'));

		$response = $this->controller(['query' => 'mutation { x }', 'format' => 'json'])->export();

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => 'READ_ONLY', 'message' => 'No.'], $response->getData());
		$this->assertSame(
			['rows' => 0, 'truncated' => false, 'durationMs' => 0, 'outcome' => 'read-only-refused', 'format' => 'json'],
			$this->rows[0]['outcome']
		);
		$this->assertSame('query.export', $this->rows[0]['action']);
	}//end testARefusedDownloadIsAuditedWithItsFormat()

	public function testADownloadWithNoListIsAuditedWithItsFormat(): void {
		$this->runner->method('run')->willReturn(['data' => ['thing' => ['id' => '1']]]);

		$response = $this->controller(['query' => '{ thing { id } }'])->export();

		$this->assertSame(422, $response->getStatus());
		$this->assertSame('NO_LIST', $response->getData()['error']);
		$this->assertSame(
			['rows' => 0, 'truncated' => false, 'durationMs' => 0, 'outcome' => 'no-list', 'format' => 'csv'],
			$this->rows[0]['outcome']
		);
	}//end testADownloadWithNoListIsAuditedWithItsFormat()
}//end class
