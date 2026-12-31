<?php

/**
 * ContactsController cases and objects: the two reads of one contact no test called.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\ContactsController;
use OCA\OpenRegister\Controller\Support\ContactsControllerServices;
use OCA\OpenRegister\Kernel\Contracts\ContactMatcherInterface;
use OCA\OpenRegister\Service\ContactService;
use OCA\OpenRegister\Service\DeepLinkRegistryService;
use OCA\OpenRegister\Service\Integration\ContactCasesReader;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\PersonLinkService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\ContactsControllerFactory;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The objects of a contact with their count, and the cases panel when it is wired.
 */
#[CoversClass(\OCA\OpenRegister\Controller\ContactsController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ContactsControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ContactsDomain::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ContactsPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheckOptions::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\ContactLinkActions::class)]
class ContactsControllerCasesObjectsTest extends TestCase {
	/**
	 * The contact service double.
	 *
	 * @var ContactService&MockObject
	 */
	private ContactService&MockObject $contacts;

	protected function setUp(): void {
		$this->contacts = $this->createMock(ContactService::class);
	}

	private function services(): ContactsControllerServices {
		return ContactsControllerFactory::args(
			'openregister',
			$this->createMock(IRequest::class),
			$this->contacts,
			$this->createMock(ObjectService::class),
			$this->createMock(ContactMatcherInterface::class),
			$this->createMock(DeepLinkRegistryService::class),
			$this->createMock(IL10N::class),
			$this->createMock(LoggerInterface::class),
			$this->createMock(PersonLinkService::class),
			$this->createMock(PermissionHandler::class)
		)[1];
	}

	private function controller(?ContactCasesReader $cases = null): ContactsController {
		$services = $this->services();
		return new ContactsController(
			$this->createMock(IRequest::class),
			new ContactsControllerServices(domain: $services->domain, platform: $services->platform, cases: $cases)
		);
	}

	public function testTheObjectsOfAContactAreListedWithTheirCount(): void {
		$this->contacts->expects($this->once())->method('getObjectsForContact')->with('contact-7')
			->willReturn([['uuid' => 'a'], ['uuid' => 'b']]);
		$response = $this->controller()->objects('contact-7');
		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['results' => [['uuid' => 'a'], ['uuid' => 'b']], 'total' => 2], $response->getData());
	}

	public function testAFailingObjectsReadIs500WithTheMessage(): void {
		$this->contacts->method('getObjectsForContact')->willThrowException(new RuntimeException('index down'));
		$response = $this->controller()->objects('contact-7');
		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'index down'], $response->getData());
	}

	public function testTheCasesPanelIs503WhenItIsNotWired(): void {
		$response = $this->controller()->cases('contact-7');
		$this->assertSame(503, $response->getStatus());
		$this->assertSame(['error' => 'The cases panel is not available'], $response->getData());
	}

	public function testTheCasesPanelAnswersWhatTheReaderReads(): void {
		$cases = $this->createMock(ContactCasesReader::class);
		$cases->expects($this->once())->method('forContact')->with('contact-7')->willReturn(['groups' => [['title' => 'Zaken']]]);
		$response = $this->controller($cases)->cases('contact-7');
		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['groups' => [['title' => 'Zaken']]], $response->getData());
	}
}
