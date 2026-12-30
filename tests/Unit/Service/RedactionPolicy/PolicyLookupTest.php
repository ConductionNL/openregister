<?php

/**
 * PolicyLookup: the term lists and the request one detection run matches against.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\RedactionPolicy
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\RedactionPolicy;

use OCA\OpenRegister\Service\RedactionPolicy\PolicyIndex;
use OCA\OpenRegister\Service\RedactionPolicy\PolicyLookup;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins what a PolicyLookup carries.
 */
#[CoversClass(PolicyLookup::class)]
#[UsesClass(PolicyIndex::class)]
class PolicyLookupTest extends TestCase {

	/**
	 * The lookup keeps the very index and the request it was given.
	 *
	 * @return void
	 */
	public function testCarriesTheIndexAndTheRequest(): void {
		$index = new PolicyIndex([]);

		$lookup = new PolicyLookup(index: $index, requestRef: 'woo-2026-17');

		$this->assertSame($index, $lookup->index);
		$this->assertSame('woo-2026-17', $lookup->requestRef);
	}//end testCarriesTheIndexAndTheRequest()

	/**
	 * A call without a request carries null.
	 *
	 * @return void
	 */
	public function testARequestIsOptional(): void {
		$this->assertNull((new PolicyLookup(index: new PolicyIndex([]), requestRef: null))->requestRef);
	}//end testARequestIsOptional()
}//end class
