<?php

/**
 * ToolGrantResolver: empty grant lists, structured grants, and write tools
 * that always need a grant.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Capability
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/governed-cli-mcp-transport/spec.md#requirement-a-turn-that-cannot-be-governed-fails-loudly-and-is-never-silently-tool-less
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Capability;

use OCA\OpenRegister\Service\Capability\ToolGrantResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Capability\ToolGrantResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Capability\ToolGrantSet::class)]
#[UsesClass(\OCA\OpenRegister\Service\Capability\ToolGrantCoordinates::class)]
#[UsesClass(\OCA\OpenRegister\Service\Capability\ToolGrantCodec::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class ToolGrantResolverEmptyGrantsTest extends TestCase {

	/**
	 * An empty grant list means every discovered tool, so it is not "no tools".
	 *
	 * @return void
	 */
	public function testAnEmptyGrantListIsNotExplicitlyToolLess(): void {
		$resolver = new ToolGrantResolver();

		$this->assertFalse($resolver->isExplicitNoTools([]));
		$this->assertFalse($resolver->isExplicitNoTools(['', 7]));
		$this->assertTrue($resolver->isExplicitNoTools([ToolGrantResolver::NO_TOOLS_SENTINEL]));
	}//end testAnEmptyGrantListIsNotExplicitlyToolLess()

	/**
	 * A turn resolves to nothing only when real grants resolved to no tool.
	 *
	 * @return void
	 */
	public function testResolvingToNothingNeedsRealGrantsAndNoTools(): void {
		$resolver = new ToolGrantResolver();

		$this->assertFalse($resolver->resolvesToNothing(['pipelinq.lead.search'], ['pipelinq.lead.search' => []]), 'tools were resolved');
		$this->assertFalse($resolver->resolvesToNothing([], []), 'no grants means every tool, not nothing');
		$this->assertFalse($resolver->resolvesToNothing([ToolGrantResolver::NO_TOOLS_SENTINEL], []), 'tool-less on purpose');
		$this->assertTrue($resolver->resolvesToNothing(['pipelinq.lead.search'], []));
	}//end testResolvingToNothingNeedsRealGrantsAndNoTools()

	/**
	 * A structured grant set is read through the set, to the ids it carries.
	 *
	 * @return void
	 */
	public function testStructuredGrantsResolveToTheirIds(): void {
		$this->assertSame(
			['pipelinq.lead.search'],
			(new ToolGrantResolver())->baseToolIds(['pipelinq' => ['lead' => ['search' => 'pipelinq.lead.search']]])
		);
	}//end testStructuredGrantsResolveToTheirIds()

	/**
	 * A write or destructive tool always needs a grant.
	 *
	 * @return void
	 */
	public function testAWriteToolRequiresAGrant(): void {
		$this->assertTrue(ToolGrantResolver::requiresGrant('pipelinq.lead.delete'));
		$this->assertTrue(ToolGrantResolver::requiresGrant('pipelinq.lead.create'));
	}//end testAWriteToolRequiresAGrant()
}//end class
