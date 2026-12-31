<?php

/**
 * Direct tests for LifecycleWriteBoundary::declaringAction(): the action is declared for the object while its
 * write runs, and released afterwards even when the write fails.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext;
use OCA\OpenRegister\Service\Lifecycle\LifecycleWriteBoundary;
use OCA\OpenRegister\Service\Lifecycle\TransitionRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleWriteBoundary::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionRequest::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
final class LifecycleDeclaringActionTest extends TestCase {

	/**
	 * The write sees the declared action and its result comes back; afterwards the declaration is gone.
	 *
	 * @return void
	 */
	public function testActionIsDeclaredDuringTheWriteOnly(): void {
		$actions  = new LifecycleActionContext();
		$boundary = new LifecycleWriteBoundary($actions);
		$object   = $this->object('obj-1');
		$saved    = $this->object('obj-1');
		$seen     = null;

		$result = $boundary->declaringAction(
			new TransitionRequest($object, 'sluiten', [], false),
			static function () use ($actions, $saved, &$seen): ObjectEntity {
				$seen = $actions->declaredFor('obj-1');
				return $saved;
			}
		);

		$this->assertSame($saved, $result);
		$this->assertSame('sluiten', $seen);
		$this->assertNull($actions->declaredFor('obj-1'));
	}

	/**
	 * A failing write still releases the declaration, and its error comes through.
	 *
	 * @return void
	 */
	public function testFailingWriteStillReleases(): void {
		$actions  = new LifecycleActionContext();
		$boundary = new LifecycleWriteBoundary($actions);

		try {
			$boundary->declaringAction(
				new TransitionRequest($this->object('obj-2'), 'heropenen', [], true),
				static function (): ObjectEntity {
					throw new RuntimeException('opslaan mislukt');
				}
			);
			$this->fail('expected the write error');
		} catch (RuntimeException $error) {
			$this->assertSame('opslaan mislukt', $error->getMessage());
		}

		$this->assertNull($actions->declaredFor('obj-2'));
	}

	/**
	 * An object with the given uuid.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return ObjectEntity
	 */
	private function object(string $uuid): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);

		return $object;
	}
}
