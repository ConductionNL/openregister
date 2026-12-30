<?php

/**
 * Unit tests for the lookup FlowLocatorStores hands the trigger matcher.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\Flow\FlowLookupInterface;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Db\FlowTriggerMapperInterface;
use OCA\OpenRegister\Db\FlowVersionMapperInterface;
use OCA\OpenRegister\Service\Flow\FlowLocatorStores;
use PHPUnit\Framework\TestCase;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

/**
 * The trigger matcher finds flows through the lookup it is given, the flow table otherwise.
 *
 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md
 */
class FlowLocatorStoresLookupTest extends TestCase {

	public function testTheGivenLookupFindsTheFlows(): void {
		$lookup = $this->createMock(FlowLookupInterface::class);
		$stores = new FlowLocatorStores(
			$this->createMock(FlowMapperInterface::class),
			$this->createMock(FlowTriggerMapperInterface::class),
			$this->createMock(FlowVersionMapperInterface::class),
			$lookup
		);

		$this->assertSame($lookup, $stores->lookup());
	}//end testTheGivenLookupFindsTheFlows()

	public function testWithoutALookupTheFlowTableFindsThem(): void {
		$mapper = $this->createMock(FlowMapperInterface::class);
		$stores = new FlowLocatorStores(
			$mapper,
			$this->createMock(FlowTriggerMapperInterface::class),
			$this->createMock(FlowVersionMapperInterface::class)
		);

		$this->assertSame($mapper, $stores->lookup());
	}//end testWithoutALookupTheFlowTableFindsThem()
}//end class
