<?php

/**
 * Unit tests for NamedActor and RevertOptions: who an audit entry names, and how far a revert goes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\AuditTrail
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\AuditTrail;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use OCA\OpenRegister\Db\AuditTrail\NamedActor;
use OCA\OpenRegister\Db\AuditTrail\RevertOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use TypeError;

#[CoversClass(\OCA\OpenRegister\Db\AuditTrail\NamedActor::class)]
#[CoversClass(\OCA\OpenRegister\Db\AuditTrail\RevertOptions::class)]
final class NamedActorRevertOptionsTest extends TestCase {

	public function testANamedActorCarriesItsIdAndName(): void {
		$actor = new NamedActor(id: 'jdoe', name: 'Jane Doe');

		$this->assertSame(['jdoe', 'Jane Doe'], [$actor->id, $actor->name]);
	}

	public function testAnActorWithoutANameIsAnonymous(): void {
		$actor = new NamedActor();

		$this->assertNull($actor->id);
		$this->assertNull($actor->name);
	}

	public function testRevertOptionsDefaultToTheLatestPointWithoutOverwritingTheVersion(): void {
		$options = new RevertOptions();

		$this->assertNull($options->until);
		$this->assertFalse($options->overwriteVersion);
	}

	public function testForPointKeepsEveryKindOfPoint(): void {
		$moment = new DateTime('2026-06-01T12:00:00+00:00');

		$this->assertSame($moment, RevertOptions::forPoint(until: $moment)->until);
		$this->assertSame(42, RevertOptions::forPoint(until: 42)->until);
		$this->assertSame('1.2.0', RevertOptions::forPoint(until: '1.2.0', overwriteVersion: true)->until);
		$this->assertTrue(RevertOptions::forPoint(until: '1.2.0', overwriteVersion: true)->overwriteVersion);
		$this->assertFalse(RevertOptions::forPoint(until: null)->overwriteVersion);
	}

	public function testForPointRefusesAPointThatIsNoDateIdOrVersion(): void {
		$this->expectException(TypeError::class);

		RevertOptions::forPoint(until: ['version' => '1.2.0']);
	}
}
