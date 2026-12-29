<?php

/**
 * TagObjectNodeTailTest: an item without a record, and a tag that renders empty.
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

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\TaggingHandlerInterface;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation;
use OCA\OpenRegister\Service\Flow\Nodes\TagObjectNode;
use OCA\OpenRegister\Service\Flow\Nodes\TagPorts;
use OCA\OpenRegister\Service\Object\ObjectUpdateRights;
use OCA\OpenRegister\Service\Object\PermissionCheckInterface;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(TagObjectNode::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\CauseFrame::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionAsk::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowItemOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowItemShape::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowItems::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeCall::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowValueRenderer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowValueTemplate::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\TagStepConfig::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ObjectUpdateRights::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\TagPorts::class)]
class TagObjectNodeTailTest extends TestCase {

	private TaggingHandlerInterface&MockObject $tags;

	private function node(): TagObjectNode {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('runAs')->willReturnCallback(static fn (IUser $user, callable $operation) => $operation());
		$objects->method('find')->willReturnCallback(static function (int|string $id): ObjectEntity {
			$object = new ObjectEntity();
			$object->setUuid((string) $id);
			$object->setSchema('12');
			$object->setOwner('owner');
			return $object;
		});
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn(new Schema());
		$permissions = $this->createMock(PermissionCheckInterface::class);
		$permissions->method('hasPermission')->willReturn(true);

		$sales = $this->createMock(IUser::class);
		$sales->method('getUID')->willReturn('sales');
		$sales->method('isEnabled')->willReturn(true);
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturn($sales);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));

		$this->tags = $this->createMock(TaggingHandlerInterface::class);

		return new TagObjectNode(
			new TagPorts(objects: $objects, rights: new ObjectUpdateRights(objects: $objects, schemas: $schemas, permissions: $permissions)),
			$this->tags,
			$users,
			new FlowNodePresentation($l10n, $this->createMock(IURLGenerator::class))
		);
	}//end node()

	public function testATagThatRendersEmptyFailsTheStepBeforeAnyTagIsWritten(): void {
		$node = $this->node();
		$this->tags->expects($this->never())->method('addObjectTag');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The tag name is empty for object lead-1.');
		$node->execute(new FlowNodeCall(
			items: [FlowItems::item(json: ['uuid' => 'lead-1'])],
			config: ['operation' => 'add', 'tag' => '{{stage}}'],
			context: ['runAs' => 'sales']
		));
	}//end testATagThatRendersEmptyFailsTheStepBeforeAnyTagIsWritten()

	public function testAnItemWithoutARecordIsTaggedThroughTheConfiguredObject(): void {
		$node = $this->node();
		$this->tags->method('hasObjectTag')->willReturn(false);
		$this->tags->expects($this->once())->method('addObjectTag')->with('lead-1', 'Large deal', null);

		$node->execute(new FlowNodeCall(
			items: [[FlowItems::JSON => 'not a record']],
			config: ['operation' => 'add', 'tag' => 'Large deal', 'uuid' => 'lead-1'],
			context: ['runAs' => 'sales']
		));
	}//end testAnItemWithoutARecordIsTaggedThroughTheConfiguredObject()

	public function testAnItemWithoutARecordAndNoConfiguredObjectNamesNoObject(): void {
		$node = $this->node();
		$this->tags->expects($this->never())->method('addObjectTag');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Item 0 names no object to tag');
		$node->execute(new FlowNodeCall(
			items: [[FlowItems::JSON => 'not a record']],
			config: ['operation' => 'add', 'tag' => 'Large deal'],
			context: ['runAs' => 'sales']
		));
	}//end testAnItemWithoutARecordAndNoConfiguredObjectNamesNoObject()
}//end class
