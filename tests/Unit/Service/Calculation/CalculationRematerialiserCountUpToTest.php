<?php

/**
 * Direct tests for CalculationRematerialiser::countUpTo.
 *
 * The count decides whether a recompute runs at once or is queued, so it only
 * has to know "more than the limit": ids are counted as given (no lookup), and
 * a filter selection asks the table for at most one row past the limit.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Calculation
 *
 * @author  Conduction Development Team <dev@conduction.nl>
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/computed-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Service\Calculation\CalculationRematerialiser;
use OCA\OpenRegister\Service\Calculation\RecomputeSelection;
use PHPUnit\Framework\TestCase;

/**
 * Four rows: a, b and d are type x, c is type y.
 *
 * @covers \OCA\OpenRegister\Service\Calculation\CalculationRematerialiser::countUpTo
 * @uses \OCA\OpenRegister\Service\Calculation\RecomputeSelection
 * @uses \OCA\OpenRegister\Command\Support\RematerialiseEvaluation
 * @uses \OCA\OpenRegister\Command\Support\RematerialiseStorage
 * @uses \OCA\OpenRegister\Db\MagicMapper\StatisticsScope
 * @uses \OCA\OpenRegister\Db\ObjectEntity
 * @uses \OCA\OpenRegister\Db\Register
 * @uses \OCA\OpenRegister\Db\RegisterSchema
 * @uses \OCA\OpenRegister\Db\Schema
 * @uses \OCA\OpenRegister\Db\SchemaCatalog
 * @uses \OCA\OpenRegister\Kernel\Contracts\ListQuery
 * @uses \OCA\OpenRegister\Service\Calculation\CalculationRematerialiser
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 * @uses \OCA\OpenRegister\Contract\BulkBatchDefaults
 * @uses \OCA\OpenRegister\Contract\BulkSaveOptions
 * @uses \OCA\OpenRegister\Contract\ObjectFindTarget
 * @uses \OCA\OpenRegister\Contract\ObjectSaveOptions
 * @uses \OCA\OpenRegister\Contract\ObjectSelection
 * @uses \OCA\OpenRegister\Contract\SaveActor
 * @uses \OCA\OpenRegister\Contract\SavePolicy
 * @uses \OCA\OpenRegister\Contract\SearchOptions
 */
final class CalculationRematerialiserCountUpToTest extends TestCase {

	/**
	 * The fixture.
	 *
	 * @var RecomputeFixture
	 */
	private RecomputeFixture $fixture;

	/**
	 * The subject.
	 *
	 * @var CalculationRematerialiser
	 */
	private CalculationRematerialiser $subject;

	/**
	 * The table of the fixture.
	 *
	 * @var RegisterSchema
	 */
	private RegisterSchema $table;

	/**
	 * Build the subject over the four-case fixture.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->fixture = RecomputeFixture::fourCases();
		[$storage, $evaluation, $types] = $this->fixture->wiring(test: $this);
		$this->subject = new CalculationRematerialiser(storage: $storage, evaluation: $evaluation, types: $types);
		$this->table   = new RegisterSchema(register: $this->fixture->register, schema: $this->fixture->schema);
	}//end setUp()

	/**
	 * Ids are counted as given, even ones that name no row and past the limit.
	 *
	 * @return void
	 */
	public function testIdsAreCountedAsGiven(): void {
		$selection = RecomputeSelection::ofIds(ids: ['a', 'zz', 'yy'], actor: null);

		$this->assertSame(3, $this->subject->countUpTo($this->table, $selection, 1));
	}//end testIdsAreCountedAsGiven()

	/**
	 * A filter selection counts the rows it matches.
	 *
	 * @return void
	 */
	public function testAFilterSelectionCountsItsRows(): void {
		$this->assertSame(3, $this->subject->countUpTo($this->table, RecomputeSelection::ofFilters(filters: ['type' => 'x'], actor: null)));
		$this->assertSame(1, $this->subject->countUpTo($this->table, RecomputeSelection::ofFilters(filters: ['type' => 'y'], actor: null)));
		$this->assertSame(0, $this->subject->countUpTo($this->table, RecomputeSelection::ofFilters(filters: ['type' => 'z'], actor: null)));
	}//end testAFilterSelectionCountsItsRows()

	/**
	 * The whole schema is counted when nothing narrows it.
	 *
	 * @return void
	 */
	public function testTheWholeSchemaIsCounted(): void {
		$this->assertSame(4, $this->subject->countUpTo($this->table, RecomputeSelection::wholeSchema()));
	}//end testTheWholeSchemaIsCounted()

	/**
	 * Counting stops one past the limit: enough to know the selection is too big.
	 *
	 * @return void
	 */
	public function testCountingStopsOnePastTheLimit(): void {
		$whole = RecomputeSelection::wholeSchema();

		$this->assertSame(3, $this->subject->countUpTo($this->table, $whole, 2));
		$this->assertSame(2, $this->subject->countUpTo($this->table, $whole, 1));
		$this->assertSame(4, $this->subject->countUpTo($this->table, $whole, 3));
		$this->assertSame(4, $this->subject->countUpTo($this->table, $whole, 4));
	}//end testCountingStopsOnePastTheLimit()
}//end class
