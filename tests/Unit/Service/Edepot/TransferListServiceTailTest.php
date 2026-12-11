<?php

declare(strict_types=1);

/**
 * TransferListService tail tests: the object count a notification carries for a
 * list read back from the store whose references are not a list.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Edepot
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Edepot;

use OCA\OpenRegister\Db\MagicMapper\StatisticsScope;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\Edepot\TransferListService;
use OCA\OpenRegister\Service\Edepot\TransferRecordService;
use OCA\OpenRegister\Service\Edepot\TransferStores;
use OCP\IAppConfig;
use OCP\Notification\IManager as INotificationManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The archivist notification's object count.
 */
#[CoversClass(TransferListService::class)]
#[UsesClass(TransferStores::class)]
#[UsesClass(StatisticsScope::class)]
#[UsesClass(ListQuery::class)]
class TransferListServiceTailTest extends TestCase {

	/**
	 * A stored list whose references are not a list notifies a count of zero.
	 *
	 * @return void
	 */
	public function testReferencesThatAreNotAListCountAsZero(): void {
		$notification = $this->createMock(INotification::class);
		foreach (['setApp', 'setUser', 'setDateTime', 'setObject'] as $setter) {
			$notification->method($setter)->willReturnSelf();
		}

		$notification->expects($this->once())->method('setSubject')
			->with('edepot_transfer_list_created', ['uuid' => 'tl-1', 'objectCount' => 0])
			->willReturnSelf();

		$manager = $this->createMock(INotificationManager::class);
		$manager->method('createNotification')->willReturn($notification);
		$manager->expects($this->once())->method('notify')->with($notification);

		$service = new TransferListService(
			new TransferStores(
				objects: $this->createMock(MagicMapperInterface::class),
				records: $this->createMock(TransferRecordService::class),
				settings: $this->createMock(IAppConfig::class),
				logger: $this->createMock(LoggerInterface::class)
			),
			$manager,
		);

		$service->notifyArchivists(['uuid' => 'tl-1', 'status' => 'in_review', 'objectReferences' => 'corrupt']);
	}//end testReferencesThatAreNotAListCountAsZero()
}//end class
