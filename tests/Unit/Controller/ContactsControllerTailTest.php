<?php

/**
 * Tail tests for ContactsController: what match() passes the matcher, and a write without a schema.
 *
 * A match request with an email and an organisation passes the organisation
 * on to the matcher as text, next to the email; the name stays absent.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/contacts-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\ContactsController;
use OCA\OpenRegister\Kernel\Contracts\ContactDetails;
use OCA\OpenRegister\Service\ContactMatchingService;
use OCA\OpenRegister\Service\ContactService;
use OCA\OpenRegister\Service\DeepLinkRegistryService;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\PersonLinkService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\ContactsControllerFactory;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(ContactsController::class)]
#[UsesClass(ContactDetails::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ContactsControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ContactsDomain::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ContactsPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheckOptions::class)]
final class ContactsControllerTailTest extends TestCase {

	public function testTheOrganisationReachesTheMatcherAsText(): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, $default = '') => match ($key) {
				'email' => 'jan@example.nl',
				'organization' => 'Gemeente Tilburg',
				default => $default,
			}
		);

		$matching = $this->createMock(ContactMatchingService::class);
		$matching->expects($this->once())->method('matchContact')
			->with($this->callback(static fn (ContactDetails $contact): bool => $contact->email === 'jan@example.nl' && $contact->name === null && $contact->organization === 'Gemeente Tilburg'))
			->willReturn([]);

		$controller = ContactsControllerFactory::create(
			'openregister',
			$request,
			$this->createMock(ContactService::class),
			$this->createMock(ObjectService::class),
			$matching,
			$this->createMock(DeepLinkRegistryService::class),
			$this->createMock(IL10N::class),
			$this->createMock(LoggerInterface::class),
			$this->createMock(PersonLinkService::class),
			$this->createMock(PermissionHandler::class)
		);

		$response = $controller->match();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['matches' => [], 'total' => 0], $response->getData());
	}

	public function testANameOnlyMatchSendsAnEmptyEmailAndTheNameAsText(): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, $default = '') => match ($key) {
				'name' => 'Jan de Vries',
				default => $default,
			}
		);

		$matching = $this->createMock(ContactMatchingService::class);
		$matching->expects($this->once())->method('matchContact')
			->with($this->callback(static fn (ContactDetails $contact): bool => $contact->email === '' && $contact->name === 'Jan de Vries' && $contact->organization === null))
			->willReturn([]);

		$response = $this->controller(request: $request, matching: $matching)->match();

		$this->assertSame(200, $response->getStatus());
	}

	public function testAContactWriteWithoutASchemaIsRefusedWithoutAskingForTheRight(): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn(['userId' => 'jan']);
		$object = new \OCA\OpenRegister\Db\ObjectEntity();
		$object->setUuid('abc-123');
		$objects = $this->createMock(ObjectService::class);
		$objects->method('getObject')->willReturn($object);
		$objects->method('getCurrentSchemaEntity')->willReturn(null);
		$permissions = $this->createMock(PermissionHandler::class);
		$permissions->expects($this->never())->method('hasPermission');
		$links = $this->createMock(PersonLinkService::class);
		$links->expects($this->never())->method('linkPerson');

		$response = $this->controller(request: $request, objects: $objects, links: $links, permissions: $permissions)
			->create('reg', 'sch', 'oid');

		$this->assertSame(403, $response->getStatus());
	}

	private function controller(
		IRequest $request,
		?ContactMatchingService $matching = null,
		?ObjectService $objects = null,
		?PersonLinkService $links = null,
		?PermissionHandler $permissions = null
	): ContactsController {
		return ContactsControllerFactory::create(
			'openregister',
			$request,
			$this->createMock(ContactService::class),
			$objects ?? $this->createMock(ObjectService::class),
			$matching ?? $this->createMock(ContactMatchingService::class),
			$this->createMock(DeepLinkRegistryService::class),
			$this->createMock(IL10N::class),
			$this->createMock(LoggerInterface::class),
			$links ?? $this->createMock(PersonLinkService::class),
			$permissions ?? $this->createMock(PermissionHandler::class)
		);
	}
}
