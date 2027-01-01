<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\DelegationMappers;
use OCA\OpenRegister\Db\DelegationGrantMapperInterface;
use PHPUnit\Framework\TestCase;

/**
 * Pins that DelegationMappers hands the delegation API the grant store it was
 * built with, as one read-only value.
 *
 * @spec openspec/specs/delegation-grants/spec.md
 */
final class DelegationMappersTest extends TestCase {

	public function testItExposesTheGrantStoreItWasBuiltWith(): void {
		$grants  = $this->createMock(DelegationGrantMapperInterface::class);
		$mappers = new DelegationMappers(grants: $grants);

		$this->assertSame($grants, $mappers->grants);
	}

	public function testTheGrantStoreCannotBeReplaced(): void {
		$mappers = new DelegationMappers(grants: $this->createMock(DelegationGrantMapperInterface::class));

		$this->expectException(\Error::class);
		$this->expectExceptionMessage('Cannot modify readonly property');
		$mappers->grants = $this->createMock(DelegationGrantMapperInterface::class);
	}
}
