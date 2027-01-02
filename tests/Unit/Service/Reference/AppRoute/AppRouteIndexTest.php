<?php

/**
 * Unit tests for AppRouteIndex, AppRoute and AppRouteMatch.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Reference\AppRoute
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Reference\AppRoute;

use OCA\OpenRegister\Service\Reference\AppRoute\AppRoute;
use OCA\OpenRegister\Service\Reference\AppRoute\AppRouteCompiler;
use OCA\OpenRegister\Service\Reference\AppRoute\AppRouteIndex;
use OCA\OpenRegister\Service\Reference\AppRoute\AppRouteMatch;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Pins how an app's deepLinks and pages compile to routes and how a link
 * matches them back to an object or a page.
 *
 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md
 */
#[CoversClass(AppRouteIndex::class)]
#[CoversClass(AppRouteCompiler::class)]
#[CoversClass(AppRoute::class)]
#[CoversClass(AppRouteMatch::class)]
final class AppRouteIndexTest extends TestCase {

	private const UUID = '0b7e3c1a-2f4d-4c5e-9a6b-7c8d9e0f1a2b';

	/**
	 * A dossiq-like manifest: a deep link, the detail page it duplicates, and a list page.
	 *
	 * @return array<string, mixed>
	 */
	private static function dossiq(): array {
		return [
			'deepLinks' => [
				['registerSlug' => 'dossiq', 'schemaSlug' => 'case', 'urlTemplate' => '/apps/dossiq/cases/{uuid}'],
			],
			'pages' => [
				['id' => 'CaseDetail', 'type' => 'detail', 'route' => '/cases/:id', 'config' => ['register' => 'dossiq', 'schema' => 'case']],
				[
					'id'     => 'Cases',
					'type'   => 'index',
					'title'  => 'dossiq.cases.title',
					'icon'   => 'Briefcase',
					'route'  => '/cases',
					'config' => ['register' => 'dossiq', 'schema' => 'case'],
				],
				['id' => 'DecisionDetail', 'type' => 'detail', 'route' => '/decisions/:id', 'config' => ['register' => 'dossiq', 'schema' => 'decision']],
			],
		];
	}//end dossiq()

	/**
	 * A deep link resolves to its register, schema and uuid, with and without /index.php.
	 *
	 * @return void
	 */
	public function testDeepLinkResolvesToTheObject(): void {
		$index = AppRouteIndex::fromManifest(appId: 'dossiq', manifest: self::dossiq());

		foreach (['/apps/dossiq/cases/'.self::UUID, '/index.php/apps/dossiq/cases/'.self::UUID, '/apps/dossiq/cases/'.self::UUID.'/'] as $path) {
			$match = $index->match($path);
			self::assertNotNull($match, $path);
			self::assertTrue($match->isObject());
			self::assertSame(self::UUID, $match->identifier);
			self::assertSame('dossiq', $match->registerSlug);
			self::assertSame('case', $match->schemaSlug);
			self::assertSame(AppRoute::SOURCE_DEEP_LINK, $match->route->source);
		}
	}//end testDeepLinkResolvesToTheObject()

	/**
	 * The deep link wins over the detail page that produces the same pattern, and the loser is logged once.
	 *
	 * @return void
	 */
	public function testDeepLinkWinsOverTheDuplicateDetailPage(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('debug')->with(self::stringContains('twice'));

		$index   = (new AppRouteCompiler(appId: 'dossiq', logger: $logger))->compile(manifest: self::dossiq());
		$sources = array_map(static fn (AppRoute $route): string => $route->pattern, $index->routes);

		self::assertCount(count(array_unique($sources)), $sources);
	}//end testDeepLinkWinsOverTheDuplicateDetailPage()

	/**
	 * A detail page without a deep link resolves in history and in hash form.
	 *
	 * @return void
	 */
	public function testDetailPageResolvesInHistoryAndHashForm(): void {
		$index = AppRouteIndex::fromManifest(appId: 'dossiq', manifest: self::dossiq());

		foreach (['/apps/dossiq/decisions/42', '/apps/dossiq/#/decisions/42'] as $path) {
			$match = $index->match($path);
			self::assertNotNull($match, $path);
			self::assertSame('42', $match->identifier);
			self::assertSame('decision', $match->schemaSlug);
			self::assertSame('DecisionDetail', $match->route->pageId);
			self::assertSame(AppRoute::SOURCE_DETAIL, $match->route->source);
		}
	}//end testDetailPageResolvesInHistoryAndHashForm()

