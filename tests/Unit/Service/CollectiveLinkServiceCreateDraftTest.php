<?php

/**
 * Direct tests for CollectiveLinkService::createAndLinkDraft(): a new Collectives page is created under the
 * collective's landing page (or at the root when the app cannot find one), linked to the object with the page's
 * own details, or with the draft's when the new page cannot be read back yet; a blank title, a missing collective,
 * an absent app and a failing create are refused before anything is linked.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PSR1.Classes.ClassDeclaration.MultipleClasses -- the page-service doubles belong to this test only.

require_once __DIR__ . '/Fixtures/CollectivesAppDoubles.php';

use Exception;
use OCA\OpenRegister\Db\CollectiveLink;
use OCA\OpenRegister\Db\CollectiveLinkMapper;
use OCA\OpenRegister\Service\CollectiveLinkService;
use OCA\OpenRegister\Service\CollectivePageDraft;
use OCA\OpenRegister\Service\LinkServiceRuntime;
use OCA\OpenRegister\Service\LinkTarget;
use OCA\OpenRegister\Tests\Unit\Service\Fixtures\CollectiveServiceDouble;
use OCA\OpenRegister\Tests\Unit\Service\Fixtures\CollectivesEntityDouble;
use OCA\OpenRegister\Tests\Unit\Service\Fixtures\PageServiceDouble;
use OCP\App\IAppManager;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A Collectives page service that can create pages but has no findByPath().
 */
class DraftCreatingPageServiceDouble extends PageServiceDouble {
	/**
	 * The create() calls, as [collectiveId, parentId, title, templateId, userId].
	 *
	 * @var array<int, array<int, mixed>>
	 */
	public array $created = [];

	/**
	 * What create() answers, or throws.
	 *
	 * @var mixed
	 */
	public mixed $createResult = null;

	/**
	 * Record the call and answer the configured page.
	 *
	 * @param int         $collectiveId The collective.
	 * @param int         $parentId     The parent page.
	 * @param string      $title        The page title.
	 * @param int|null    $templateId   The template.
	 * @param string      $userId       The acting user.
	 *
	 * @return mixed
	 */
	public function create(int $collectiveId, int $parentId, string $title, ?int $templateId, string $userId): mixed {
		$this->created[] = [$collectiveId, $parentId, $title, $templateId, $userId];
		if ($this->createResult instanceof \Throwable) {
			throw $this->createResult;
		}

		return $this->createResult;
	}
}

/**
 * The same page service with a landing page per collective.
 */
class DraftLandingPageServiceDouble extends DraftCreatingPageServiceDouble {
	/**
	 * The findByPath() calls, as [collectiveId, path, userId].
	 *
	 * @var array<int, array<int, mixed>>
	 */
	public array $pathLookups = [];

	/**
	 * The collective's landing page (id 5).
	 *
	 * @param int    $collectiveId The collective.
	 * @param string $path         The page path.
	 * @param string $userId       The acting user.
	 *
	 * @return CollectivesEntityDouble
	 */
	public function findByPath(int $collectiveId, string $path, string $userId): CollectivesEntityDouble {
		$this->pathLookups[] = [$collectiveId, $path, $userId];
		return new CollectivesEntityDouble(['id' => 5]);
	}
}

#[CoversClass(\OCA\OpenRegister\Service\CollectiveLinkService::class)]
#[UsesClass(\OCA\OpenRegister\Db\CollectiveLink::class)]
#[UsesClass(\OCA\OpenRegister\Service\CollectivePageDraft::class)]
#[UsesClass(\OCA\OpenRegister\Service\LinkServiceRuntime::class)]
#[UsesClass(\OCA\OpenRegister\Service\LinkTarget::class)]
final class CollectiveLinkServiceCreateDraftTest extends TestCase {

