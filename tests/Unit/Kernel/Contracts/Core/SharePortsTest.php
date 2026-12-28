<?php

/**
 * The share expiry port Integrations callers reach Core through: bound in Core's map, and answering as before.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers take positional args by convention.

use DateTime;
use OCA\OpenRegister\Command\FederationSharesExpiringCommand;
use OCA\OpenRegister\Db\FederatedShare;
use OCA\OpenRegister\Kernel\Contracts\Core\FederatedShareInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ShareExpiryInterface;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Federation\ShareLifetime;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class SharePortsTest extends TestCase {

	public function testTheExpiryPortIsImplementedByTheLifetimeAndBoundToIt(): void {
		$this->assertTrue(is_subclass_of(ShareLifetime::class, ShareExpiryInterface::class));
		$this->assertSame(ShareLifetime::class, CoreServiceBindings::bindings()[ShareExpiryInterface::class] ?? null);
	}

	public function testTheExpiryPortAnswersAsTheLifetime(): void {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturnCallback(static fn (): DateTime => new DateTime('2026-12-01 12:00:00'));
		$port = new ShareLifetime(time: $time);

		$soon  = $this->share(new DateTime('2026-12-05 12:00:00'));
		$later = $this->share(new DateTime('2027-03-01 12:00:00'));
		$none  = $this->share(null);

		$this->assertTrue($port->expiresWithin(share: $soon, days: 14));
		$this->assertFalse($port->expiresWithin(share: $later, days: 14));
		$this->assertTrue($port->expiresWithin(share: $none, days: 0));
	}

	public function testTheExpiringSharesCommandTypesAgainstThePort(): void {
		$params = (new ReflectionClass(FederationSharesExpiringCommand::class))->getConstructor()->getParameters();
		$this->assertSame(ShareExpiryInterface::class, (string)$params[1]->getType());
	}

	private function share(?DateTime $expiresAt): FederatedShareInterface {
		$share = new FederatedShare();
		$share->setExpiresAt($expiresAt);

		return $share;
	}
}
