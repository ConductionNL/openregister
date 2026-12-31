<?php

/**
 * AuditOffsetPages, AuditLookupFailure and AuditTrailDesks: the offset-paged audit list of one
 * category, the answers an object-history lookup gives when it fails, and the desks wired on them.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\AuditExports;
use OCA\OpenRegister\Controller\Support\AuditHistoryObject;
use OCA\OpenRegister\Controller\Support\AuditListParams;
use OCA\OpenRegister\Controller\Support\AuditLookupFailure;
use OCA\OpenRegister\Controller\Support\AuditObjectLogs;
use OCA\OpenRegister\Controller\Support\AuditObjectTrails;
use OCA\OpenRegister\Controller\Support\AuditOffsetPages;
use OCA\OpenRegister\Controller\Support\AuditTrailControllerServices;
use OCA\OpenRegister\Controller\Support\AuditTrailDesks;
use OCA\OpenRegister\Controller\Support\AuditTrailLog;
use OCA\OpenRegister\Controller\Support\AuditTrailMappers;
use OCA\OpenRegister\Controller\Support\AuditTrailPlatform;
use OCA\OpenRegister\Controller\Support\AuditTrailReaders;
use OCA\OpenRegister\Controller\Support\AuditTrailReads;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Kernel\Contracts\Core\ExplicitRevealTrailMaskerInterface;
use OCA\OpenRegister\Service\Audit\AuditTrailPageServiceInterface;
use OCA\OpenRegister\Service\Audit\ObjectHistoryForReadersInterface;
use OCA\OpenRegister\Service\Audit\ReadableAuditTrailListerInterface;
use OCA\OpenRegister\Service\AuditHashServiceInterface;
use OCA\OpenRegister\Service\LogService;
use OCA\OpenRegister\Service\ObjectSource\DbalObjectSourceException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-is-readable-within-a-callers-own-scope
 */
class AuditOffsetPagesTest extends TestCase {

	/**
	 * The log service, mocked.
	 *
	 * @var LogService&MockObject
	 */
	private LogService&MockObject $logs;

