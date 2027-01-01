<?php

/**
 * Tests for FlowWebhookAddresses: a flow's webhook URL without a session.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/credential-broker-webhook-verification/specs/flow-webhook-delivery/spec.md#requirement-an-in-process-caller-reads-a-flows-webhook-address-without-a-session
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Service\Flow\FlowWebhookAddresses;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowWebhookAddresses::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
class FlowWebhookAddressesTest extends TestCase {
	private const TOKEN_A = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

	private const TOKEN_B = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

	public function testTheFirstOrTheNamedWebhookTriggerAnswersItsAbsoluteUrl(): void {
		$addresses = $this->addresses(
			nodes: [
				['id' => 'start', 'type' => 'openregister.trigger-manual', 'config' => ['token' => 'x']],
				['id' => 'jira', 'type' => 'openregister.trigger-webhook', 'config' => ['token' => self::TOKEN_A]],
				['id' => 'tempo', 'type' => 'openregister.trigger-webhook', 'config' => ['token' => self::TOKEN_B]],
			]
		);

		$this->assertSame('https://cloud.example/index.php/apps/openregister/api/v1/flows/hooks/' . self::TOKEN_A, $addresses->webhookUrl(flowId: 'flow-1'));
		$this->assertSame('https://cloud.example/index.php/apps/openregister/api/v1/flows/hooks/' . self::TOKEN_B, $addresses->webhookUrl(flowId: 'flow-1', nodeId: 'tempo'));
		$this->assertNull($addresses->webhookUrl(flowId: 'flow-1', nodeId: 'start'));
	}//end testTheFirstOrTheNamedWebhookTriggerAnswersItsAbsoluteUrl()

	public function testNoFlowNoTriggerOrNoTokenAnswersNull(): void {
		$this->assertNull($this->addresses(nodes: null)->webhookUrl(flowId: 'gone'));
		$this->assertNull($this->addresses(nodes: [['id' => 'a', 'type' => 'openregister.trigger-manual']])->webhookUrl(flowId: 'flow-1'));
		$this->assertNull($this->addresses(nodes: [['id' => 'a', 'type' => 'openregister.trigger-webhook', 'config' => []]])->webhookUrl(flowId: 'flow-1'));
	}//end testNoFlowNoTriggerOrNoTokenAnswersNull()

	/**
	 * The service over one flow with the given nodes; null nodes means the flow does not exist.
	 *
	 * @param array<int, mixed>|null $nodes The flow's nodes.
	 *
	 * @return FlowWebhookAddresses
	 */
	private function addresses(?array $nodes): FlowWebhookAddresses {
		$flows = $this->createMock(FlowMapperInterface::class);
		$flows->method('findByUuid')->willReturnCallback(
			static function (string $uuid) use ($nodes): Flow {
				if ($nodes === null) {
					throw new DoesNotExistException('gone');
				}

				$flow = new Flow();
				$flow->setUuid($uuid);
				$flow->setNodes($nodes);
				return $flow;
			}
		);
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('getAbsoluteURL')->willReturnCallback(static fn (string $path): string => 'https://cloud.example' . $path);

		return new FlowWebhookAddresses(flows: $flows, urls: $urls);
	}//end addresses()
}//end class
