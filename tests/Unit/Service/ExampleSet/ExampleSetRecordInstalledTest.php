<?php

/**
 * Tests for ExampleSetRecord::isInstalled(): only the set's own data makes a set installed, never the prerequisites
 * (imported registers, created organisations) that a refused install leaves on its record.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\ExampleSet\ExampleSetRecord;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

final class ExampleSetRecordInstalledTest extends TestCase {

	private ExampleSetRecord $record;

	protected function setUp(): void {
		$this->record = new ExampleSetRecord($this->createMock(IAppConfig::class));
	}

	public function testABlankRecordIsNotInstalled(): void {
		$this->assertFalse($this->record->isInstalled(ExampleSetRecord::BLANK));
		$this->assertFalse($this->record->isInstalled([]));
	}

	public function testARefusedInstallThatKeptOnlyItsPrerequisitesIsNotInstalled(): void {
		// What a refused kvk install leaves: the mock registers it imported and an organisation it created.
		$refused = array_merge(
			ExampleSetRecord::BLANK,
			[
				'registers'     => ['kvk' => [['appId' => 'openregister', 'jobId' => '7']], 'brp' => [['appId' => 'openregister', 'jobId' => '8']]],
				'organisations' => ['0f6a3c1e-0000-4000-8000-000000000001'],
			]
		);

		$this->assertFalse($this->record->isEmpty($refused), 'The record still holds the prerequisites, so remove can take them away.');
		$this->assertFalse($this->record->isInstalled($refused));
	}

	public function testAnAccountOrObjectOfTheSetMakesItInstalled(): void {
		$this->assertTrue($this->record->isInstalled(['users' => ['ann' => 'created']]));
		$this->assertTrue(
			$this->record->isInstalled(
				[
					'registers' => ['kvk' => [['appId' => 'openregister', 'jobId' => '7']]],
					'objects'   => ['openregister/company-1' => ['register' => '3', 'schema' => '9', 'id' => 'abc']],
				]
			)
		);
	}

	public function testEveryPartButThePrerequisitesCounts(): void {
		foreach (array_keys(ExampleSetRecord::BLANK) as $part) {
			$expected = (in_array($part, ExampleSetRecord::PREREQUISITE_PARTS, true) === false);
			$this->assertSame($expected, $this->record->isInstalled([$part => ['x' => ['y']]]), 'part '.$part);
		}
	}
}