	/**
	 * The link mapper.
	 *
	 * @var CollectiveLinkMapper&MockObject
	 */
	private CollectiveLinkMapper&MockObject $linkMapper;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The collectives the user is a member of.
	 *
	 * @var CollectiveServiceDouble
	 */
	private CollectiveServiceDouble $collectives;

	/**
	 * Whether the Collectives app is enabled.
	 *
	 * @var bool
	 */
	private bool $appEnabled = true;

	/**
	 * A collectives app with one collective (3, Handbook) for alice.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->linkMapper = $this->getMockBuilder(CollectiveLinkMapper::class)
			->disableOriginalConstructor()
			->onlyMethods(['insert'])
			->getMock();
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->collectives = new CollectiveServiceDouble();
		$this->collectives->collectives = [new CollectivesEntityDouble(['id' => 3, 'name' => 'Handbook'])];
	}

	/**
	 * The page is created under the landing page with the trimmed title, read back, and linked with its own details
	 * and the object's register, schema and linker.
	 *
	 * @return void
	 */
	public function testCreatesUnderTheLandingPageAndLinksThePageAsRead(): void {
		$pages = new DraftLandingPageServiceDouble();
		$pages->createResult = new CollectivesEntityDouble(['id' => 11]);
		$pages->pageByKey['3/11'] = new CollectivesEntityDouble(
			['id' => 11, 'title' => 'Notes', 'slug' => 'notes', 'emoji' => '📝', 'timestamp' => 1764000000]
		);

		$this->linkMapper->expects($this->once())->method('insert')->willReturnArgument(0);

		$link = $this->service($pages)->createAndLinkDraft($this->target(), new CollectivePageDraft(3, '  Notes  '));

		$this->assertSame([[3, '', 'alice']], $pages->pathLookups);
		$this->assertSame([[3, 5, 'Notes', null, 'alice']], $pages->created);
		$this->assertInstanceOf(CollectiveLink::class, $link);
		$this->assertSame(11, $link->getPageId());
		$this->assertSame(3, $link->getCollectiveId());
		$this->assertSame('Handbook', $link->getCollectiveName());
		$this->assertSame('Notes', $link->getPageTitle());
		$this->assertSame('notes', $link->getSlug());
		$this->assertSame('📝', $link->getEmoji());
		$this->assertSame(1764000000, $link->getLastModified()->getTimestamp());
		$this->assertSame('/apps/collectives/?fileId=11', $link->getUrl());
		$this->assertSame('abc-123', $link->getObjectUuid());
		$this->assertSame(1, $link->getRegisterId());
		$this->assertSame(2, $link->getSchemaId());
		$this->assertSame('alice', $link->getLinkedBy());
		$this->assertNotNull($link->getLinkedAt());
	}

	/**
	 * Without findByPath the page goes to the root (parent 0); a page that cannot be read back yet is linked with the
	 * draft's title and collective and a deep link.
	 *
	 * @return void
	 */
	public function testUnreadablePageIsLinkedFromTheDraftAtTheRoot(): void {
		$pages = new DraftCreatingPageServiceDouble();
		$pages->createResult = new CollectivesEntityDouble(['id' => 12]);

		$this->linkMapper->expects($this->once())->method('insert')->willReturnArgument(0);

		$link = $this->service($pages)->createAndLinkDraft($this->target(), new CollectivePageDraft(3, 'Minutes'));

		$this->assertSame([[3, 0, 'Minutes', null, 'alice']], $pages->created);
		$this->assertSame(12, $link->getPageId());
		$this->assertSame(3, $link->getCollectiveId());
		$this->assertSame('', $link->getCollectiveName());
		$this->assertSame('Minutes', $link->getPageTitle());
		$this->assertNull($link->getSlug());
		$this->assertNull($link->getEmoji());
		$this->assertNotNull($link->getLastModified());
		$this->assertSame('/apps/collectives/?fileId=12', $link->getUrl());
		$this->assertSame('alice', $link->getLinkedBy());
	}

