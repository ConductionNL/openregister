<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Service\File
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterFolderRecordsInterface;
use OCA\OpenRegister\Service\File\DocumentStore;
use OCA\OpenRegister\Service\File\FolderManagementHandler;
use OCA\OpenRegister\Service\File\FolderManagementHandlerServices;
use OCA\OpenRegister\Service\File\FolderSignals;
use OCA\OpenRegister\Service\File\FolderCaller;
use OCA\OpenRegister\Service\File\FolderRecordMappers;
use OCA\OpenRegister\Service\File\FolderTree;
use OCA\OpenRegister\Kernel\Contracts\Core\FileAccountInterface;
use OCA\OpenRegister\Tests\Unit\Support\FolderDenialAuditDispatcher;
use OCP\Files\Config\IUserMountCache;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\Files\NotFoundException;
use OCP\IAppConfig;
use OCP\IGroupManager;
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
 * A managed node is looked up in the openregister account's home and handed
 * out only when it lies under `Open Registers/`; any failure on the way is
 * "no node", never a node from elsewhere.
 */
#[CoversClass(\OCA\OpenRegister\Service\File\FolderManagementHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\DocumentStore::class)]
#[UsesClass(\OCA\OpenRegister\Listener\FolderAccessDeniedAuditListener::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FolderManagementHandlerServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FolderCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FolderRecordMappers::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FolderSignals::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FolderTree::class)]
class FolderManagementHandlerManagedNodeTest extends TestCase {

	/**
	 * @var IRootFolder&MockObject
	 */
	private IRootFolder $rootFolder;

	/**
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * @var Folder&MockObject
	 */
	private Folder $home;

	protected function setUp(): void {
		parent::setUp();

		$this->rootFolder = $this->createMock(IRootFolder::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->home = $this->createMock(Folder::class);
	}//end setUp()

	private function handler(?FileAccountInterface $fileService, ?ContainerInterface $container = null, ?DocumentStore $documentStore = null): FolderManagementHandler {
		return new FolderManagementHandler(
			services: new FolderManagementHandlerServices(
				tree: new FolderTree($this->rootFolder, $this->createMock(IUserMountCache::class)),
				records: new FolderRecordMappers(
					$this->createMock(MagicMapperInterface::class),
					$this->createMock(RegisterMapperInterface::class),
					$this->createMock(RegisterFolderRecordsInterface::class)
				),
				caller: new FolderCaller(
					$this->createMock(IUserSession::class),
					$this->createMock(IGroupManager::class)
				),
				signals: new FolderSignals(
					$this->logger,
					new FolderDenialAuditDispatcher($this->createMock(AuditTrailMapper::class), $this->logger)
				)
			),
			fileService: $fileService,
			container: $container,
			documentStore: $documentStore
		);
	}//end handler()

	private function documentStore(bool $moveDone): DocumentStore {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnArgument(2);
		$appConfig->method('getValueBool')->willReturnCallback(
			fn (string $app, string $key, bool $default): bool => $key === DocumentStore::MOVE_DONE_KEY ? $moveDone : $default
		);

		return new DocumentStore(appConfig: $appConfig, rootFolder: $this->rootFolder);
	}//end documentStore()

	/**
	 * @return FileAccountInterface&MockObject
	 */
	private function systemAccount(): FileAccountInterface {
		$account = $this->createMock(IUser::class);
		$account->method('getUID')->willReturn('openregister');
		$fileService = $this->createMock(FileAccountInterface::class);
		$fileService->method('getUser')->willReturn($account);
		$this->rootFolder->method('getUserFolder')->with('openregister')->willReturn($this->home);

		return $fileService;
	}//end systemAccount()

	private function node(string $path): Node&MockObject {
		$node = $this->createMock(Node::class);
		$node->method('getPath')->willReturn($path);

		return $node;
	}//end node()

	public function testANodeUnderOpenRegistersIsReturned(): void {
		$node = $this->node('/openregister/files/Open Registers/Register (1)/obj/a.pdf');
		$this->home->expects($this->once())->method('getFirstNodeById')->with(42)->willReturn($node);

		$this->assertSame($node, $this->handler($this->systemAccount())->getManagedNodeById(42));
	}//end testANodeUnderOpenRegistersIsReturned()

	public function testANodeOutsideTheManagedTreeIsNotHandedOut(): void {
		$this->home->method('getFirstNodeById')->willReturn($this->node('/openregister/files/Private/a.pdf'));

		$this->assertNull($this->handler($this->systemAccount())->getManagedNodeById(42));
	}//end testANodeOutsideTheManagedTreeIsNotHandedOut()

	public function testAnUnknownIdIsNull(): void {
		$this->home->method('getFirstNodeById')->willReturn(null);

		$this->assertNull($this->handler($this->systemAccount())->getManagedNodeById(42));
	}//end testAnUnknownIdIsNull()

	public function testWithoutTheOpenRegisterAccountNoNodeIsFound(): void {
		$this->rootFolder->expects($this->never())->method('getUserFolder');
		$this->logger->expects($this->once())->method('error')
			->with($this->stringContains('The OpenRegister account is not available'));

		$this->assertNull($this->handler(null)->getManagedNodeById(42));
	}//end testWithoutTheOpenRegisterAccountNoNodeIsFound()

	public function testTheFileServiceIsResolvedFromTheContainerWhenNotInjected(): void {
		$fileService = $this->systemAccount();
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->once())->method('get')
			->with(FileAccountInterface::class)->willReturn($fileService);
		$node = $this->node('/openregister/files/Open Registers');
		$this->home->method('getFirstNodeById')->with(9)->willReturn($node);

		$handler = $this->handler(null, $container);

		$this->assertSame($node, $handler->getManagedNodeById(9));
		// Resolved once, then kept.
		$this->assertSame($node, $handler->getManagedNodeById(9));
	}//end testTheFileServiceIsResolvedFromTheContainerWhenNotInjected()

