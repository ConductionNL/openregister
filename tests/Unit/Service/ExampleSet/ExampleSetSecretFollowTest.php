<?php

/**
 * A recorded secret app config entry follows the run password only while nobody changed the key.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Service\ExampleSet\ExampleSetConfigKey;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetConfigStore;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetConfigValue;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetSecretFollow;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @spec openspec/specs/example-sets/spec.md#requirement-an-app-config-value-may-name-the-run-password
 */
#[CoversClass(ExampleSetSecretFollow::class)]
class ExampleSetSecretFollowTest extends TestCase {

	/**
	 * The app config behind the store.
	 *
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig $appConfig;

	/**
	 * The unit under test.
	 *
	 * @var ExampleSetSecretFollow
	 */
	private ExampleSetSecretFollow $follow;

	/**
	 * Build the unit over a store on a mocked app config.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$this->follow    = new ExampleSetSecretFollow(store: new ExampleSetConfigStore(appConfig: $this->appConfig));
	}//end setUp()

	/**
	 * A target for the key, holding this run's password.
	 *
	 * @param string $value The value of this run.
	 * @param string $kind  The kind of the target.
	 *
	 * @return ExampleSetConfigValue
	 */
	private function target(string $value, string $kind=ExampleSetConfigValue::KIND_SECRET): ExampleSetConfigValue {
		return new ExampleSetConfigValue(at: new ExampleSetConfigKey(app: 'demo', key: 'token'), value: $value, kind: $kind);
	}//end target()

	/**
	 * A key still holding what the set wrote is rewritten and its fingerprint follows the new password.
	 *
	 * @return void
	 */
	public function testAKeyNobodyChangedFollowsTheNewPassword(): void {
		$this->appConfig->method('getValueString')->willReturn('old-pass');
		$this->appConfig->expects($this->once())->method('setValueString')->with('demo', 'token', 'new-pass');

		$result = $this->follow->follow(entry: ['secret' => true, 'fingerprint' => hash('sha256', 'old-pass'), 'x' => 1], target: $this->target(value: 'new-pass'));

		self::assertTrue(condition: $result['written']);
		self::assertSame(expected: ['secret' => true, 'fingerprint' => hash('sha256', 'new-pass'), 'x' => 1], actual: $result['entry']);
	}//end testAKeyNobodyChangedFollowsTheNewPassword()

	/**
	 * A key someone changed since the set wrote it is left alone.
	 *
	 * @return void
	 */
	public function testAKeyChangedByHandIsLeftAlone(): void {
		$this->appConfig->method('getValueString')->willReturn('edited-by-admin');
		$this->appConfig->expects($this->never())->method('setValueString');

		$result = $this->follow->follow(entry: ['secret' => true, 'fingerprint' => hash('sha256', 'old-pass')], target: $this->target(value: 'new-pass'));

		self::assertSame(expected: ['entry' => null, 'written' => false], actual: $result);
	}//end testAKeyChangedByHandIsLeftAlone()

	/**
	 * When the password did not change nothing is written.
	 *
	 * @return void
	 */
	public function testAnUnchangedPasswordWritesNothing(): void {
		$this->appConfig->method('getValueString')->willReturn('same-pass');
		$this->appConfig->expects($this->never())->method('setValueString');

		$result = $this->follow->follow(entry: ['secret' => true, 'fingerprint' => hash('sha256', 'same-pass')], target: $this->target(value: 'same-pass'));

		self::assertFalse(condition: $result['written']);
	}//end testAnUnchangedPasswordWritesNothing()

	/**
	 * An entry or a target that is not a secret is never followed.
	 *
	 * @return void
	 */
	public function testANonSecretEntryOrTargetIsNeverFollowed(): void {
		$this->appConfig->expects($this->never())->method('setValueString');

		$entryNotSecret  = $this->follow->follow(entry: ['secret' => false, 'fingerprint' => 'x'], target: $this->target(value: 'new-pass'));
		$targetNotSecret = $this->follow->follow(entry: ['secret' => true, 'fingerprint' => 'x'], target: $this->target(value: 'new-pass', kind: ExampleSetConfigValue::KIND_EXACT));

		self::assertSame(expected: ['entry' => null, 'written' => false], actual: $entryNotSecret);
		self::assertSame(expected: ['entry' => null, 'written' => false], actual: $targetNotSecret);
	}//end testANonSecretEntryOrTargetIsNeverFollowed()

	/**
	 * A write that fails is reported as not written, with no updated entry.
	 *
	 * @return void
	 */
	public function testAFailedWriteReportsNothingWritten(): void {
		$this->appConfig->method('getValueString')->willReturn('old-pass');
		$this->appConfig->method('setValueString')->willThrowException(new RuntimeException(message: 'locked'));

		$result = $this->follow->follow(entry: ['secret' => true, 'fingerprint' => hash('sha256', 'old-pass')], target: $this->target(value: 'new-pass'));

		self::assertSame(expected: ['entry' => null, 'written' => false], actual: $result);
	}//end testAFailedWriteReportsNothingWritten()
}//end class
