<?php

/**
 * RegisterListing asks for the remembered list only when it asks for every row, unfiltered.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Db
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\RegisterListing;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\RegisterListing::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
final class RegisterListingTest extends TestCase {

	public function testTheDefaultListingAsksEveryRowUnderTheOrganisationFilter(): void {
		$listing = new RegisterListing();

		$this->assertTrue($listing->asksEveryRow());
		$this->assertTrue($listing->multitenancy);
		$this->assertSame([], $listing->searchConditions);
		$this->assertSame([], $listing->searchParams);
	}//end testTheDefaultListingAsksEveryRowUnderTheOrganisationFilter()

	public function testANullOffsetStillAsksEveryRow(): void {
		$listing = new RegisterListing(query: new ListQuery(limit: ListQuery::UNBOUNDED, offset: null), multitenancy: false);

		$this->assertTrue($listing->asksEveryRow());
	}//end testANullOffsetStillAsksEveryRow()

	/**
	 * @return array<string, array{0: RegisterListing}>
	 */
	public static function narrowerListings(): array {
		return [
			'a page size'      => [new RegisterListing(query: new ListQuery(limit: 5, offset: 0))],
			'an offset'        => [new RegisterListing(query: new ListQuery(limit: ListQuery::UNBOUNDED, offset: 2))],
			'a column filter'  => [new RegisterListing(query: new ListQuery(limit: ListQuery::UNBOUNDED, offset: 0, filters: ['slug' => 'x']))],
			'a raw condition'  => [new RegisterListing(searchConditions: ['slug = :s'], searchParams: ['s' => 'x'])],
		];
	}//end narrowerListings()

	#[DataProvider('narrowerListings')]
	public function testANarrowerListingDoesNotAskEveryRow(RegisterListing $listing): void {
		$this->assertFalse($listing->asksEveryRow());
	}//end testANarrowerListingDoesNotAskEveryRow()
}//end class
