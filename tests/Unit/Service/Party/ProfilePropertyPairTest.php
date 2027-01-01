<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Party;

use OCA\OpenRegister\Service\Party\ProfilePropertyPair;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The profile's and the schema's definition, side by side.
 *
 * @spec openspec/specs/party-model/spec.md#requirement-a-party-schema-may-declare-a-shipped-profile
 */
#[CoversClass(\OCA\OpenRegister\Service\Party\ProfilePropertyPair::class)]
class ProfilePropertyPairTest extends TestCase {

	/**
	 * The expected type is the profile's `type`, or null when it names none.
	 *
	 * @return void
	 */
	public function testExpectedTypeIsTheProfilesType(): void {
		$this->assertSame(expected: 'object', actual: (new ProfilePropertyPair(expected: ['type' => 'object'], declared: ['type' => 'string']))->expectedType());
		$this->assertNull(actual: (new ProfilePropertyPair(expected: [], declared: ['type' => 'string']))->expectedType());
	}

	/**
	 * Below a key, both sides descend; a schema without the key gives an empty side.
	 *
	 * @return void
	 */
	public function testBelowDescendsBothSides(): void {
		$pair = new ProfilePropertyPair(
			expected: ['type' => 'array', 'items' => ['type' => 'string']],
			declared: ['type' => 'array', 'items' => ['type' => 'integer']]
		);

		$below = $pair->below(key: 'items');
		$this->assertSame(expected: ['type' => 'string'], actual: $below->expected);
		$this->assertSame(expected: ['type' => 'integer'], actual: $below->declared);

		$missing = (new ProfilePropertyPair(expected: ['properties' => ['a' => []]], declared: []))->below(key: 'properties');
		$this->assertSame(expected: ['a' => []], actual: $missing->expected);
		$this->assertSame(expected: [], actual: $missing->declared);
	}
}
