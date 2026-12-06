<?php

/**
 * Direct tests of ListAggregations::addTo.
 *
 * Until now the class was reached only through GraphQLResolver; these call
 * addTo() itself: what it adds to a list connection for a `groupBy` and for a
 * declared `aggregation`, what it leaves alone, and how refusals surface.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\GraphQL
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\GraphQL;

use GraphQL\Error\Error;
use InvalidArgumentException;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\OpenRegister\Search\Service\Aggregation\TimeseriesRequestValidatorInterface;
use OCA\OpenRegister\Service\Aggregation\AggregationRunner;
use OCA\OpenRegister\Service\Aggregation\NamedAggregationOptions;
use OCA\OpenRegister\Service\Aggregation\NamedAggregationRef;
use OCA\OpenRegister\Service\GraphQL\ListAggregations;
use OCA\OpenRegister\Service\GraphQL\ListRequest;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * ListAggregations::addTo called directly.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
final class ListAggregationsAddToDirectTest extends TestCase {

	/**
	 * A register with a slug.
	 *
	 * @return Register The register.
	 */
	private function register(): Register {
		$register = new Register();
		$register->setSlug('finance');
		return $register;
	}//end register()

	/**
	 * A schema with a slug.
	 *
	 * @return Schema The schema.
	 */
	private function schema(): Schema {
		$schema = new Schema();
		$schema->setSlug('gl-line');
		return $schema;
	}//end schema()

	/**
	 * Without a groupBy field or an aggregation name the connection comes back as it was,
	 * and neither the runner nor the validator is asked.
	 *
	 * @return void
	 */
	public function testNothingAskedLeavesTheConnectionAlone(): void {
		$runner = $this->createMock(AggregationRunner::class);
		$runner->expects($this->never())->method('runAdhoc');
		$runner->expects($this->never())->method('run');
		$validator = $this->createMock(TimeseriesRequestValidatorInterface::class);
		$validator->expects($this->never())->method('validate');

		$connection = ['edges' => [['node' => 1]], 'totalCount' => 1];
		$request    = new ListRequest(
			schema: $this->schema(),
			register: $this->register(),
			args: ['groupBy' => ['field' => ''], 'aggregation' => '']
		);

		$this->assertSame($connection, (new ListAggregations(runner: $runner, validator: $validator))->addTo(connection: $connection, request: $request));
	}//end testNothingAskedLeavesTheConnectionAlone()

	/**
	 * Without a register both answers are null, and nothing runs.
	 *
	 * @return void
	 */
	public function testWithoutARegisterBothAnswersAreNull(): void {
		$runner = $this->createMock(AggregationRunner::class);
		$runner->expects($this->never())->method('runAdhoc');
		$runner->expects($this->never())->method('run');
		$validator = $this->createMock(TimeseriesRequestValidatorInterface::class);
		$validator->expects($this->never())->method('validate');

		$request = new ListRequest(
			schema: $this->schema(),
			register: null,
			args: ['groupBy' => ['field' => 'status'], 'aggregation' => 'perStatus']
		);

		$result = (new ListAggregations(runner: $runner, validator: $validator))->addTo(connection: [], request: $request);

		$this->assertSame(['groups' => null, 'aggregation' => null], $result);
	}//end testWithoutARegisterBothAnswersAreNull()

	/**
	 * A groupBy is validated with the list's property filter and a lower-cased metric,
	 * run ad hoc, and its buckets mapped onto the GroupBucket shape.
	 *
	 * @return void
	 */
	public function testGroupByIsValidatedRunAndMappedToBuckets(): void {
		$register = $this->register();
		$schema   = $this->schema();
		$query    = $this->createStub(AggregationQuery::class);

		$validator = $this->createMock(TimeseriesRequestValidatorInterface::class);
		$validator->expects($this->once())->method('validate')
			->with(
				[
					'field' => 'status',
					'interval' => 'month',
					'from' => null,
					'to' => null,
					'metric' => 'sum',
					'metricField' => 'amount',
					'fields' => null,
					'metrics' => null,
					'filter' => ['status' => 'open'],
				],
				$schema
			)
			->willReturn($query);

		$runner = $this->createMock(AggregationRunner::class);
		$runner->expects($this->once())->method('runAdhoc')
			->with($register, $schema, $query)
			->willReturn([
				'groups' => [
					['key' => 'open', 'value' => '3'],
					['key' => null, 'value' => 2],
					'not a bucket',
					['key' => 7, 'values' => ['sum' => 9], 'keys' => ['a'], 'joined' => ['x' => 1]],
				],
			]);

		$request = new ListRequest(
			schema: $schema,
			register: $register,
			args: [
				'groupBy' => ['field' => 'status', 'interval' => 'month', 'metric' => 'SUM', 'metricField' => 'amount'],
				'filter' => ['status' => 'open', 0 => 'positional', '' => 'blank'],
			]
		);

		$result = (new ListAggregations(runner: $runner, validator: $validator))->addTo(connection: ['totalCount' => 5], request: $request);

		$this->assertSame(5, $result['totalCount']);
		$this->assertArrayNotHasKey('aggregation', $result);
		$this->assertSame(
			[
				['key' => 'open', 'value' => 3.0, 'keys' => null, 'values' => null, 'joined' => null],
				['key' => null, 'value' => 2.0, 'keys' => null, 'values' => null, 'joined' => null],
				['key' => '7', 'value' => null, 'keys' => ['a'], 'values' => ['sum' => 9], 'joined' => ['x' => 1]],
			],
			$result['groups']
		);
	}//end testGroupByIsValidatedRunAndMappedToBuckets()

	/**
	 * The metric defaults to count, and a result without groups gives no buckets.
	 *
	 * @return void
	 */
	public function testMetricDefaultsToCountAndNoGroupsGiveNoBuckets(): void {
		$validator = $this->createMock(TimeseriesRequestValidatorInterface::class);
		$validator->expects($this->once())->method('validate')
			->with($this->callback(static fn (array $input): bool => $input['metric'] === 'count' && $input['filter'] === []))
			->willReturn($this->createStub(AggregationQuery::class));
		$runner = $this->createStub(AggregationRunner::class);
		$runner->method('runAdhoc')->willReturn([]);

		$request = new ListRequest(schema: $this->schema(), register: $this->register(), args: ['groupBy' => ['field' => 'status']]);

		$result = (new ListAggregations(runner: $runner, validator: $validator))->addTo(connection: [], request: $request);

		$this->assertSame(['groups' => []], $result);
	}//end testMetricDefaultsToCountAndNoGroupsGiveNoBuckets()

	/**
	 * A groupBy the validator refuses is a GraphQL error with the validator's message.
	 *
	 * @return void
	 */
	public function testARefusedGroupByIsAGraphQLError(): void {
		$validator = $this->createStub(TimeseriesRequestValidatorInterface::class);
		$validator->method('validate')->willThrowException(new InvalidArgumentException('Unknown field "nope"'));
		$runner = $this->createMock(AggregationRunner::class);
		$runner->expects($this->never())->method('runAdhoc');

		$request = new ListRequest(schema: $this->schema(), register: $this->register(), args: ['groupBy' => ['field' => 'nope']]);

		$this->expectException(Error::class);
		$this->expectExceptionMessage('Unknown field "nope"');
		(new ListAggregations(runner: $runner, validator: $validator))->addTo(connection: [], request: $request);
	}//end testARefusedGroupByIsAGraphQLError()

	/**
	 * A groupBy the caller may not read is a GraphQL error with the refusal's message.
	 *
	 * @return void
	 */
	public function testAnUnauthorisedGroupByIsAGraphQLError(): void {
		$validator = $this->createStub(TimeseriesRequestValidatorInterface::class);
		$validator->method('validate')->willReturn($this->createStub(AggregationQuery::class));
		$runner = $this->createStub(AggregationRunner::class);
		$runner->method('runAdhoc')->willThrowException(new NotAuthorizedException('Not allowed to read status'));

		$request = new ListRequest(schema: $this->schema(), register: $this->register(), args: ['groupBy' => ['field' => 'status']]);

		$this->expectException(Error::class);
		$this->expectExceptionMessage('Not allowed to read status');
		(new ListAggregations(runner: $runner, validator: $validator))->addTo(connection: [], request: $request);
	}//end testAnUnauthorisedGroupByIsAGraphQLError()

	/**
	 * A declared aggregation runs by register and schema slug and name, never bypassing RBAC,
	 * with the list's property filter as an extra filter; its envelope is returned as is.
	 *
	 * @return void
	 */
	public function testADeclaredAggregationRunsBySlugsWithTheFilter(): void {
		$validator = $this->createMock(TimeseriesRequestValidatorInterface::class);
		$validator->expects($this->never())->method('validate');

		$envelope = ['name' => 'perStatus', 'buckets' => [['key' => 'open', 'value' => 3]]];
		$runner   = $this->createMock(AggregationRunner::class);
		$runner->expects($this->never())->method('runAdhoc');
		$runner->expects($this->once())->method('run')
			->with(
				$this->callback(
					static fn (NamedAggregationRef $ref): bool => $ref->register === 'finance'
						&& $ref->schema === 'gl-line'
						&& $ref->name === 'perStatus'
				),
				$this->callback(
					static fn (NamedAggregationOptions $options): bool => $options->bypassRbac === false
						&& $options->extraFilter === ['status' => 'open']
						&& $options->parentRow === []
				)
			)
			->willReturn($envelope);

		$request = new ListRequest(
			schema: $this->schema(),
			register: $this->register(),
			args: ['aggregation' => 'perStatus', 'filter' => ['status' => 'open']]
		);

		$result = (new ListAggregations(runner: $runner, validator: $validator))->addTo(connection: ['edges' => []], request: $request);

		$this->assertSame(['edges' => [], 'aggregation' => $envelope], $result);
	}//end testADeclaredAggregationRunsBySlugsWithTheFilter()

	/**
	 * An unknown or malformed declared aggregation is a GraphQL error with the runner's message.
	 *
	 * @return void
	 */
	public function testAFailingDeclaredAggregationIsAGraphQLError(): void {
		$runner = $this->createStub(AggregationRunner::class);
		$runner->method('run')->willThrowException(new RuntimeException('No aggregation "perStatus" on gl-line'));

		$request = new ListRequest(schema: $this->schema(), register: $this->register(), args: ['aggregation' => 'perStatus']);

		$this->expectException(Error::class);
		$this->expectExceptionMessage('No aggregation "perStatus" on gl-line');
		$aggregations = new ListAggregations(runner: $runner, validator: $this->createStub(TimeseriesRequestValidatorInterface::class));
		$aggregations->addTo(connection: [], request: $request);
	}//end testAFailingDeclaredAggregationIsAGraphQLError()

	/**
	 * A declared aggregation the caller may not read is a GraphQL error too.
	 *
	 * @return void
	 */
	public function testAnUnauthorisedDeclaredAggregationIsAGraphQLError(): void {
		$runner = $this->createStub(AggregationRunner::class);
		$runner->method('run')->willThrowException(new NotAuthorizedException('Not allowed'));

		$request = new ListRequest(schema: $this->schema(), register: $this->register(), args: ['aggregation' => 'perStatus']);

		$this->expectException(Error::class);
		$this->expectExceptionMessage('Not allowed');
		$aggregations = new ListAggregations(runner: $runner, validator: $this->createStub(TimeseriesRequestValidatorInterface::class));
		$aggregations->addTo(connection: [], request: $request);
	}//end testAnUnauthorisedDeclaredAggregationIsAGraphQLError()
}//end class
