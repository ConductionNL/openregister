<?php

/**
 * AutoTransitionQueue::flushQueued() asks the deferral service to flush every queued move.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Kernel\Contracts\Core\ListenerDeferralInterface;
use OCA\OpenRegister\Service\Lifecycle\AutoTransitionQueue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * AutoTransitionQueue::flushQueued() asks the deferral service to flush every queued move.
 */
#[CoversClass(AutoTransitionQueue::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\DeferralOptions::class)]
final class AutoTransitionQueueFlushTest extends TestCase {
	public function testFlushQueuedFlushesTheDeferralBuffer(): void {
		$deferral = $this->createMock(ListenerDeferralInterface::class);
		$deferral->expects($this->once())->method('flushAll');

		(new AutoTransitionQueue($deferral, $this->createMock(LoggerInterface::class)))->flushQueued();
	}
}
