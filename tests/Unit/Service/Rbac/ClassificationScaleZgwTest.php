<?php

/**
 * The eight ZGW confidentiality levels declared on a schema order as declared.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Service\Rbac\ClassificationScale;
use PHPUnit\Framework\TestCase;

/**
 * A scale built from a schema's x-openregister-classification block ranks by declaration order.
 */
class ClassificationScaleZgwTest extends TestCase {
	private const ZGW_LEVELS = [
		'openbaar',
		'beperkt_openbaar',
		'intern',
		'zaakvertrouwelijk',
		'vertrouwelijk',
		'confidentieel',
		'geheim',
		'zeer_geheim',
	];

	/**
	 * Zaakvertrouwelijk ranks above intern and below geheim, and every level keeps its declared place.
	 *
	 * @spec openspec/specs/classification-clearance/spec.md#scenario-a-schema-declares-eight-zgw-levels-and-they-order-correctly
	 *
	 * @return void
	 */
	public function testEightZgwLevelsOrderAsDeclared(): void {
		$scale = ClassificationScale::fromBlock(['property' => 'vertrouwelijkheidaanduiding', 'levels' => self::ZGW_LEVELS]);

		$this->assertSame('vertrouwelijkheidaanduiding', $scale->property());
		$this->assertSame(self::ZGW_LEVELS, $scale->levels());
		$this->assertTrue($scale->isKnown('zaakvertrouwelijk'));
		$this->assertGreaterThan($scale->rankOf('intern'), $scale->rankOf('zaakvertrouwelijk'));
		$this->assertLessThan($scale->rankOf('geheim'), $scale->rankOf('zaakvertrouwelijk'));

		foreach (self::ZGW_LEVELS as $index => $level) {
			$this->assertSame($index, $scale->rankOf($level), $level.' must keep its declared place');
		}
	}//end testEightZgwLevelsOrderAsDeclared()
}//end class
