<?php

/**
 * FlowWebhookSecrets: a webhook node without a token, and a stored secret that cannot be decrypted.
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
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Service\Flow\FlowWebhookSecrets;
use OCA\OpenRegister\Service\Flow\Nodes\TriggerWebhookNode;
use OCP\IAppConfig;
use OCP\Security\ICrypto;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowWebhookSecrets::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
class FlowWebhookSecretsGapsTest extends TestCase {

	/**
	 * A webhook node that carries no token yet gets no secret.
	 *
	 * @return void
	 */
	public function testAWebhookNodeWithoutTokenGetsNoSecret(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->expects($this->never())->method('setValueString');
		$random = $this->createMock(ISecureRandom::class);
		$random->expects($this->never())->method('generate');

		$flow = new Flow();
		$flow->setUuid('flow-1');
		$flow->setNodes([['id' => 'hook', 'type' => TriggerWebhookNode::TYPE, 'config' => []]]);

		$this->assertSame([], (new FlowWebhookSecrets($config, $this->createMock(ICrypto::class), $random))->provision($flow));
	}//end testAWebhookNodeWithoutTokenGetsNoSecret()

	/**
	 * A record whose secret no longer decrypts is no record.
	 *
	 * @return void
	 */
	public function testAnUndecryptableSecretIsNoRecord(): void {
		$token  = str_repeat('a', 32);
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn((string) json_encode(['flow' => 'flow-1', 'node' => 'hook', 'secret' => 'garbled']));
		$crypto = $this->createMock(ICrypto::class);
		$crypto->expects($this->once())->method('decrypt')->with('garbled')->willThrowException(new RuntimeException('HMAC does not match'));

		$this->assertNull((new FlowWebhookSecrets($config, $crypto, $this->createMock(ISecureRandom::class)))->find($token));
	}//end testAnUndecryptableSecretIsNoRecord()

	/**
	 * A trigger whose own stored secret no longer decrypts gets a new one on
	 * save, stored under the same address and handed back once.
	 *
	 * @return void
	 */
	public function testAnOwnUndecryptableSecretIsReplacedOnSave(): void {
		$token  = str_repeat('b', 32);
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn((string) json_encode(['flow' => 'flow-1', 'node' => 'hook', 'secret' => 'garbled']));
		$config->expects($this->once())->method('setValueString')
			->with('openregister', 'flow_hook_' . $token, (string) json_encode(['flow' => 'flow-1', 'node' => 'hook', 'secret' => 'sealed']), $this->anything(), true);
		$crypto = $this->createMock(ICrypto::class);
		$crypto->method('decrypt')->willThrowException(new RuntimeException('HMAC does not match'));
		$crypto->method('encrypt')->willReturn('sealed');
		$random = $this->createMock(ISecureRandom::class);
		$random->method('generate')->willReturn('new-secret');

		$flow = new Flow();
		$flow->setUuid('flow-1');
		$flow->setNodes([['id' => 'hook', 'type' => TriggerWebhookNode::TYPE, 'config' => ['token' => $token]]]);

		$issued = (new FlowWebhookSecrets($config, $crypto, $random))->provision($flow);

		$this->assertSame(['hook' => ['address' => FlowWebhookSecrets::address($token), 'secret' => 'new-secret']], $issued);
	}//end testAnOwnUndecryptableSecretIsReplacedOnSave()

	/**
	 * A rotation ask on a token another trigger holds issues nothing: that
	 * trigger's record stays its own.
	 *
	 * @return void
	 */
	public function testARotationAskNeverTakesOverAnotherTriggersRecord(): void {
		$token  = str_repeat('c', 32);
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn((string) json_encode(['flow' => 'flow-2', 'node' => 'hook', 'secret' => 'x']));
		$config->expects($this->never())->method('setValueString');

		$flow = new Flow();
		$flow->setUuid('flow-1');
		$flow->setNodes([['id' => 'hook', 'type' => TriggerWebhookNode::TYPE, 'config' => ['token' => $token]]]);

		$secrets = new FlowWebhookSecrets($config, $this->createMock(ICrypto::class), $this->createMock(ISecureRandom::class));

		$this->assertSame([], $secrets->provision($flow, ['hook']));
	}//end testARotationAskNeverTakesOverAnotherTriggersRecord()
}//end class
