<?php

/**
 * Unit tests for MessageDispatchProvider.
 *
 * Covers:
 *  - metadata matches the send-leaf spec (id / label / icon / group /
 *    requiredApp / storage strategy / default OpenConnector source)
 *  - authRequirements() reports the external-config-via-OpenConnector
 *    apikey shape with the five allowed messaging sources
 *  - isEnabled() mirrors IAppManager::isInstalled('openconnector')
 *  - dispatch() delegates to ExternalIntegrationRouter with POST + the
 *    caller-composed body + path, sets the per-call source so the router
 *    resolves it via getOpenConnectorSource(), and resets it afterwards
 *  - dispatch() rejects a source slug outside the fixed allow-list before
 *    the router is touched (no SSRF / source-confusion surface)
 *  - the 4-state degraded contract: a ProviderUnavailableException from
 *    the router becomes a `{ unavailable, cause }` descriptor (never a
 *    fatal) (AD-23)
 *  - list() is empty (send-only leaf) and health() defers to router->probe()
 *
 * The upstream call path itself (OpenConnector → provider REST) is
 * exercised by integration tests; here the router is mocked so we assert
 * the provider's own contract.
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
 * @spec openspec/changes/archive/2026-10-05-messaging-dispatch-leaf/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration\Providers;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- test method names + arrange/act/assert structure make intent obvious; matches KvkProviderTest convention.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers take positional args by convention; mirroring KvkProviderTest in this repo.

use OCA\OpenRegister\Exception\ProviderUnavailableException;
use OCA\OpenRegister\Service\Integration\UpstreamRequest;
use OCA\OpenRegister\Kernel\Contracts\Notifications\OutboundMessage;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Integration\ExternalIntegrationRouter;
use OCA\OpenRegister\Service\Integration\Providers\MessageDispatchProvider;
use OCP\App\IAppManager;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Unit tests for MessageDispatchProvider.
 */
class MessageDispatchProviderTest extends TestCase {

	/**
	 * Mocked external-call router.
	 *
	 * @var ExternalIntegrationRouter&\PHPUnit\Framework\MockObject\MockObject
	 */
	private $router;

	/**
	 * Mocked NC app manager.
	 *
	 * @var IAppManager&\PHPUnit\Framework\MockObject\MockObject
	 */
	private $appManager;

	/**
	 * System under test.
	 *
	 * @var MessageDispatchProvider
	 */
	private MessageDispatchProvider $provider;

	protected function setUp(): void {
		parent::setUp();
		$this->router = $this->createMock(ExternalIntegrationRouter::class);
		$this->appManager = $this->createMock(IAppManager::class);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$logger = $this->createMock(LoggerInterface::class);

		$this->provider = new MessageDispatchProvider(routing: new \OCA\OpenRegister\Service\Integration\Providers\ConnectorRouting($this->router, $this->appManager, $l10n), logger: $logger);
	}//end setUp()

	public function testMetadataMatchesLeafSpec(): void {
		$this->assertSame('message-dispatch', $this->provider->getId());
		$this->assertSame('Outbound messaging (SMS / WhatsApp)', $this->provider->getLabel());
		$this->assertSame('MessageText', $this->provider->getIcon());
		$this->assertSame('external', $this->provider->getGroup());
		// The CANONICAL name: this fixture's app manager reports nothing
		// installed, so FleetAppId finds neither spelling and falls back.
		// The installed-id direction is asserted in
		// LeafProvidersMetadataTest::testOpenProjectProviderMetadata*.
		$this->assertSame('integriq', $this->provider->getRequiredApp());
		$this->assertSame('external', $this->provider->getStorageStrategy());
		// Default advertised source (the real target is per-call).
		$this->assertSame('whatsapp-cloud-api', $this->provider->getOpenConnectorSource());
		$this->assertSame('whatsapp-cloud-api', MessageDispatchProvider::SOURCE_ID);
	}//end testMetadataMatchesLeafSpec()

	public function testAllowedSourcesAreTheSeededSlugs(): void {
		$this->assertSame(
			['cmcom-sms', 'messagebird-sms', 'twilio-sms', 'whatsapp-cloud-api', 'whatsapp-bsp', 'smtp-mail'],
			MessageDispatchProvider::ALLOWED_SOURCES
		);
	}//end testAllowedSourcesAreTheSeededSlugs()

	public function testAuthRequirementsAreExternalApiKeyViaOpenConnector(): void {
		$auth = $this->provider->authRequirements();
		$this->assertSame('external', $auth['type']);
		$this->assertSame('openconnector', $auth['configuredVia']);
		$this->assertContains('apikey', $auth['supports']);
		$this->assertContains('twilio-sms', $auth['sources']);
		$this->assertContains('whatsapp-cloud-api', $auth['sources']);
	}//end testAuthRequirementsAreExternalApiKeyViaOpenConnector()

