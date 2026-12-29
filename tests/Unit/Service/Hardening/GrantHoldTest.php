<?php

/**
 * A grant over the administered share waits for a second administrator.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Hardening;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Hardening\GrantHold;
use OCA\OpenRegister\Service\Hardening\GrantShare;
use OCA\OpenRegister\Service\Hardening\HardeningAuditWriter;
use OCA\OpenRegister\Service\Hardening\HardeningFact;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

/**
 * The hold, its threshold, and who may settle it.
 */
class GrantHoldTest extends TestCase {

	/**
	 * The stored app configuration.
	 *
	 * @var array<string, string>
	 */
	private array $config = [];

	/**
	 * The facts written to the trail.
	 *
	 * @var array<int, HardeningFact>
	 */
	private array $facts = [];

	/**
	 * A hold over an in-memory configuration and a fixed share.
	 *
	 * @param float $share The share every target reaches.
	 *
	 * @return GrantHold The hold.
	 */
	private function hold(float $share): GrantHold {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($this->config[$key] ?? $default)
		);
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->config[$key] = $value;
				return true;
			}
		);

		$measure = $this->createMock(GrantShare::class);
		$measure->method('ofSchema')->willReturn($share);
		$measure->method('ofRegister')->willReturn($share);

		$audit = $this->createMock(HardeningAuditWriter::class);
		$audit->method('accepted')->willReturnCallback(
			function (HardeningFact $change): void {
				$this->facts[] = $change;
			}
		);

		return new GrantHold(appConfig: $appConfig, share: $measure, audit: $audit);
	}//end hold()

	/**
	 * A schema whose `read` rule names one group.
	 *
	 * @return Schema The schema.
	 */
	private function schema(): Schema {
		$schema = new Schema();
		$schema->setId(7);
		$schema->setTitle('Medewerkers');
		$schema->setAuthorization(['read' => ['afdeling-a'], 'manage' => ['beheer']]);

		return $schema;
	}//end schema()

	/**
	 * The spec's scenario: ten per cent threshold, a grant covering forty is held and recorded.
	 *
	 * @return void
	 */
	public function testAGrantOverTheThresholdIsHeldAndRecorded(): void {
		$this->config[GrantHold::THRESHOLD_KEY] = '10';
		$held = $this->hold(share: 40.0)->hold(
			target: $this->schema(),
			document: ['authorization' => ['read' => ['afdeling-a', 'iedereen'], 'manage' => ['beheer']]],
			requestedBy: 'anna'
		);

		$this->assertNotNull($held);
		$this->assertSame('schema', $held['kind']);
		$this->assertSame(7, $held['targetId']);
		$this->assertSame(['read'], $held['actions']);
		$this->assertSame(40.0, $held['share']);
		$this->assertSame('anna', $held['requestedBy']);
		$this->assertArrayHasKey($held['id'], json_decode($this->config[GrantHold::HELD_KEY], true));
		$this->assertSame('grant.held', $this->facts[0]->fact);
	}//end testAGrantOverTheThresholdIsHeldAndRecorded()

	/**
	 * Unset threshold: nothing is held, so no register changes behaviour.
	 *
	 * @return void
	 */
	public function testWithoutAThresholdNothingIsHeld(): void {
		$held = $this->hold(share: 100.0)->hold(
			target: $this->schema(),
			document: ['authorization' => ['read' => ['afdeling-a', 'iedereen']]],
			requestedBy: 'anna'
		);

		$this->assertNull($held);
		$this->assertSame([], $this->facts);
	}//end testWithoutAThresholdNothingIsHeld()

	/**
	 * A grant at or under the threshold, or an edit that adds nothing, goes on.
	 *
	 * @return void
	 */
	public function testASmallGrantOrARemovalGoesOn(): void {
		$this->config[GrantHold::THRESHOLD_KEY] = '10';

		$this->assertNull(
			$this->hold(share: 10.0)->hold(target: $this->schema(), document: ['authorization' => ['read' => ['afdeling-a', 'iedereen']]], requestedBy: 'anna')
		);
		$this->assertNull(
			$this->hold(share: 90.0)->hold(target: $this->schema(), document: ['authorization' => ['read' => []]], requestedBy: 'anna')
		);
		$this->assertNull(
			$this->hold(share: 90.0)->hold(target: $this->schema(), document: ['title' => 'Nieuw'], requestedBy: 'anna')
		);
	}//end testASmallGrantOrARemovalGoesOn()

	/**
	 * A register grant is measured on the register.
	 *
	 * @return void
	 */
	public function testARegisterGrantIsHeld(): void {
		$this->config[GrantHold::THRESHOLD_KEY] = '50';
		$register = new Register();
		$register->setId(3);
		$register->setTitle('Personeel');

		$held = $this->hold(share: 100.0)->hold(target: $register, document: ['authorization' => ['read' => ['iedereen']]], requestedBy: 'anna');

		$this->assertSame('register', $held['kind']);
		$this->assertSame(3, $held['targetId']);
	}//end testARegisterGrantIsHeld()

	/**
	 * A different administrator confirms or rejects; the author cannot settle their own grant.
	 *
	 * @return void
	 */
	public function testOnlyASecondAdministratorSettlesTheGrant(): void {
		$this->config[GrantHold::THRESHOLD_KEY] = '10';
		$hold  = $this->hold(share: 40.0);
		$first = $hold->hold(target: $this->schema(), document: ['authorization' => ['read' => ['iedereen']]], requestedBy: 'anna');

		try {
			$hold->confirm(id: $first['id'], confirmedBy: 'anna');
			$this->fail('The author confirmed their own grant.');
		} catch (InvalidArgumentException $refused) {
			$this->assertArrayHasKey($first['id'], $hold->all());
		}

		$confirmed = $hold->confirm(id: $first['id'], confirmedBy: 'bert');
		$this->assertSame(['read' => ['iedereen']], $confirmed['authorization']);
		$this->assertSame([], $hold->all());
		$this->assertNull($hold->confirm(id: $first['id'], confirmedBy: 'bert'));

		$second = $hold->hold(target: $this->schema(), document: ['authorization' => ['read' => ['iedereen']]], requestedBy: 'anna');
		$this->assertNotNull($hold->reject(id: $second['id'], rejectedBy: 'bert'));
		$this->assertSame([], $hold->all());

		$this->assertSame(
			['grant.held', 'grant.confirmed', 'grant.held', 'grant.rejected'],
			array_map(static fn (HardeningFact $fact): string => $fact->fact, $this->facts)
		);
	}//end testOnlyASecondAdministratorSettlesTheGrant()
	/**
	 * A held grant carries its fields in a fixed order, and the audit fact names the authorization before.
	 *
	 * @return void
	 */
	public function testAHeldGrantKeepsItsFieldOrderAndTheAuthorizationBefore(): void {
		$this->config[GrantHold::THRESHOLD_KEY] = '10';
		$held = $this->hold(share: 40.0)->hold(
			target: $this->schema(),
			document: ['authorization' => ['read' => ['afdeling-a', 'iedereen']]],
			requestedBy: 'anna'
		);

		$this->assertSame(
			['id', 'kind', 'targetId', 'name', 'authorization', 'actions', 'share', 'threshold', 'requestedBy', 'requestedAt'],
			array_keys($held)
		);
		$this->assertSame('Medewerkers', $held['name']);
		$this->assertSame(['read' => ['afdeling-a', 'iedereen']], $held['authorization']);
		$this->assertSame(10.0, $held['threshold']);
		$this->assertSame(['read' => ['afdeling-a'], 'manage' => ['beheer']], $this->facts[0]->before);
		$this->assertSame($held, $this->facts[0]->after);
	}//end testAHeldGrantKeepsItsFieldOrderAndTheAuthorizationBefore()

	/**
	 * An edit without an authorization key is never held, whatever the share.
	 *
	 * @return void
	 */
	public function testAnEditWithoutAnAuthorizationIsNotHeld(): void {
		$this->config[GrantHold::THRESHOLD_KEY] = '10';

		$this->assertNull($this->hold(share: 100.0)->hold(target: $this->schema(), document: ['title' => 'x'], requestedBy: 'anna'));
		$this->assertSame([], $this->facts);
	}//end testAnEditWithoutAnAuthorizationIsNotHeld()

	/**
	 * A held grant whose generated id is all digits is still found, confirmed and removed.
	 *
	 * @return void
	 */
	public function testAHeldGrantWhoseIdIsAllDigitsIsFoundAgain(): void {
		$id = '1779701412537499';
		$this->config[GrantHold::HELD_KEY] = (string) json_encode(
			(object) [
				$id => [
					'id'            => $id,
					'kind'          => 'schema',
					'targetId'      => 7,
					'name'          => 'Medewerkers',
					'authorization' => ['read' => ['iedereen']],
					'requestedBy'   => 'anna',
				],
			]
		);
		$hold = $this->hold(share: 40.0);

		$this->assertArrayHasKey($id, $hold->all());
		$confirmed = $hold->confirm(id: $id, confirmedBy: 'bert');
		$this->assertSame(['read' => ['iedereen']], $confirmed['authorization']);
		$this->assertSame([], $hold->all());
	}//end testAHeldGrantWhoseIdIsAllDigitsIsFoundAgain()
}//end class
