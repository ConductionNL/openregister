<?php

/**
 * DeleteObject rollback test: a cascade that fails halfway rolls the whole delete
 * back, and the failure is logged with the uuid and the error message.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Dto\DeletionAnalysis;
use OCA\OpenRegister\Service\Object\AuditRecording;
use OCA\OpenRegister\Service\Object\CacheHandler;
use OCA\OpenRegister\Service\Object\CascadeDeleteOrigin;
use OCA\OpenRegister\Service\Object\DeleteObject;
use OCA\OpenRegister\Service\Object\DeleteRowRules;
use OCA\OpenRegister\Service\Object\DeletionAttribution;
use OCA\OpenRegister\Service\Object\DeletionIntegrity;
use OCA\OpenRegister\Service\Object\DeletionRequest;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Service\Object\ReferentialIntegrityService;
use OCA\OpenRegister\Service\SettingsService;
use OCP\IDBConnection;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Cascade edge tests for DeleteObject::deleteObject.
 */
/**
 * A cascade that fails halfway rolls the whole delete back and logs the uuid and the error.
 *
 * @spec openspec/specs/referential-integrity/spec.md#scenario-atomic-cascade-with-rollback-on-failure
 */
class DeleteObjectCascadeRollbackLoggedTest extends TestCase {

	/**
	 * The referential integrity service whose cascade fails.
	 *
	 * @var ReferentialIntegrityService
	 */
	private ReferentialIntegrityService&MockObject $integrity;

	/**
	 * The logger whose error call is asserted.
	 *
	 * @var LoggerInterface
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The connection whose transaction calls are asserted.
	 *
	 * @var IDBConnection
	 */
	private IDBConnection&MockObject $db;

	/**
	 * The register of the deleted object.
	 *
	 * @var Register
	 */
	private Register $register;

	/**
	 * The schema of the deleted object.
	 *
	 * @var Schema
	 */
	private Schema $schema;

	/**
	 * Build the mocks and the register and schema of the person.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->integrity = $this->createMock(ReferentialIntegrityService::class);
		$this->logger    = $this->createMock(LoggerInterface::class);
		$this->db        = $this->createMock(IDBConnection::class);

		$this->register = new Register();
		$this->register->setId(1);
		$this->schema = new Schema();
		$this->schema->setId(10);
		$this->schema->setSlug('person');
	}//end setUp()

	/**
	 * Delete `person-1` with a cascade whose database write fails.
	 *
	 * @return bool What the delete answered, when it did not throw
	 */
	private function deletePersonWhoseCascadeFails(): bool {
		$person = new ObjectEntity();
		$person->setUuid('person-1');
		$person->setRegister('1');
		$person->setSchema('10');
		$person->setOwner('owner');
		$person->setObject([]);

		$objectMapper = $this->createMock(MagicMapper::class);
		$objectMapper->method('update')->willReturnArgument(0);
		$objectMapper->method('findAcross')->willReturn(['object' => $person, 'register' => $this->register, 'schema' => $this->schema]);
		$this->integrity->method('hasIncomingOnDeleteReferences')->willReturn(true);
		$this->integrity->method('canDelete')->willReturn(DeletionAnalysis::empty());
		$this->integrity->method('applyDeletionActions')->willThrowException(new RuntimeException('database error on order 4'));

		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn(null);
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getRetentionSettingsOnly')->willReturn(['auditTrailsEnabled' => false]);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('not registered'));

		$handler = new DeleteObject(
			store: new \OCA\OpenRegister\Service\Object\DeletionStore(
				objectEntityMapper: $objectMapper,
				cacheHandler: $this->createMock(CacheHandler::class)
			),
			recording: new \OCA\OpenRegister\Service\Object\DeletionRecording(
				audit: new AuditRecording($this->createMock(AuditTrailMapper::class), $this->logger),
				settingsService: $settings,
				attribution: new DeletionAttribution($userSession, $this->createMock(OrganisationMapper::class), $this->createMock(LoggerInterface::class))
			),
			checks: new \OCA\OpenRegister\Service\Object\DeletionChecks(
				integrity: new DeletionIntegrity($this->integrity, $this->db),
				rowRules: new DeleteRowRules($this->createMock(PermissionHandlerInterface::class), $container)
			)
		);

		return $handler->deleteObject(new DeletionRequest(register: 1, schema: 10, uuid: 'person-1'), true, true);
	}//end deletePersonWhoseCascadeFails()

	/**
	 * The failure rolls the transaction back, never commits it, reaches the caller, and is logged with the uuid and the message.
	 *
	 * @return void
	 */
	public function testAFailedCascadeRollsBackAndIsLoggedWithTheUuidAndTheError(): void {
		$this->db->expects($this->once())->method('beginTransaction');
		$this->db->expects($this->once())->method('rollBack');
		$this->db->expects($this->never())->method('commit');

		$logged = [];
		$this->logger->method('error')->willReturnCallback(
			static function (string $message, array $context = []) use (&$logged): void {
				$logged[] = [$message, $context];
			}
		);

		$thrown = null;
		try {
			$this->deletePersonWhoseCascadeFails();
		} catch (Throwable $e) {
			$thrown = $e;
		}

		$this->assertInstanceOf(RuntimeException::class, $thrown);
		$this->assertSame('database error on order 4', $thrown->getMessage());
		$this->assertCount(1, $logged);
		$this->assertSame('[DeleteObject] Transaction rolled back: cascade or delete failed', $logged[0][0]);
		$this->assertSame('person-1', $logged[0][1]['uuid']);
		$this->assertSame('database error on order 4', $logged[0][1]['error']);
	}//end testAFailedCascadeRollsBackAndIsLoggedWithTheUuidAndTheError()
}//end class
