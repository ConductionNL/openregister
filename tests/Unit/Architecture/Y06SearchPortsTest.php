<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use OCA\OpenRegister\Kernel\Contracts\Search\SearchJobHandlesInterface as KernelSearchJobHandles;
use OCA\OpenRegister\Search\BackgroundJob\SearchIndexRebuildJob;
use OCA\OpenRegister\Search\BackgroundJob\SearchJobHandlesInterface;
use OCA\OpenRegister\Service\Operations\OperationsJobsService;
use PHPUnit\Framework\TestCase;

/**
 * The Configuration callers of Search reach it through lib/Kernel/Contracts/Search/.
 *
 * @spec openspec/specs/operations-console/spec.md
 */
final class Y06SearchPortsTest extends TestCase {

	private const LIB = __DIR__ . '/../../../lib/';

	public function testTheKernelJobHandleIsExactlyTheJobClass(): void {
		$this->assertSame(SearchIndexRebuildJob::class, KernelSearchJobHandles::SEARCH_INDEX_REBUILD);
		$this->assertSame(KernelSearchJobHandles::SEARCH_INDEX_REBUILD, SearchJobHandlesInterface::SEARCH_INDEX_REBUILD);
		$this->assertSame(SearchIndexRebuildJob::class, OperationsJobsService::MAINTENANCE_ACTIONS['search-index-rebuild']);
	}//end testTheKernelJobHandleIsExactlyTheJobClass()

	public function testTheOperationsConsoleNamesTheKernelContract(): void {
		// Run now moved to OperationsRunNow; the console as a whole still names only the kernel contract.
		$source = (string) file_get_contents(self::LIB . 'Service/Operations/OperationsJobsService.php')
			.(string) file_get_contents(self::LIB . 'Service/Operations/OperationsRunNow.php');
		$this->assertStringContainsString('use OCA\\OpenRegister\\Kernel\\Contracts\\Search\\SearchJobHandlesInterface;', $source);
		$this->assertStringNotContainsString('OCA\\OpenRegister\\Search\\', $source);
	}//end testTheOperationsConsoleNamesTheKernelContract()

	public function testTheExampleSetViewsReachTheViewStoreThroughThePort(): void {
		$source = (string) file_get_contents(self::LIB . 'Search/Service/ExampleSet/ExampleSetViews.php');
		$this->assertStringContainsString('ViewSeedInterface', $source);
		$this->assertDoesNotMatchRegularExpression('/\bViewService\b|\bViewMapperInterface\b/', $source);
	}//end testTheExampleSetViewsReachTheViewStoreThroughThePort()
}//end class
