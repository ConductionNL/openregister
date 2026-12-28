<?php

/**
 * Unit tests for XwikiProvider.
 *
 * Covers:
 *  - metadata matches the leaf spec (id / label / icon / group /
 *    requiredApp / storage strategy / OpenConnector source)
 *  - authRequirements() reports the external-config-via-OpenConnector
 *    shape
 *  - isEnabled() mirrors IAppManager::isInstalled('openconnector')
 *  - list() / get() / create() / update() / delete() delegate to
 *    ExternalIntegrationRouter with the right method + path + context,
 *    and list()/get()/create()/update() normalise rows (id / title /
 *    space / page / breadcrumb fallback / url / content)
 *  - health() defers to router->probe()
 *
 * The upstream call path itself (OpenConnector → XWiki REST) is
 * exercised by integration tests; here the router is mocked so we
 * assert the provider's own contract.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration\Providers
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/integration-xwiki/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration\Providers;

use OCA\OpenRegister\Db\XwikiLink;
use OCA\OpenRegister\Service\Integration\UpstreamRequest;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Db\XwikiLinkMapper;
use OCA\OpenRegister\Exception\ProviderUnavailableException;
use OCA\OpenRegister\Service\Integration\ExternalIntegrationRouter;
use OCA\OpenRegister\Service\Integration\Providers\XwikiProvider;
use OCP\App\IAppManager;
use OCP\IL10N;
use OCA\OpenRegister\Service\Integration\IntegrationRegistry;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Unit tests for XwikiProvider.
 */
class XwikiProviderTest extends TestCase {

	/**
	 * @var ExternalIntegrationRouter&\PHPUnit\Framework\MockObject\MockObject
	 */
	private $router;

	/**
	 * @var IAppManager&\PHPUnit\Framework\MockObject\MockObject
	 */
	private $appManager;

	private XwikiProvider $provider;

	protected function setUp(): void {
		parent::setUp();
		$this->router = $this->createMock(ExternalIntegrationRouter::class);
		$this->appManager = $this->createMock(IAppManager::class);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$this->provider = new XwikiProvider(routing: new \OCA\OpenRegister\Service\Integration\Providers\ConnectorRouting($this->router, $this->appManager, $l10n));
	}//end setUp()

	public function testMetadataMatchesLeafSpec(): void {
		$this->assertSame('xwiki', $this->provider->getId());
		$this->assertSame('Articles', $this->provider->getLabel());
		$this->assertSame('FileDocumentMultiple', $this->provider->getIcon());
		$this->assertSame('external', $this->provider->getGroup());
		// The CANONICAL name: this fixture's app manager reports nothing
		// installed, so FleetAppId finds neither spelling and falls back.
		// The installed-id direction is asserted in
		// LeafProvidersMetadataTest::testOpenProjectProviderMetadata*.
		$this->assertSame('integriq', $this->provider->getRequiredApp());
		$this->assertSame('external', $this->provider->getStorageStrategy());
		$this->assertSame('xwiki', $this->provider->getOpenConnectorSource());
		$this->assertNull($this->provider->requiresPermission());
	}//end testMetadataMatchesLeafSpec()

	public function testTheRegistryListsTheXwikiProviderAsExternalViaItsOpenConnectorSource(): void {
		$registry = new IntegrationRegistry(new NullLogger());
		$this->assertTrue($registry->addProvider($this->provider));

		$this->assertContains('xwiki', $registry->listIds());
		$listed = $registry->get('xwiki');
		$this->assertSame('external', $listed?->getStorageStrategy());
		$this->assertSame('xwiki', $listed?->getOpenConnectorSource());
	}//end testTheRegistryListsTheXwikiProviderAsExternalViaItsOpenConnectorSource()

	public function testAuthRequirementsAreExternalViaOpenConnector(): void {
		$auth = $this->provider->authRequirements();
		$this->assertSame('external', $auth['type']);
		$this->assertSame('openconnector', $auth['configuredVia']);
		$this->assertSame('xwiki', $auth['source']);
		$this->assertContains('basic', $auth['supports']);
		$this->assertContains('oauth2', $auth['supports']);
	}//end testAuthRequirementsAreExternalViaOpenConnector()

	public function testIsEnabledMirrorsOpenConnectorInstall(): void {
		$this->appManager->method('isInstalled')->willReturnCallback(
			static fn (string $id): bool => ($id === 'openconnector' && true === true)
		);
		$this->assertTrue($this->provider->isEnabled());

		$appManager2 = $this->createMock(IAppManager::class);
		$appManager2->method('isInstalled')->willReturnCallback(
			static fn (string $id): bool => ($id === 'openconnector' && false === true)
		);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$disabled = new XwikiProvider(new \OCA\OpenRegister\Service\Integration\Providers\ConnectorRouting($this->router, $appManager2, $l10n));
		$this->assertFalse($disabled->isEnabled());
	}//end testIsEnabledMirrorsOpenConnectorInstall()