	/**
	 * A hash-routed deep link resolves with /index.php.
	 *
	 * @return void
	 */
	public function testHashRoutedDeepLinkResolves(): void {
		$manifest = ['deepLinks' => [['registerSlug' => 'decidiq', 'schemaSlug' => 'meeting', 'urlTemplate' => '/apps/decidiq/#/meetings/{uuid}']]];
		$match    = AppRouteIndex::fromManifest(appId: 'decidiq', manifest: $manifest)->match('/index.php/apps/decidiq/#/meetings/'.self::UUID);

		self::assertNotNull($match);
		self::assertSame('meeting', $match->schemaSlug);
		self::assertSame(self::UUID, $match->identifier);
	}//end testHashRoutedDeepLinkResolves()

	/**
	 * A page without parameters is a page card; a list page never matches an object link.
	 *
	 * @return void
	 */
	public function testPageWithoutParametersIsAPageRoute(): void {
		$index = AppRouteIndex::fromManifest(appId: 'dossiq', manifest: self::dossiq());
		$match = $index->match('/apps/dossiq/cases');

		self::assertNotNull($match);
		self::assertFalse($match->isObject());
		self::assertNull($match->identifier);
		self::assertSame('Cases', $match->route->pageId);
		self::assertSame('dossiq.cases.title', $match->route->title);
		self::assertSame('Briefcase', $match->route->icon);
		self::assertNull($index->match('/apps/dossiq/cases/'.self::UUID.'/files'));
	}//end testPageWithoutParametersIsAPageRoute()

	/**
	 * `references.pages: false` drops every page card and keeps the object routes.
	 *
	 * @return void
	 */
	public function testPagesFalseDropsEveryPageCard(): void {
		$manifest               = self::dossiq();
		$manifest['references'] = ['pages' => false];
		$index                  = AppRouteIndex::fromManifest(appId: 'dossiq', manifest: $manifest);

		self::assertNull($index->match('/apps/dossiq/cases'));
		self::assertNull($index->match('/apps/dossiq/#/cases'));
		self::assertTrue($index->match('/apps/dossiq/cases/'.self::UUID)?->isObject());
		self::assertTrue($index->match('/apps/dossiq/#/decisions/'.self::UUID)?->isObject());
	}//end testPagesFalseDropsEveryPageCard()

	/**
	 * A page listed under `references.excludePages` gets no page card; the other pages keep theirs.
	 *
	 * @return void
	 */
	public function testExcludedPageGetsNoPageCard(): void {
		$manifest            = self::dossiq();
		$manifest['pages'][] = ['id' => 'Settings', 'type' => 'custom', 'route' => '/settings'];

		$manifest['references'] = ['excludePages' => ['Cases']];
		$index                  = AppRouteIndex::fromManifest(appId: 'dossiq', manifest: $manifest);

		self::assertNull($index->match('/apps/dossiq/cases'));
		self::assertSame('Settings', $index->match('/apps/dossiq/settings')?->route->pageId);
		self::assertTrue($index->match('/apps/dossiq/cases/'.self::UUID)?->isObject());
	}//end testExcludedPageGetsNoPageCard()

	/**
	 * A malformed `references` block is ignored: pages keep their cards.
	 *
	 * @return void
	 */
	public function testMalformedReferencesBlockKeepsPageCards(): void {
		foreach ([['references' => 'no'], ['references' => ['excludePages' => 'Cases']], ['references' => ['pages' => 'false']]] as $extra) {
			$index = AppRouteIndex::fromManifest(appId: 'dossiq', manifest: array_merge(self::dossiq(), $extra));

			self::assertSame('Cases', $index->match('/apps/dossiq/cases')?->route->pageId);
		}
	}//end testMalformedReferencesBlockKeepsPageCards()

	/**
	 * Register and schema taken from the path bind from the matched segments.
	 *
	 * @return void
	 */
	public function testRegisterAndSchemaFromThePath(): void {
		$manifest = ['pages' => [[
			'id' => 'PublicationDetail',
			'type' => 'detail',
			'route' => '/publications/:catalogSlug/:register/:schema/:id',
			'config' => ['register' => ':register', 'schema' => ':schema'],
		]]];
		$match    = AppRouteIndex::fromManifest(appId: 'opencatalogi', manifest: $manifest)->match('/apps/opencatalogi/publications/woo/publication/document/'.self::UUID);

		self::assertNotNull($match);
		self::assertSame('publication', $match->registerSlug);
		self::assertSame('document', $match->schemaSlug);
		self::assertSame(self::UUID, $match->identifier);
	}//end testRegisterAndSchemaFromThePath()

	/**
	 * A template without an identifier, or pointing at another app, is skipped with a debug line.
	 *
	 * @return void
	 */
	public function testTemplateWithoutIdentifierIsSkipped(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::exactly(2))->method('debug')->with(self::stringContains('Skipped'));

