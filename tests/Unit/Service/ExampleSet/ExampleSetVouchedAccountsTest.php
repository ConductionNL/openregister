<?php

/**
 * The accounts an example set vouches for: the users its install record
 * created, and the existing accounts it was told to adopt.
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
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\ExampleSet\ExampleSetVouchedAccounts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * ExampleSetVouchedAccounts::vouchFor.
 */
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetVouchedAccounts::class)]
class ExampleSetVouchedAccountsTest extends TestCase {

	public function testAUserTheRecordCreatedIsVouchedFor(): void {
		$accounts = new ExampleSetVouchedAccounts(['users' => ['anna' => ['created' => true]]], []);

		$this->assertTrue($accounts->vouchFor('anna'));
		$this->assertFalse($accounts->vouchFor('bert'));
	}//end testAUserTheRecordCreatedIsVouchedFor()

	public function testAnAdoptedAccountIsVouchedFor(): void {
		$accounts = new ExampleSetVouchedAccounts([], ['admin', 'bert']);

		$this->assertTrue($accounts->vouchFor('bert'));
		$this->assertFalse($accounts->vouchFor('anna'));
	}//end testAnAdoptedAccountIsVouchedFor()

	public function testAdoptionMatchesTheUidExactly(): void {
		$accounts = new ExampleSetVouchedAccounts([], ['0', 'Bert']);

		$this->assertFalse($accounts->vouchFor('bert'));
		$this->assertFalse($accounts->vouchFor(''));
		$this->assertTrue($accounts->vouchFor('0'));
		$this->assertFalse((new ExampleSetVouchedAccounts([], [7]))->vouchFor('7'));
	}//end testAdoptionMatchesTheUidExactly()

	public function testARecordUserWithANullEntryIsNotVouchedFor(): void {
		$accounts = new ExampleSetVouchedAccounts(['users' => ['anna' => null]], []);

		$this->assertFalse($accounts->vouchFor('anna'));
	}//end testARecordUserWithANullEntryIsNotVouchedFor()

	public function testWithoutUsersOrAdoptionsNobodyIsVouchedFor(): void {
		$accounts = new ExampleSetVouchedAccounts(['groups' => ['anna' => []]], []);

		$this->assertFalse($accounts->vouchFor('anna'));
	}//end testWithoutUsersOrAdoptionsNobodyIsVouchedFor()
}//end class
