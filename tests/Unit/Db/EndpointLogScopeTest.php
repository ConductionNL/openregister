<?php

/**
 * EndpointLogScopeTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Db\EndpointLogScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * An endpoint log scope reads the logs of the visible endpoints, or of one endpoint only when the caller may see it.
 */
#[CoversClass(\OCA\OpenRegister\Db\EndpointLogScope::class)]
class EndpointLogScopeTest extends TestCase {

	public function testWithoutAnEndpointEveryVisibleEndpointIsInScope(): void {
		$this->assertSame([3, 7, 9], (new EndpointLogScope(visibleIds: [3, 7, 9]))->endpointIds());
	}//end testWithoutAnEndpointEveryVisibleEndpointIsInScope()

	public function testAVisibleEndpointNarrowsTheScopeToItself(): void {
		$this->assertSame([7], (new EndpointLogScope(visibleIds: [3, 7, 9], endpointId: 7))->endpointIds());
	}//end testAVisibleEndpointNarrowsTheScopeToItself()

	public function testAnEndpointTheCallerCannotSeeGivesAnEmptyScope(): void {
		$this->assertSame([], (new EndpointLogScope(visibleIds: [3, 7, 9], endpointId: 4))->endpointIds());
	}//end testAnEndpointTheCallerCannotSeeGivesAnEmptyScope()

	public function testNoVisibleEndpointsGiveAnEmptyScope(): void {
		$this->assertSame([], (new EndpointLogScope(visibleIds: []))->endpointIds());
		$this->assertSame([], (new EndpointLogScope(visibleIds: [], endpointId: 7))->endpointIds());
	}//end testNoVisibleEndpointsGiveAnEmptyScope()
}//end class
