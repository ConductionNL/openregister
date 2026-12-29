<?php

/**
 * The example-set fill scope shares its gaps list with the caller.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\ExampleSet\ExampleSetFillScope;
use PHPUnit\Framework\TestCase;

class ExampleSetFillScopeTest extends TestCase {

	public function testAGapRecordedInTheScopeReachesTheCallersList(): void {
		$gaps  = [];
		$scope = new ExampleSetFillScope(['register' => 'people'], $gaps);

		$scope->gaps[] = 'no schema for pets';

		$this->assertSame(['no schema for pets'], $gaps);
	}

	public function testAGapTheCallerAlreadyHadIsVisibleInTheScope(): void {
		$gaps  = ['no register'];
		$scope = new ExampleSetFillScope([], $gaps);

		$this->assertSame(['no register'], $scope->gaps);
	}

	public function testTheContextIsKept(): void {
		$gaps  = [];
		$scope = new ExampleSetFillScope(['register' => 'people', 'locale' => 'nl'], $gaps);

		$this->assertSame(['register' => 'people', 'locale' => 'nl'], $scope->context);
	}
}
