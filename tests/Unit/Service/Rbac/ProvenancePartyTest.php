<?php

/**
 * OpenRegister provenance party unit test
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Service\Rbac\ProvenanceOptions;
use OCA\OpenRegister\Service\Rbac\ProvenanceParty;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The party roles and relationships travel in one value and are read off the options as before.
 */
#[CoversClass(ProvenanceParty::class)]
#[CoversClass(ProvenanceOptions::class)]
final class ProvenancePartyTest extends TestCase {

	/**
	 * Without a party the options hold no slots and no relationships.
	 *
	 * @return void
	 */
	public function testWithoutAPartyTheOptionsHoldNoSlotsAndNoRelationships(): void {
		$options = new ProvenanceOptions(blocks: ['schema' => null]);

		$this->assertSame(expected: [], actual: $options->heldSlots);
		$this->assertSame(expected: [], actual: $options->relationships);
		$this->assertTrue(condition: $options->enforced);
	}//end testWithoutAPartyTheOptionsHoldNoSlotsAndNoRelationships()

	/**
	 * The options expose the party's slots and relationships as their own fields.
	 *
	 * @return void
	 */
	public function testTheOptionsExposeThePartyAsTheirOwnFields(): void {
		$relationships = ['read' => ['role' => 'guardian']];
		$options       = new ProvenanceOptions(
			blocks: ['object' => null],
			denials: ['read' => null],
			enforced: false,
			party: new ProvenanceParty(heldSlots: ['behandelaar'], relationships: $relationships)
		);

		$this->assertSame(expected: ['behandelaar'], actual: $options->heldSlots);
		$this->assertSame(expected: $relationships, actual: $options->relationships);
		$this->assertSame(expected: ['object' => null], actual: $options->blocks);
		$this->assertSame(expected: ['read' => null], actual: $options->denials);
		$this->assertFalse(condition: $options->enforced);
	}//end testTheOptionsExposeThePartyAsTheirOwnFields()
}//end class
