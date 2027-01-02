<?php

/**
 * Tests for splitting and reading the filters of an export request.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Export
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Export;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Export\ExportFilters;
use OCA\OpenRegister\Service\Export\ExportPage;
use OCA\OpenRegister\Service\Export\ExportRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Metadata against property filters, the selected ids, the multi-tenancy choice, the scope and the page.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
#[CoversClass(ExportFilters::class)]
#[UsesClass(ExportRequest::class)]
#[UsesClass(ExportPage::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class ExportFiltersTest extends TestCase {

	/**
	 * `@self.` keys become metadata filters; route parameters and `_`/`@` controls are not property filters.
	 *
	 * @return void
	 */
	public function testFiltersSplitIntoMetadataAndPropertyFilters(): void {
		[$meta, $properties] = (new ExportFilters())->splitFilters(
			[
				'@self.owner' => 'alice',
				'status' => 'open',
				'register' => 5,
				'schema' => 6,
				'format' => 'csv',
				'type' => 'excel',
				'multi' => 'false',
				'_ids' => 'a,b',
				'@context' => 'x',
				0 => 'numeric key',
			]
		);

		self::assertSame(['owner' => 'alice'], $meta);
		self::assertSame(['status' => 'open', '0' => 'numeric key'], $properties);
	}//end testFiltersSplitIntoMetadataAndPropertyFilters()

	/**
	 * `_ids` as a list or a comma-separated string narrows to the trimmed, non-empty ids; none is no narrowing.
	 *
	 * @return void
	 */
	public function testSelectedIdsReadListsAndCommaStrings(): void {
		$filters = new ExportFilters();

		self::assertSame(['a', 'b', 'c'], $filters->selectedIds(['_ids' => ' a , b,,c ']));
		self::assertSame(['a', 'b', '7'], $filters->selectedIds(['_ids' => ['a', 'b', 7]]));
		self::assertNull($filters->selectedIds(['_ids' => ' , ']));
		self::assertNull($filters->selectedIds([]));
	}//end testSelectedIdsReadListsAndCommaStrings()

	/**
	 * `_multi` wins over `multi`; without either, multitenancy is on.
	 *
	 * @return void
	 */
	public function testRequestedMultitenancyPrefersUnderscoreMultiAndDefaultsOn(): void {
		$filters = new ExportFilters();

		self::assertFalse($filters->requestedMultitenancy(['_multi' => 'false', 'multi' => 'true']));
		self::assertTrue($filters->requestedMultitenancy(['_multi' => '1', 'multi' => 'false']));
		self::assertFalse($filters->requestedMultitenancy(['multi' => 'no']));
		self::assertTrue($filters->requestedMultitenancy([]));
	}//end testRequestedMultitenancyPrefersUnderscoreMultiAndDefaultsOn()

	/**
	 * The choice is explicit only when given, and then for an admin always and for anyone else only when it keeps tenancy on.
	 *
	 * @return void
	 */
	public function testMultiIsExplicitlySetOnlyWhenGivenByAnAdminOrNarrowing(): void {
		$filters = new ExportFilters();

		self::assertFalse($filters->multiExplicitlySet([], true));
		self::assertTrue($filters->multiExplicitlySet(['_multi' => 'false'], true));
		self::assertFalse($filters->multiExplicitlySet(['_multi' => 'false'], false));
		self::assertTrue($filters->multiExplicitlySet(['multi' => 'true'], false));
	}//end testMultiIsExplicitlySetOnlyWhenGivenByAnAdminOrNarrowing()

	/**
	 * The scope names the register and schema ids the export has, and nothing it lacks.
	 *
	 * @return void
	 */
	public function testScopeFiltersNameTheRegisterAndSchemaIds(): void {
		$register = new Register();
		$register->setId(5);
		$schema = new Schema();
		$schema->setId(6);
		$filters = new ExportFilters();

		self::assertSame(['register' => 5, 'schema' => 6], $filters->scopeFilters(new ExportRequest(register: $register, schema: $schema)));
		self::assertSame(['schema' => 6], $filters->scopeFilters(new ExportRequest(schema: $schema)));
		self::assertSame([], $filters->scopeFilters(new ExportRequest()));
	}//end testScopeFiltersNameTheRegisterAndSchemaIds()

	/**
	 * A bounded export reads one page of the selection; an unbounded one runs the query as it is.
	 *
	 * @return void
	 */
	public function testABoundedExportReadsOnePage(): void {
		$filters = new ExportFilters();
		$query   = ['status' => 'open'];

		self::assertSame($query, $filters->pagedQuery($query, new ExportRequest()));
		self::assertSame(
			['status' => 'open', '_limit' => 50, '_offset' => 100],
			$filters->pagedQuery($query, (new ExportRequest())->withPage(new ExportPage(number: 3, size: 50)))
		);
	}//end testABoundedExportReadsOnePage()
}//end class