	public function testIsEnabledMirrorsOpenConnectorInstall(): void {
		$this->appManager->method('isInstalled')->willReturnCallback(
			static fn (string $id): bool => ($id === 'openconnector' && true === true)
		);
		$this->assertTrue($this->provider->isEnabled());
	}//end testIsEnabledMirrorsOpenConnectorInstall()

	public function testListIsEmptyForSendOnlyLeaf(): void {
		$this->router->expects($this->never())->method('call');
		$this->assertSame([], $this->provider->list(new ObjectRef(register: '', schema: '', id: ''), ['_search' => 'x']));
	}//end testListIsEmptyForSendOnlyLeaf()

	public function testDispatchDelegatesPostToRouterWithBodyAndPath(): void {
		$body = ['From' => '+31600000000', 'To' => '+31611111111', 'Body' => 'Hi'];

		$this->router->expects($this->once())
			->method('call')
			->with(
				$this->provider,
				$this->callback(
					static function (UpstreamRequest $request) use ($body): bool {
						if ($request->method !== 'POST' || $request->path !== '2010-04-01/Accounts/ACxxxx/Messages.json') {
							return false;
						}

						$opts = $request->options;
						return $opts['body'] === $body
							&& ($opts['headers']['Accept'] ?? null) === 'application/json'
							&& ($opts['headers']['Content-Type'] ?? null) === 'application/x-www-form-urlencoded';
					}
				)
			)
			->willReturn(['sid' => 'SMxxxx', 'status' => 'queued']);

		$result = $this->provider->dispatch(source: 'twilio-sms', message: new OutboundMessage(path: '2010-04-01/Accounts/ACxxxx/Messages.json', body: $body, headers: ['Content-Type' => 'application/x-www-form-urlencoded']));

		$this->assertSame('sent', $result['status']);
		$this->assertSame('twilio-sms', $result['source']);
		$this->assertSame('SMxxxx', $result['response']['sid']);
	}//end testDispatchDelegatesPostToRouterWithBodyAndPath()

	public function testDispatchSetsAndResetsTheTargetSource(): void {
		$this->router->method('call')->willReturn(['ok' => true]);

		$this->provider->dispatch(source: 'cmcom-sms', message: new OutboundMessage(path: 'message', body: ['x' => 1]));

		// After dispatch the per-call source is reset to the advertised
		// default, so a later contract caller (health/probe) never inherits
		// a stale source.
		$this->assertSame('whatsapp-cloud-api', $this->provider->getOpenConnectorSource());
	}//end testDispatchSetsAndResetsTheTargetSource()

	public function testTheRouterSeesThePerCallSourceDuringDispatch(): void {
		$seen = [];
		$this->router->expects($this->once())->method('call')->willReturnCallback(
			function (object $provider) use (&$seen): array {
				$seen[] = $provider->getOpenConnectorSource();
				return ['ok' => true];
			}
		);

		$this->provider->dispatch(source: 'cmcom-sms', message: new OutboundMessage(path: 'message', body: ['x' => 1]));

		// The router resolves the source through the provider while the call
		// runs, so the provider's own getOpenConnectorSource() must answer the
		// per-call source, not the advertised default.
		$this->assertSame(['cmcom-sms'], $seen);
	}//end testTheRouterSeesThePerCallSourceDuringDispatch()

	public function testDispatchRejectsUnknownSourceBeforeRouter(): void {
		$this->router->expects($this->never())->method('call');

		$result = $this->provider->dispatch(source: 'evil-source', message: new OutboundMessage(path: 'send', body: ['x' => 1]));

		$this->assertTrue($result['unavailable']);
		$this->assertSame('openconnector-source-missing', $result['cause']);
	}//end testDispatchRejectsUnknownSourceBeforeRouter()

	public function testDispatchDegradesOnSourceMissing(): void {
		$this->router->method('call')->willThrowException(
			new ProviderUnavailableException(
				'no source',
				ProviderUnavailableException::CAUSE_OPENCONNECTOR_SOURCE_MISSING
			)
		);

		$result = $this->provider->dispatch(source: 'whatsapp-cloud-api', message: new OutboundMessage(path: 'PNID/messages', body: ['x' => 1]));
		$this->assertTrue($result['unavailable']);
		$this->assertSame('openconnector-source-missing', $result['cause']);
	}//end testDispatchDegradesOnSourceMissing()

	public function testDispatchDegradesOnUpstreamDown(): void {
		$this->router->method('call')->willThrowException(
			new ProviderUnavailableException(
				'down',
				ProviderUnavailableException::CAUSE_UPSTREAM_SERVICE_DOWN
			)
		);

		$result = $this->provider->dispatch(source: 'messagebird-sms', message: new OutboundMessage(path: 'messages', body: ['x' => 1]));
		$this->assertTrue($result['unavailable']);
		$this->assertSame('upstream-service-down', $result['cause']);
		// Source still reset even on the degraded path.
		$this->assertSame('whatsapp-cloud-api', $this->provider->getOpenConnectorSource());
	}//end testDispatchDegradesOnUpstreamDown()

