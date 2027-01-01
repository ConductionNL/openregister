<?php

/**
 * ViewWriteChecks: a view write is refused for a missing field, an invalid share or a field the caller may not change.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Controller\Support;

use OCA\OpenRegister\Kernel\Contracts\Core\ReachedView;
use OCA\OpenRegister\Kernel\Contracts\Core\ViewerReach;
use OCA\OpenRegister\Kernel\Contracts\Core\ViewerReachInterface;
use OCA\OpenRegister\Search\Controller\Support\ViewPatch;
use OCA\OpenRegister\Search\Controller\Support\ViewResponses;
use OCA\OpenRegister\Search\Controller\Support\ViewWriteChecks;
use OCA\OpenRegister\Search\Db\View;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\OpenRegister\Search\Controller\Support\ViewWriteChecks::class)]
#[UsesClass(\OCA\OpenRegister\Search\Controller\Support\ViewPatch::class)]
#[UsesClass(\OCA\OpenRegister\Search\Controller\Support\ViewResponses::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\ViewerReach::class)]
#[UsesClass(\OCA\OpenRegister\Search\Db\View::class)]
class ViewWriteChecksTest extends TestCase {

	/**
	 * The viewer reach the checks ask.
	 *
	 * @var ViewerReachInterface&MockObject
	 */
	private ViewerReachInterface&MockObject $viewers;

	/**
	 * The checks under test.
	 *
	 * @var ViewWriteChecks
	 */
	private ViewWriteChecks $checks;

	/**
	 * Set up the checks over a mocked viewer reach and real responses.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->viewers = $this->createMock(ViewerReachInterface::class);
		$this->viewers->method('reachOf')->willReturnCallback(static fn (string $userId): ViewerReach => new ViewerReach($userId, ['staff'], false));
		$this->checks = new ViewWriteChecks($this->viewers, new ViewResponses(new NullLogger()));
	}//end setUp()

	/**
	 * A write with the given body, on a stored view owned by `anna`.
	 *
	 * @param array<string, mixed> $data The request body.
	 *
	 * @return ViewPatch
	 */
	private static function write(array $data): ViewPatch {
		$view = new View();
		$view->setName('Open zaken');
		$view->setOwner('anna');

		$write = new ViewPatch();
		$write->view = $view;
		$write->data = $data;

		return $write;
	}//end write()

	/**
	 * Without `sharedWith` the shares are not judged; with valid shares nothing is refused.
	 *
	 * @return void
	 */
	public function testSharesAreJudgedOnlyWhenGiven(): void {
		$this->viewers->expects($this->once())->method('shareFindings')->with(['group:staff'])->willReturn([]);

		$this->assertNull($this->checks->refuseInvalidShares(['name' => 'Open zaken']));
		$this->assertNull($this->checks->refuseInvalidShares(['sharedWith' => ['group:staff']]));
	}//end testSharesAreJudgedOnlyWhenGiven()

	/**
	 * Invalid shares are refused with 400, naming every finding.
	 *
	 * @return void
	 */
	public function testInvalidSharesAreRefusedWithTheirFindings(): void {
		$findings = [['recipient' => 'group:ghosts', 'message' => 'No such group.']];
		$this->viewers->method('shareFindings')->willReturn($findings);

		$response = $this->checks->refuseInvalidShares(['sharedWith' => ['group:ghosts']]);

		$this->assertSame(400, $response?->getStatus());
		$this->assertSame($findings, $response->getData()['findings']);
		$this->assertStringContainsString('No such group.', $response->getData()['error']);
	}//end testInvalidSharesAreRefusedWithTheirFindings()

	/**
	 * A write without a name or a query is refused with 400 before its shares are judged; a complete one is not.
	 *
	 * @return void
	 */
	public function testAnIncompleteWriteIsRefusedBeforeItsShares(): void {
		$this->viewers->expects($this->once())->method('shareFindings')->willReturn([]);

		$noName = $this->checks->refuseInvalidWrite(self::write(['query' => [], 'sharedWith' => ['group:staff']]));
		$noQuery = $this->checks->refuseInvalidWrite(self::write(['name' => 'Open zaken', 'sharedWith' => ['group:staff']]));
		$complete = $this->checks->refuseInvalidWrite(self::write(['name' => 'Open zaken', 'query' => [], 'sharedWith' => ['group:staff']]));

		$this->assertSame([400, ['error' => 'View name is required']], [$noName?->getStatus(), $noName?->getData()]);
		$this->assertSame(['error' => 'View query or configuration is required'], $noQuery?->getData());
		$this->assertNull($complete);
	}//end testAnIncompleteWriteIsRefusedBeforeItsShares()

	/**
	 * Only view fields are judged, against the stored view and the caller's reach; refused fields answer 403.
	 *
	 * @return void
	 */
	public function testForbiddenViewFieldsAreRefusedWith403(): void {
		$this->viewers->expects($this->exactly(2))->method('refusedFields')
			->with(
				$this->callback(static fn (ReachedView $reached): bool => $reached->view['owner'] === 'anna' && $reached->reach->userId === 'bram'),
				['name' => 'Mijn zaken', 'owner' => 'bram']
			)
			->willReturnOnConsecutiveCalls(['owner'], []);

		$write = self::write(['name' => 'Mijn zaken', 'owner' => 'bram', '_limit' => 10, '_route' => 'views#update']);
		$refused = $this->checks->refuseForbiddenViewFields($write, 'bram');

		$this->assertSame(403, $refused?->getStatus());
		$this->assertSame(['owner'], $refused->getData()['fields']);
		$this->assertNull($this->checks->refuseForbiddenViewFields($write, 'bram'));
	}//end testForbiddenViewFieldsAreRefusedWith403()

	/**
	 * Naming recipients is asked with the body as given; an update without `isPublic` is judged as not public.
	 *
	 * @return void
	 */
	public function testRecipientsAreJudgedAndAnUpdateDefaultsToNotPublic(): void {
		$seen = [];
		$this->viewers->expects($this->exactly(3))->method('assertMayNameRecipients')
			->willReturnCallback(static function (ReachedView $reached, array $data) use (&$seen): void {
				$seen[] = [$reached->reach->userId, $data];
			});

		$this->checks->assertMayNameRecipientsOf(self::write(['sharedWith' => ['user:cees']]), 'anna');
		$this->checks->assertUpdateRecipients(self::write(['sharedWith' => ['user:cees']]), 'anna');
		$this->checks->assertUpdateRecipients(self::write(['isPublic' => true]), 'anna');

		$this->assertSame(
			[
				['anna', ['sharedWith' => ['user:cees']]],
				['anna', ['sharedWith' => ['user:cees'], 'isPublic' => false]],
				['anna', ['isPublic' => true]],
			],
			$seen
		);
	}//end testRecipientsAreJudgedAndAnUpdateDefaultsToNotPublic()
}//end class
