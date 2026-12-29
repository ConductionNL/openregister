<?php

/**
 * Cleaning a stored tool-grant structure: malformed levels and entries are dropped,
 * and so is every level they leave empty.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Capability;

use OCA\OpenRegister\Service\Capability\ToolGrantCodec;
use OCA\OpenRegister\Service\Capability\ToolGrantSanitiser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ToolGrantSanitiser::class)]
#[UsesClass(ToolGrantCodec::class)]
final class ToolGrantSanitiserTest extends TestCase {

	/**
	 * A well-formed structure comes back as it went in.
	 *
	 * @return void
	 */
	public function testAWellFormedStructureIsKept(): void {
		$raw = [
			'pipelinq' => ['lead' => ['search' => ['pipelinq.lead.search'], 'get' => ['pipelinq.lead.get']]],
			'hermiq'   => ['file' => ['list' => ['hermiq.listFiles']]],
		];

		$this->assertSame($raw, (new ToolGrantSanitiser())->sanitise(raw: $raw));
	}//end testAWellFormedStructureIsKept()

	/**
	 * A single entry that is not in a list becomes a list of one.
	 *
	 * @return void
	 */
	public function testASingleEntryBecomesAListOfOne(): void {
		$clean = (new ToolGrantSanitiser())->sanitise(raw: ['hermiq' => ['file' => ['read' => 'hermiq.readFile']]]);

		$this->assertSame(['hermiq' => ['file' => ['read' => ['hermiq.readFile']]]], $clean);
	}//end testASingleEntryBecomesAListOfOne()

	/**
	 * Levels without a non-empty string key over an array are dropped, and so are
	 * the levels a dropped entry leaves empty.
	 *
	 * @return void
	 */
	public function testMalformedLevelsAndTheLevelsTheyEmptyAreDropped(): void {
		$raw = [
			''        => ['lead' => ['get' => ['x.lead.get']]],
			7         => ['lead' => ['get' => ['x.lead.get']]],
			'scalar'  => 'not a level',
			'emptied' => ['lead' => ['get' => ['', null, 42]]],
			'mixed'   => [
				''     => ['get' => ['mixed.get']],
				'lead' => [
					''     => ['mixed.blank'],
					'get'  => ['mixed.lead.get', ''],
					'none' => [],
				],
			],
		];

		$this->assertSame(['mixed' => ['lead' => ['get' => ['mixed.lead.get']]]], (new ToolGrantSanitiser())->sanitise(raw: $raw));
	}//end testMalformedLevelsAndTheLevelsTheyEmptyAreDropped()

	/**
	 * An object entry without an id is dropped; one with an id is kept (the codec may collapse it to its id).
	 *
	 * @return void
	 */
	public function testAnObjectEntryNeedsAnId(): void {
		$clean = (new ToolGrantSanitiser())->sanitise(
			raw: ['openregister' => ['flow' => ['run' => [['args' => ['flowId' => 'A']], ['id' => 'runFlow']]]]]
		);

		$this->assertCount(1, $clean['openregister']['flow']['run']);
		$kept = $clean['openregister']['flow']['run'][0];
		$this->assertSame('runFlow', (is_array($kept) === true ? $kept['id'] : $kept));
	}//end testAnObjectEntryNeedsAnId()
}//end class
