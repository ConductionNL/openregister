<?php

/**
 * PublicFormPageController with a server container that can build the public page:
 * the title, the footer, the 404 for a form that is not open, and the robots
 * header each indexable declaration answers.
 *
 * PublicFormPageControllerTest runs the same controller without a container and
 * so skips everything after the page is built; this test serves the service
 * PublicTemplateResponse reaches for (and the request and session its headers read), as
 * AccessLinkPageControllerShellTest does.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/form-and-journey-registry/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\PublicFormPageController;
use OCA\OpenRegister\Service\Form\PublicFormDefinition;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Template\PublicTemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IInitialStateService;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

#[CoversClass(\OCA\OpenRegister\Controller\PublicFormPageController::class)]
class PublicFormPageControllerShellTest extends TestCase {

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
		$request              = $this->createMock(IRequest::class);
		$request->method('getId')->willReturn('request-1');
		$session = $this->createMock(IUserSession::class);
		\OC::$server = new class($state, $request, $session) extends \OC_FakeServer {
			/**
			 * Constructor.
			 *
			 * @param IInitialStateService $state   The service to serve.
			 * @param IRequest             $request The request the headers name.
			 * @param IUserSession         $session A visitor's session: nobody signed in.
			 */
			public function __construct(
				private IInitialStateService $state,
				private IRequest $request,
				private IUserSession $session,
			) {
			}//end __construct()

			/**
			 * Serve the initial-state service, the request and the session, nothing else.
			 *
			 * @param string $id The service id.
			 *
			 * @return mixed The service, or null.
			 */
			public function get(string $id): mixed {
				return match ($id) {
					IInitialStateService::class => $this->state,
					IRequest::class => $this->request,
					IUserSession::class => $this->session,
					default => null,
				};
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
	 * The page for what the form reader answers.
	 *
	 * @param array<string, mixed>|null $form What the reader answers.
	 *
	 * @return PublicTemplateResponse The page.
	 */
	private function show(?array $form): PublicTemplateResponse {
		$forms = $this->createMock(PublicFormDefinition::class);
		$forms->method('forVisitor')->with('form-1')->willReturn($form);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'NL: '.$text);

		$controller = new PublicFormPageController(
			$this->createMock(IRequest::class),
			$forms,
			$this->createMock(IInitialState::class),
			$l10n
		);

		return $controller->show(formId: 'form-1');
	}//end show()

	/**
	 * An open form is a public page titled with the form, without the footer.
	 *
	 * @return void
	 */
	public function testAnOpenFormIsATitledPageWithoutFooter(): void {
		$page = $this->show(form: ['id' => 'form-1', 'title' => 'Report a problem']);

		$this->assertSame(PublicFormPageController::TEMPLATE, $page->getTemplateName());
		$this->assertSame(Http::STATUS_OK, $page->getStatus());
		$this->assertSame('Report a problem', $page->getHeaderTitle());
		$this->assertFalse($page->getFooterVisible());
	}//end testAnOpenFormIsATitledPageWithoutFooter()

	/**
	 * A form that is not open answers 404 under the generic, translated title.
	 *
	 * @return void
	 */
	public function testAFormThatIsNotOpenAnswersNotFound(): void {
		$page = $this->show(form: null);

		$this->assertSame(Http::STATUS_NOT_FOUND, $page->getStatus());
		$this->assertSame('NL: Form', $page->getHeaderTitle());
		$this->assertSame('noindex, nofollow', ($page->getHeaders()[PublicFormPageController::ROBOTS_HEADER] ?? null));
	}//end testAFormThatIsNotOpenAnswersNotFound()

	/**
	 * Only a form that declares it may be indexed lifts noindex; one that declares nothing keeps Nextcloud's answer.
	 *
	 * @return void
	 */
	public function testTheRobotsHeaderFollowsTheDeclaration(): void {
		$form = ['id' => 'form-1', 'title' => 'Inloggen'];

		$robots = static fn (PublicTemplateResponse $page): ?string => ($page->getHeaders()[PublicFormPageController::ROBOTS_HEADER] ?? null);

		$this->assertSame(PublicFormPageController::INDEX, $robots($this->show(form: $form + ['indexable' => true])));
		$this->assertSame(PublicFormPageController::NOINDEX, $robots($this->show(form: $form + ['indexable' => false])));
		$this->assertSame('noindex, nofollow', $robots($this->show(form: $form)));
	}//end testTheRobotsHeaderFollowsTheDeclaration()
}//end class
