<?php

declare(strict_types=1);

/**
 * BulkQuotaTallies unit tests
 *
 * Within one bulk save every row of the same register, schema and
 * organisation must count against the same tally, opened once; a row that is
 * not counted has no tally at all.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object\SaveObjects
 *
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObjects;

use OCA\OpenRegister\Service\Object\SaveObjects\BulkQuotaTallies;
use OCA\OpenRegister\Service\Object\SaveObjects\BulkQuotaTally;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the per-save memo of quota tallies.
 */
class BulkQuotaTalliesTest extends TestCase {

	/**
	 * The scopes the opener was asked for, in order.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $opened = [];

	/**
	 * Tallies whose opener gives each scope a fresh tally with room for one create, and records the ask.
	 *
	 * @return BulkQuotaTallies The tallies.
	 */
	private function tallies(): BulkQuotaTallies {
		return new BulkQuotaTallies(
			open: function (array $scope): ?BulkQuotaTally {
				$this->opened[] = $scope;
				if ($scope['schema'] === 'uncapped') {
					return null;
				}

				return new BulkQuotaTally(schemaRef: (string) $scope['schema'], schemaSlug: 'zaak', limit: 1, stored: 0);
			}
		);
	}//end tallies()

	/**
	 * The same scope opens once and hands back the same tally, so its creates count against each other.
	 *
	 * @return void
	 */
	public function testOneScopeOpensOnceAndSharesItsTally(): void {
		$tallies = $this->tallies();
		$scope   = ['register' => 1, 'schema' => '9', 'organisation' => 'org-a'];

		$first  = $tallies->for(scope: $scope);
		$second = $tallies->for(scope: $scope);

		$this->assertNotNull($first);
		$this->assertSame($first, $second);
		$this->assertSame([$scope], $this->opened);
		$this->assertTrue($first->admit());
		$this->assertFalse($second->admit());
	}//end testOneScopeOpensOnceAndSharesItsTally()

	/**
	 * Another organisation is another scope with its own tally.
	 *
	 * @return void
	 */
	public function testAnotherOrganisationGetsItsOwnTally(): void {
		$tallies = $this->tallies();

		$a = $tallies->for(scope: ['register' => 1, 'schema' => '9', 'organisation' => 'org-a']);
		$b = $tallies->for(scope: ['register' => 1, 'schema' => '9', 'organisation' => 'org-b']);

		$this->assertNotSame($a, $b);
		$this->assertCount(2, $this->opened);
	}//end testAnotherOrganisationGetsItsOwnTally()

	/**
	 * A row that is not counted has no tally, and the opener is never asked.
	 *
	 * @return void
	 */
	public function testARowThatIsNotCountedHasNoTally(): void {
		$this->assertNull($this->tallies()->for(scope: null));
		$this->assertSame([], $this->opened);
	}//end testARowThatIsNotCountedHasNoTally()

	/**
	 * An uncapped scope answers null and is remembered as such, so it is not opened again.
	 *
	 * @return void
	 */
	public function testAnUncappedScopeIsRememberedAsUncapped(): void {
		$tallies = $this->tallies();
		$scope   = ['register' => 1, 'schema' => 'uncapped', 'organisation' => 'org-a'];

		$this->assertNull($tallies->for(scope: $scope));
		$this->assertNull($tallies->for(scope: $scope));
		$this->assertCount(1, $this->opened);
	}//end testAnUncappedScopeIsRememberedAsUncapped()
}//end class
