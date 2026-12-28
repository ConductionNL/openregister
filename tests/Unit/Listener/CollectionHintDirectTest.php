<?php

/**
 * CollectionHint: which collection a create or delete pushes to, and to whom.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Listener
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

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Listener\CollectionHint;
use OCA\OpenRegister\Listener\RecentlyActiveUsers;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Only a create or delete in a named table has a channel; a hint goes to each recently active user, a batch flush too.
 */
#[CoversClass(\OCA\OpenRegister\Listener\CollectionHint::class)]
class CollectionHintDirectTest extends TestCase {
	private function queue(): object {
		return new class {
			/**
			 * The pushed messages.
			 *
			 * @var array
			 */
			public array $pushed = [];

			public function push(string $app, array $message): void {
				$this->pushed[] = [$app, $message];
			}
		};
	}

	private function audience(array $users): RecentlyActiveUsers {
		$audience = $this->createMock(RecentlyActiveUsers::class);
		$audience->method('userIds')->willReturn($users);
		return $audience;
	}

	public function testOnlyACreateOrDeleteInANamedTableHasAChannel(): void {
		$hint = new CollectionHint();
		$this->assertSame('or-3-8', $hint->channelFor('or', ['action' => 'create', 'register' => 3, 'schema' => 8]));
		$this->assertSame('or-3-8', $hint->channelFor('or', ['action' => 'delete', 'register' => 3, 'schema' => 8]));
		$this->assertNull($hint->channelFor('or', ['action' => 'update', 'register' => 3, 'schema' => 8]));
		$this->assertNull($hint->channelFor('or', ['action' => 'create', 'register' => null, 'schema' => 8]));
		$this->assertNull($hint->channelFor('or', ['action' => 'create', 'register' => 3, 'schema' => null]));
	}

	public function testAHintGoesToEachRecentlyActiveUser(): void {
		$queue   = $this->queue();
		$payload = ['action' => 'create', 'register' => 3, 'schema' => 8, 'uuid' => 'u-1'];
		$sent    = (new CollectionHint($this->audience(['anna', 'bert'])))->toOpenCollection($queue, true, 'or-3-8', $payload);

		$this->assertTrue($sent);
		$body = ['action' => 'create', 'register' => 3, 'schema' => 8];
		$this->assertSame(
			[
				['notify_custom', ['user' => 'anna', 'message' => 'or-3-8', 'body' => $body]],
				['notify_custom', ['user' => 'bert', 'message' => 'or-3-8', 'body' => $body]],
			],
			$queue->pushed
		);
	}

	public function testNoHintWhenClosedWithoutAChannelAudienceOrUsers(): void {
		$payload = ['action' => 'create', 'register' => 3, 'schema' => 8];
		$queue   = $this->queue();
		$this->assertFalse((new CollectionHint($this->audience(['anna'])))->toOpenCollection($queue, false, 'or-3-8', $payload));
		$this->assertFalse((new CollectionHint($this->audience(['anna'])))->toOpenCollection($queue, true, null, $payload));
		$this->assertFalse((new CollectionHint())->toOpenCollection($queue, true, 'or-3-8', $payload));
		$this->assertSame([], $queue->pushed);
		$this->assertFalse((new CollectionHint($this->audience([])))->toOpenCollection($queue, true, 'or-3-8', $payload));
	}

	public function testAFlushSendsOneBatchHintPerTablePerUser(): void {
		$queue = $this->queue();
		(new CollectionHint($this->audience(['anna'])))->flush($queue, 'or', [['register' => 3, 'schema' => 8], ['register' => 4, 'schema' => 9]]);
		$this->assertSame(
			[
				['notify_custom', ['user' => 'anna', 'message' => 'or-3-8', 'body' => ['action' => 'batch', 'register' => 3, 'schema' => 8]]],
				['notify_custom', ['user' => 'anna', 'message' => 'or-4-9', 'body' => ['action' => 'batch', 'register' => 4, 'schema' => 9]]],
			],
			$queue->pushed
		);
	}

	public function testAFlushWithoutAnAudienceSendsTheUserlessHint(): void {
		$queue = $this->queue();
		(new CollectionHint())->flush($queue, 'or', [['register' => 3, 'schema' => 8]]);
		$this->assertSame(
			[['notify_custom', ['message' => 'or-3-8', 'body' => ['action' => 'batch', 'register' => 3, 'schema' => 8]]]],
			$queue->pushed
		);
	}
}
