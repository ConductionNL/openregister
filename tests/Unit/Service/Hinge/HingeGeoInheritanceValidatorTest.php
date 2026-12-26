<?php

/**
 * Unit test for the validation of a schema's geographic-inheritance annotation.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Hinge
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Hinge;

use OCA\OpenRegister\Service\Hinge\HingeGeoInheritanceValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * An absent annotation is fine; a present one must list `from` sources, each naming a
 * reference property the schema declares, as a string or as `{through}`.
 */
#[CoversClass(HingeGeoInheritanceValidator::class)]
class HingeGeoInheritanceValidatorTest extends TestCase {

	/**
	 * The schema's property names used by every case.
	 *
	 * @var list<string>
	 */
	private const NAMES = ['perceel', 'gebouw', 'naam'];

	/**
	 * A missing or non-array annotation gives no findings.
	 *
	 * @return void
	 */
	public function testNoAnnotationIsValid(): void {
		$validator = new HingeGeoInheritanceValidator();

		$this->assertSame([], $validator->validate(geo: null, propertyNames: self::NAMES));
		$this->assertSame([], $validator->validate(geo: 'perceel', propertyNames: self::NAMES));
	}//end testNoAnnotationIsValid()

	/**
	 * An annotation without a `from` list is one finding.
	 *
	 * @return void
	 */
	public function testMissingFromIsEmpty(): void {
		$findings = (new HingeGeoInheritanceValidator())->validate(geo: ['from' => 'perceel'], propertyNames: self::NAMES);

		$this->assertSame(['geo-inheritance-empty'], array_column($findings, 'code'));
		$this->assertStringContainsString('must declare `from`', $findings[0]['message']);
	}//end testMissingFromIsEmpty()

	/**
	 * Known sources, as strings or as `{through}`, give no findings.
	 *
	 * @return void
	 */
	public function testKnownSourcesAreValid(): void {
		$geo = ['from' => ['perceel', ['through' => 'gebouw']]];

		$this->assertSame([], (new HingeGeoInheritanceValidator())->validate(geo: $geo, propertyNames: self::NAMES));
	}//end testKnownSourcesAreValid()

	/**
	 * Each unnamed or unknown source is its own finding, in order, naming the unknown property.
	 *
	 * @return void
	 */
	public function testUnnamedAndUnknownSourcesAreReported(): void {
		$geo = ['from' => ['perceel', '', ['through' => 'kadaster'], ['via' => 'gebouw'], 7]];

		$findings = (new HingeGeoInheritanceValidator())->validate(geo: $geo, propertyNames: self::NAMES);

		$this->assertSame(
			['geo-inheritance-unnamed', 'geo-inheritance-unknown', 'geo-inheritance-unnamed', 'geo-inheritance-unnamed'],
			array_column($findings, 'code')
		);
		$this->assertSame('Geographic inheritance reads through "kadaster", which this schema does not declare.', $findings[1]['message']);
	}//end testUnnamedAndUnknownSourcesAreReported()
}//end class
