<?php

/**
 * Unit tests for POST /api/objects/aggregations/batch.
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
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/aggregation-api/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use Error;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Search\Controller\AggregationController;
use OCA\OpenRegister\Search\Controller\Support\AggregationBatch;
use OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices;
use OCA\OpenRegister\Search\Controller\Support\AggregationReadRequest;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\OpenRegister\Search\Service\Aggregation\TimeseriesRequestValidator;
use OCA\OpenRegister\Service\Aggregation\AggregationRunner;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Each read of a batch answers what its own GET answers.
 *
 * @spec openspec/specs/aggregation-api/spec.md#requirement-aggregation-reads-can-be-asked-in-one-request
 */
class AggregationControllerBatchTest extends TestCase {

	private AggregationRunner&MockObject $runner;

	private IRequest&MockObject $request;

	private TimeseriesRequestValidator&MockObject $validator;

	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		$this->request   = $this->createMock(IRequest::class);
		$this->runner    = $this->createMock(AggregationRunner::class);
		$this->validator = $this->createMock(TimeseriesRequestValidator::class);
		$this->logger    = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The controller with the batch body `{reads: $reads}`.
	 *
	 * @param mixed $reads The reads.
	 *
	 * @return AggregationController
	 */
	private function withReads(mixed $reads): AggregationController {
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $name, $default = null) => $name === 'reads' ? $reads : $default
		);

		return new AggregationController(
			$this->request,
			new AggregationControllerServices($this->runner, $this->validator, $this->logger)
		);
	}//end withReads()

	public function testEachReadIsAnsweredInOrderWithItsOwnQuery(): void {
		$seen = [];
		$this->runner->method('runAdhocByRef')->willReturnCallback(
			function (string $registerRef, string $schemaRef, AggregationQuery $query) use (&$seen): array {
				$seen[] = [$registerRef, $schemaRef, $query->metric, $query->field];
				return ['value' => count($seen), 'backend' => 'sql', 'cached' => count($seen) === 2];
			}
		);

		$response = $this->withReads(
			[
				['kind' => 'value', 'register' => 'crm', 'schema' => 'lead', 'query' => 'metric=count'],
				['kind' => 'value', 'register' => 'crm', 'schema' => 'deal', 'query' => 'metric=sum&field=amount'],
			]
		)->batch();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame([['crm', 'lead', 'count', null], ['crm', 'deal', 'sum', 'amount']], $seen);
		$results = $response->getData()['results'];
		$this->assertCount(2, $results);
		$this->assertSame(200, $results[0]['status']);
		$this->assertSame(1, $results[0]['data']['value']);
		$this->assertSame('miss', $results[0]['cache']);
		$this->assertSame(2, $results[1]['data']['value']);
		$this->assertSame('hit', $results[1]['cache']);
	}//end testEachReadIsAnsweredInOrderWithItsOwnQuery()

	public function testATimeseriesReadIsValidatedOnItsOwnSchemaAndRuns(): void {
		$schema = new \OCA\OpenRegister\Db\Schema();
		$this->runner->expects($this->once())->method('findSchema')->with('lead', 'crm')->willReturn($schema);
		$this->validator->expects($this->once())->method('validate')
			->with($this->callback(static fn (array $input): bool => $input['field'] === '_created' && $input['interval'] === 'month'), $schema)
			->willReturn(AggregationQuery::create(metric: 'count'));
		$this->runner->method('runAdhocByRef')->willReturn(['buckets' => [['key' => '2026-01', 'value' => 3]], 'backend' => 'sql', 'cached' => false]);

		$results = $this->withReads(
			[['kind' => 'timeseries', 'register' => 'crm', 'schema' => 'lead', 'query' => 'field=_created&interval=month&from=2026-01-01&to=2026-02-01']]
		)->batch()->getData()['results'];

		$this->assertSame(200, $results[0]['status']);
		$this->assertSame([['key' => '2026-01', 'value' => 3]], $results[0]['data']['buckets']);
	}//end testATimeseriesReadIsValidatedOnItsOwnSchemaAndRuns()

	public function testAReadBodyIsTheBodyItsGetReturns(): void {
		$this->runner->method('runAdhocByRef')->willReturn(['value' => 7, 'backend' => 'sql', 'cached' => false]);
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $name, $default = null) => $name === 'metric' ? 'count' : $default
		);
		$services = new AggregationControllerServices($this->runner, $this->validator, $this->logger);
		$direct   = (new AggregationController($this->request, $services))->value('crm', 'lead');

		$batch = new AggregationBatch($this->request, $services);
		$result = $batch->respond([['kind' => 'value', 'register' => 'crm', 'schema' => 'lead', 'query' => 'metric=count']])->getData()['results'][0];

		$this->assertSame($direct->getData(), $result['data']);
		$this->assertSame($direct->getStatus(), $result['status']);
	}//end testAReadBodyIsTheBodyItsGetReturns()

	public function testAGroupedReadReadsItsGroupByAndFilterFromTheQueryString(): void {
		$schema = new \OCA\OpenRegister\Db\Schema();
		$schema->setProperties(['status' => ['type' => 'string']]);
		$this->runner->method('findSchema')->willReturn($schema);
		$captured = null;
		$this->runner->method('runAdhocByRef')->willReturnCallback(
			function (string $registerRef, string $schemaRef, AggregationQuery $query) use (&$captured): array {
				$captured = $query;
				return ['groups' => [['key' => 'open', 'value' => 3]], 'backend' => 'sql', 'cached' => false];
			}
		);

		$results = $this->withReads(
			[['kind' => 'grouped', 'register' => 'crm', 'schema' => 'lead', 'query' => 'groupBy=status&metric=count&filter%5Bstatus%5D%5Bne%5D=closed']]
		)->batch()->getData()['results'];

		$this->assertSame(200, $results[0]['status']);
		$this->assertSame([['key' => 'open', 'value' => 3]], $results[0]['data']['groups']);
		$this->assertSame(['field' => 'status'], $captured->groupBy);
		$this->assertSame(['status' => ['ne' => 'closed']], $captured->filter);
	}//end testAGroupedReadReadsItsGroupByAndFilterFromTheQueryString()

	public function testIdenticalReadsRunOnce(): void {
		$this->runner->expects($this->once())->method('runAdhocByRef')
			->willReturn(['value' => 4, 'backend' => 'sql', 'cached' => false]);

		$read    = ['kind' => 'value', 'register' => 'crm', 'schema' => 'lead', 'query' => 'metric=count'];
		$results = $this->withReads([$read, $read, $read])->batch()->getData()['results'];

		$this->assertCount(3, $results);
		$this->assertSame([4, 4, 4], array_map(static fn (array $r) => $r['data']['value'], $results));
	}//end testIdenticalReadsRunOnce()

	public function testAReadThatIsRefusedAnswersItsGetsRefusalAndTheOthersStillAnswer(): void {
		$this->runner->method('runAdhocByRef')->willReturnCallback(
			static function (string $registerRef, string $schemaRef): array {
				if ($schemaRef === 'secret') {
					throw new NotAuthorizedException('Not allowed');
				}

				if ($schemaRef === 'missing') {
					throw new RuntimeException('Schema not found');
				}

				return ['value' => 1, 'backend' => 'sql', 'cached' => false];
			}
		);

		$results = $this->withReads(
			[
				['kind' => 'value', 'register' => 'crm', 'schema' => 'secret', 'query' => ''],
				['kind' => 'value', 'register' => 'crm', 'schema' => 'missing'],
				['kind' => 'grouped', 'register' => 'crm', 'schema' => 'lead', 'query' => 'metric=count'],
				['kind' => 'value', 'register' => 'crm', 'schema' => 'lead', 'query' => ''],
			]
		)->batch()->getData()['results'];

		$this->assertSame([403, 404, 400, 200], array_map(static fn (array $r) => $r['status'], $results));
		$this->assertSame(['error' => 'Not allowed'], $results[0]['data']);
		$this->assertSame(['error' => 'groupBy is required'], $results[2]['data']);
		$this->assertNull($results[0]['cache']);
	}//end testAReadThatIsRefusedAnswersItsGetsRefusalAndTheOthersStillAnswer()

	public function testAReadThatThrowsAnswers500AndIsLogged(): void {
		$this->runner->method('runAdhocByRef')->willReturnCallback(
			static function (string $registerRef, string $schemaRef): array {
				if ($schemaRef === 'broken') {
					throw new Error('boom');
				}

				return ['value' => 2, 'backend' => 'sql', 'cached' => false];
			}
		);
		$this->logger->expects($this->once())->method('warning');

		$results = $this->withReads(
			[
				['kind' => 'value', 'register' => 'crm', 'schema' => 'broken', 'query' => ''],
				['kind' => 'value', 'register' => 'crm', 'schema' => 'lead', 'query' => ''],
			]
		)->batch()->getData()['results'];

		$this->assertSame(500, $results[0]['status']);
		$this->assertSame(['error' => 'The aggregation could not be computed'], $results[0]['data']);
		$this->assertSame(2, $results[1]['data']['value']);
	}//end testAReadThatThrowsAnswers500AndIsLogged()

	public function testAMissingOrEmptyListAnswersNoResults(): void {
		$this->runner->expects($this->never())->method('runAdhocByRef');

		$this->assertSame(['results' => []], $this->withReads(null)->batch()->getData());
		$batch = new AggregationBatch($this->request, new AggregationControllerServices($this->runner, $this->validator));
		$this->assertSame(['results' => []], $batch->respond([])->getData());
	}//end testAMissingOrEmptyListAnswersNoResults()

	/**
	 * @return array<string, array{0: mixed}>
	 */
	public static function malformedBatches(): array {
		return [
			'not a list' => [['kind' => 'value']],
			'a string' => ['value'],
			'unknown kind' => [[['kind' => 'report', 'register' => 'r', 'schema' => 's']]],
			'no register' => [[['kind' => 'value', 'schema' => 's']]],
			'empty schema' => [[['kind' => 'value', 'register' => 'r', 'schema' => '']]],
			'array register' => [[['kind' => 'value', 'register' => ['r'], 'schema' => 's']]],
			'query not a string' => [[['kind' => 'value', 'register' => 'r', 'schema' => 's', 'query' => ['metric' => 'count']]]],
			'second read bad' => [[['kind' => 'value', 'register' => 'r', 'schema' => 's'], 'x']],
		];
	}//end malformedBatches()

	#[DataProvider('malformedBatches')]
	public function testAMalformedBatchIsRefusedWholeAndNothingRuns(mixed $reads): void {
		$this->runner->expects($this->never())->method('runAdhocByRef');

		$response = $this->withReads($reads)->batch();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertArrayHasKey('error', $response->getData());
	}//end testAMalformedBatchIsRefusedWholeAndNothingRuns()

	public function testABatchOverTheCapIsRefused(): void {
		$this->runner->expects($this->never())->method('runAdhocByRef');
		$read = ['kind' => 'value', 'register' => 'r', 'schema' => 's'];

		$response = $this->withReads(array_fill(0, AggregationBatch::MAX_READS + 1, $read))->batch();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame('A batch carries at most 50 reads', $response->getData()['error']);
	}//end testABatchOverTheCapIsRefused()

	public function testAMalformedReadIsRefusedNamingItsIndexAndTheReadShape(): void {
		$read = ['kind' => 'value', 'register' => 'r', 'schema' => 's'];

		$response = $this->withReads([$read, $read, ['kind' => 'value', 'register' => 0.5, 'schema' => 's']])->batch();

		$this->assertSame(
			'Malformed read at index 2: kind is one of value, grouped, timeseries, register and schema are required scalars and query is a string',
			$response->getData()['error']
		);
		$this->assertSame(
			'reads must be a list of { kind, register, schema, query } entries',
			(new AggregationBatch($this->request, new AggregationControllerServices($this->runner, $this->validator)))->respond(['a' => $read])->getData()['error']
		);
	}//end testAMalformedReadIsRefusedNamingItsIndexAndTheReadShape()

	public function testIntegerReferencesAreAccepted(): void {
		$this->assertTrue(AggregationBatch::isWellFormed(['kind' => 'timeseries', 'register' => 3, 'schema' => 12]));
	}//end testIntegerReferencesAreAccepted()

	public function testTheReadRequestCarriesTheReadsParametersAndTheBatchRequestsIdentity(): void {
		$this->request->method('getHeader')->with('X-Test')->willReturn('yes');
		$this->request->method('passesCSRFCheck')->willReturn(true);

		$read = new AggregationReadRequest(
			request: $this->request,
			query: 'metric=sum&field=amount&filter%5Bstatus%5D%5Beq%5D=open&register=other',
			register: 'crm',
			schema: 'deal'
		);

		$this->assertSame('GET', $read->getMethod());
		$this->assertSame('sum', $read->getParam('metric'));
		$this->assertSame(['status' => ['eq' => 'open']], $read->getParam('filter'));
		$this->assertSame('crm', $read->getParam('register'), 'the route reference wins over a query key');
		$this->assertSame('fallback', $read->getParam('absent', 'fallback'));
		$this->assertSame(
			['metric' => 'sum', 'field' => 'amount', 'filter' => ['status' => ['eq' => 'open']], 'register' => 'crm', 'schema' => 'deal'],
			$read->getParams()
		);
		$this->assertNull($read->getUploadedFile('file'));
		$this->assertSame('yes', $read->getHeader('X-Test'));
		$this->assertTrue($read->passesCSRFCheck());
	}//end testTheReadRequestCarriesTheReadsParametersAndTheBatchRequestsIdentity()
}//end class
