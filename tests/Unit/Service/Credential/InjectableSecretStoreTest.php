<?php

/**
 * InjectableSecretStore: holds the read and write halves of an inject-only secret.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Service\Credential\CredentialOutbound;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\ProviderCatalogue;
use OCA\OpenRegister\Service\ObjectService;
use OCP\Http\Client\IClientService;
use OCA\OpenRegister\Service\Credential\CredentialSources;
use OCA\OpenRegister\Service\Credential\InjectableSecretRead;
use OCA\OpenRegister\Service\Credential\InjectableSecretStore;
use OCA\OpenRegister\Service\Credential\InjectableSecretWrites;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @spec openspec/specs/credential-broker/spec.md
 */
#[CoversClass(InjectableSecretStore::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\CredentialOutbound::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\CredentialSources::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\InjectableSecretRead::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\InjectableSecretWrites::class)]
class InjectableSecretStoreTest extends TestCase
{
	/**
	 * The store hands back exactly the two halves it was built with.
	 *
	 * @return void
	 */
	public function testHoldsTheReadAndWriteHalves(): void
	{
		$logger  = $this->createStub(LoggerInterface::class);
		$sources = new CredentialSources(
			objectService: $this->createStub(ObjectService::class),
			credentialStore: $this->createStub(CredentialStore::class),
			catalogue: $this->createStub(ProviderCatalogue::class)
		);
		$reads   = new InjectableSecretRead(
			sources: $sources,
			outbound: new CredentialOutbound(clientService: $this->createStub(IClientService::class), logger: $logger)
		);
		$writes  = new InjectableSecretWrites(writer: null, logger: $logger);

		$store = new InjectableSecretStore(reads: $reads, writes: $writes);

		$this->assertSame($reads, $store->reads);
		$this->assertSame($writes, $store->writes);
	}//end testHoldsTheReadAndWriteHalves()
}//end class
