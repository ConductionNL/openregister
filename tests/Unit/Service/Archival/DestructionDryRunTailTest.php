<?php

/**
 * Tail tests for DestructionDryRun: an ancestor lookup that answers no object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/retention-management/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Db\MagicMapper\MagicIdentifierFind;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Archival\DestructionDryRun;
use OCA\OpenRegister\Service\DisposalSweep;
use OCA\OpenRegister\Service\RetentionServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * An ancestor the finder answers without an object is reported by uuid alone.
 */
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(DestructionDryRun::class)]
#[UsesClass(DisposalSweep::class)]
#[UsesClass(ObjectEntity::class)]
final class DestructionDryRunTailTest extends TestCase {

	/**
	 * The held-back entry names the ancestor's uuid and nothing else.
	 *
	 * @return void
	 */
	public function testAnAncestorAnsweredWithoutAnObjectIsNamedByUuid(): void {
		$object = new ObjectEntity();
		$object->setUuid('pub-1');
		$object->setName('Besluit');
		$object->setSchema('7');
		$retention = $this->createMock(RetentionServiceInterface::class);
		$retention->method('getObjectsOnPendingDestructionLists')->willReturn([]);
		$retention->method('scanObjectsWithRetention')->willReturnCallback(
			static fn (callable $accept): array => ['objects' => array_values(array_filter([$object], $accept)), 'scanned' => 1, 'truncated' => false]
		);
		$retention->method('destructionRefusalIn')->willReturn('inherited_permanent_appraisal:subject-1');
		$finder = $this->createMock(MagicObjectFinderInterface::class);
		$finder->expects($this->once())->method('findAcross')->willReturn(['object' => null, 'register' => null, 'schema' => null]);

		$result = (new DestructionDryRun($retention, $finder, $this->createMock(LoggerInterface::class)))->run();

		$this->assertSame(
			['uuid' => 'subject-1', 'name' => null, 'appraisal' => null, 'property' => null],
			$result['heldBack'][0]['ancestor']
		);
	}//end testAnAncestorAnsweredWithoutAnObjectIsNamedByUuid()
}//end class
