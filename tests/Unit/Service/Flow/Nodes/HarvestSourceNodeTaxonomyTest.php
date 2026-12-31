<?php

/**
 * HarvestSourceNode: its taxonomy, and a run without a run id.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Kernel\Contracts\SourceHarvesterInterface;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\IFlowNodeTaxonomy;
use OCA\OpenRegister\Service\Flow\Nodes\HarvestSourceNode;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\HarvestSourceNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeCall::class)]
class HarvestSourceNodeTaxonomyTest extends TestCase {

	/**
	 * The node is a service task among the integrations.
	 *
	 * @return void
	 */
	public function testItIsAnIntegrationServiceTask(): void {
		$node = new HarvestSourceNode($this->createMock(SourceHarvesterInterface::class), $this->createMock(IL10N::class), $this->createMock(IURLGenerator::class));

		$this->assertSame(IFlowNodeTaxonomy::KIND_SERVICE_TASK, $node->getKind());
		$this->assertSame(IFlowNodeTaxonomy::CATEGORY_INTEGRATIONS, $node->getCategory());
	}//end testItIsAnIntegrationServiceTask()

	/**
	 * A run that names no run id harvests under a fresh UUID.
	 *
	 * @return void
	 */
	public function testARunWithoutRunIdHarvestsUnderAFreshUuid(): void {
		$harvester = $this->createMock(SourceHarvesterInterface::class);
		$harvester->expects($this->once())->method('harvest')
			->with('src-1', $this->matchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/'))
			->willReturn(['created' => 1]);
		$node = new HarvestSourceNode($harvester, $this->createMock(IL10N::class), $this->createMock(IURLGenerator::class));

		$this->assertSame([['created' => 1]], $node->execute(new FlowNodeCall(items: [['trigger' => 'manual']], config: ['sourceId' => 'src-1'], context: [])));
	}//end testARunWithoutRunIdHarvestsUnderAFreshUuid()
}//end class
