<?php

/**
 * The write platform tells an account from a name nobody answers to, in the directory's spelling.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\Nodes\ObjectWritePlatform;
use OCP\IAppConfig;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

/**
 * Tests for {@see ObjectWritePlatform::accountOf()}.
 */
class ObjectWritePlatformAccountTest extends TestCase {

	public function testAUidAnswersWithTheDirectorysSpellingAndAnUnknownOneWithNull(): void {
		$anna = $this->createMock(IUser::class);
		$anna->method('getUID')->willReturn('Anna');
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnMap([['anna', $anna], ['nobody', null]]);

		$platform = new ObjectWritePlatform(userManager: $users, appConfig: $this->createMock(IAppConfig::class));

		$this->assertSame('Anna', $platform->accountOf(uid: 'anna'));
		$this->assertNull($platform->accountOf(uid: 'nobody'));
	}
}//end class