		$manifest = ['deepLinks' => [
			['registerSlug' => 'planninq', 'schemaSlug' => 'label', 'urlTemplate' => '/apps/planninq/projects'],
			['registerSlug' => 'planninq', 'schemaSlug' => 'task', 'urlTemplate' => '/apps/deck/cards/{uuid}'],
		]];
		$index    = (new AppRouteCompiler(appId: 'planninq', logger: $logger))->compile(manifest: $manifest);

		self::assertSame([], $index->routes);
	}//end testTemplateWithoutIdentifierIsSkipped()

	/**
	 * Other placeholders match one segment and the identifier alone names the object.
	 *
	 * @return void
	 */
	public function testOtherPlaceholdersAreIgnoredForResolution(): void {
		$manifest = ['deepLinks' => [['registerSlug' => 'planninq', 'schemaSlug' => 'task', 'urlTemplate' => '/apps/planninq/projects/{project}/tasks/{uuid}']]];
		$index    = AppRouteIndex::fromManifest(appId: 'planninq', manifest: $manifest);

		self::assertSame(self::UUID, $index->match('/apps/planninq/projects/p-1/tasks/'.self::UUID)?->identifier);
		self::assertNull($index->match('/apps/planninq/projects/p-1/extra/tasks/'.self::UUID));
	}//end testOtherPlaceholdersAreIgnoredForResolution()

	/**
	 * A foreign URL costs only the app-id comparison and never matches.
	 *
	 * @return void
	 */
	public function testForeignUrlDoesNotMatch(): void {
		$index = AppRouteIndex::fromManifest(appId: 'dossiq', manifest: self::dossiq());

		self::assertNull($index->match('/apps/deck/board/1'));
		self::assertNull($index->match('/apps/dossiqx/cases/'.self::UUID));
		self::assertSame('deck', AppRouteIndex::appIdOf('/index.php/apps/deck/#/board/1'));
		self::assertNull(AppRouteIndex::appIdOf('/remote.php/dav/files/admin'));
	}//end testForeignUrlDoesNotMatch()

	/**
	 * The index survives a round trip through its cached array.
	 *
	 * @return void
	 */
	public function testCacheRoundTrip(): void {
		$index    = AppRouteIndex::fromManifest(appId: 'dossiq', manifest: self::dossiq());
		$restored = AppRouteIndex::fromArray(json_decode((string)json_encode($index->toArray()), true));

		self::assertEquals($index, $restored);
		self::assertSame('decision', $restored->match('/apps/dossiq/#/decisions/7')?->schemaSlug);
	}//end testCacheRoundTrip()

	/**
	 * A manifest with malformed entries compiles to no routes instead of failing.
	 *
	 * @return void
	 */
	public function testMalformedManifestYieldsNoRoutes(): void {
		$manifest = ['deepLinks' => 'nope', 'pages' => [['route' => 'relative'], ['id' => 'X', 'type' => 'detail', 'route' => '/x/:id', 'config' => []], 7]];

		self::assertSame([], AppRouteIndex::fromManifest(appId: 'x', manifest: $manifest)->routes);
	}//end testMalformedManifestYieldsNoRoutes()

	/**
	 * A static page declared after a detail page is not shadowed by the detail page's identifier.
	 *
	 * @return void
	 */
	public function testAStaticPageWinsOverALaterDeclaredDetailPage(): void {
		$manifest = [
			'pages' => [
				['id' => 'Case', 'type' => 'detail', 'route' => '/cases/:id', 'config' => ['register' => 'x', 'schema' => 'case']],
				['id' => 'NewCase', 'type' => 'custom', 'route' => '/cases/new'],
			],
		];
		$index    = AppRouteIndex::fromManifest(appId: 'x', manifest: $manifest);

		self::assertSame('NewCase', $index->match('/apps/x/cases/new')?->route->pageId);
		self::assertFalse((bool)$index->match('/apps/x/cases/new')?->isObject());
		self::assertSame('7', $index->match('/apps/x/cases/7')?->identifier);
	}//end testAStaticPageWinsOverALaterDeclaredDetailPage()

	/**
	 * Routes with the same number of placeholders keep their manifest order.
	 *
	 * @return void
	 */
	public function testRoutesWithEqualPlaceholdersKeepManifestOrder(): void {
		$manifest = [
			'pages' => [
				['id' => 'First', 'type' => 'custom', 'route' => '/cases/open'],
				['id' => 'Second', 'type' => 'custom', 'route' => '/cases/closed'],
				['id' => 'Third', 'type' => 'custom', 'route' => '/cases/archived'],
			],
		];
		$pageIds  = array_map(
			static fn ($route): ?string => $route->pageId,
			AppRouteIndex::fromManifest(appId: 'x', manifest: $manifest)->routes
		);

		self::assertSame(expected: ['First', 'First', 'Second', 'Second', 'Third', 'Third'], actual: $pageIds);
	}//end testRoutesWithEqualPlaceholdersKeepManifestOrder()
}//end class
