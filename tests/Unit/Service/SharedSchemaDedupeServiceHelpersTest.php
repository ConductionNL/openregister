<?php

/**
 * SharedSchemaDedupeService: --keep parsing is delegated, nothing unmapped passes, and the split path.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\Configuration\ImportHandler;
use OCA\OpenRegister\Service\SharedSchema\RegisterConfigurationLocator;
use OCA\OpenRegister\Service\SharedSchema\SchemaAttribution;
use OCA\OpenRegister\Service\SharedSchema\SharedSchemaOwnership;
use OCA\OpenRegister\Service\SharedSchemaDedupeService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\SharedSchemaDedupeService::class)]
#[UsesClass(\OCA\OpenRegister\Service\SharedSchema\SharedSchemaOwnership::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\SchemaImportOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\SharedSchema\SharedSchemaPlanner::class)]
final class SharedSchemaDedupeServiceHelpersTest extends TestCase {

	/**
	 * The service, built without its store; the ownership is set when given.
	 *
	 * @param SharedSchemaOwnership|null $ownership The ownership collaborators
	 *
	 * @return SharedSchemaDedupeService
	 */
	private function service(?SharedSchemaOwnership $ownership=null): SharedSchemaDedupeService {
		$service = (new \ReflectionClass(SharedSchemaDedupeService::class))->newInstanceWithoutConstructor();
		if ($ownership !== null) {
			(function (SharedSchemaOwnership $ownership): void {
				$this->ownership = $ownership;
			})->call($service, $ownership);
		}

		return $service;
	}//end service()

	/**
	 * Parsing --keep is the attribution's, unchanged.
	 *
	 * @return void
	 */
	public function testParseKeepDelegatesToTheAttribution(): void {
		$attribution = $this->createMock(SchemaAttribution::class);
		$attribution->expects($this->once())->method('parseKeep')->with(['3:7'])->willReturn(['perSchema' => [3 => 7], 'global' => null]);

		$service = $this->service(
			new SharedSchemaOwnership(
				$this->createMock(ImportHandler::class),
				$this->createMock(RegisterConfigurationLocator::class),
				$attribution
			)
		);

		$this->assertSame(['perSchema' => [3 => 7], 'global' => null], $service->parseKeep(['3:7']));
	}//end testParseKeepDelegatesToTheAttribution()

	/**
	 * No unmapped column is no refusal; the split path follows the configured definition.
	 *
	 * @return void
	 */
	public function testNothingUnmappedPassesAndTheSplitPathFollowsTheDefinition(): void {
		$service = $this->service();

		$this->assertNull((new \ReflectionMethod(SharedSchemaDedupeService::class, 'assertNothingUnmapped'))->invoke($service, []));

		$planner   = (new \ReflectionClass(\OCA\OpenRegister\Service\SharedSchema\SharedSchemaPlanner::class))->newInstanceWithoutConstructor();
		$splitPath = new \ReflectionMethod(\OCA\OpenRegister\Service\SharedSchema\SharedSchemaPlanner::class, 'splitPath');
		$this->assertSame('clone', $splitPath->invoke($planner, null));
		$this->assertSame('configuration', $splitPath->invoke($planner, ['slug' => 'zaak']));
	}//end testNothingUnmappedPassesAndTheSplitPathFollowsTheDefinition()
}//end class
