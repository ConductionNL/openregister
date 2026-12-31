<?php

/**
 * ExampleSetLetGo tests
 *
 * @category Tests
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

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\ExampleSet\ExampleSetLetGo;
use OCA\OpenRegister\Service\ExampleSet\RecordLedger;
use PHPUnit\Framework\TestCase;

/**
 * Letting go of what an example set held but no longer declares.
 */
final class ExampleSetLetGoTest extends TestCase {

	/**
	 * An entry the set's fragment no longer declares leaves the record and is reported.
	 *
	 * @return void
	 */
	public function testAnUndeclaredEntryIsLetGoAndReported(): void {
		$report = [];
		$record = ['schemas' => ['myapp/kept' => 1, 'myapp/gone' => 2]];
		$ledger = new RecordLedger($report, $record);

		$letGo = (new ExampleSetLetGo())->undeclared(
			['app' => 'myapp', 'schemas' => [['key' => 'kept']]],
			'schemas',
			'schema',
			$ledger
		);

		$this->assertTrue($letGo);
		$this->assertSame(['schemas' => ['myapp/kept' => 1]], $record);
		$this->assertSame(['left' => ['schema myapp/gone: the set no longer declares it']], $report);
	}//end testAnUndeclaredEntryIsLetGoAndReported()

	/**
	 * Another app's entries and sub-entries (with a #) are not this set's to let go.
	 *
	 * @return void
	 */
	public function testOtherAppsEntriesAndSubEntriesStay(): void {
		$report = [];
		$record = ['schemas' => ['other/thing' => 1, 'myapp/kept#field' => 2, 'myapp/kept' => 3]];
		$ledger = new RecordLedger($report, $record);

		$letGo = (new ExampleSetLetGo())->undeclared(
			['app' => 'myapp', 'schemas' => [['key' => 'kept']]],
			'schemas',
			'schema',
			$ledger
		);

		$this->assertFalse($letGo);
		$this->assertSame(['schemas' => ['other/thing' => 1, 'myapp/kept#field' => 2, 'myapp/kept' => 3]], $record);
		$this->assertSame([], $report);
	}//end testOtherAppsEntriesAndSubEntriesStay()

	/**
	 * A fragment that declares nothing for the part lets go of everything the set held there.
	 *
	 * @return void
	 */
	public function testAFragmentWithoutThePartLetsGoOfAllItsEntries(): void {
		$report = ['left' => ['register myapp/old: the set no longer declares it']];
		$record = ['registers' => ['myapp/a' => 1, 'myapp/b' => 2]];
		$ledger = new RecordLedger($report, $record);

		$this->assertTrue((new ExampleSetLetGo())->undeclared(['app' => 'myapp'], 'registers', 'register', $ledger));

		$this->assertSame(['registers' => []], $record);
		$this->assertSame(
			[
				'register myapp/old: the set no longer declares it',
				'register myapp/a: the set no longer declares it',
				'register myapp/b: the set no longer declares it',
			],
			$report['left']
		);
	}//end testAFragmentWithoutThePartLetsGoOfAllItsEntries()
}//end class
