<?php

/**
 * The share ports Integrations callers reach Core through: bound in Core's map, and answering as before.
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
use OCA\OpenRegister\Controller\CredentialController;
use OCA\OpenRegister\Db\FederatedShare;
use OCA\OpenRegister\Kernel\Contracts\Core\FederatedShareInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ShareExpiryInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ShareListGrantsInterface;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Federation\ShareLifetime;
use OCA\OpenRegister\Service\Sharing\SharePrincipalDeriver;
use OCA\OpenRegister\Service\Sharing\SharePrincipalDeriverInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class SharePortsTest extends TestCase {

	public function testTheShareListPortIsImplementedByTheDeriverAndBoundToTheSameClass(): void {
		$this->assertTrue(is_subclass_of(SharePrincipalDeriver::class, ShareListGrantsInterface::class));
		$this->assertTrue(is_subclass_of(SharePrincipalDeriverInterface::class, ShareListGrantsInterface::class));
		$this->assertSame(SharePrincipalDeriver::class, CoreServiceBindings::BINDINGS[ShareListGrantsInterface::class] ?? null);
		$this->assertSame(CoreServiceBindings::BINDINGS[SharePrincipalDeriverInterface::class], CoreServiceBindings::BINDINGS[ShareListGrantsInterface::class]);
	}

	public function testThePortConstantsAreTodaysPropertyNames(): void {
		$this->assertSame('sharedWith', ShareListGrantsInterface::PROP_SHARED_WITH);
		$this->assertSame('sharedUsers', ShareListGrantsInterface::PROP_SHARED_USERS);
		$this->assertSame('sharedGroups', ShareListGrantsInterface::PROP_SHARED_GROUPS);
		$this->assertSame(SharePrincipalDeriverInterface::PROP_SHARED_WITH, ShareListGrantsInterface::PROP_SHARED_WITH);
		$this->assertSame(SharePrincipalDeriverInterface::PROP_SHARED_USERS, ShareListGrantsInterface::PROP_SHARED_USERS);
		$this->assertSame(SharePrincipalDeriverInterface::PROP_SHARED_GROUPS, ShareListGrantsInterface::PROP_SHARED_GROUPS);
	}

	public function testTheExpiryPortIsImplementedByTheLifetimeAndBoundToIt(): void {
		$this->assertTrue(is_subclass_of(ShareLifetime::class, ShareExpiryInterface::class));
		$this->assertSame(ShareLifetime::class, CoreServiceBindings::BINDINGS[ShareExpiryInterface::class] ?? null);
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

	public function testTheIntegrationsCallersTypeAgainstThePorts(): void {
		$params = (new ReflectionClass(FederationSharesExpiringCommand::class))->getConstructor()->getParameters();
		$this->assertSame(ShareExpiryInterface::class, (string)$params[1]->getType());

		$source = (string)file_get_contents((string)(new ReflectionClass(CredentialController::class))->getFileName());
		$this->assertStringNotContainsString('Service\\Sharing\\', $source);
		$this->assertStringContainsString('->grantsAnyOf(', $source);
	}

	private function share(?DateTime $expiresAt): FederatedShareInterface {
		$share = new FederatedShare();
		$share->setExpiresAt($expiresAt);

		return $share;
	}
}
