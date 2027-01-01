<?php

/**
 * FlowNodeRightsGuardTailTest: a step whose config is not an object is judged on an empty config.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-with-a-restricted-step-is-saved-only-by-someone-who-holds-its-right
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowDocumentEdit;
use OCA\OpenRegister\Service\Flow\FlowAccessInterface;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistryInterface;
use OCA\OpenRegister\Service\Flow\FlowNodeRightRefused;
use OCA\OpenRegister\Service\Flow\FlowNodeRightsGuard;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\IFlowNodeRequiresRight;
use OCP\IAppConfig;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The config a malformed step is judged on.
 */
#[CoversClass(FlowNodeRightsGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeRightRefused::class)]
#[UsesClass(FlowDocumentEdit::class)]
final class FlowNodeRightsGuardTailTest extends TestCase {

	/**
	 * A step whose config is a string asks its node for the right of an empty config, and is refused without it.
	 *
	 * @return void
	 */
	public function testAStepWithAConfigThatIsNotAnObjectIsJudgedOnAnEmptyConfig(): void {
		$asked = [];
		$node  = $this->createMockForIntersectionOfInterfaces([IFlowNode::class, IFlowNodeRequiresRight::class]);
		$node->method('requiredRight')->willReturnCallback(
			static function (array $config) use (&$asked): ?string {
				$asked[] = $config;
				return $config === [] ? 'send-mail' : null;
			}
		);
		$nodes = $this->createMock(FlowNodeRegistryInterface::class);
		$nodes->method('get')->willReturn($node);
		$access = $this->createMock(FlowAccessInterface::class);
		$access->expects($this->once())->method('may')->willReturn(false);

		$guard = new FlowNodeRightsGuard(nodes: $nodes, access: $access, appConfig: $this->createMock(IAppConfig::class));

		try {
			$guard->assertMayAuthor(
				$this->createMock(IUser::class),
				new FlowDocumentEdit(document: ['nodes' => [['id' => 'n1', 'type' => 'openregister.send-email', 'config' => 'broken']]])
			);
			$this->fail('the step was not refused');
		} catch (FlowNodeRightRefused $refused) {
			$this->assertSame([[]], $asked);
		}
	}//end testAStepWithAConfigThatIsNotAnObjectIsJudgedOnAnEmptyConfig()
}//end class
