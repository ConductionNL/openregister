<?php

/**
 * BrokerOverCredentialObjects
 *
 * A credential broker whose provider lookup and removal run for real over a mocked
 * object store and secret store, while its calls (request, resolve, mint) are mocks.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/credential-broker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

use OCA\OpenRegister\Kernel\Contracts\Core\TenancyInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCA\OpenRegister\Service\Credential\CredentialOutbound;
use OCA\OpenRegister\Service\Credential\CredentialPrincipals;
use OCA\OpenRegister\Service\Credential\CredentialSources;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\ProviderCatalogue;
use OCP\Http\Client\IClientService;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\NullLogger;

/**
 * Builds the broker the export and job keys talk to in their unit tests.
 */
trait BrokerOverCredentialObjects {

	/**
	 * A broker whose providerOf() and forget() read and delete through the given stores.
	 *
	 * @param ObjectOperationsInterface $objects The credential object store.
	 * @param CredentialStore           $store   The secret store.
	 *
	 * @return CredentialBrokerService&MockObject
	 */
	private function brokerOver(ObjectOperationsInterface $objects, CredentialStore $store): CredentialBrokerService {
		return $this->getMockBuilder(CredentialBrokerService::class)
			->setConstructorArgs(
				[
					new CredentialSources($objects, $store, $this->createMock(ProviderCatalogue::class)),
					new CredentialPrincipals($this->createMock(IUserSession::class), $this->createMock(TenancyInterface::class)),
					new CredentialOutbound($this->createMock(IClientService::class), new NullLogger()),
				]
			)
			->onlyMethods(['request', 'resolveInjectable', 'mintCredential'])
			->getMock();
	}//end brokerOver()
}//end trait