	/**
	 * Refusals: a blank title (400), no collective (400), the app absent (503); nothing is created or linked.
	 *
	 * @return void
	 */
	public function testRefusalsCreateAndLinkNothing(): void {
		$pages = new DraftLandingPageServiceDouble();
		$this->linkMapper->expects($this->never())->method('insert');

		$codes = [];
		foreach ([[3, '   '], [0, 'Notes']] as [$collectiveId, $title]) {
			$codes[] = $this->codeOf(fn () => $this->service($pages)->createAndLinkDraft($this->target(), new CollectivePageDraft($collectiveId, $title)));
		}

		$this->appEnabled = false;
		$codes[] = $this->codeOf(fn () => $this->service($pages)->createAndLinkDraft($this->target(), new CollectivePageDraft(3, 'Notes')));

		$this->assertSame([400, 400, 503], $codes);
		$this->assertSame([], $pages->created);
	}

	/**
	 * Nobody signed in is refused with 401 before anything else.
	 *
	 * @return void
	 */
	public function testNoUserIsRefused(): void {
		$pages = new DraftLandingPageServiceDouble();
		$this->linkMapper->expects($this->never())->method('insert');

		$this->assertSame(
			401,
			$this->codeOf(fn () => $this->service($pages, null)->createAndLinkDraft($this->target(), new CollectivePageDraft(3, 'Notes')))
		);
		$this->assertSame([], $pages->created);
	}

	/**
	 * A failing create answers 500 with a generic message, logs the cause, and links nothing.
	 *
	 * @return void
	 */
	public function testFailingCreateAnswers500AndLogs(): void {
		$pages = new DraftLandingPageServiceDouble();
		$pages->createResult = new RuntimeException('quota');
		$this->linkMapper->expects($this->never())->method('insert');
		$this->logger->expects($this->once())->method('warning')->with('CollectiveLinkService::createAndLinkPage failed: quota');

		try {
			$this->service($pages)->createAndLinkDraft($this->target(), new CollectivePageDraft(3, 'Notes'));
			$this->fail('expected an exception');
		} catch (Exception $e) {
			$this->assertSame(500, $e->getCode());
			$this->assertSame('Failed to create Collectives page', $e->getMessage());
		}
	}

	/**
	 * The code of the exception the call throws.
	 *
	 * @param callable $call The call.
	 *
	 * @return int
	 */
	private function codeOf(callable $call): int {
		try {
			$call();
		} catch (Exception $e) {
			return (int)$e->getCode();
		}

		$this->fail('expected an exception');
	}

	/**
	 * The link target: object abc-123 in register 1, schema 2.
	 *
	 * @return LinkTarget
	 */
	private function target(): LinkTarget {
		return (new LinkTarget(objectUuid: 'abc-123', registerId: 1))->inSchema(schemaId: 2);
	}

	/**
	 * The service over the given page service, signed in as the given user.
	 *
	 * @param PageServiceDouble $pages The page service.
	 * @param string|null       $uid   The signed-in user, or null.
	 *
	 * @return CollectiveLinkService
	 */
	private function service(PageServiceDouble $pages, ?string $uid = 'alice'): CollectiveLinkService {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isEnabledForUser')->with('collectives')->willReturn($this->appEnabled);

		$userSession = $this->createMock(IUserSession::class);
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
			$userSession->method('getUser')->willReturn($user);
		}

		$urlGenerator = $this->createMock(IURLGenerator::class);
		$urlGenerator->method('linkToRoute')->with('collectives.start.index')->willReturn('/apps/collectives/');

		$services = [
			'OCA\\Collectives\\Service\\CollectiveService' => $this->collectives,
			'OCA\\Collectives\\Service\\PageService'       => $pages,
		];
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(fn (string $id): object => $services[$id]);

		return new CollectiveLinkService(
			$this->linkMapper,
			$container,
			new LinkServiceRuntime($appManager, $userSession, $this->logger),
			$urlGenerator
		);
	}
}
