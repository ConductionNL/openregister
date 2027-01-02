<?php

/**
 * Unit tests for FavouriteService, the star's deprecated facade over the follow.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Interaction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md#requirement-a-user-can-star-an-object-without-changing-it
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Interaction;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Notifications\Db\Watcher;
use OCA\OpenRegister\Service\Interaction\AddressedObject;
use OCA\OpenRegister\Service\Interaction\FavouriteService;
use OCA\OpenRegister\Service\Interaction\WatcherService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Every star verb answers through the follow, so the two cannot disagree.
 */
#[CoversClass(\OCA\OpenRegister\Service\Interaction\FavouriteService::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Db\Watcher::class)]
#[UsesClass(\OCA\OpenRegister\Service\Interaction\AddressedObject::class)]
class FavouriteServiceTest extends TestCase {

	/**
	 * The follow primitive the facade delegates to.
	 *
	 * @var WatcherService&MockObject
	 */
	private $watchers;

	/**
	 * Build a fresh double for each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->watchers = $this->createMock(WatcherService::class);

	}//end setUp()

	/**
	 * Starring is following quietly, with the addressed scope.
	 *
	 * @return void
	 */
	public function testStarIsAQuietFollow(): void {
		$object = new ObjectEntity();
		$this->watchers->expects($this->once())
			->method('followQuietlyAt')
			->with(new AddressedObject(object: $object, register: 'zaken', schema: 'zaak'))
			->willReturn(new Watcher());

		(new FavouriteService($this->watchers))->star(target: new AddressedObject(object: $object, register: 'zaken', schema: 'zaak'));

	}//end testStarIsAQuietFollow()

	/**
	 * Unstarring is unfollowing.
	 *
	 * @return void
	 */
	public function testUnstarIsAnUnfollow(): void {
		$object = new ObjectEntity();
		$this->watchers->expects($this->once())->method('unwatch')->with($object)->willReturn(true);

		$this->assertTrue((new FavouriteService($this->watchers))->unstar(object: $object));

	}//end testUnstarIsAnUnfollow()
}//end class
