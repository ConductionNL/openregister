<?php

/**
 * Tests for the repair step that decodes stored tool grant constraint values.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Repair;

use OCA\OpenRegister\Repair\DecodeStoredGrantArgs;
use OCA\OpenRegister\Service\Capability\ToolGrantCodec;
use OCA\OpenRegister\Service\Capability\ToolGrantSet;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * A value stored with a percent sequence keeps the meaning the operator wrote; nothing to repair changes nothing.
 */
class DecodeStoredGrantArgsTest extends TestCase {

	/**
	 * A stored `a%26b` becomes `a&b`, and renders back to the grant string the operator wrote.
	 *
	 * @return void
	 */
	public function testAStoredValueWithAPercentSequenceKeepsItsMeaning(): void {
		$stored = ['pipelinq' => ['lead' => ['search' => [['id' => 'pipelinq.lead.search', 'args' => ['subject' => 'a%26b']]]]]];

		$decoded = DecodeStoredGrantArgs::decoded(tools: $stored);

		$entry = $decoded['pipelinq']['lead']['search'][0];
		$this->assertSame('a&b', $entry['args']['subject']);
		$this->assertSame('pipelinq.lead.search?subject=a%26b', ToolGrantCodec::grantStringFor(entry: $entry));
		$this->assertNotNull(ToolGrantSet::fromStored(stored: $decoded));
	}//end testAStoredValueWithAPercentSequenceKeepsItsMeaning()

	/**
	 * Keys and every member of a value set are decoded; a lone percent sign and a non-string value stay as they are.
	 *
	 * @return void
	 */
	public function testKeysSetMembersAndLonePercentSigns(): void {
		$stored = ['app' => ['s' => ['a' => [
			'plain.id',
			['id' => 'app.s.a', 'args' => ['k%3Dy' => ['x%2Cy', 'z'], 'rate' => '50%', 'limit' => 5]],
		]]]];

		$decoded = DecodeStoredGrantArgs::decoded(tools: $stored);

		$this->assertSame('plain.id', $decoded['app']['s']['a'][0]);
		$this->assertSame(['k=y' => ['x,y', 'z'], 'rate' => '50%', 'limit' => 5], $decoded['app']['s']['a'][1]['args']);
	}//end testKeysSetMembersAndLonePercentSigns()

	/**
	 * Nothing with a percent sequence, and a legacy list of grant strings, come back unchanged.
	 *
	 * @return void
	 */
	public function testNothingToRepairChangesNothing(): void {
		$structured = ['app' => ['s' => ['a' => [['id' => 'app.s.a', 'args' => ['subject' => 'plain']], 'app.s.b']]]];
		$legacy     = ['app.s.a?subject=a%26b', 'app.s.b'];

		$this->assertSame($structured, DecodeStoredGrantArgs::decoded(tools: $structured));
		$this->assertSame($legacy, DecodeStoredGrantArgs::decoded(tools: $legacy));
		$this->assertSame([], DecodeStoredGrantArgs::decoded(tools: []));
	}//end testNothingToRepairChangesNothing()

	/**
	 * A step that already ran reads nothing from the database and writes no flag.
	 *
	 * @return void
	 */
	public function testAStepThatAlreadyRanDoesNothing(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->never())->method('getQueryBuilder');
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->with('openregister', DecodeStoredGrantArgs::DONE_FLAG, '')->willReturn('yes');
		$config->expects($this->never())->method('setValueString');
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with($this->stringContains('already decoded'));

		(new DecodeStoredGrantArgs($db, $config))->run($output);
	}//end testAStepThatAlreadyRanDoesNothing()

	/**
	 * A database without the agents table leaves the flag unset, so a later upgrade tries again.
	 *
	 * @return void
	 */
	public function testAMissingTableLeavesTheFlagUnset(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willThrowException(new \RuntimeException('no such table'));
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('');
		$config->expects($this->never())->method('setValueString');
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with($this->stringContains('not decoded'));

		(new DecodeStoredGrantArgs($db, $config))->run($output);
	}//end testAMissingTableLeavesTheFlagUnset()
}//end class
