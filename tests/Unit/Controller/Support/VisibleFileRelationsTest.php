<?php

/**
 * VisibleFileRelations tests.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\VisibleFileRelations;
use OCA\OpenRegister\Kernel\Contracts\Files\EntityMentionDecisionsInterface;
use OCA\OpenRegister\Service\Decision\DecisionVisibilityInterface;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * A file's relations as the signed-in user may see them.
 */
final class VisibleFileRelationsTest extends TestCase {

	/**
	 * The file's stored relations are presented for the signed-in user.
	 *
	 * @return void
	 */
	public function testTheStoredRelationsArePresentedForTheSignedInUser(): void {
		$stored = [['id' => 1], ['id' => 2]];
		$relations = $this->createMock(EntityMentionDecisionsInterface::class);
		$relations->expects($this->once())->method('findByFileId')->with(42)->willReturn($stored);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$visibility = $this->createMock(DecisionVisibilityInterface::class);
		$visibility->expects($this->once())->method('presentAll')->with($stored, 'alice')->willReturn([['id' => 1, 'masked' => true]]);

		$visible = new VisibleFileRelations(relations: $relations, decisionVisibility: $visibility, userSession: $session);

		$this->assertSame([['id' => 1, 'masked' => true]], $visible->of(fileId: 42));
	}//end testTheStoredRelationsArePresentedForTheSignedInUser()

	/**
	 * Without a session the relations are presented for the empty id, so every masked decision stays masked.
	 *
	 * @return void
	 */
	public function testWithoutASessionTheEmptyIdSeesThem(): void {
		$relations = $this->createMock(EntityMentionDecisionsInterface::class);
		$relations->method('findByFileId')->willReturn([]);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$visibility = $this->createMock(DecisionVisibilityInterface::class);
		$visibility->expects($this->once())->method('presentAll')->with([], '')->willReturn([]);

		$this->assertSame([], (new VisibleFileRelations(relations: $relations, decisionVisibility: $visibility, userSession: $session))->of(fileId: 7));
	}//end testWithoutASessionTheEmptyIdSeesThem()
}//end class
