<?php

/**
 * MapNode: a mapping named by its reference column, and the refusal when neither find() nor the reference lookup knows it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Db\Mapping;
use OCA\OpenRegister\Kernel\Contracts\Integrations\MappingLookupInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\MappingRunnerInterface;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\Nodes\MapNode;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\MapNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\MapNodeMappingResolver::class)]
#[UsesClass(\OCA\OpenRegister\Db\Mapping::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowItemShape::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowItems::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\LogicNodeBase::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowItemOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeCall::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class MapNodeReferenceBehaviourTest extends TestCase {

	private MappingRunnerInterface&MockObject $mappings;

	private MappingLookupInterface&MockObject $mapper;

	private MapNode $node;

	protected function setUp(): void {
		parent::setUp();
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$this->mappings = $this->createMock(MappingRunnerInterface::class);
		$this->mapper = $this->createMock(MappingLookupInterface::class);
		$this->mapper->method('find')->willThrowException(new DoesNotExistException('no row'));
		$this->node = new MapNode($l10n, $this->createMock(IURLGenerator::class), $this->mappings, $this->mapper);
	}//end setUp()

	public function testAMappingKnownOnlyByItsReferenceIsUsed(): void {
		$mapping = new Mapping();
		$this->mapper->expects(self::once())->method('findByRef')->with('zgw-zaak')->willReturn([$mapping]);
		$this->mappings->expects(self::once())->method('runMapping')->with($mapping, ['a' => 1])->willReturn(['b' => 1]);

		$out = $this->node->execute(new FlowNodeCall(items: [FlowItems::item(json: ['a' => 1])], config: ['mapping' => ' zgw-zaak '], context: []));

		self::assertSame(['b' => 1], $out[0][FlowItems::JSON]);
	}//end testAMappingKnownOnlyByItsReferenceIsUsed()

	public function testAReferenceNothingAnswersToIsRefusedEvenWhenTheLookupFails(): void {
		$this->mapper->method('findByRef')->willThrowException(new \RuntimeException('db down'));
		$this->mappings->expects(self::never())->method('runMapping');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('No mapping matches "zgw-zaak" by id, uuid, slug or reference.');

		$this->node->execute(new FlowNodeCall(items: [FlowItems::item(json: ['a' => 1])], config: ['mapping' => 'zgw-zaak'], context: []));
	}//end testAReferenceNothingAnswersToIsRefusedEvenWhenTheLookupFails()

	public function testAnEmptyReferenceAnswerIsRefused(): void {
		$this->mapper->method('findByRef')->willReturn([]);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('No mapping matches "nope" by id, uuid, slug or reference.');

		$this->node->execute(new FlowNodeCall(items: [FlowItems::item(json: [])], config: ['mapping' => 'nope'], context: []));
	}//end testAnEmptyReferenceAnswerIsRefused()
}//end class
