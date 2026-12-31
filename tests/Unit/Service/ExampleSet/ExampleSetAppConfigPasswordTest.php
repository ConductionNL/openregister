<?php

/**
 * Tests for `{{set:password}}` in app config values: the run password reaches only app config, a check stands in
 * for it, an install without one cannot resolve it, and the record keeps a fingerprint, never the value.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use DateTimeImmutable;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetAppConfig;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetConfigKey;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetConfigValue;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetInstallRequest;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetSecretFollow;
use OCP\IAppConfig;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/example-sets/spec.md#requirement-an-app-config-value-may-name-the-run-password
 */
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAppConfig::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetConfigValue::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetInstallRequest::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetSecretFollow::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetConfigStore::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetConfigKey::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class ExampleSetAppConfigPasswordTest extends TestCase {

	/**
	 * Nextcloud's app config.
	 *
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig&MockObject $config;

	/**
	 * Class under test.
	 *
	 * @var ExampleSetAppConfig
	 */
	private ExampleSetAppConfig $appConfig;

	/**
	 * Build the writer over mocked config.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->config    = $this->createMock(IAppConfig::class);
		$this->appConfig = new ExampleSetAppConfig(appConfig: $this->config, random: $this->createMock(ISecureRandom::class));
	}

	/**
	 * The address thematiq/login_copy.
	 *
	 * @return ExampleSetConfigKey
	 */
	private function at(): ExampleSetConfigKey {
		return new ExampleSetConfigKey(app: 'thematiq', key: 'login_copy');
	}

	/**
	 * A secret record entry for thematiq/login_copy, written as 'Password: demo123'.
	 *
	 * @return array<string, mixed>
	 */
	private function secretEntry(): array {
		return [
			'app'         => 'thematiq',
			'key'         => 'login_copy',
			'had'         => true,
			'old'         => 'Welcome',
			'new'         => '',
			'generated'   => false,
			'type'        => 'string',
			'secret'      => true,
			'fingerprint' => hash('sha256', 'Password: demo123'),
		];
	}

	/**
	 * A declared value that quotes the run password is secret; a generated or floor entry keeps its own kind.
	 *
	 * @return void
	 */
	public function testAValueQuotingThePasswordIsSecret(): void {
		$this->assertSame(ExampleSetConfigValue::KIND_SECRET, ExampleSetConfigValue::kindOf(entry: ['value' => 'Password: {{ set:password }}']));
		$this->assertSame(ExampleSetConfigValue::KIND_EXACT, ExampleSetConfigValue::kindOf(entry: ['value' => 'Password: {{instance:name}}']));
		$this->assertSame(ExampleSetConfigValue::KIND_GENERATED, ExampleSetConfigValue::kindOf(entry: ['value' => '{{set:password}}', 'generate' => true]));
	}

	/**
	 * A check stands in for a missing run password; an install hands over the one it has, or none.
	 *
	 * @return void
	 */
	public function testACheckStandsInForThePassword(): void {
		$today = new DateTimeImmutable('2026-12-23');

		$check = new ExampleSetInstallRequest(plan: [], adopt: [], password: ExampleSetInstallRequest::CHECK_PASSWORD, today: $today);
		$this->assertSame(['password' => ExampleSetInstallRequest::CHECK_PASSWORD], $check->setValues());

		$install = new ExampleSetInstallRequest(plan: [], adopt: [], password: 'demo123', today: $today);
		$this->assertSame(['password' => 'demo123'], $install->setValues());

		$bare = new ExampleSetInstallRequest(plan: [], adopt: [], password: '', today: $today);
		$this->assertSame(['password' => ''], $bare->setValues());
	}

	/**
	 * A secret value is written as declared and recorded only by its fingerprint, with the old value kept.
	 *
	 * @return void
	 */
	public function testASecretValueIsRecordedByFingerprint(): void {
		$this->config->method('hasKey')->willReturn(true);
		$this->config->method('getValueString')->willReturn('Welcome');
		$this->config->expects($this->once())->method('setValueString')->with('thematiq', 'login_copy', 'Password: demo123')->willReturn(true);

		$result = $this->appConfig->apply(
			target: new ExampleSetConfigValue(at: $this->at(), value: 'Password: demo123', kind: ExampleSetConfigValue::KIND_SECRET)
		);

		$this->assertSame(['error' => '', 'entry' => $this->secretEntry()], $result);
		$this->assertStringNotContainsString('demo123', (string) json_encode($result));
	}

	/**
	 * A secret entry is lost only when the stored value no longer matches its fingerprint.
	 *
	 * @return void
	 */
	public function testASecretEntryIsLostWhenItsFingerprintNoLongerMatches(): void {
		$this->config->method('getValueString')->willReturnOnConsecutiveCalls('Password: demo123', 'Changed by an admin');

		$this->assertFalse($this->appConfig->lost(entry: $this->secretEntry()));
		$this->assertTrue($this->appConfig->lost(entry: $this->secretEntry()));
	}

	/**
	 * Remove puts the old value back when the key still holds the written one, and leaves a changed one alone.
	 *
	 * @return void
	 */
	public function testRemoveRestoresTheOldValueUnlessChanged(): void {
		$this->config->method('hasKey')->willReturn(true);
		$this->config->method('getValueString')->willReturnOnConsecutiveCalls('Password: demo123', 'Changed by an admin');
		$this->config->expects($this->once())->method('setValueString')->with('thematiq', 'login_copy', 'Welcome')->willReturn(true);

		$this->assertSame('restored', $this->appConfig->revert(entry: $this->secretEntry()));
		$this->assertSame('left', $this->appConfig->revert(entry: $this->secretEntry()));
	}
	/**
	 * A changed run password rewrites a recorded secret entry that still holds what the set wrote.
	 *
	 * @return void
	 */
	public function testAChangedPasswordRewritesTheRecordedSecretEntry(): void {
		$this->config->method('getValueString')->willReturn('Password: demo123');
		$this->config->expects($this->once())->method('setValueString')->with('thematiq', 'login_copy', 'Password: other456')->willReturn(true);

		$result = (new ExampleSetSecretFollow(store: $this->appConfig->store))->follow(
			entry: $this->secretEntry(),
			target: new ExampleSetConfigValue(at: $this->at(), value: 'Password: other456', kind: ExampleSetConfigValue::KIND_SECRET)
		);

		$this->assertTrue($result['written']);
		$this->assertSame(hash('sha256', 'Password: other456'), $result['entry']['fingerprint']);
		$this->assertSame('Welcome', $result['entry']['old']);
		$this->assertStringNotContainsString('other456', (string) json_encode($result));
	}

	/**
	 * The same password, or a key an administrator changed, is left alone.
	 *
	 * @return void
	 */
	public function testTheSamePasswordOrAnAdminChangeIsNotRewritten(): void {
		$this->config->method('getValueString')->willReturn('Changed by an admin');
		$this->config->expects($this->never())->method('setValueString');

		$same = (new ExampleSetSecretFollow(store: $this->appConfig->store))->follow(
			entry: $this->secretEntry(),
			target: new ExampleSetConfigValue(at: $this->at(), value: 'Password: demo123', kind: ExampleSetConfigValue::KIND_SECRET)
		);
		$changed = (new ExampleSetSecretFollow(store: $this->appConfig->store))->follow(
			entry: $this->secretEntry(),
			target: new ExampleSetConfigValue(at: $this->at(), value: 'Password: other456', kind: ExampleSetConfigValue::KIND_SECRET)
		);

		$this->assertSame(['entry' => null, 'written' => false], $same);
		$this->assertSame(['entry' => null, 'written' => false], $changed);
	}
}
