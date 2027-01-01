<?php

/**
 * Unit test for ScopeActions.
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

use OCA\OpenRegister\Controller\Support\ScopeActions;
use OCA\OpenRegister\Controller\Support\ScopeCaller;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Service\Object\ProvenanceRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The actions a caller holds on a schema, and the rule behind each answer.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\ScopeActions::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ScopeCaller::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class ScopeActionsTest extends TestCase {
	public function testAnAdministratorHoldsEveryActionWithoutAskingTheChain(): void {
		$handler = $this->createMock(PermissionHandlerInterface::class);
		$handler->expects($this->never())->method('hasPermission');

		$actions = (new ScopeActions($handler))->forCaller(new Schema(), new ScopeCaller('root', true));

		$this->assertSame(['read', 'create', 'update', 'delete', 'list'], $actions);
	}

	public function testAUserHoldsOnlyTheGrantedActionsInVocabularyOrder(): void {
		$schema = new Schema();
		$asked  = [];
		$handler = $this->createMock(PermissionHandlerInterface::class);
		$handler->method('hasPermission')->willReturnCallback(
			static function (PermissionAsk $ask, bool $_rbac) use ($schema, &$asked): bool {
				$asked[] = [$ask->action, $ask->userId, $ask->objectOwner, $ask->schema === $schema, $_rbac];
				return in_array($ask->action, ['list', 'read'], true);
			}
		);

		$actions = (new ScopeActions($handler))->forCaller($schema, new ScopeCaller('alice', false));

		$this->assertSame(['read', 'list'], $actions);
		$this->assertSame(
			[
				['read', 'alice', null, true, true],
				['create', 'alice', null, true, true],
				['update', 'alice', null, true, true],
				['delete', 'alice', null, true, true],
				['list', 'alice', null, true, true],
			],
			$asked
		);
	}

	public function testAProbeThatThrowsGrantsNothingForThatActionOnly(): void {
		$handler = $this->createMock(PermissionHandlerInterface::class);
		$handler->method('hasPermission')->willReturnCallback(
			static function (PermissionAsk $ask): bool {
				if ($ask->action === 'update') {
					throw new RuntimeException('chain broke');
				}
				return true;
			}
		);

		$actions = (new ScopeActions($handler))->forCaller(new Schema(), new ScopeCaller(null, false));

		$this->assertSame(['read', 'create', 'delete', 'list'], $actions);
	}

	public function testAnAdministratorIsToldEveryActionComesFromTheBypass(): void {
		$handler = $this->createMock(PermissionHandlerInterface::class);
		$handler->expects($this->never())->method('provenanceFor');

		$provenance = (new ScopeActions($handler))->provenanceFor(new Schema(), new ScopeCaller('root', true));

		$this->assertSame(['read', 'create', 'update', 'delete', 'list'], array_keys($provenance));
		foreach ($provenance as $entry) {
			$this->assertSame(['granted' => true, 'source' => 'admin', 'rule' => null, 'principal' => 'admin', 'role' => null], $entry);
		}
	}

	public function testAUsersProvenanceComesFromTheChainForEveryAction(): void {
		$schema  = new Schema();
		$answer  = ['read' => ['granted' => true, 'source' => 'schema']];
		$handler = $this->createMock(PermissionHandlerInterface::class);
		$handler->expects($this->once())->method('provenanceFor')->with(
			$this->callback(
				static fn (ProvenanceRequest $request): bool => $request->schema === $schema
					&& $request->actions === ['read', 'create', 'update', 'delete', 'list']
					&& $request->userId === 'alice'
					&& $request->object === null
			)
		)->willReturn($answer);

		$this->assertSame($answer, (new ScopeActions($handler))->provenanceFor($schema, new ScopeCaller('alice', false)));
	}

	public function testAProvenanceThatThrowsAnswersNothing(): void {
		$handler = $this->createMock(PermissionHandlerInterface::class);
		$handler->method('provenanceFor')->willThrowException(new RuntimeException('no provenance'));

		$this->assertSame([], (new ScopeActions($handler))->provenanceFor(new Schema(), new ScopeCaller('alice', false)));
	}
}
