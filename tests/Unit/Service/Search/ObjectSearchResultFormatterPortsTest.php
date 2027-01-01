<?php

/**
 * Unit tests for the Core ports the search result formatter reads its labels and links through.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Search
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/unified-search-provider/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Search;

use OCA\OpenRegister\Kernel\Contracts\Core\AppDeepLinksInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaLabelsInterface;
use OCA\OpenRegister\Service\ContractBindings;
use OCA\OpenRegister\Service\DeepLinkRegistryService;
use OCA\OpenRegister\Kernel\Contracts\DeepLinkResolverInterface;
use OCA\OpenRegister\Service\Integration\IntegrationWiring;
use OCA\OpenRegister\Service\Reference\ObjectPreviewFormatter;
use OCA\OpenRegister\Service\Search\ObjectSearchResultFormatter;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The formatter needs only the two Core ports; Integrations and Configuration bind them.
 */
#[CoversClass(\OCA\OpenRegister\Service\Search\ObjectSearchResultFormatter::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\ObjectSearchHit::class)]
#[UsesClass(\OCA\OpenRegister\Dto\DeepLinkRegistration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchHitExcerpt::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchHitLinks::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\BindingMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ContractBindings::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Search\SearchHitLanguage::class)]
final class ObjectSearchResultFormatterPortsTest extends TestCase {

	private const HIT = [
		'title' => 'Case 7',
		'case'  => 'c-7',
		'@self' => ['id' => 'u-7', 'register' => 3, 'schema' => 5],
	];

	/**
	 * A formatter over port doubles.
	 *
	 * @param string|null $deepLink The deep link the registry answers.
	 * @param string|null $mdiIcon  The schema icon URL the labels answer.
	 *
	 * @return ObjectSearchResultFormatter
	 */
	private function formatter(?string $deepLink, ?string $mdiIcon): ObjectSearchResultFormatter {
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('linkToRoute')->willReturnCallback(
			static fn (string $route, array $params): string => '/or/' . $params['register'] . '/' . $params['schema'] . '/' . $params['id']
		);

		$deepLinks = $this->createMock(AppDeepLinksInterface::class);
		$deepLinks->method('resolve')->with(3, 5)->willReturn(new \OCA\OpenRegister\Dto\DeepLinkRegistration(appId: 'dossiq', registerSlug: 'r', schemaSlug: 's', urlTemplate: '', displayName: 'Dossiq'));
		$deepLinks->method('resolveUrl')->willReturn($deepLink);
		$deepLinks->method('resolveIcon')->with(3, 5)->willReturn('icon-dossiq');

		$labels = $this->createMock(RegisterSchemaLabelsInterface::class);
		$labels->method('resolveRegisterName')->with(3)->willReturn('Zaken');
		$labels->method('resolveSchemaName')->with(5)->willReturn('Zaak');
		$labels->method('resolveMdiIconUrl')->with(5)->willReturn($mdiIcon);

		return new ObjectSearchResultFormatter(new \OCA\OpenRegister\Service\Search\SearchHitLinks($urls, $deepLinks, new \OCA\OpenRegister\Service\Search\SearchHitExcerpt()), $labels);
	}

	public function testAResultIsBuiltFromTheAppsLinkAndLabelAndTheRegisterAndSchemaNames(): void {
		$entry = $this->formatter(deepLink: '/apps/dossiq/cases/c-7', mdiIcon: null)->format(self::HIT, null)->jsonSerialize();

		$this->assertSame('Case 7', $entry['title']);
		$this->assertSame('Dossiq · Zaken · Zaak', $entry['subline']);
		$this->assertSame('/apps/dossiq/cases/c-7', $entry['resourceUrl']);
		$this->assertSame('icon-dossiq', $entry['icon']);
		$this->assertTrue($entry['rounded']);
		$this->assertSame('', $entry['thumbnailUrl']);
	}

	public function testTheSchemaIconWinsAndAnUnfilledLinkFallsBackToOpenRegistersPage(): void {
		$entry = $this->formatter(deepLink: '/apps/dossiq/cases/{missing}', mdiIcon: '/icon/mdi/Dog')->format(self::HIT, null)->jsonSerialize();

		$this->assertSame('/or/3/5/u-7', $entry['resourceUrl']);
		$this->assertSame('/icon/mdi/Dog', $entry['thumbnailUrl']);
		$this->assertSame('icon-openregister', $entry['icon']);
		$this->assertFalse($entry['rounded']);
	}

	public function testIntegrationsBindsTheDeepLinkPortToItsRegistry(): void {
		$this->assertSame(DeepLinkRegistryService::class, IntegrationWiring::bindings()[AppDeepLinksInterface::class]);
		$this->assertTrue(is_subclass_of(DeepLinkRegistryService::class, AppDeepLinksInterface::class));
		$this->assertTrue(is_subclass_of(AppDeepLinksInterface::class, DeepLinkResolverInterface::class));
	}

	public function testConfigurationBindsTheLabelsPortToItsPreviewFormatter(): void {
		$this->assertSame(ObjectPreviewFormatter::class, ContractBindings::bindings()[RegisterSchemaLabelsInterface::class]);
		$this->assertTrue(is_subclass_of(ObjectPreviewFormatter::class, RegisterSchemaLabelsInterface::class));
	}

	/**
	 * #2060: a register-i18n title (a language map, or its JSON text) shows in the reader's language.
	 *
	 * @return void
	 */
	public function testATranslatedTitleShowsInTheReadersLanguage(): void {
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('linkToRoute')->willReturn('/or/x');
		$deepLinks = $this->createMock(AppDeepLinksInterface::class);
		$labels = $this->createMock(RegisterSchemaLabelsInterface::class);
		$titleIn = function (string $language, mixed $title) use ($urls, $deepLinks, $labels): string {
			$factory = $this->createMock(\OCP\L10N\IFactory::class);
			$factory->method('findLanguage')->willReturn($language);
			$formatter = new ObjectSearchResultFormatter(new \OCA\OpenRegister\Service\Search\SearchHitLinks($urls, $deepLinks, new \OCA\OpenRegister\Service\Search\SearchHitExcerpt()), $labels, null, $factory);

			return (string)$formatter->format(['title' => $title, '@self' => ['id' => 'u-1', 'register' => 3, 'schema' => 5]], null)->jsonSerialize()['title'];
		};

		$this->assertSame('Beschikking Standaard', $titleIn('nl', '{"nl":"Beschikking Standaard","en":"Standard decision"}'));
		$this->assertSame('Standard decision', $titleIn('en', ['nl' => 'Beschikking Standaard', 'en' => 'Standard decision']));
		$this->assertSame('Beschikking Standaard', $titleIn('nl_NL', ['nl' => 'Beschikking Standaard']));
		$this->assertSame('Standard decision', $titleIn('de', ['nl' => 'Beschikking Standaard', 'en' => 'Standard decision']));
		$this->assertSame('Beschikking Standaard', $titleIn('de', ['nl' => 'Beschikking Standaard']));
		$this->assertSame('{draft}', $titleIn('nl', '{draft}'));
	}
}
