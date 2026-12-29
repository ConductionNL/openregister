<?php

/**
 * AuditTrailNodeTailTest: trail entries the read answers as plain arrays.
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
 *
 * @spec openspec/specs/flow-rule-parity/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\Nodes\AuditTrailNode;
use OCA\OpenRegister\Service\Flow\Nodes\AuditTrailReader;
use OCA\OpenRegister\Service\Flow\Nodes\AuditTrailServices;
use OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * An audit-trail entry that is already a plain record is carried as it is.
 */
#[CoversClass(AuditTrailNode::class)]
#[CoversClass(AuditTrailReader::class)]
#[UsesClass(AuditTrailServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowItemOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowItemShape::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowItems::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeCall::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowValueRenderer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowValueTemplate::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\AuditTrailTarget::class)]
class AuditTrailNodeTailTest extends TestCase {

	/**
	 * Plain-array trail entries land on the item unchanged.
	 *
	 * @return void
	 */
	public function testPlainArrayEntriesAreCarriedAsTheyAre(): void {
		$entity = new ObjectEntity();
		$entity->setUuid('obj-1');

		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('runAs')->willReturnCallback(static fn (IUser $user, callable $operation) => $operation());
		$objects->method('findSilent')->willReturn($entity);
		$objects->method('getLogs')->willReturn([['uuid' => 'e1', 'action' => 'create']]);

		$alice = $this->createMock(IUser::class);
		$alice->method('getUID')->willReturn('alice');
		$alice->method('isEnabled')->willReturn(true);
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturn($alice);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$node = new AuditTrailNode(
			reader: new AuditTrailReader(services: new AuditTrailServices(objects: $objects, userManager: $users), presentation: new FlowNodePresentation(l10n: $l10n, urls: $this->createMock(IURLGenerator::class))),
			presentation: new FlowNodePresentation(l10n: $l10n, urls: $this->createMock(IURLGenerator::class))
		);

		$out = $node->execute(
			new FlowNodeCall(items: [FlowItems::item(json: ['id' => 'obj-1'])], config: ['object' => '{{id}}'], context: ['runAs' => 'alice'])
		);

		$this->assertSame([['uuid' => 'e1', 'action' => 'create']], $out[0][FlowItems::JSON]['auditTrail']);
	}//end testPlainArrayEntriesAreCarriedAsTheyAre()
}//end class
