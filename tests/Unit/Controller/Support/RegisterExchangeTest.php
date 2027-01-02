<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\LazyObjectTransfer;
use OCA\OpenRegister\Controller\Support\ObjectTransfer;
use OCA\OpenRegister\Controller\Support\RegisterExchange;
use OCA\OpenRegister\Controller\Support\RegisterIntegrations;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterBundlesInterface;
use OCA\OpenRegister\Kernel\Contracts\GitHubClientInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectExporterInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectImporterInterface;
use OCA\OpenRegister\Service\OasServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Pins the exchange bundle of the registers controller: it hands back the
 * integrations and the object transfer it was given, and the transfer it
 * hands back still serves the exporter and importer it holds.
 */
#[CoversClass(RegisterExchange::class)]
#[UsesClass(RegisterIntegrations::class)]
#[UsesClass(LazyObjectTransfer::class)]
#[UsesClass(ObjectTransfer::class)]
final class RegisterExchangeTest extends TestCase {

	public function testItHandsBackTheIntegrationsAndTheTransferItWasGiven(): void {
		$integrations = new RegisterIntegrations(
			bundles: $this->createMock(RegisterBundlesInterface::class),
			githubService: $this->createMock(GitHubClientInterface::class),
			oasService: $this->createMock(OasServiceInterface::class),
			container: $this->createMock(ContainerInterface::class),
		);
		$exporter = $this->createMock(ObjectExporterInterface::class);
		$importer = $this->createMock(ObjectImporterInterface::class);
		$transfer = LazyObjectTransfer::holding(transfer: new ObjectTransfer(exportService: $exporter, importService: $importer));

		$exchange = new RegisterExchange(integrations: $integrations, transfer: $transfer);

		$this->assertSame($integrations, $exchange->integrations);
		$this->assertSame($transfer, $exchange->transfer);
		$this->assertSame($exporter, $exchange->transfer->get()->exportService);
		$this->assertSame($importer, $exchange->transfer->get()->importService);
	}
}
