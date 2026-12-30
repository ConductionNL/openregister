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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Four rows: a, b and d are type x, c is type y.
 */
#[CoversClass(\OCA\OpenRegister\Service\Calculation\CalculationRematerialiser::class)]
#[UsesClass(\OCA\OpenRegister\Service\Calculation\RecomputeSelection::class)]
#[UsesClass(\OCA\OpenRegister\Command\Support\RematerialiseEvaluation::class)]
#[UsesClass(\OCA\OpenRegister\Command\Support\RematerialiseStorage::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Calculation\CalculationRematerialiser::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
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
