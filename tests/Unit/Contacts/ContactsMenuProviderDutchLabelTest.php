<?php

/**
 * The default contacts-menu action reads "Bekijk in OpenRegister" for a Dutch reader.
 *
 * The provider wraps the label in IL10N, but the shipped Dutch backend catalogue had no entry
 * for it, so a Dutch user saw the English "View in OpenRegister".
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Contacts
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/contacts-actions/spec.md#requirement-i18n-must-be-applied-to-all-user-visible-strings
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Contacts;

use OCA\OpenRegister\Contacts\ContactsMenuProvider;
use OCA\OpenRegister\Contacts\Support\ContactsMenuPlatform;
use OCA\OpenRegister\Contacts\Support\ContactsMenuSources;
use OCA\OpenRegister\Kernel\Contracts\Core\AppDeepLinksInterface;
use OCA\OpenRegister\Service\ContactMatchingService;
use OCP\Contacts\ContactsMenu\IActionFactory;
use OCP\Contacts\ContactsMenu\IEntry;
use OCP\Contacts\ContactsMenu\ILinkAction;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Renders the contacts menu with a translator that answers from l10n/nl.json.
 */
#[CoversClass(\OCA\OpenRegister\Contacts\ContactsMenuProvider::class)]
#[UsesClass(\OCA\OpenRegister\Contacts\Support\ContactsMenuPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Contacts\Support\ContactsMenuSources::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contacts\ContactMatches::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contacts\ContactMenuRun::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\ContactDetails::class)]
class ContactsMenuProviderDutchLabelTest extends TestCase {

	/**
	 * A translator that answers from the shipped Dutch backend catalogue.
	 *
	 * @return IL10N
	 */
	private function dutch(): IL10N {
		$translations = json_decode((string)file_get_contents(__DIR__ . '/../../../l10n/nl.json'), true)['translations'];
		$l = $this->createMock(IL10N::class);
		$l->method('t')->willReturnCallback(
			static function (string $text, array $parameters = []) use ($translations): string {
				return vsprintf(($translations[$text] ?? $text), $parameters);
			}
		);

		return $l;
	}//end dutch()

	/**
	 * The default action of a matched contact is labelled in Dutch for a Dutch reader.
	 *
	 * @spec openspec/specs/contacts-actions/spec.md#scenario-default-action-label-is-translated
	 *
	 * @return void
	 */
	public function testTheDefaultActionLabelIsDutchForADutchReader(): void {
		$matching = $this->createMock(ContactMatchingService::class);
		$matching->method('matchContact')->willReturn([
			[
				'uuid' => 'zaak-1',
				'register' => ['id' => 1, 'title' => 'Zaken'],
				'schema' => ['id' => 2, 'title' => 'Zaken'],
				'title' => 'Zaak 123',
				'matchType' => 'email',
				'confidence' => 1.0,
				'properties' => [],
				'cached' => false,
			],
		]);
		$matching->method('getRelatedObjectCounts')->willReturn(['Zaken' => 1]);
		$deepLinks = $this->createMock(AppDeepLinksInterface::class);
		$deepLinks->method('resolveUrl')->willReturn(null);
		$deepLinks->method('resolveIcon')->willReturn(null);

		$labels = [];
		$action = $this->createMock(ILinkAction::class);
		$factory = $this->createMock(IActionFactory::class);
		$factory->method('newLinkAction')->willReturnCallback(
			static function (string $icon, string $label) use ($action, &$labels): ILinkAction {
				$labels[] = $label;
				return $action;
			}
		);
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('linkToRouteAbsolute')->willReturn('http://localhost/apps/openregister/');
		$urls->method('imagePath')->willReturn('/apps/openregister/img/app-dark.svg');

		$entry = $this->createMock(IEntry::class);
		$entry->method('getEMailAddresses')->willReturn(['jan@example.nl']);
		$entry->method('getFullName')->willReturn('Jan de Vries');
		$entry->method('getProperty')->willReturn(null);

		$provider = new ContactsMenuProvider(
			new ContactsMenuSources($matching, $deepLinks),
			new ContactsMenuPlatform($factory, $urls, $this->dutch(), $this->createMock(LoggerInterface::class))
		);
		$provider->process($entry);

		$this->assertContains('Bekijk in OpenRegister (Zaak 123)', $labels);
	}//end testTheDefaultActionLabelIsDutchForADutchReader()
}//end class
