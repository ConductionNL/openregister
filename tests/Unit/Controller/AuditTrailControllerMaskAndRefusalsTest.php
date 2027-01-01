<?php

/**
 * AuditTrailController: the explicit-reveal masker on the administrator lists, and
 * the refusals no other test reached.
 *
 * Statement-level pcov over tests/Unit/Controller (7 Dec 2026) left the masker
 * calls of the list and the keyset page, the filtered export's 400 and the
 * processing-activities 500 unexecuted. An explicit-reveal value reads masked for
 * an administrator too, so a list that skipped the masker would show it in clear.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\BackgroundJob\AuditExportSource;
use OCA\OpenRegister\Controller\AuditTrailController;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\AuditTrailPageQuery;
use OCA\OpenRegister\Service\Audit\AuditTrailPageService;
use OCA\OpenRegister\Service\Audit\ObjectHistoryForReaders;
use OCA\OpenRegister\Service\Audit\ReadableAuditTrailLister;
use OCA\OpenRegister\Service\AuditHashService;
use OCA\OpenRegister\Service\LogService;
use OCA\OpenRegister\Service\Rbac\ExplicitRevealTrailMasker;
use OCA\OpenRegister\Tests\Unit\Controller\Support\AuditTrailControllerFactory;
use OCP\BackgroundJob\IJobList;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Controller\AuditTrailController::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditTrailPageService::class)]
#[UsesClass(\OCA\OpenRegister\BackgroundJob\AuditExportSource::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\AdministratorOnlyGate::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\AuditTrailControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\AuditTrailLog::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\AuditTrailMappers::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\AuditTrailPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\AuditTrailReaders::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditPageRequest::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditTrailCriteria::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditTrailQuery::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\AuditorOrAdminGate::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditTrailExport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\TrailPageOptions::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\AuditExports::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\AuditHistoryObject::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\AuditListParams::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\AuditLookupFailure::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\AuditObjectLogPages::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\AuditObjectLogs::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\AuditObjectTrails::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\AuditOffsetPages::class)]
#[\PHPUnit\Framework\Attributes\UsesTrait(\OCA\OpenRegister\Controller\Support\AuditPagingTrait::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\AuditTrailDesks::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\AuditTrailReads::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Support\NameList::class)]
final class AuditTrailControllerMaskAndRefusalsTest extends TestCase {

	private IRequest&MockObject $request;
	private LogService&MockObject $logService;
	private AuditTrailMapper&MockObject $auditTrailMapper;
	private AuditTrailPageQuery&MockObject $pageQuery;

	protected function setUp(): void {
		parent::setUp();
		$this->request          = $this->createMock(IRequest::class);
		$this->logService       = $this->createMock(LogService::class);
		$this->auditTrailMapper = $this->createMock(AuditTrailMapper::class);
		$this->pageQuery        = $this->createMock(AuditTrailPageQuery::class);
	}//end setUp()

	/**
	 * The administrator's controller, with the given masker (null: none wired).
	 *
	 * @param ExplicitRevealTrailMasker|null $masker The explicit-reveal masker.
	 *
	 * @return AuditTrailController
	 */
	private function controller(?ExplicitRevealTrailMasker $masker): AuditTrailController {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->with('admin')->willReturn(true);

		return AuditTrailControllerFactory::create(
			'openregister',
			$this->request,
			$this->logService,
			$this->auditTrailMapper,
			$this->createMock(AuditHashService::class),
			$session,
			$groups,
			$this->createMock(ReadableAuditTrailLister::class),
			new AuditTrailPageService(new AuditExportSource($this->pageQuery, $this->logService), $this->createMock(IJobList::class)),
			$this->createMock(ObjectHistoryForReaders::class),
			$masker
		);
	}//end controller()

	/**
	 * The list hands its entries to the masker and answers what the masker gave back.
	 *
	 * @return void
	 */
	public function testTheListAnswersTheMaskedEntries(): void {
		$this->request->method('getParams')->willReturn([]);
		$clear  = [['id' => 1, 'changed' => ['bsn' => ['old' => null, 'new' => '123456782']]]];
		$masked = [['id' => 1, 'changed' => ['bsn' => ['old' => null, 'new' => '***']]]];
		$this->logService->method('getAllLogs')->willReturn($clear);
		$this->logService->method('countAllLogs')->willReturn(1);
		$masker = $this->createMock(ExplicitRevealTrailMasker::class);
		$masker->expects($this->once())->method('mask')->with($clear)->willReturn($masked);

		$response = $this->controller(masker: $masker)->index();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame($masked, $response->getData()['results']);
	}//end testTheListAnswersTheMaskedEntries()

	/**
	 * The keyset page masks its rows as the list does, and keeps its cursor.
	 *
	 * @return void
	 */
	public function testTheKeysetPageAnswersTheMaskedRows(): void {
		$this->request->method('getParams')->willReturn(['cursor' => '']);
		$clear  = [['id' => 7, 'changed' => ['iban' => 'NL91ABNA0417164300']]];
		$masked = [['id' => 7, 'changed' => ['iban' => '***']]];
		$this->pageQuery->method('page')->willReturn(['results' => $clear, 'nextCursor' => 7]);
		$masker = $this->createMock(ExplicitRevealTrailMasker::class);
		$masker->expects($this->once())->method('mask')->with($clear)->willReturn($masked);

		$response = $this->controller(masker: $masker)->index();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame($masked, $response->getData()['results']);
		$this->assertSame(7, $response->getData()['nextCursor']);
	}//end testTheKeysetPageAnswersTheMaskedRows()

	/**
	 * Without a masker wired the keyset page answers its rows as read.
	 *
	 * @return void
	 */
	public function testWithoutAMaskerTheKeysetPageAnswersTheRowsAsRead(): void {
		$this->request->method('getParams')->willReturn(['cursor' => '']);
		$rows = [['id' => 7]];
		$this->pageQuery->method('page')->willReturn(['results' => $rows, 'nextCursor' => null]);

		$response = $this->controller(masker: null)->index();

		$this->assertSame($rows, $response->getData()['results']);
	}//end testWithoutAMaskerTheKeysetPageAnswersTheRowsAsRead()

	/**
	 * A filtered export whose period is not a date answers 400 with the reason, and writes no file.
	 *
	 * @return void
	 */
	public function testAFilteredExportWithABadPeriodAnswers400(): void {
		$this->request->method('getParams')->willReturn(['from' => 'gisteren']);
		$this->request->method('getParam')->willReturnCallback(static fn ($key, $default = null) => $default);
		$this->pageQuery->method('collect')->willThrowException(new \InvalidArgumentException('"gisteren" is not a date.'));
		$this->logService->expects($this->never())->method('exportRows');

		$response = $this->controller(masker: null)->export();

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => '"gisteren" is not a date.'], $response->getData());
	}//end testAFilteredExportWithABadPeriodAnswers400()

	/**
	 * A processing-activities read that fails answers a generic 500, never the exception's text.
	 *
	 * @return void
	 */
	public function testAFailingProcessingActivitiesReadAnswersAGeneric500(): void {
		$this->request->method('getParam')->willReturnCallback(static fn ($key, $default = null) => ($key === 'organisationId' ? 'org-1' : $default));
		$this->auditTrailMapper->expects($this->once())->method('getProcessingActivities')->with('org-1')
			->willThrowException(new \Exception('SQLSTATE[42P01]: relation oc_openregister_audit_trails missing'));

		$response = $this->controller(masker: null)->processingActivities();

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'Internal server error'], $response->getData());
	}//end testAFailingProcessingActivitiesReadAnswersAGeneric500()
}//end class
