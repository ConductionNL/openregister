<?php

/**
 * Unit tests for AuditLookupFailure.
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
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\BackgroundJob\AuditExportSource;
use OCA\OpenRegister\Controller\Support\AuditLookupFailure;
use OCA\OpenRegister\Controller\Support\AuditTrailControllerServices;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\AuditTrailPageQuery;
use OCA\OpenRegister\Service\Audit\AuditTrailPageService;
use OCA\OpenRegister\Service\Audit\ObjectHistoryForReaders;
use OCA\OpenRegister\Service\Audit\ReadableAuditTrailLister;
use OCA\OpenRegister\Service\AuditHashService;
use OCA\OpenRegister\Service\LogService;
use OCA\OpenRegister\Service\ObjectSource\DbalObjectSourceException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\BackgroundJob\IJobList;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A failed object-history lookup: a database fault rethrows, a miss is a quiet 404, anything else a logged 404.
 */
#[CoversClass(AuditLookupFailure::class)]
#[UsesClass(\OCA\OpenRegister\BackgroundJob\AuditExportSource::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditTrailPageService::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\DbalObjectSourceException::class)]
final class AuditLookupFailureTest extends TestCase {

	/**
	 * The logger the failure writes to.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The class under test.
	 *
	 * @var AuditLookupFailure
	 */
	private AuditLookupFailure $failure;

	/**
	 * Build the failure answerer over the audit-trail services with a mocked logger.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->logger = $this->createMock(LoggerInterface::class);
		$log = $this->createMock(LogService::class);
		$args = AuditTrailControllerFactory::args(
			'openregister',
			$this->createMock(IRequest::class),
			$log,
			$this->createMock(AuditTrailMapper::class),
			$this->createMock(AuditHashService::class),
			$this->createMock(IUserSession::class),
			$this->createMock(IGroupManager::class),
			$this->createMock(ReadableAuditTrailLister::class),
			new AuditTrailPageService(
				new AuditExportSource($this->createMock(AuditTrailPageQuery::class), $log),
				$this->createMock(IJobList::class)
			),
			$this->createMock(ObjectHistoryForReaders::class),
			null,
			$this->logger,
		);
		$services = $args[1];
		$this->assertInstanceOf(AuditTrailControllerServices::class, $services);
		$this->failure = new AuditLookupFailure($services);
	}

	/**
	 * A plain miss answers 404 without logging.
	 *
	 * @return void
	 */
	public function testAMissIsAQuiet404(): void {
		$this->logger->expects($this->never())->method('error');

		$response = $this->failure->failed(new DoesNotExistException('gone'));

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['message' => 'Object not found'], $response->getData());
	}

	/**
	 * Any other failure answers 404 and logs the error with its message.
	 *
	 * @return void
	 */
	public function testAnUnexpectedFailureIsALogged404(): void {
		$this->logger->expects($this->once())->method('error')->with(
			'[AuditTrailController] Object history lookup failed',
			$this->callback(static fn (array $context): bool => $context['error'] === 'boom')
		);

		$response = $this->failure->failed(new RuntimeException('boom'));

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['message' => 'Object not found'], $response->getData());
	}

	/**
	 * An external database fault is rethrown unchanged, for the middleware to answer.
	 *
	 * @return void
	 */
	public function testAnExternalDatabaseFaultIsRethrown(): void {
		$fault = new DbalObjectSourceException('source down');
		$this->logger->expects($this->never())->method('error');

		try {
			$this->failure->failed($fault);
			$this->fail('The database fault was swallowed.');
		} catch (DbalObjectSourceException $thrown) {
			$this->assertSame($fault, $thrown);
		}
	}

	/**
	 * An ambiguous identifier is a 409 naming the identifier.
	 *
	 * @return void
	 */
	public function testAnAmbiguousIdentifierIsA409NamingIt(): void {
		$response = $this->failure->ambiguous('case-7');

		$this->assertSame(409, $response->getStatus());
		$this->assertSame(
			[
				'message' => 'Identifier "case-7" matches more than one object in this register and schema',
				'error' => 'ambiguous-identifier',
			],
			$response->getData()
		);
	}
}
