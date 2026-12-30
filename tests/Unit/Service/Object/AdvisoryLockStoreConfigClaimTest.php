<?php

/**
 * AdvisoryLockStore: claiming without a database, over a stored value that is no lock.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Kernel\Contracts\Value\LockRequest;
use OCA\OpenRegister\Service\Object\AdvisoryLockStore;
use OCP\IAppConfig;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\OpenRegister\Service\Object\AdvisoryLockStore::class)]
#[UsesClass(\OCA\OpenRegister\Contract\LockRequest::class)]
#[UsesClass(\OCA\OpenRegister\Contract\LockRunStep::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\LockRequest::class)]
class AdvisoryLockStoreConfigClaimTest extends TestCase {

	/**
	 * Without a database the claim reads and writes app config; a stored value
	 * that is no lock does not hold the identifier.
	 *
	 * @return void
	 */
	public function testAStoredValueThatIsNoLockIsClaimedThroughAppConfig(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('"just text"');
		$config->expects($this->once())->method('setValueString')->with(
			'openregister',
			$this->stringStartsWith('advisory_lock_'),
			$this->callback(static fn (string $json): bool => (json_decode($json, true)['user'] ?? null) === 'anna')
		);

		$store = new AdvisoryLockStore(appConfig: $config, userSession: $this->createMock(IUserSession::class), logger: new NullLogger());

		$this->assertTrue($store->claim(new LockRequest(identifier: 'case-1', process: 'import'), 'anna'));
	}//end testAStoredValueThatIsNoLockIsClaimedThroughAppConfig()
}//end class
