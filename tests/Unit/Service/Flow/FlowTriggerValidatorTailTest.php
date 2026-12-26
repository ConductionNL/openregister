<?php

/**
 * FlowTriggerValidatorTailTest: a save with no resolvable session is code-initiated.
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
 * @spec openspec/specs/delegation-grants/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Service\Flow\FlowTriggerValidator;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\IFlowTriggerNode;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * FlowTriggerValidator when the session cannot be resolved.
 */
#[CoversClass(FlowTriggerValidator::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowTriggerValidationRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowTriggerDelegation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowTriggerNodeChecks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowWebhookResponse::class)]
class FlowTriggerValidatorTailTest extends TestCase {

	/**
	 * Without a session the save is code-initiated: no delegation is asserted, so a forged stamp is stripped and no grant is asked for.
	 *
	 * @return void
	 */
	public function testWithoutASessionTheSaveIsCodeInitiated(): void {
		$trigger = new class implements IFlowNode, IFlowTriggerNode {
			public function getId(): string {
				return 'schedule';
			}

			public function getDisplayName(): string {
				return 'Schedule';
			}

			public function getDescription(): string {
				return 'A schedule trigger double.';
			}

			public function getIcon(): string {
				return '/icon.svg';
			}

			public function isAvailableForScope(int $scope): bool {
				return true;
			}

			public function validateConfig(array $config): void {
			}
		};
		$registry = new class($trigger) {
			public function __construct(private readonly object $trigger) {
			}

			public function get(string $type): object {
				return $this->trigger;
			}
		};

		$asked     = [];
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($registry, &$asked): object {
				$asked[] = $id;
				if ($id === IUserSession::class) {
					throw new RuntimeException('no session in a background job');
				}

				if ($id === 'OCA\OpenRegister\Service\Flow\FlowNodeRegistryInterface') {
					return $registry;
				}

				throw new RuntimeException('unexpected ' . $id);
			}
		);

		$flow = new Flow();
		$flow->setUuid('flow-1');
		$flow->setEdges([]);
		$flow->setNodes([['id' => 'cron', 'type' => 'openregister.trigger-schedule', 'config' => ['runAs' => 'bob', 'runAsDeclaredBy' => 'forged']]]);

		(new FlowTriggerValidator($container, $this->createMock(LoggerInterface::class)))->validate($flow);

		$this->assertSame(['runAs' => 'bob'], $flow->getNodes()[0]['config']);
		$this->assertSame(['OCA\OpenRegister\Service\Flow\FlowNodeRegistryInterface', IUserSession::class], $asked);
	}//end testWithoutASessionTheSaveIsCodeInitiated()
}//end class
