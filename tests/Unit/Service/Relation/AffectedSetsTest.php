<?php

/**
 * AffectedSets::deriver() hands out a fresh AffectedSet each call.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Relation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Relation;

use OCA\OpenRegister\Service\Relation\AffectedSet;
use OCA\OpenRegister\Service\Relation\AffectedSets;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * AffectedSets::deriver() hands out a fresh AffectedSet each call.
 */
#[CoversClass(AffectedSets::class)]
#[UsesClass(AffectedSet::class)]
final class AffectedSetsTest extends TestCase {
	public function testDeriverReturnsAFreshAffectedSet(): void {
		$first  = AffectedSets::deriver();
		$second = AffectedSets::deriver();

		self::assertInstanceOf(AffectedSet::class, $first);
		self::assertNotSame($first, $second);
	}
}
