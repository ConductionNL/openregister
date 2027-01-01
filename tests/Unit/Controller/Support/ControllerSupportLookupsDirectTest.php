<?php

/**
 * Direct tests for controller support lookups whose public methods no test called (batch 3).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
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

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use InvalidArgumentException;
use OCA\OpenRegister\Controller\Support\HiddenObjectAnswer;
use OCA\OpenRegister\Controller\Support\ObjectSharingEndpoint;
use OCA\OpenRegister\Controller\Support\OwnMailReverseLookup;
use OCA\OpenRegister\Controller\Support\RelationsObjectLookup;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectReadCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\EmailLinkServiceInterface;
use OCA\OpenRegister\Service\LinkedEntityServiceInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The own-mail reverse lookup, the relations object lookup and the sharing endpoint's answers.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\OwnMailReverseLookup::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\RelationsObjectLookup::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\ObjectSharingEndpoint::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ObjectRef::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\HiddenObjectAnswer::class)]
#[UsesClass(\OCA\OpenRegister\Exception\NotAuthorizedException::class)]
class ControllerSupportLookupsDirectTest extends TestCase {
	public function testOnlyMailTypesAreHandled(): void {
		$lookup = $this->mailLookup();
		$this->assertTrue($lookup->handles('mail'));
		$this->assertTrue($lookup->handles('email'));
		$this->assertFalse($lookup->handles('Mail'));
		$this->assertFalse($lookup->handles('deck'));
	}

	public function testAMalformedMailIdIsRefusedWithoutAskingTheMailbox(): void {
		$emailLinks = $this->createMock(EmailLinkServiceInterface::class);
		$emailLinks->expects($this->never())->method('assertAccountOwnership');
		$lookup = $this->mailLookup(emailLinks: $emailLinks);

		foreach (['12', '12/', 'a/5', '3/x', '0/5', '-1/5', '1/2/3'] as $entityId) {
			$response = $lookup->answer('mail', $entityId);
			$this->assertSame(403, $response->getStatus(), $entityId);
			$this->assertSame('Mail account not accessible to this user', $response->getData()['error']);
		}
	}

	public function testAMailboxOfAnotherUserIsRefused(): void {
		$emailLinks = $this->createMock(EmailLinkServiceInterface::class);
		$emailLinks->expects($this->once())->method('assertAccountOwnership')->with(7)
			->willThrowException(new RuntimeException('not yours'));
		$linked = $this->createMock(LinkedEntityServiceInterface::class);
		$linked->expects($this->never())->method('reverseLookup');

		$this->assertSame(403, $this->mailLookup(linked: $linked, emailLinks: $emailLinks)->answer('mail', '7/42')->getStatus());
	}

	public function testOnlyReadableObjectRowsAreAnswered(): void {
		$linked = $this->createMock(LinkedEntityServiceInterface::class);
		$linked->expects($this->once())->method('reverseLookup')->with('email', '7/42')->willReturn(
			[
				['entityType' => 'object', 'register' => 1, 'schemaId' => 2, 'uuid' => 'ok'],
				['entityType' => 'object', 'register' => 1, 'schemaId' => 2, 'uuid' => 'hidden'],
				['entityType' => 'file', 'register' => 1, 'schemaId' => 2, 'uuid' => 'ok'],
				['register' => 1, 'schemaId' => 2, 'uuid' => 'ok'],
				['entityType' => 'object', 'register' => '1', 'schemaId' => '2', 'uuid' => 'ok'],
			]
		);
		$read = $this->createMock(ObjectReadCheckInterface::class);
		$read->method('isReadable')->willReturnCallback(
			static fn (ObjectRef $ref): bool => $ref->id === 'ok' && $ref->register === '1' && $ref->schema === '2'
		);

		$response = $this->mailLookup(linked: $linked, read: $read)->answer('email', '7/42');
		$this->assertSame(200, $response->getStatus());
		$this->assertSame(
			[
				'results' => [
					['entityType' => 'object', 'register' => 1, 'schemaId' => 2, 'uuid' => 'ok'],
					['entityType' => 'object', 'register' => '1', 'schemaId' => '2', 'uuid' => 'ok'],
				],
				'total'   => 2,
			],
			$response->getData()
		);
	}

	public function testAFailingReverseLookupIsLoggedAndAnswered400(): void {
		$linked = $this->createMock(LinkedEntityServiceInterface::class);
		$linked->method('reverseLookup')->willThrowException(new RuntimeException('index down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'[OwnMailReverseLookup] reverseLookup failed',
			['type' => 'mail', 'entityId' => '7/42', 'error' => 'index down']
		);

		$response = $this->mailLookup(linked: $linked, logger: $logger)->answer('mail', '7/42');
		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => 'index down'], $response->getData());
	}

	public function testTheRelationsLookupScopesThenFindsTheObject(): void {
		$object  = new ObjectEntity();
		$service = $this->createMock(ObjectOperationsInterface::class);
		$calls   = [];
		$service->method('setRegister')->willReturnCallback(
			function (mixed $register) use (&$calls, $service) {
				$calls[] = 'register:'.$register;
				return $service;
			}
		);
		$service->method('setSchema')->willReturnCallback(
			function (mixed $schema) use (&$calls, $service) {
				$calls[] = 'schema:'.$schema;
				return $service;
			}
		);
		$service->method('setObject')->willReturnCallback(
			function (mixed $id) use (&$calls, $service) {
				$calls[] = 'object:'.$id;
				return $service;
			}
		);
		$service->method('getObject')->willReturn($object);

		$this->assertSame($object, (new RelationsObjectLookup($service))->find('zaken', 'zaak', 'u-1'));
		$this->assertSame(['register:zaken', 'schema:zaak', 'object:u-1'], $calls);
	}

	public function testScopingAloneSetsRegisterAndSchemaWithoutReadingAnObject(): void {
		$service = $this->createMock(ObjectOperationsInterface::class);
		$calls   = [];
		$service->method('setRegister')->willReturnCallback(
			function (mixed $register) use (&$calls, $service) {
				$calls[] = 'register:'.$register;
				return $service;
			}
		);
		$service->method('setSchema')->willReturnCallback(
			function (mixed $schema) use (&$calls, $service) {
				$calls[] = 'schema:'.$schema;
				return $service;
			}
		);
		$service->expects($this->never())->method('setObject');
		$service->expects($this->never())->method('getObject');

		(new RelationsObjectLookup($service))->scope('zaken', 'zaak');
		$this->assertSame(['register:zaken', 'schema:zaak'], $calls);
	}

	public function testTheSharingEndpointAnswersAResultWithItsStatus(): void {
		$endpoint = $this->endpoint();
		$this->assertSame(200, $endpoint->answer(static fn () => ['a' => 1], 'ctx')->getStatus());
		$this->assertSame(['a' => 1], $endpoint->answerValidated(static fn () => ['a' => 1], 'ctx')->getData());
		$this->assertSame(200, $endpoint->answerValidated(static fn () => [], 'ctx')->getStatus());
		$this->assertSame(201, $endpoint->answerCreated(static fn () => [], 'ctx')->getStatus());
		$this->assertSame(204, $endpoint->answerRemoved(static fn () => null, 'ctx')->getStatus());

		$given = HiddenObjectAnswer::notFound();
		$this->assertSame($given, $endpoint->answerRemoved(static fn () => $given, 'ctx'));
	}

	public function testTheSharingEndpointMapsRefusals(): void {
		$endpoint = $this->endpoint();
		$denied   = static fn () => throw new NotAuthorizedException('no');
		$invalid  = static fn () => throw new InvalidArgumentException('bad');

		$this->assertSame(403, $endpoint->answerValidated($denied, 'ctx')->getStatus());
		$this->assertSame(['message' => 'no'], $endpoint->answer($denied, 'ctx')->getData());
		$this->assertSame(400, $endpoint->answerRemoved($invalid, 'ctx')->getStatus());
		$this->assertSame(['message' => 'bad'], $endpoint->answerValidated($invalid, 'ctx')->getData());
	}

	public function testAnInvalidArgumentIsUnexpectedOutsideTheValidatedAnswers(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'[ObjectSharesController] share: bad',
			$this->callback(static fn (array $context): bool => $context['file'] === '/x/ObjectSharesController.php')
		);
		$response = $this->endpoint(logger: $logger)->answer(static fn () => throw new InvalidArgumentException('bad'), 'share');
		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['message' => 'Sharing failed'], $response->getData());
	}

	public function testResolvingAnUnknownOrUnreadableObjectIsNotFound(): void {
		$missing = $this->createMock(ObjectOperationsInterface::class);
		$missing->method('setObject')->willThrowException(new DoesNotExistException('gone'));
		$response = $this->endpoint(service: $missing)->resolve(new ObjectRef('r', 's', 'u'));
		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['message' => 'Object not found'], $response->getData());

		$broken = $this->createMock(ObjectOperationsInterface::class);
		$broken->method('getObject')->willThrowException(new RuntimeException('rbac'));
		$this->assertSame(404, $this->endpoint(service: $broken)->resolve(new ObjectRef('r', 's', 'u'))->getStatus());

		$object = new ObjectEntity();
		$found  = $this->createMock(ObjectOperationsInterface::class);
		$found->expects($this->once())->method('setRegister')->with('5');
		$found->expects($this->once())->method('setSchema')->with('9');
		$found->expects($this->once())->method('setObject')->with('u');
		$found->method('getObject')->willReturn($object);
		$this->assertSame($object, $this->endpoint(service: $found)->resolve(new ObjectRef(5, 9, 'u')));
	}

	private function mailLookup(
		?LinkedEntityServiceInterface $linked = null,
		?EmailLinkServiceInterface $emailLinks = null,
		?ObjectReadCheckInterface $read = null,
		?LoggerInterface $logger = null,
	): OwnMailReverseLookup {
		return new OwnMailReverseLookup(
			$linked ?? $this->createMock(LinkedEntityServiceInterface::class),
			$emailLinks ?? $this->createMock(EmailLinkServiceInterface::class),
			$read ?? $this->createMock(ObjectReadCheckInterface::class),
			$logger ?? $this->createMock(LoggerInterface::class)
		);
	}

	private function endpoint(?ObjectOperationsInterface $service = null, ?LoggerInterface $logger = null): ObjectSharingEndpoint {
		return new ObjectSharingEndpoint(
			$service ?? $this->createMock(ObjectOperationsInterface::class),
			$logger ?? $this->createMock(LoggerInterface::class),
			'/x/ObjectSharesController.php',
			'Sharing failed'
		);
	}
}
