<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Repair;

use OCA\OpenRegister\Db\CaseItem;
use OCA\OpenRegister\Repair\SeedCaseFixtures;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The fixture tables SeedCaseFixtures reads from seed-case-fixtures.json: the
 * permit defaults point at the class's own permit object and the defined
 * origin, and the zaaktype fixture keeps its out-of-order statustypen, its
 * roltypen and resultaattypen and the two elements the mapping does not cover.
 *
 */
#[CoversClass(\OCA\OpenRegister\Repair\SeedCaseFixtures::class)]
class SeedCaseFixturesFileTest extends TestCase {

	/**
	 * @return array<string, mixed>
	 */
	private static function permitDefaults(): array {
		return (new ReflectionMethod(SeedCaseFixtures::class, 'tables'))->invoke(null)['permitDefaults'];
	}

	public function testThePermitDefaultsPointAtThePermitObjectWithTheDefinedOrigin(): void {
		$this->assertSame(SeedCaseFixtures::PERMIT_OBJECT, self::permitDefaults()['objectUuid']);
		$this->assertSame(CaseItem::ORIGIN_DEFINED, self::permitDefaults()['origin']);
		$this->assertTrue(self::permitDefaults()['required']);
		$this->assertFalse(self::permitDefaults()['discretionary']);
		$this->assertSame('demo-seed', self::permitDefaults()['createdBy']);
		$this->assertSame(
			[
				'statusField'   => 'status',
				'statusAtField' => 'statusReachedAt',
				'resultField'   => 'resultaat',
				'resultAtField' => 'resultaatReachedAt',
			],
			self::permitDefaults()['planSettings']['writeThrough']
		);
	}

	public function testThePermitItemOverlaysItsOwnFieldsOnTheDefaults(): void {
		$item = (new ReflectionMethod(SeedCaseFixtures::class, 'permitItem'))->invoke(null, ['required' => false, 'name' => 'x']);

		$this->assertFalse($item['required']);
		$this->assertSame('x', $item['name']);
		$this->assertSame(SeedCaseFixtures::PERMIT_OBJECT, $item['objectUuid']);
	}

	public function testTheZaaktypeFixtureKeepsItsTypesAndTwoUnmappedElements(): void {
		$zaaktype = SeedCaseFixtures::zaaktypeFixture();

		$this->assertSame('DEMO-OMGEVINGSVERGUNNING', $zaaktype['identificatie']);
		$this->assertSame([3, 1, 4, 2], array_column($zaaktype['statustypen'], 'volgnummer'));
		$this->assertSame(['initiator', 'behandelaar', 'adviseur'], array_column($zaaktype['roltypen'], 'omschrijvingGeneriek'));
		$this->assertSame(['blijvend_bewaren', 'vernietigen'], array_column($zaaktype['resultaattypen'], 'archiefnominatie'));
		$this->assertSame('P10Y', $zaaktype['resultaattypen'][1]['archiefactietermijn']);
		$this->assertTrue($zaaktype['publicatieIndicatie']);
		$this->assertTrue($zaaktype['verlengingMogelijk']);
	}
}
