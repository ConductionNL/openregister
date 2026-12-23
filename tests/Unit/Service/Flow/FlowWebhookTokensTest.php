<?php

/**
 * FlowWebhookTokens: an export drops a webhook trigger's token, a re-import keeps the stored one.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowWebhookTokens;
use OCA\OpenRegister\Service\Flow\Nodes\TriggerWebhookNode;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md#requirement-an-administrator-exports-flows-through-the-api
 */
class FlowWebhookTokensTest extends TestCase {

	/**
	 * @param array<string, mixed> $config
	 *
	 * @return array<string, mixed>
	 */
	private function webhook(string $id, array $config): array {
		return ['id' => $id, 'type' => TriggerWebhookNode::TYPE, 'config' => $config];
	}

	public function testOnlyAWebhookTriggerWithAnIdIsAWebhookNode(): void {
		$this->assertTrue(FlowWebhookTokens::isWebhookNode($this->webhook('w1', [])));
		$this->assertFalse(FlowWebhookTokens::isWebhookNode(['id' => '  ', 'type' => TriggerWebhookNode::TYPE]));
		$this->assertFalse(FlowWebhookTokens::isWebhookNode(['type' => TriggerWebhookNode::TYPE]));
		$this->assertFalse(FlowWebhookTokens::isWebhookNode(['id' => 'n', 'type' => 'openregister.log']));
		$this->assertFalse(FlowWebhookTokens::isWebhookNode('openregister.trigger-webhook'));
	}

	public function testWithoutTokensDropsOnlyTheWebhookToken(): void {
		$nodes = [
			$this->webhook('w1', ['token' => 'secret', 'path' => 'in']),
			['id' => 'n2', 'type' => 'openregister.log', 'config' => ['token' => 'not-a-webhook']],
			['id' => 'w3', 'type' => TriggerWebhookNode::TYPE, 'config' => 'not-an-array'],
		];

		$stripped = FlowWebhookTokens::withoutTokens($nodes);

		$this->assertSame(['path' => 'in'], $stripped[0]['config']);
		$this->assertSame(['token' => 'not-a-webhook'], $stripped[1]['config']);
		$this->assertSame('not-an-array', $stripped[2]['config']);
	}

	public function testCarryTokensPutsTheStoredTokenBackByNodeId(): void {
		$stored = [
			$this->webhook('w1', ['token' => 'kept']),
			$this->webhook('w2', ['token' => '   ']),
			['id' => 'n3', 'type' => 'openregister.log', 'config' => ['token' => 'log']],
		];
		$incoming = [
			$this->webhook('w1', ['path' => 'in']),
			$this->webhook('w2', ['path' => 'other']),
			['id' => 'n3', 'type' => 'openregister.log', 'config' => []],
			['id' => 'w1-copy', 'type' => TriggerWebhookNode::TYPE],
		];

		$carried = FlowWebhookTokens::carryTokens($incoming, $stored);

		$this->assertSame(['path' => 'in', 'token' => 'kept'], $carried[0]['config']);
		$this->assertSame(['path' => 'other'], $carried[1]['config']);
		$this->assertSame([], $carried[2]['config']);
		$this->assertArrayNotHasKey('config', $carried[3]);
	}

	public function testCarryTokensGivesAWebhookWithoutConfigOneHoldingTheToken(): void {
		$carried = FlowWebhookTokens::carryTokens([['id' => 'w1', 'type' => TriggerWebhookNode::TYPE]], [$this->webhook('w1', ['token' => 't'])]);

		$this->assertSame(['token' => 't'], $carried[0]['config']);
	}
}