	public function testDispatchDegradesOnATransportFailure(): void {
		$this->router->method('call')->willThrowException(new \RuntimeException('connection reset'));

		$result = $this->provider->dispatch(source: 'twilio-sms', message: new OutboundMessage(path: 'messages', body: ['x' => 1]));
		$this->assertSame(['unavailable' => true, 'cause' => 'upstream-service-down'], $result);
		$this->assertSame('whatsapp-cloud-api', $this->provider->getOpenConnectorSource());
	}//end testDispatchDegradesOnATransportFailure()

	public function testHealthDefersToRouterProbe(): void {
		$probe = ['status' => 'ok', 'authStatus' => 'configured', 'message' => null];
		$this->router->expects($this->once())->method('probe')->with($this->provider)->willReturn($probe);
		$this->assertSame($probe, $this->provider->health());
	}//end testHealthDefersToRouterProbe()

	public function testTheReleaseFormOfDispatchSendsTheSameRequest(): void {
		$requests = [];
		$this->router->method('call')->willReturnCallback(
			static function (...$args) use (&$requests): array {
				$requests[] = $args;
				return ['ok' => true];
			}
		);

		$this->provider->dispatch(source: 'cmcom-sms', message: new OutboundMessage(path: 'message', body: ['x' => 1], headers: ['X' => 'y']));
		$this->provider->dispatch(source: 'cmcom-sms', body: ['x' => 1], path: 'message', headers: ['X' => 'y']);
		$this->provider->dispatch('cmcom-sms', ['x' => 1], 'message', ['X' => 'y']);

		$this->assertCount(3, $requests);
		$this->assertEquals($requests[0], $requests[1]);
		$this->assertEquals($requests[0], $requests[2]);
	}//end testTheReleaseFormOfDispatchSendsTheSameRequest()

	public function testASentEmailAnswersWithTheMessageIdItLeftWith(): void {
		$this->router->expects($this->once())->method('call')->with(
			$this->provider,
			$this->callback(static fn (UpstreamRequest $request): bool => ($request->options['headers']['Message-ID'] ?? null) === '<abc@example.org>')
		)->willReturn(['queued' => true]);

		$result = $this->provider->dispatch(
			source: 'smtp-mail',
			message: new OutboundMessage(path: '', body: ['to' => ['a@example.org']], headers: ['Message-ID' => '<abc@example.org>'])
		);

		$this->assertSame(['status' => 'sent', 'source' => 'smtp-mail', 'response' => ['queued' => true], 'messageId' => '<abc@example.org>'], $result);
	}//end testASentEmailAnswersWithTheMessageIdItLeftWith()

	public function testAMessageWithoutAMessageIdOrThatDidNotLeaveAnswersAsBefore(): void {
		$this->router->method('call')->willReturnOnConsecutiveCalls(
			['sid' => 'SM1'],
			$this->throwException(new \RuntimeException('down'))
		);

		$sms = $this->provider->dispatch(source: 'twilio-sms', message: new OutboundMessage(path: 'Messages.json', body: ['x' => 1]));
		$mail = $this->provider->dispatch(source: 'smtp-mail', message: new OutboundMessage(path: '', body: ['x' => 1], headers: ['Message-ID' => '<abc@example.org>']));

		$this->assertArrayNotHasKey('messageId', $sms);
		$this->assertSame('sent', $sms['status']);
		$this->assertArrayNotHasKey('messageId', $mail);
		$this->assertTrue($mail['unavailable']);
	}//end testAMessageWithoutAMessageIdOrThatDidNotLeaveAnswersAsBefore()

	/**
	 * The configuration of an allowed source is read with that source as the target, and the
	 * advertised default comes back afterwards.
	 *
	 * @return void
	 */
	public function testConfigurationOfReadsTheChosenSource(): void {
		$seen = null;
		$this->router->expects($this->once())
			->method('sourceConfiguration')
			->willReturnCallback(function ($provider) use (&$seen): array {
				$seen = $provider->getOpenConnectorSource();
				return ['smsPath' => '/messages', 'smsSender' => 'Gemeente'];
			});

		$this->assertSame(['smsPath' => '/messages', 'smsSender' => 'Gemeente'], $this->provider->configurationOf(' messagebird-sms '));
		$this->assertSame('messagebird-sms', $seen);
		$this->assertSame(MessageDispatchProvider::SOURCE_ID, $this->provider->getOpenConnectorSource());
	}//end testConfigurationOfReadsTheChosenSource()

	/**
	 * An unknown source is never read, and a missing source gives an empty configuration.
	 *
	 * @return void
	 */
	public function testConfigurationOfAnUnknownOrMissingSourceIsEmpty(): void {
		$this->router->expects($this->once())
			->method('sourceConfiguration')
			->willThrowException(new ProviderUnavailableException('no source', ProviderUnavailableException::CAUSE_OPENCONNECTOR_SOURCE_MISSING));

		$this->assertSame([], $this->provider->configurationOf('evil-source'));
		$this->assertSame([], $this->provider->configurationOf('twilio-sms'));
	}//end testConfigurationOfAnUnknownOrMissingSourceIsEmpty()
}//end class