	public function testListDelegatesToRouterWithContextAndNormalisesRows(): void {
		$this->router->expects($this->once())
			->method('call')
			->with(
					$this->provider,
					new UpstreamRequest(
						method: 'GET',
						path: '',
						options: ['query' => ['_search' => 'foo', 'register' => 'r1', 'schema' => 's1', 'object' => 'obj-1'], 'headers' => ['Accept' => 'application/json']]
					)
				)
			->willReturn([
				'results' => [
					[
						'id' => 'Departments.Legal.Handbook',
						'title' => 'Handbook',
						'space' => 'Departments.Legal',
						'name' => 'Handbook',
						'xwikiAbsoluteUrl' => 'https://wiki.example.org/bin/view/Departments/Legal/Handbook',
						'breadcrumb' => ['Wiki', 'Departments', 'Legal', 'Handbook'],
					],
					[
						// No breadcrumb supplied — provider builds one from space + title.
						'reference' => 'Sales.Pitch',
						'title' => 'Pitch',
						'space' => 'Sales',
					],
				],
			]);

		$rows = $this->provider->list(new ObjectRef(register: 'r1', schema: 's1', id: 'obj-1'), ['_search' => 'foo']);

		$this->assertCount(2, $rows);
		$this->assertSame('Departments.Legal.Handbook', $rows[0]['id']);
		$this->assertSame('Handbook', $rows[0]['title']);
		$this->assertSame(['Wiki', 'Departments', 'Legal', 'Handbook'], $rows[0]['breadcrumb']);
		$this->assertSame('https://wiki.example.org/bin/view/Departments/Legal/Handbook', $rows[0]['url']);
		// Second row: breadcrumb derived from "Sales" space + "Pitch" title.
		$this->assertSame('Sales.Pitch', $rows[1]['id']);
		$this->assertSame(['Sales', 'Pitch'], $rows[1]['breadcrumb']);
	}//end testListDelegatesToRouterWithContextAndNormalisesRows()

	public function testListAcceptsBareArrayResponse(): void {
		$this->router->method('call')->willReturn([
			['reference' => 'A.B', 'title' => 'B', 'space' => 'A'],
		]);
		$rows = $this->provider->list(new ObjectRef(register: 'r', schema: 's', id: 'o'));
		$this->assertCount(1, $rows);
		$this->assertSame('A.B', $rows[0]['id']);
	}//end testListAcceptsBareArrayResponse()

	public function testListAcceptsRawXwikiPageSummariesEnvelope(): void {
		// Shape returned by XWiki's REST API: GET /rest/wikis/<wiki>/spaces/<Space>/pages.
		$this->router->method('call')->willReturn([
			'links' => [],
			'pageSummaries' => [
				[
					'id' => 'xwiki:Sandbox.IntegrationTest',
					'fullName' => 'Sandbox.IntegrationTest',
					'wiki' => 'xwiki',
					'space' => 'Sandbox',
					'name' => 'IntegrationTest',
					'title' => 'Integration Test Page',
					'links' => [
						['rel' => 'http://www.xwiki.org/rel/space', 'href' => 'http://wiki/rest/wikis/xwiki/spaces/Sandbox'],
						['rel' => 'http://www.xwiki.org/rel/page', 'href' => 'http://wiki/rest/wikis/xwiki/spaces/Sandbox/pages/IntegrationTest'],
					],
				],
			],
		]);

		$rows = $this->provider->list(new ObjectRef(register: 'decidesk', schema: 'meeting', id: 'obj-1'));

		$this->assertCount(1, $rows);
		$this->assertSame('xwiki:Sandbox.IntegrationTest', $rows[0]['id']);
		$this->assertSame('Integration Test Page', $rows[0]['title']);
		$this->assertSame('Sandbox', $rows[0]['space']);
		$this->assertSame('IntegrationTest', $rows[0]['page']);
		$this->assertSame(['Sandbox', 'Integration Test Page'], $rows[0]['breadcrumb']);
		// url falls back to the rel="/rel/page" href from the links array.
		$this->assertSame('http://wiki/rest/wikis/xwiki/spaces/Sandbox/pages/IntegrationTest', $rows[0]['url']);
	}//end testListAcceptsRawXwikiPageSummariesEnvelope()

