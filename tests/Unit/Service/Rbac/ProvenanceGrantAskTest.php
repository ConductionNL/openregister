<?php

/**
 * What the provenance resolver asks of each level.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Service\Rbac\ProvenanceGrantAsk;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The ask carries the verb, the roles carrying it and the held slots as given.
 */
#[CoversClass(ProvenanceGrantAsk::class)]
class ProvenanceGrantAskTest extends TestCase {

	/**
	 * The values come back as given.
	 *
	 * @return void
	 */
	public function testItCarriesWhatItIsGiven(): void {
		$ask = new ProvenanceGrantAsk(action: 'update', carrying: ['editor', 7], heldSlots: ['behandelaar']);

		$this->assertSame(['update', ['editor', 7], ['behandelaar']], [$ask->action, $ask->carrying, $ask->heldSlots]);
	}//end testItCarriesWhatItIsGiven()

	/**
	 * Without held slots the caller holds none.
	 *
	 * @return void
	 */
	public function testNoSlotsByDefault(): void {
		$this->assertSame([], (new ProvenanceGrantAsk(action: 'read', carrying: []))->heldSlots);
	}//end testNoSlotsByDefault()
}//end class
