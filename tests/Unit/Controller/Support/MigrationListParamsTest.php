<?php

/**
 * The paging and outcome filter of the schema-migration list routes.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers and mock builders use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\MigrationListParams;
use OCA\OpenRegister\Db\OutcomeFilter;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * Unit tests for MigrationListParams.
 */
class MigrationListParamsTest extends TestCase {

	/**
	 * A numeric limit and offset are read as integers.
	 *
	 * @return void
	 */
	public function testTheListQueryReadsLimitAndOffset(): void {
		$query = $this->params(['_limit' => '20', '_offset' => '40'])->listQuery();

		$this->assertSame(20, $query->limit);
		$this->assertSame(40, $query->offset);
	}//end testTheListQueryReadsLimitAndOffset()

	/**
	 * Without a numeric limit the listing is unbounded, and a missing offset stays absent.
	 *
	 * @return void
	 */
	public function testWithoutALimitTheListQueryIsUnbounded(): void {
		$query = $this->params(['_limit' => 'all'])->listQuery();

		$this->assertSame(ListQuery::UNBOUNDED, $query->limit);
		$this->assertNull($query->offset);
	}//end testWithoutALimitTheListQueryIsUnbounded()

	/**
	 * The outcome filter carries a string outcome and the page.
	 *
	 * @return void
	 */
	public function testTheOutcomeFilterCarriesTheOutcomeAndThePage(): void {
		$filter = $this->params(['outcome' => 'failed', '_limit' => '5', '_offset' => '10'])->outcomeFilter();

		$this->assertSame('failed', $this->field($filter, 'outcome'));
		$page = $this->field($filter, 'page');
		$this->assertSame(5, $this->field($page, 'limit'));
		$this->assertSame(10, $this->field($page, 'offset'));
	}//end testTheOutcomeFilterCarriesTheOutcomeAndThePage()

	/**
	 * An outcome that is not a string is no filter, and an absent page is unbounded.
	 *
	 * @return void
	 */
	public function testANonStringOutcomeIsNoFilter(): void {
		$filter = $this->params(['outcome' => ['failed']])->outcomeFilter();

		$this->assertNull($this->field($filter, 'outcome'));
		$page = $this->field($filter, 'page');
		$this->assertNull($this->field($page, 'limit'));
		$this->assertNull($this->field($page, 'offset'));
	}//end testANonStringOutcomeIsNoFilter()

	/**
	 * The reader over a request with the given parameters.
	 *
	 * @param array<string, mixed> $values The request parameters.
	 *
	 * @return MigrationListParams
	 */
	private function params(array $values): MigrationListParams {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $name) => ($values[$name] ?? null));

		return new MigrationListParams(request: $request);
	}//end params()

	/**
	 * A private field of a value object.
	 *
	 * @param object $object The value object.
	 * @param string $name   The field.
	 *
	 * @return mixed
	 */
	private function field(object $object, string $name): mixed {
		return (new ReflectionProperty($object, $name))->getValue($object);
	}//end field()
}//end class