	/**
	 * The logger, mocked.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		$this->logs = $this->createMock(LogService::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}

	private function services(?ExplicitRevealTrailMaskerInterface $masker = null): AuditTrailControllerServices {
		return new AuditTrailControllerServices(
			mappers: new AuditTrailMappers(auditTrailMapper: $this->createMock(AuditTrailMapper::class)),
			log: new AuditTrailLog(
				logService: $this->logs,
				auditHashService: $this->createMock(AuditHashServiceInterface::class),
				readableLister: $this->createMock(ReadableAuditTrailListerInterface::class),
				auditPage: $this->createMock(AuditTrailPageServiceInterface::class),
				logger: $this->logger
			),
			readers: new AuditTrailReaders(
				historyForReaders: $this->createMock(ObjectHistoryForReadersInterface::class),
				revealMasker: $masker
			),
			platform: new AuditTrailPlatform(
				userSession: $this->createMock(IUserSession::class),
				groupManager: $this->createMock(IGroupManager::class)
			)
		);
	}

	private function pages(array $params, ?ExplicitRevealTrailMaskerInterface $masker = null): AuditOffsetPages {
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn($params);
		return new AuditOffsetPages(services: $this->services(masker: $masker), listParams: new AuditListParams(request: $request));
	}

	public function testListsTheCategoryInTheCallersScopeWithItsPaging(): void {
		$seen = null;
		$this->logs->method('getAllLogs')->willReturnCallback(static function (array $params) use (&$seen): array {
			$seen = $params;
			return [['id' => 1], ['id' => 2]];
		});
		$this->logs->expects($this->once())->method('countAllLogs')
			->with(['action' => 'update', 'register' => 4, 'category' => 'security'])
			->willReturn(45);

		$response = $this->pages(params: ['page' => '2', 'limit' => '20', 'register' => '4', 'action' => 'update'])
			->offsetPage('security');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(
			['results' => [['id' => 1], ['id' => 2]], 'total' => 45, 'page' => 2, 'pages' => 3.0, 'limit' => 20, 'offset' => 20],
			$response->getData()
		);
		$this->assertSame('security', $seen['filters']['category']);
		$this->assertSame(4, $seen['filters']['register']);
	}

	public function testTheAskedCategoryOverridesACategoryFilterFromTheRequest(): void {
		$this->logs->method('getAllLogs')->willReturn([]);
		$this->logs->expects($this->once())->method('countAllLogs')
			->with($this->callback(static fn (array $filters): bool => $filters['category'] === 'domain'))
			->willReturn(0);

		$this->pages(params: ['category' => 'security'])->offsetPage('domain');
	}

	public function testTheRevealMaskerMasksTheEntriesWhenItIsBound(): void {
		$this->logs->method('getAllLogs')->willReturn([['id' => 1, 'changed' => ['bsn' => '123']]]);
		$this->logs->method('countAllLogs')->willReturn(1);
		$masker = $this->createMock(ExplicitRevealTrailMaskerInterface::class);
		$masker->expects($this->once())->method('mask')
			->with([['id' => 1, 'changed' => ['bsn' => '123']]])
			->willReturn([['id' => 1, 'changed' => ['bsn' => '***']]]);

		$data = $this->pages(params: [], masker: $masker)->offsetPage('domain')->getData();

		$this->assertSame([['id' => 1, 'changed' => ['bsn' => '***']]], $data['results']);
	}

	public function testAPeriodThatIsNotADateIsABadRequestAndReadsNothing(): void {
		$this->logs->expects($this->never())->method('getAllLogs');
		$this->logs->expects($this->never())->method('countAllLogs');

		$response = $this->pages(params: ['from' => 'yesterday-ish'])->offsetPage('domain');

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => '"yesterday-ish" is not a date.'], $response->getData());
	}

	public function testAMissingObjectIsNotFoundAndNotLogged(): void {
		$this->logger->expects($this->never())->method('error');

		$response = (new AuditLookupFailure(services: $this->services()))->failed(new DoesNotExistException('gone'));

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['message' => 'Object not found'], $response->getData());
	}

	public function testAnyOtherLookupFailureIsLoggedAndAnsweredAsNotFound(): void {
		$this->logger->expects($this->once())->method('error')
			->with($this->anything(), $this->callback(static fn (array $context): bool => $context['error'] === 'db down'));

		$response = (new AuditLookupFailure(services: $this->services()))->failed(new RuntimeException('db down'));

		$this->assertSame(404, $response->getStatus());
	}

	public function testAnExternalDatabaseFailureIsRethrown(): void {
		$failure = new DbalObjectSourceException('source down');

		try {
			(new AuditLookupFailure(services: $this->services()))->failed($failure);
			$this->fail('Expected the external database failure to be rethrown.');
		} catch (DbalObjectSourceException $e) {
			$this->assertSame($failure, $e);
		}
	}

	public function testAnAmbiguousIdentifierIsAConflictNamingIt(): void {
		$response = (new AuditLookupFailure(services: $this->services()))->ambiguous('case-12');

		$this->assertSame(409, $response->getStatus());
		$this->assertSame('ambiguous-identifier', $response->getData()['error']);
		$this->assertStringContainsString('"case-12"', $response->getData()['message']);
	}
	public function testTheDesksAreBuiltOnTheGivenServicesAndOneSetOfListParameters(): void {
		$services = $this->services();
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn(['from' => 'not-a-date']);

		$desks = new AuditTrailDesks(services: $services, request: $request);

		$this->assertSame($services->platform, $desks->platform);
		$this->assertInstanceOf(AuditObjectLogs::class, $desks->objectLogs);
		$this->assertInstanceOf(AuditHistoryObject::class, $desks->history);
		$this->assertInstanceOf(AuditExports::class, $desks->exports);
		$this->assertInstanceOf(AuditTrailReads::class, $desks->reads);
		$this->assertInstanceOf(AuditObjectTrails::class, $desks->objectTrails);
		// The offset pages read the desks' own list parameters, so the request's bad period reaches them.
		$this->logs->expects($this->never())->method('getAllLogs');
		$this->assertSame(400, $desks->offsetPages->offsetPage('domain')->getStatus());
	}

}
