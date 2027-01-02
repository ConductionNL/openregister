<?php

/**
 * DeletionCaller unit tests.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\DeletionCaller;
use OCA\OpenRegister\Service\Object\DeletionOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The caller carries the acting user and the reach into the deletion options.
 */
#[CoversClass(DeletionCaller::class)]
#[UsesClass(DeletionOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DeletionLookup::class)]
final class DeletionCallerTest extends TestCase {

	/**
	 * Options without a caller act for the session user without a limit.
	 *
	 * @return void
	 */
	public function testNoCallerMeansTheSessionUserAndNoLimit(): void {
		$options = new DeletionOptions(permanent: true);

		$this->assertNull($options->actingUserId);
		$this->assertNull($options->reach);
		$this->assertTrue($options->permanent);
	}//end testNoCallerMeansTheSessionUserAndNoLimit()

	/**
	 * Options built on a caller read its acting user and the same reach.
	 *
	 * @return void
	 */
	public function testOptionsReadTheCallerTheyWereBuiltOn(): void {
		$reach   = static fn (string $uuid): bool => $uuid === 'inside';
		$options = new DeletionOptions(lookup: new \OCA\OpenRegister\Service\Object\DeletionLookup(scoped: true), caller: new DeletionCaller(actingUserId: 'alice', reach: $reach));

		$this->assertSame('alice', $options->actingUserId);
		$this->assertSame($reach, $options->reach);
		$this->assertTrue(($options->reach)('inside'));
		$this->assertTrue($options->scoped);
		$this->assertTrue($options->isRoot());
	}//end testOptionsReadTheCallerTheyWereBuiltOn()
}//end class
