<?php

/**
 * Unit tests for IntegrationFailureResponses.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\IntegrationFailureResponses;
use OCA\OpenRegister\Controller\Support\ObjectIntegrationRoute;
use OCA\OpenRegister\Exception\NotImplementedException;
use OCA\OpenRegister\Exception\ProviderUnavailableException;
use OCA\OpenRegister\Service\Integration\IntegrationCatalogueInterface;
use OCP\AppFramework\Http;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Each provider failure answers its own status.
 *
 * @spec openspec/changes/integrations-refusal-403/specs/generic-integrations/spec.md#requirement-the-object-integrations-endpoint-answers-a-provider-refusal-with-403
 */
class IntegrationFailureResponsesTest extends TestCase {

	/** @var IntegrationCatalogueInterface&MockObject */
	private IntegrationCatalogueInterface $registry;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	private IntegrationFailureResponses $responses;

	protected function setUp(): void {
		parent::setUp();
		$this->registry = $this->createMock(IntegrationCatalogueInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->responses = new IntegrationFailureResponses(registry: $this->registry, logger: $this->logger);
	}//end setUp()

	public function testAProviderRefusalAnswers403WithItsCause(): void {
		$response = $this->responses->respond(
			new ProviderUnavailableException('no rights on that page', ProviderUnavailableException::CAUSE_PROVIDER_AUTH),
			'xwiki'
		);

		self::assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		self::assertSame(
			['message' => 'no rights on that page', 'code' => Http::STATUS_FORBIDDEN, 'details' => ['cause' => 'provider-auth']],
			$response->getData()
		);
	}//end testAProviderRefusalAnswers403WithItsCause()

	public function testAnOutageAnswers503WithItsCause(): void {
		$response = $this->responses->respond(
			new ProviderUnavailableException('down', ProviderUnavailableException::CAUSE_OPENCONNECTOR_DOWN),
			'xwiki'
		);

		self::assertSame(Http::STATUS_SERVICE_UNAVAILABLE, $response->getStatus());
		self::assertSame('openconnector-down', $response->getData()['details']['cause']);
	}//end testAnOutageAnswers503WithItsCause()

	public function testAnUnknownIntegrationAnswers404(): void {
		$this->registry->method('get')->willReturn(null);

		$response = $this->responses->respond(new NotImplementedException(message: 'not registered'), 'nope');

		self::assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		self::assertSame(['message' => 'not registered'], $response->getData());
	}//end testAnUnknownIntegrationAnswers404()

	public function testANotFoundFailureAnswers404(): void {
		$response = $this->responses->respond(new RuntimeException('no such page', Http::STATUS_NOT_FOUND), 'xwiki');

		self::assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}//end testANotFoundFailureAnswers404()

	public function testAnyOtherFailureIsLoggedAndAnswersAStatic500(): void {
		$this->logger->expects(self::once())->method('error')->with(self::stringContains('dispatch failed for xwiki'));

		$response = $this->responses->respond(new RuntimeException('secret internals'), 'xwiki');

		self::assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		self::assertSame(['message' => 'Integration call failed'], $response->getData());
	}//end testAnyOtherFailureIsLoggedAndAnswersAStatic500()

	public function testTheRouteNamesTheObjectForTheAccessGuards(): void {
		$link = (new ObjectIntegrationRoute(register: 'r', schema: 's', id: 'o', integrationId: 'xwiki'))->link();

		self::assertSame(['r', 's', 'o'], [$link->register, $link->schema, $link->id]);
	}//end testTheRouteNamesTheObjectForTheAccessGuards()
}//end class
