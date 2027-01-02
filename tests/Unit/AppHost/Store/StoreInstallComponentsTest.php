<?php

/**
 * StoreInstallComponentsTest: an install result is read into the report's component lines.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\AppHost\Store
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\AppHost\Store;

use OCA\OpenRegister\AppHost\Store\FederatedStoreCatalog;
use OCA\OpenRegister\AppHost\Store\StoreInstallComponents;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * One report line per installed component, or the type itself.
 */
#[CoversClass(StoreInstallComponents::class)]
final class StoreInstallComponentsTest extends TestCase {

	public function testNamesAndDescriptorsBecomeInstalledLines(): void {
		$lines = (new StoreInstallComponents(
			result: ['installed' => ['register-a', ['type' => 'schema-b'], ['name' => 'no-type'], 42]],
			typeId: 'flows'
		))->lines();

		$this->assertSame(
			[
				['schema' => 'register-a', 'status' => 'installed', 'message' => ''],
				['schema' => 'schema-b', 'status' => 'installed', 'message' => ''],
				['schema' => 'flows', 'status' => 'installed', 'message' => ''],
				['schema' => 'flows', 'status' => 'installed', 'message' => ''],
			],
			$lines
		);
	}

	public function testAnEmptyInstalledListSaysNothingWasWritten(): void {
		$lines = (new StoreInstallComponents(result: ['installed' => []], typeId: 'flows'))->lines();

		$this->assertSame(
			[
				[
					'schema'  => 'flows',
					'status'  => FederatedStoreCatalog::STATUS_NOTHING_INSTALLED,
					'message' => 'The install ran, but the bundle wrote nothing.',
				],
			],
			$lines
		);
	}

	public function testAResultWithoutAReadableListNamesTheType(): void {
		$expected = [['schema' => 'flows', 'status' => 'installed', 'message' => '']];

		$this->assertSame($expected, (new StoreInstallComponents(result: [], typeId: 'flows'))->lines());
		$this->assertSame($expected, (new StoreInstallComponents(result: ['installed' => 'all'], typeId: 'flows'))->lines());
	}
}//end class
