<?php

/**
 * ObjectTreeService: a level below the depth bound that cannot be read truncates the walk as unreadable.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Relation;

use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\PartyParentInterface;
use OCA\OpenRegister\Service\Object\RenderObject;
use OCA\OpenRegister\Service\Rbac\HierarchyDescender;
use OCA\OpenRegister\Service\Rbac\HierarchyGrantExpander;
use OCA\OpenRegister\Service\Relation\ObjectTreeService;
use OCA\OpenRegister\Service\Relation\ObjectTreeSources;
use OCA\OpenRegister\Service\Relation\RelationGraphService;
use OCA\OpenRegister\Service\Relation\TreeDescentRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Relation\ObjectTreeService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\ObjectTreeSources::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\ObjectTreeBounds::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\TreeDescentRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\HierarchyLevel::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\GraphExportOptions::class)]
final class ObjectTreeServiceUnreadableLevelTest extends TestCase {

	/**
	 * A probe one level down that fails is logged, and the walk reads as truncated by an unreadable level.
	 *
	 * @return void
	 */
	public function testAnUnreadableProbeTruncatesAsUnreadable(): void {
		$descender = $this->createMock(HierarchyDescender::class);
		$descender->expects($this->once())->method('childrenOf')->willThrowException(new RuntimeException('table gone'));

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('[ObjectTreeService] A level of the tree could not be read', $this->callback(static fn (array $ctx): bool => $ctx['exception'] === 'table gone'));

		$service = new ObjectTreeService(
			new ObjectTreeSources(
				$descender,
				$this->createMock(HierarchyGrantExpander::class),
				$this->createMock(RelationGraphService::class),
				$this->createMock(PartyParentInterface::class)
			),
			$this->createMock(SchemaCatalogInterface::class),
			$this->createMock(RenderObject::class),
			$logger
		);

		$run = new TreeDescentRun(walk: ['cap' => 50, 'table' => 'oc_openregister_table_1_2', 'column' => 'parent'], rootUuid: 'root-1');

		$truncation = (new \ReflectionMethod(ObjectTreeService::class, 'truncationBelow'))->invoke($service, $run);

		$this->assertSame(ObjectTreeService::TRUNCATED_UNREADABLE, $truncation);
	}//end testAnUnreadableProbeTruncatesAsUnreadable()
}//end class
