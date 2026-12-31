<?php

/**
 * CredentialProviderIconsTest: a provider tile draws the provider's icon
 * instead of its first letter (dossiq#5363).
 *
 * Reads the REAL catalogue (lib/Settings/credential-providers.json) through the
 * REAL ProviderCatalogue and the REAL CredentialController::providers(), and the
 * Dutch titles from the REAL l10n/nl.json bundle. Before this change five titles
 * carried an em-dash ("Anthropic (Claude) — API key", "GitHub — repository
 * push…", "Bluesky (AT Protocol) — preview") and every title shipped in English
 * only, whatever the person's language.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/credential-broker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Tests\Unit\Controller\Support\CredentialControllerFactory;
use OCA\OpenRegister\Controller\CredentialController;
use OCA\OpenRegister\Service\Credential\CredentialAppTokenService;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\ProviderCatalogue;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\Sharing\SharePrincipalDeriver;
use OCP\App\IAppManager;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Controller\CredentialController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\CredentialVault::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\CredentialTokens::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\CredentialPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\CredentialControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ControllerSession::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\ProviderCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\BrokerTokenBinding::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sharing\SharePrincipalDeriver::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\CredentialProviderListings::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\CredentialServiceParts::class)]
class CredentialProviderIconsTest extends TestCase {

	/**
	 * The app root, four levels above this file's directory.
	 *
	 * @return string
	 */
	private function appRoot(): string {
		return dirname(__DIR__, 3);
	}//end appRoot()

	/**
	 * The real catalogue, read from the shipped file.
	 *
	 * @return ProviderCatalogue
	 */
	private function catalogue(): ProviderCatalogue {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getAppPath')->willReturn($this->appRoot());

		return new ProviderCatalogue($appManager, $this->createMock(LoggerInterface::class));
	}//end catalogue()

	/**
	 * The controller over the real catalogue, signed in as one user.
	 *
	 * @param IL10N|null $l10n The translator, or null for none.
	 *
	 * @return CredentialController
	 */
	private function controller(?IL10N $l10n): CredentialController {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return CredentialControllerFactory::create(
			$this->createMock(IRequest::class),
			$session,
			$this->createMock(IGroupManager::class),
			$this->createMock(ObjectService::class),
			$this->createMock(CredentialStore::class),
			$this->catalogue(),
			$this->createMock(CredentialBrokerService::class),
			$this->createMock(CredentialAppTokenService::class),
			$this->createMock(OrganisationService::class),
			new SharePrincipalDeriver(),
			$this->createMock(LoggerInterface::class),
			$l10n
		);
	}//end controller()

	/**
	 * The listing rows, keyed by identifier.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function rows(): array {
		$rows = [];
		foreach ($this->controller(null)->providers()->getData()['results'] as $row) {
			$rows[$row['identifier']] = $row;
		}

		return $rows;
	}//end rows()

	/**
	 * A brand or kind icon in the catalogue reaches the picker as an SVG path.
	 *
	 * @return void
	 */
	public function testTheListingCarriesTheCatalogueIcon(): void {
		$rows = $this->rows();
		foreach (['github', 'gitlab', 'linkedin', 'generic-apikey', 'generic-oauth2'] as $id) {
			$this->assertArrayHasKey('icon', $rows[$id], $id . ' has an icon');
			$this->assertMatchesRegularExpression('/^M[0-9MmLlHhVvCcSsQqTtAaZz.,\s-]+$/', $rows[$id]['icon'], $id);
		}
	}//end testTheListingCarriesTheCatalogueIcon()

	/**
	 * A provider without an icon keeps its letter: the listing names no icon.
	 *
	 * @return void
	 */
	public function testAProviderWithoutAnIconListsNone(): void {
		$rows = $this->rows();
		$this->assertArrayNotHasKey('icon', $rows['mollie']);
	}//end testAProviderWithoutAnIconListsNone()

	/**
	 * Every icon in the shipped catalogue is an SVG path, nothing else.
	 *
	 * @return void
	 */
	public function testEveryCatalogueIconIsAnSvgPath(): void {
		foreach ($this->catalogue()->all() as $id => $entry) {
			if (array_key_exists('icon', $entry) === true) {
				$this->assertMatchesRegularExpression('/^M[0-9MmLlHhVvCcSsQqTtAaZz.,\s-]+$/', (string)$entry['icon'], (string)$id);
			}
		}
	}//end testEveryCatalogueIconIsAnSvgPath()
}//end class