	public function testListReturnsEmptyForEnvelopeWithNoRowsKey(): void {
		// An assoc response with no recognised rows key (e.g. XWiki's
		// top-level wiki/space representation) must not be iterated as rows.
		$this->router->method('call')->willReturn(['links' => [['rel' => 'x', 'href' => 'y']], 'syntaxes' => ['xwiki/2.1']]);
		$this->assertSame([], $this->provider->list(new ObjectRef(register: 'r', schema: 's', id: 'o')));
	}//end testListReturnsEmptyForEnvelopeWithNoRowsKey()

	public function testGetFetchesEncodedReference(): void {
		$this->router->expects($this->once())
			->method('call')
			->with(
					$this->provider,
					new UpstreamRequest(
						method: 'GET',
						path: rawurlencode('Space.Page'),
						options: ['query' => ['register' => 'r', 'schema' => 's', 'object' => 'o'], 'headers' => ['Accept' => 'application/json']]
					)
				)
			->willReturn(['reference' => 'Space.Page', 'title' => 'Page', 'content' => '<p>hello</p>']);

		$row = $this->provider->get(new ObjectRef(register: 'r', schema: 's', id: 'o'), 'Space.Page');
		$this->assertSame('Space.Page', $row['id']);
		$this->assertSame('<p>hello</p>', $row['content']);
	}//end testGetFetchesEncodedReference()

	public function testCreateMergesContextIntoBodyAndNormalises(): void {
		$this->router->expects($this->once())
			->method('call')
			->with(
					$this->provider,
					new UpstreamRequest(
						method: 'POST',
						path: '',
						options: ['body' => ['reference' => 'https://wiki/bin/view/X/Y', 'register' => 'r', 'schema' => 's', 'object' => 'o'], 'headers' => ['Accept' => 'application/json', 'Content-Type' => 'application/json']]
					)
				)
			->willReturn(['reference' => 'X.Y', 'title' => 'Y', 'space' => 'X']);

		$row = $this->provider->create(new ObjectRef(register: 'r', schema: 's', id: 'o'), ['reference' => 'https://wiki/bin/view/X/Y']);
		$this->assertSame('X.Y', $row['id']);
		$this->assertSame('Y', $row['title']);
	}//end testCreateMergesContextIntoBodyAndNormalises()

	public function testUpdatePutsEncodedReference(): void {
		$this->router->expects($this->once())
			->method('call')
			->with(
					$this->provider,
					new UpstreamRequest(
						method: 'PUT',
						path: rawurlencode('Old.Ref'),
						options: ['body' => ['reference' => 'New.Ref', 'register' => 'r', 'schema' => 's', 'object' => 'o'], 'headers' => ['Accept' => 'application/json', 'Content-Type' => 'application/json']]
					)
				)
			->willReturn(['reference' => 'New.Ref', 'title' => 'New']);

		$row = $this->provider->update(new ObjectRef(register: 'r', schema: 's', id: 'o'), 'Old.Ref', ['reference' => 'New.Ref']);
		$this->assertSame('New.Ref', $row['id']);
	}//end testUpdatePutsEncodedReference()

	public function testDeleteCallsRouterWithDeleteAndContext(): void {
		$this->router->expects($this->once())
			->method('call')
			->with(
					$this->provider,
					new UpstreamRequest(
						method: 'DELETE',
						path: rawurlencode('Space.Page'),
						options: ['query' => ['register' => 'r', 'schema' => 's', 'object' => 'o'], 'headers' => ['Accept' => 'application/json']]
					)
				)
			->willReturn([]);

		$this->provider->delete(new ObjectRef(register: 'r', schema: 's', id: 'o'), 'Space.Page');
	}//end testDeleteCallsRouterWithDeleteAndContext()

	public function testListReadsLinkTableFirstWhenMapperWiredAndObjectContext(): void {
		// Tier-2: with a link mapper + object context, list() reads the
		// local link rows (so the tab survives an upstream outage) and
		// enriches each from xWiki best-effort.
		$link = new XwikiLink();
		$link->setPageReference('Sales.Pitch');
		$link->setTitle('Cached Pitch');
		$link->setSpace('Sales');
		$link->setUrl('https://wiki/cached');

		$mapper = $this->getMockBuilder(XwikiLinkMapper::class)
			->disableOriginalConstructor()
			->onlyMethods(['findByObjectUuid'])
			->getMock();
		$mapper->method('findByObjectUuid')->with('obj-1')->willReturn([$link]);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		// Enrichment GET returns live values that override the cache.
		$this->router->method('call')->willReturn(
			['reference' => 'Sales.Pitch', 'title' => 'Live Pitch', 'space' => 'Sales', 'url' => 'https://wiki/live']
		);

		$provider = new XwikiProvider(new \OCA\OpenRegister\Service\Integration\Providers\ConnectorRouting($this->router, $this->appManager, $l10n), $mapper);
		$rows = $provider->list(new ObjectRef(register: 'decidesk', schema: 'meeting', id: 'obj-1'));

		$this->assertCount(1, $rows);
		$this->assertSame('Sales.Pitch', $rows[0]['reference']);
		$this->assertSame('Live Pitch', $rows[0]['title']);
		$this->assertSame('https://wiki/live', $rows[0]['url']);
	}//end testListReadsLinkTableFirstWhenMapperWiredAndObjectContext()

