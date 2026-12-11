<?php

/**
 * Unit tests for ContextsController.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use DateTime;
use OCA\OpenRegister\Controller\ContextsController;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\JsonLd\JsonLdContextService;
use OCA\OpenRegister\Service\Object\PermissionCheckInterface;
use OCA\OpenRegister\Tests\Unit\Controller\Support\ContextsControllerFactory;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use OCA\OpenRegister\Service\Object\PermissionAsk;

class ContextsControllerTest extends TestCase {
	private IRequest&MockObject $request;
	private RegisterMapper&MockObject $registerMapper;
	private SchemaMapper&MockObject $schemaMapper;
	private IUserSession&MockObject $userSession;
	private PermissionCheckInterface&MockObject $permissions;
	private ContextsController $controller;

	protected function setUp(): void {
		$this->request = $this->createMock(IRequest::class);
		$this->registerMapper = $this->createMock(RegisterMapper::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->permissions = $this->createMock(PermissionCheckInterface::class);

		$urlGenerator = $this->createMock(IURLGenerator::class);
		$urlGenerator->method('linkToRouteAbsolute')->willReturnCallback(
			function (string $route, array $params = []): string {
				$r = ($params['register'] ?? '');
				$s = ($params['schema'] ?? '');
				return 'https://nc.test/api/contexts/' . $r . ($s !== '' ? '/' . $s : '');
			}
		);

		$contextService = new JsonLdContextService($urlGenerator);

		$this->controller = ContextsControllerFactory::create(
			$this->request,
			new SchemaCatalog($this->registerMapper, $this->schemaMapper, $this->createMock(MagicMapperInterface::class)),
			$contextService,
			$this->userSession,
			$this->permissions
		);
	}

	private function signedIn(): void {
		$this->userSession->method('getUser')->willReturn($this->createMock(IUser::class));
	}

	private function anonymous(bool $published): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->permissions->method('hasPermission')->willReturn($published);
	}

	private function stubRegisterAndSchema(): void {
		$this->registerMapper->method('find')->willReturn($this->makeRegister());
		$this->schemaMapper->method('findInIds')->willReturn($this->makeSchema());
		$this->schemaMapper->method('find')->willReturn($this->makeSchema());
		$this->request->method('getHeader')->willReturn('');
	}

	private function makeRegister(): Register {
		$register = new Register();
		$register->setSlug('personen');
		$register->setSchemas([1]);
		$register->setUpdated(new DateTime('2026-01-01T00:00:00+00:00'));
		return $register;
	}

	private function makeSchema(): Schema {
		$schema = new Schema();
		$schema->setId(1);
		$schema->setSlug('persoon');
		$schema->setProperties(['name' => ['type' => 'string']]);
		$schema->setUpdated(new DateTime('2026-02-02T00:00:00+00:00'));
		return $schema;
	}

	public function testSchemaContextShape(): void {
		$this->signedIn();
		$this->registerMapper->method('find')->willReturn($this->makeRegister());
		// The `{register}` segment is now the boundary: the schema ref resolves
		// among the ids the register carries (findInIds), not instance-wide.
		$this->schemaMapper->method('findInIds')->willReturn($this->makeSchema());
		$this->schemaMapper->method('find')->willReturn($this->makeSchema());
		$this->request->method('getHeader')->willReturn('');

		$response = $this->controller->schema('personen', 'persoon');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$data = $response->getData();
		$this->assertArrayHasKey('@context', $data);
		$this->assertArrayHasKey('name', $data['@context']);

		// getHeaders() reads \OC::$server; only assert headers under NC.
		if ($this->hasOcServer() === true) {
			$this->assertSame('application/ld+json', $response->getHeaders()['Content-Type']);
			$this->assertArrayHasKey('ETag', $response->getHeaders());
		}
	}

	private function hasOcServer(): bool {
		return class_exists('\OC', false) === true && isset(\OC::$server) === true;
	}

	public function testRegisterContextZeroConfig(): void {
		$this->signedIn();
		$this->registerMapper->method('find')->willReturn($this->makeRegister());
		$this->schemaMapper->method('findInIds')->willReturn($this->makeSchema());
		$this->schemaMapper->method('find')->willReturn($this->makeSchema());
		$this->request->method('getHeader')->willReturn('');

		$response = $this->controller->register('personen');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$data = $response->getData();
		$this->assertArrayHasKey('@context', $data);
		$this->assertArrayHasKey('name', $data['@context']);
	}

	public function testConditionalGetReturns304(): void {
		$this->signedIn();
		if ($this->hasOcServer() === false) {
			$this->markTestSkipped('Reading the ETag header requires the Nextcloud container (\OC::$server).');
		}

		$this->registerMapper->method('find')->willReturn($this->makeRegister());
		// The controller resolves the schema WITHIN the register's carried ids
		// (findInIds), not instance-wide — a register named in the path is a
		// boundary. Stub both so the test exercises the real resolution path.
		$this->schemaMapper->method('findInIds')->willReturn($this->makeSchema());
		$this->schemaMapper->method('find')->willReturn($this->makeSchema());

		// First call to learn the ETag.
		$this->request->method('getHeader')->willReturnCallback(
			function (string $name): string {
				return ($name === 'If-None-Match') ? ($this->ifNoneMatch ?? '') : '';
			}
		);

		$this->ifNoneMatch = '';
		$first = $this->controller->schema('personen', 'persoon');
		$etag = $first->getHeaders()['ETag'];

		$this->ifNoneMatch = $etag;
		$second = $this->controller->schema('personen', 'persoon');

		$this->assertSame(Http::STATUS_NOT_MODIFIED, $second->getStatus());
	}

	/** @var string */
	private string $ifNoneMatch = '';

	public function testUnknownRegisterReturns404(): void {
		$this->signedIn();
		$this->registerMapper->method('find')->willThrowException(new DoesNotExistException('nope'));
		$this->request->method('getHeader')->willReturn('');

		$response = $this->controller->register('does-not-exist');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}

	public function testUnknownSchemaReturns404(): void {
		$this->signedIn();
		$this->registerMapper->method('find')->willReturn($this->makeRegister());
		$this->schemaMapper->method('findInIds')->willReturn(null);
		$this->schemaMapper->method('find')->willThrowException(new DoesNotExistException('nope'));
		$this->request->method('getHeader')->willReturn('');

		$response = $this->controller->schema('personen', 'does-not-exist');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}

	public function testAnonymousCallerReadsAPublishedSchemaContext(): void {
		$this->anonymous(published: true);
		$this->stubRegisterAndSchema();

		$this->assertSame(Http::STATUS_OK, $this->controller->schema('personen', 'persoon')->getStatus());
		$this->assertSame(Http::STATUS_OK, $this->controller->register('personen')->getStatus());
	}

	public function testAnonymousCallerGetsNoContextOfAnUnpublishedSchema(): void {
		$this->anonymous(published: false);
		$this->stubRegisterAndSchema();

		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller->schema('personen', 'persoon')->getStatus());
		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller->register('personen')->getStatus());
	}

	public function testAFailingPublicationCheckRefusesTheAnonymousCaller(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->permissions->method('hasPermission')->willThrowException(new \RuntimeException('unresolvable'));
		$this->stubRegisterAndSchema();

		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller->schema('personen', 'persoon')->getStatus());
	}

	public function testSignedInCallerReadsAnUnpublishedSchemaContext(): void {
		$this->signedIn();
		$this->permissions->expects($this->never())->method('hasPermission');
		$this->stubRegisterAndSchema();

		$this->assertSame(Http::STATUS_OK, $this->controller->schema('personen', 'persoon')->getStatus());
		$this->assertSame(Http::STATUS_OK, $this->controller->register('personen')->getStatus());
	}

	public function testAnonymousRegisterContextCoversOnlyPublishedSchemas(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$published = $this->makeSchema();
		$hidden = new Schema();
		$hidden->setId(2);
		$hidden->setSlug('geheim');
		$hidden->setProperties(['secretTerm' => ['type' => 'string']]);
		$register = $this->makeRegister();
		$register->setSchemas([1, 2]);
		$this->registerMapper->method('find')->willReturn($register);
		$this->schemaMapper->method('find')->willReturnCallback(
			fn ($id): Schema => ((int) $id === 2 ? $hidden : $published)
		);
		$this->permissions->method('hasPermission')->willReturnCallback(
			fn (PermissionAsk $ask): bool => $ask->schema->getId() === 1
		);
		$this->request->method('getHeader')->willReturn('');

		$context = $this->controller->register('personen')->getData()['@context'];

		$this->assertArrayHasKey('name', $context);
		$this->assertArrayNotHasKey('secretTerm', $context);
	}

	public function testSchemaContextOfAnUnknownRegisterReturns404(): void {
		$this->signedIn();
		$this->registerMapper->method('find')->willThrowException(new DoesNotExistException('nope'));
		$this->schemaMapper->expects($this->never())->method('find');
		$this->request->method('getHeader')->willReturn('');

		$response = $this->controller->schema('does-not-exist', 'persoon');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['error' => 'Register not found'], $response->getData());
	}

	public function testAStaleSchemaIdInTheRegisterIsSkippedNotA500(): void {
		$this->signedIn();
		$register = $this->makeRegister();
		$register->setSchemas([99, 1]);
		$this->registerMapper->method('find')->willReturn($register);
		$this->schemaMapper->method('find')->willReturnCallback(
			function ($id): Schema {
				if ((int) $id === 99) {
					throw new DoesNotExistException('stale');
				}

				return $this->makeSchema();
			}
		);
		$this->request->method('getHeader')->willReturn('');

		$response = $this->controller->register('personen');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertArrayHasKey('name', $response->getData()['@context']);
	}
}