	public function testAContainerThatCannotBuildTheFileServiceIsLoggedAndYieldsNoNode(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('not wired'));
		$this->logger->expects($this->once())->method('warning')
			->with($this->stringContains('The file account could not be resolved: not wired'));

		$this->assertNull($this->handler(null, $container)->getManagedNodeById(42));
	}//end testAContainerThatCannotBuildTheFileServiceIsLoggedAndYieldsNoNode()

	public function testIsManagedNodeMatchesOnlyTheOpenRegistersTree(): void {
		$handler = $this->handler(null);

		$this->assertTrue($handler->isManagedNode($this->node('/alice/files/Open Registers')));
		$this->assertTrue($handler->isManagedNode($this->node('/alice/files/Open Registers/R/x.pdf')));
		$this->assertFalse($handler->isManagedNode($this->node('/alice/files/Open Registers Backup/x.pdf')));
		$this->assertFalse($handler->isManagedNode($this->node('/alice/files/Docs/Open Registers/x.pdf')));
		$this->assertFalse($handler->isManagedNode($this->node('/alice/Open Registers/x.pdf')));
	}//end testIsManagedNodeMatchesOnlyTheOpenRegistersTree()

	public function testANodeWhosePathCannotBeReadIsNotManaged(): void {
		$node = $this->createMock(Node::class);
		$node->method('getPath')->willThrowException(new NotFoundException('gone'));

		$this->assertFalse($this->handler(null)->isManagedNode($node));
	}//end testANodeWhosePathCannotBeReadIsNotManaged()

	public function testBeforeTheMoveIsDoneAPersonsHomeStillCounts(): void {
		$handler = $this->handler(null, null, $this->documentStore(false));

		$this->assertTrue($handler->isManagedNode($this->node('/alice/files/Open Registers/R/x.pdf')));
		$this->assertTrue($handler->isManagedNode($this->node('/openregister/files/Open Registers/R/x.pdf')));
	}//end testBeforeTheMoveIsDoneAPersonsHomeStillCounts()

	public function testOnceTheMoveIsDoneOnlyTheOpenRegisterHomeCounts(): void {
		$handler = $this->handler(null, null, $this->documentStore(true));

		$this->assertFalse($handler->isManagedNode($this->node('/alice/files/Open Registers/R/x.pdf')));
		$this->assertFalse($handler->isManagedNode($this->node('/openregister2/files/Open Registers/R/x.pdf')));
		$this->assertTrue($handler->isManagedNode($this->node('/openregister/files/Open Registers')));
		$this->assertTrue($handler->isManagedNode($this->node('/openregister/files/Open Registers/R/x.pdf')));
	}//end testOnceTheMoveIsDoneOnlyTheOpenRegisterHomeCounts()
}//end class
