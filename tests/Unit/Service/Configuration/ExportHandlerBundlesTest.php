<?php

/**
 * Unit tests for ExportHandlerLinked and ExportHandlerScoping: what a configuration export carries and how it is scoped.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Kernel\Contracts\ConfigurationFlowTransferInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\DeclaredGroupCollectorInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\MappingLookupInterface;
use OCA\OpenRegister\Service\Configuration\ExportHandlerLinked;
use OCA\OpenRegister\Service\Configuration\ExportHandlerScoping;
use OCA\OpenRegister\Service\Configuration\ReadableExportObjects;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The bundles keep what they are given; the scoping defaults to none.
 */
#[CoversClass(ExportHandlerLinked::class)]
#[CoversClass(ExportHandlerScoping::class)]
final class ExportHandlerBundlesTest extends TestCase {

	/**
	 * The linked bundle keeps its mappings and flows.
	 *
	 * @return void
	 */
	public function testTheLinkedBundleKeepsItsMappingsAndFlows(): void {
		$mappings = $this->createMock(MappingLookupInterface::class);
		$flows    = $this->createMock(ConfigurationFlowTransferInterface::class);

		$linked = new ExportHandlerLinked(mappings: $mappings, flows: $flows);

		$this->assertSame($mappings, $linked->mappings);
		$this->assertSame($flows, $linked->flows);
	}//end testTheLinkedBundleKeepsItsMappingsAndFlows()

	/**
	 * The scoping keeps its projection and collector, and has neither by default.
	 *
	 * @return void
	 */
	public function testTheScopingKeepsItsToolsAndDefaultsToNone(): void {
		$readable  = $this->createMock(ReadableExportObjects::class);
		$collector = $this->createMock(DeclaredGroupCollectorInterface::class);

		$scoping = new ExportHandlerScoping(readableObjects: $readable, groupCollector: $collector);
		$none    = new ExportHandlerScoping();

		$this->assertSame($readable, $scoping->readableObjects);
		$this->assertSame($collector, $scoping->groupCollector);
		$this->assertNull($none->readableObjects);
		$this->assertNull($none->groupCollector);
	}//end testTheScopingKeepsItsToolsAndDefaultsToNone()
}//end class
