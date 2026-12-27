<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Service\ExampleSet\ExampleSetAppVersions;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;

/**
 * What `{{app:<id>.version}}` fills.
 */
class ExampleSetAppVersionsTest extends TestCase {

	/**
	 * Every enabled app with a version is listed as `<id>.version`; an app without a version is left out.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-every-placeholder-resolves-or-the-set-is-refused-req-exs-002
	 *
	 * @return void
	 */
	public function testEveryEnabledAppWithAVersionIsListed(): void {
		$apps = $this->createMock(IAppManager::class);
		$apps->method('getEnabledApps')->willReturn(['thematiq', 'broken']);
		$apps->method('getAppVersion')->willReturnMap([['thematiq', true, '1.4.0'], ['broken', true, '']]);

		$this->assertSame(['thematiq.version' => '1.4.0'], (new ExampleSetAppVersions($apps))->versions());
	}//end testEveryEnabledAppWithAVersionIsListed()
}//end class
