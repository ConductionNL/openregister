<?php

/**
 * Unit tests for MergeParts.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Merge
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/mdm-merge/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Merge;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Merge\MergeObjectWrites;
use OCA\OpenRegister\Service\Merge\MergeParts;
use OCA\OpenRegister\Service\Merge\MergeReportingServices;
use OCA\OpenRegister\Service\Merge\MergeSurvivorshipServices;
use OCA\OpenRegister\Service\Survivorship\SourceRecordResolver;
use OCA\OpenRegister\Service\Survivorship\SurvivorshipResolver;
use OCA\OpenRegister\Service\Survivorship\TrustTierResolver;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\OpenRegister\Service\Merge\MergeParts
 * @uses   \OCA\OpenRegister\Service\Merge\MergeFieldDecisions
 * @uses   \OCA\OpenRegister\Service\Merge\MergeGoldenRecord
 * @uses   \OCA\OpenRegister\Service\Merge\MergeObjectWrites
 * @uses   \OCA\OpenRegister\Service\Merge\MergeOperationRecord
 * @uses   \OCA\OpenRegister\Service\Merge\MergeReportingServices
 * @uses   \OCA\OpenRegister\Service\Merge\MergeReversalWindow
 * @uses   \OCA\OpenRegister\Service\Merge\MergeReverseFkRelinker
 * @uses   \OCA\OpenRegister\Service\Merge\MergeSchemaConfig
 * @uses   \OCA\OpenRegister\Service\Merge\MergeSnapshotRestorer
 * @uses   \OCA\OpenRegister\Service\Merge\MergeSourceLinks
 * @uses   \OCA\OpenRegister\Service\Merge\MergeSurvivorshipServices
 * @uses   \OCA\OpenRegister\Service\Merge\MergeTrustRows
 * @uses   \OCA\OpenRegister\Service\Survivorship\SourceRecordResolver
 */
final class MergePartsTest extends TestCase {

	public function testItWiresEveryCollaboratorFromTheTwoServiceBundles(): void {
		$objects   = $this->createMock(ObjectOperationsInterface::class);
		$mapper    = $this->createMock(SchemaMapperInterface::class);
		$logger    = $this->createMock(LoggerInterface::class);
		$store     = new MergeObjectWrites($objects, new MergeReportingServices($this->createMock(IEventDispatcher::class), $this->createMock(AuditTrailMapperInterface::class), $logger));
		$resolver  = new SourceRecordResolver($objects, $mapper, $logger);
		$survivors = new MergeSurvivorshipServices($mapper, new SurvivorshipResolver(), new TrustTierResolver(), $resolver);

		$parts = new MergeParts($store, $survivors);

		$this->assertSame($store, $parts->store);
		$this->assertSame($survivors, $parts->survivorship);
		$this->assertNotNull($parts->schemaConfig);
		$this->assertNotNull($parts->decisions);
		$this->assertNotNull($parts->reversal);
		$this->assertNotNull($parts->golden);
		$this->assertNotNull($parts->sourceLinks);
		$this->assertNotNull($parts->reverseFk);
		$this->assertNotNull($parts->snapshotRestorer);
		$this->assertNotNull($parts->operations);
		$this->assertSame(['status', 'goldenRecord', 'attributeProvenance'], $parts->schemaConfig->engineFields(null));
	}//end testItWiresEveryCollaboratorFromTheTwoServiceBundles()
}//end class
