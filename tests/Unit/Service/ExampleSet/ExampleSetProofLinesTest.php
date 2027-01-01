<?php

/**
 * Characterisation tests for the lines ExampleSetInstaller's read-back writes and the
 * declared preference it installs.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Service\ExampleSet\ExampleSetDeclaredPreference;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetInstaller;
use OCA\OpenRegister\Service\ExampleSet\UserPreferenceKey;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The missing-object line, the whole-install verdict and the declared preference.
 */
class ExampleSetProofLinesTest extends TestCase {

	/**
	 * Call one private static helper of ExampleSetInstaller.
	 *
	 * @param string $method    The helper.
	 * @param array  $arguments Its named arguments.
	 *
	 * @return mixed What it returned.
	 */
	private static function call(string $method, array $arguments): mixed {
		$reflection = new ReflectionMethod(ExampleSetInstaller::class, $method);
		return $reflection->invokeArgs(null, $arguments);
	}//end call()

	/**
	 * An object that is not there is named; one whose read failed also names why.
	 *
	 * @return void
	 */
	public function testAMissingObjectNamesAFailedRead(): void {
		$this->assertSame('r s case-1', self::call('missingObject', ['label' => 'r s case-1', 'error' => '']));
		$this->assertSame(
			'r s case-1 (the read failed: boom)',
			self::call('missingObject', ['label' => 'r s case-1', 'error' => 'boom'])
		);
	}//end testAMissingObjectNamesAFailedRead()

	/**
	 * Only a report with nothing dropped, missing, lost or refused is whole.
	 *
	 * @return void
	 */
	public function testOnlyAnEmptyReportIsWhole(): void {
		$clean = ['dropped' => [], 'missing' => [], 'lost' => []];

		$this->assertTrue(self::call('nothingWentWrong', ['report' => $clean]));
		$this->assertTrue(self::call('nothingWentWrong', ['report' => $clean + ['refusedFiles' => []]]));
		foreach (['dropped', 'missing', 'lost', 'refusedFiles'] as $part) {
			$this->assertFalse(self::call('nothingWentWrong', ['report' => array_merge($clean, [$part => ['x']])]), $part);
		}
	}//end testOnlyAnEmptyReportIsWhole()

	/**
	 * A declared preference is recorded as app/uid/key and resolves only without gaps.
	 *
	 * @return void
	 */
	public function testADeclaredPreferenceNamesItsRecordKey(): void {
		$key = new UserPreferenceKey(entry: ['user' => 'alice', 'app' => 'deck', 'key' => 'theme']);

		$resolved = new ExampleSetDeclaredPreference(key: $key, value: 'dark', gaps: []);
		$this->assertSame('deck/alice/theme', $resolved->name());
		$this->assertTrue($resolved->resolved());

		$open = new ExampleSetDeclaredPreference(key: $key, value: '', gaps: ['{{ view }}']);
		$this->assertFalse($open->resolved());
	}//end testADeclaredPreferenceNamesItsRecordKey()
}//end class
