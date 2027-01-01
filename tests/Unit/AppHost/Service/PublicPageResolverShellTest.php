<?php

/**
 * PublicPageResolver: the public shell of a page an app declares public.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\AppHost\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\AppHost\Service;

use OCA\OpenRegister\AppHost\Service\PublicPageResolver;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Template\PublicTemplateResponse;
use OCP\IInitialStateService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionProperty;

#[CoversClass(\OCA\OpenRegister\AppHost\Service\PublicPageResolver::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class PublicPageResolverShellTest extends TestCase {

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
	 * The shell is the app's index template, rendered as a public page with 200.
	 *
	 * @return void
	 */
	public function testTheShellIsTheAppsPublicIndex(): void {
		$resolver = (new ReflectionClass(PublicPageResolver::class))->newInstanceWithoutConstructor();

		$response = $resolver->publicShell('decidesk');

		$this->assertInstanceOf(PublicTemplateResponse::class, $response);
		$this->assertSame('decidesk', $response->getApp());
		$this->assertSame('index', $response->getTemplateName());
		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}//end testTheShellIsTheAppsPublicIndex()
}//end class