	public function testListFallsBackToCachedRowWhenUpstreamFails(): void {
		$link = new XwikiLink();
		$link->setPageReference('Sales.Pitch');
		$link->setTitle('Cached Pitch');
		$link->setSpace('Sales');
		$link->setUrl('https://wiki/cached');

		$mapper = $this->getMockBuilder(XwikiLinkMapper::class)
			->disableOriginalConstructor()
			->onlyMethods(['findByObjectUuid'])
			->getMock();
		$mapper->method('findByObjectUuid')->with('obj-1')->willReturn([$link]);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$this->router->method('call')->willThrowException(new \RuntimeException('upstream down'));

		$provider = new XwikiProvider(new \OCA\OpenRegister\Service\Integration\Providers\ConnectorRouting($this->router, $this->appManager, $l10n), $mapper);
		$rows = $provider->list(new ObjectRef(register: 'decidesk', schema: 'meeting', id: 'obj-1'));

		$this->assertCount(1, $rows);
		$this->assertSame('Sales.Pitch', $rows[0]['reference']);
		// Cached title is retained when the upstream is unreachable.
		$this->assertSame('Cached Pitch', $rows[0]['title']);
	}//end testListFallsBackToCachedRowWhenUpstreamFails()

	public function testListSurfacesXwikisRefusalInsteadOfTheCachedRow(): void {
		$link = new XwikiLink();
		$link->setPageReference('Sales.Pitch');
		$link->setTitle('Cached Pitch');

		$mapper = $this->getMockBuilder(XwikiLinkMapper::class)
			->disableOriginalConstructor()
			->onlyMethods(['findByObjectUuid'])
			->getMock();
		$mapper->method('findByObjectUuid')->with('obj-1')->willReturn([$link]);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$this->router->method('call')->willThrowException(
			new ProviderUnavailableException('forbidden', ProviderUnavailableException::CAUSE_PROVIDER_AUTH, null, 403)
		);

		$provider = new XwikiProvider(new \OCA\OpenRegister\Service\Integration\Providers\ConnectorRouting($this->router, $this->appManager, $l10n), $mapper);

		try {
			$provider->list(new ObjectRef(register: 'decidesk', schema: 'meeting', id: 'obj-1'));
			$this->fail('XWiki\'s refusal must reach the caller, not the cached row');
		} catch (ProviderUnavailableException $e) {
			$this->assertSame(ProviderUnavailableException::CAUSE_PROVIDER_AUTH, $e->getCause());
			$this->assertSame(403, $e->getUpstreamStatus());
		}
	}//end testListSurfacesXwikisRefusalInsteadOfTheCachedRow()

	public function testListKeepsTheCachedRowWhenXwikiAnswersWithAnOutage(): void {
		$link = new XwikiLink();
		$link->setPageReference('Sales.Pitch');
		$link->setTitle('Cached Pitch');

		$mapper = $this->getMockBuilder(XwikiLinkMapper::class)
			->disableOriginalConstructor()
			->onlyMethods(['findByObjectUuid'])
			->getMock();
		$mapper->method('findByObjectUuid')->with('obj-1')->willReturn([$link]);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$this->router->method('call')->willThrowException(
			new ProviderUnavailableException('down', ProviderUnavailableException::CAUSE_UPSTREAM_SERVICE_DOWN, null, 503)
		);

		$provider = new XwikiProvider(new \OCA\OpenRegister\Service\Integration\Providers\ConnectorRouting($this->router, $this->appManager, $l10n), $mapper);
		$rows = $provider->list(new ObjectRef(register: 'decidesk', schema: 'meeting', id: 'obj-1'));

		$this->assertCount(1, $rows);
		$this->assertSame('Cached Pitch', $rows[0]['title']);
	}//end testListKeepsTheCachedRowWhenXwikiAnswersWithAnOutage()

	public function testHealthDefersToRouterProbe(): void {
		$this->router->expects($this->once())
			->method('probe')
			->with($this->provider)
			->willReturn(['status' => 'unavailable', 'authStatus' => 'expired', 'message' => 'token refresh failed']);

		$health = $this->provider->health();
		$this->assertSame('unavailable', $health['status']);
		$this->assertSame('expired', $health['authStatus']);
		$this->assertSame('token refresh failed', $health['message']);
	}//end testHealthDefersToRouterProbe()

}//end class
