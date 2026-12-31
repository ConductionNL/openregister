<?php

/**
 * Unit test for ConversationListing.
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

use OCA\OpenRegister\Controller\Support\ConversationListing;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\Value\ConversationScope;
use OCA\OpenRegister\Mcp\Db\Conversation;
use OCA\OpenRegister\Mcp\Db\ConversationMapper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * One page of a user's active or archived conversations.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\ConversationListing::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ConversationScope::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\Db\Conversation::class)]
class ConversationListingTest extends TestCase {

	/**
	 * The mapper under test or its collaborator.
	 *
	 * @var ConversationMapper&MockObject
	 */
	private ConversationMapper&MockObject $mapper;
	/**
	 * The listing under test or its collaborator.
	 *
	 * @var ConversationListing
	 */
	private ConversationListing $listing;
	/**
	 * The scope under test or its collaborator.
	 *
	 * @var ConversationScope
	 */
	private ConversationScope $scope;

	protected function setUp(): void {
		$this->mapper  = $this->createMock(ConversationMapper::class);
		$this->listing = new ConversationListing($this->mapper);
		$this->scope   = new ConversationScope(userId: 'alice', organisation: 'org-a');
	}

	private function conversation(string $uuid): Conversation {
		$conversation = new Conversation();
		$conversation->setUuid($uuid);
		return $conversation;
	}

	public function testActiveConversationsAreListedAndCounted(): void {
		$this->mapper->expects($this->once())->method('findByUser')
			->with($this->scope, new ListQuery(limit: 5, offset: 10))
			->willReturn([$this->conversation('c-1'), $this->conversation('c-2')]);
		$this->mapper->expects($this->once())->method('countByUser')->with($this->scope)->willReturn(12);
		$this->mapper->expects($this->never())->method('findDeletedByUser');
		$this->mapper->expects($this->never())->method('countDeletedByUser');

		$page = $this->listing->page($this->scope, ['limit' => 5, 'offset' => 10], false);

		$this->assertSame(12, $page['total']);
		$this->assertSame(['c-1', 'c-2'], array_column($page['results'], 'uuid'));
	}

	public function testArchivedConversationsAreListedAndCounted(): void {
		$this->mapper->expects($this->once())->method('findDeletedByUser')
			->with($this->scope, new ListQuery(limit: 50, offset: 0))
			->willReturn([$this->conversation('gone')]);
		$this->mapper->expects($this->once())->method('countDeletedByUser')->with($this->scope)->willReturn(1);
		$this->mapper->expects($this->never())->method('findByUser');
		$this->mapper->expects($this->never())->method('countByUser');

		$page = $this->listing->page($this->scope, ['limit' => 50, 'offset' => 0], true);

		$this->assertSame(1, $page['total']);
		$this->assertSame(['gone'], array_column($page['results'], 'uuid'));
	}

	public function testAnEmptyPageHasNoResults(): void {
		$this->mapper->method('findByUser')->willReturn([]);
		$this->mapper->method('countByUser')->willReturn(0);
		$this->assertSame(['results' => [], 'total' => 0], $this->listing->page($this->scope, ['limit' => 1, 'offset' => 0], false));
	}
}
