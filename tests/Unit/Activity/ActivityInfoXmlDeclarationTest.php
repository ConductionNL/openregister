<?php

/**
 * The appinfo/info.xml activity declaration.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Activity
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Activity;

use PHPUnit\Framework\TestCase;

/**
 * Nextcloud learns of the activity classes only from info.xml, so each must be named there and exist.
 */
class ActivityInfoXmlDeclarationTest extends TestCase {

	/**
	 * @spec openspec/specs/activity-provider/spec.md#scenario-infoxml-declares-activity-components
	 */
	public function testTheActivitySectionNamesTheProviderTheThreeSettingsAndTheFilter(): void {
		$info = simplexml_load_string((string)file_get_contents(__DIR__.'/../../../appinfo/info.xml'));
		$this->assertNotFalse($info);

		$names = static fn (\SimpleXMLElement $nodes): array => array_map('trim', array_map('strval', iterator_to_array($nodes, false)));

		$this->assertSame(['OCA\OpenRegister\Activity\Provider'], $names($info->activity->providers->provider));
		$this->assertSame(
			[
				'OCA\OpenRegister\Activity\Setting\ObjectSetting',
				'OCA\OpenRegister\Activity\Setting\RegisterSetting',
				'OCA\OpenRegister\Activity\Setting\SchemaSetting',
			],
			$names($info->activity->settings->setting)
		);
		$this->assertSame(['OCA\OpenRegister\Activity\Filter'], $names($info->activity->filters->filter));

		// A name that resolves to no class would fail when Nextcloud instantiates it.
		foreach (['Provider', 'Setting\ObjectSetting', 'Setting\RegisterSetting', 'Setting\SchemaSetting', 'Filter'] as $class) {
			$this->assertTrue(class_exists('OCA\OpenRegister\Activity\\'.$class), $class);
		}
	}//end testTheActivitySectionNamesTheProviderTheThreeSettingsAndTheFilter()
}//end class
