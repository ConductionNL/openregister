<?php

/**
 * Tests for FlowWebhookLiveTarget: the live trigger node behind a webhook address token.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\FlowWebhookLiveTarget;
use OCA\OpenRegister\Controller\Support\FlowWebhookTargets;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Service\Flow\FlowWebhookSecrets;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
 */
final class FlowWebhookLiveTargetTest extends TestCase {

	private const TOKEN = 'tok-1';

	/**
	 * Whether the flow can dispatch.
	 *
	 * @var boolean
	 */
	private bool $enabled = true;

	/**
	 * Whether the flow was deleted since the address was issued.
	 *
	 * @var boolean
	 */
	private bool $flowGone = false;

	/**
	 * The flow's nodes, or null for the one live webhook node.
	 *
	 * @var array|null
	 */
	private ?array $nodes = null;

	private function target(): FlowWebhookLiveTarget {
		$secrets = $this->createMock(FlowWebhookSecrets::class);
		$secrets->method('find')->willReturnCallback(
			static function (string $token): ?array {
				if ($token !== self::TOKEN) {
					return null;
				}

				return ['flow' => 'flow-1', 'node' => 'hook', 'secret' => 's3cret'];
			}
		);
		$flows = $this->createMock(FlowMapperInterface::class);
		$flows->method('findByUuid')->willReturnCallback(
			function (string $uuid): Flow {
				if ($this->flowGone === true) {
					throw new DoesNotExistException('deleted');
				}

				$flow = new Flow();
				$flow->setUuid($uuid);
				$flow->setEnabled($this->enabled);
				$flow->setOwner('admin');
				$flow->setApp(' integriq ');
				$live = ['id' => 'hook', 'type' => 'openregister.trigger-webhook', 'config' => ['runAs' => ' betalingen ', 'token' => self::TOKEN]];
				$flow->setNodes($this->nodes ?? [$live]);
				return $flow;
			}
		);

		return new FlowWebhookLiveTarget(targets: new FlowWebhookTargets(secrets: $secrets, flows: $flows));
	}

	public function testALiveTokenGivesTheTriggerNodeIdentityAndApp(): void {
		$found = $this->target()->find(token: self::TOKEN);

		$this->assertNotNull($found);
		$this->assertSame(['flow' => 'flow-1', 'node' => 'hook', 'secret' => 's3cret'], $found['trigger']);
		$this->assertSame('hook', $found['node']['id']);
		$this->assertSame('betalingen', $found['identity']);
		$this->assertSame('integriq', $found['app']);
	}

	public function testAnUnknownTokenIsNull(): void {
		$this->assertNull($this->target()->find(token: 'other'));
	}

	public function testAFlowThatCannotDispatchIsNull(): void {
		$this->enabled = false;

		$this->assertNull($this->target()->find(token: self::TOKEN));
	}

	public function testADeletedFlowIsNull(): void {
		$this->flowGone = true;

		$this->assertNull($this->target()->find(token: self::TOKEN));
	}

	public function testANodeWithAnotherTokenIsNotLive(): void {
		$this->nodes = [['id' => 'hook', 'type' => 'openregister.trigger-webhook', 'config' => ['token' => 'old']]];

		$this->assertNull($this->target()->find(token: self::TOKEN));
	}

	public function testANodeOfAnotherTypeIsNotLive(): void {
		$this->nodes = [['id' => 'hook', 'type' => 'openregister.trigger-schedule', 'config' => ['token' => self::TOKEN]]];

		$this->assertNull($this->target()->find(token: self::TOKEN));
	}

	public function testOnlyTheMatchingNodeIsPickedAndNonArraysAreSkipped(): void {
		$this->nodes = [
			'not-a-node',
			['id' => 'other', 'type' => 'openregister.trigger-webhook', 'config' => ['token' => self::TOKEN]],
			['id' => 'hook', 'type' => 'openregister.trigger-webhook', 'config' => ['token' => self::TOKEN, 'marker' => 'this one']],
		];

		$found = $this->target()->find(token: self::TOKEN);

		$this->assertNotNull($found);
		$this->assertSame('this one', $found['node']['config']['marker']);
		$this->assertSame('', $found['identity']);
	}
}//end class
