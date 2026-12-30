<?php

/**
 * AccessLinkPageController: the public page an access link opens, built in full.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\AccessLinkPageController;
use OCA\OpenRegister\Controller\Support\AccessLinkPageControllerServices;
use OCP\AppFramework\Http\Template\PublicTemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IInitialStateService;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

#[CoversClass(\OCA\OpenRegister\Controller\AccessLinkPageController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\AccessLinkPageControllerServices::class)]
class AccessLinkPageControllerShellTest extends TestCase {

	/**
	 * The server container before the test swapped it.
	 *
	 * @var object|null
	 */
	private ?object $originalServer = null;

	/**
	 * Serve an initial-state service, so a public template response can be built.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		if (class_exists(\OC_FakeServer::class) === false
			|| (new ReflectionProperty(\OC::class, 'server'))->getType()?->getName() !== \OC_FakeServer::class
		) {
			$this->markTestSkipped('Needs the pure-unit bootstrap (\OC::$server typed OC_FakeServer).');
		}

		$this->originalServer = \OC::$server;
		$state                = $this->createMock(IInitialStateService::class);
		\OC::$server          = new class($state) extends \OC_FakeServer {
			/**
			 * Constructor.
			 *
			 * @param IInitialStateService $state The service to serve.
			 */
			public function __construct(private IInitialStateService $state) {
			}//end __construct()

			/**
			 * Serve the initial-state service, nothing else.
			 *
			 * @param string $id The service id.
			 *
			 * @return mixed The service, or null.
			 */
			public function get(string $id): mixed {
				return $id === IInitialStateService::class ? $this->state : null;
			}//end get()
		};
	}//end setUp()

	/**
	 * Put the original container back.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		if ($this->originalServer !== null) {
			\OC::$server = $this->originalServer;
		}

		parent::tearDown();
	}//end tearDown()

	/**
	 * The page is a public template titled for the visitor, without the footer.
	 *
	 * @return void
	 */
	public function testThePageIsATitledPublicTemplateWithoutFooter(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'NL: '.$text);
		$state = $this->createMock(IInitialState::class);
		$state->expects($this->once())->method('provideInitialState')->with('accessLinkAnchor', 'anchor-1');

		$response = (new AccessLinkPageController($this->createMock(IRequest::class), new AccessLinkPageControllerServices(initialState: $state, l10n: $l10n)))->show('anchor-1');

		$this->assertInstanceOf(PublicTemplateResponse::class, $response);
		$this->assertSame(AccessLinkPageController::TEMPLATE, $response->getTemplateName());
		$this->assertSame('NL: Shared with you', $response->getHeaderTitle());
		$this->assertFalse($response->getFooterVisible());
	}//end testThePageIsATitledPublicTemplateWithoutFooter()
}//end class
