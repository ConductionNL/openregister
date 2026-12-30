<?php

/**
 * RegistrySubscriptionService: a connector that could not subscribe and gave
 * no reason still leaves a readable refusal reason on the subscription.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Registry
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Registry;

use OCA\OpenRegister\Db\RegistrySubscription;
use OCA\OpenRegister\Db\RegistrySubscriptionMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Registry\InboundUpdate;
use OCA\OpenRegister\Service\Registry\RegistryIdentity;
use OCA\OpenRegister\Service\Registry\RegistryInboundServices;
use OCA\OpenRegister\Service\Registry\RegistryInboundUpdateApplier;
use OCA\OpenRegister\Service\Registry\RegistrySubscriptionNotifier;
use OCA\OpenRegister\Service\Registry\RegistrySubscriptionService;
use OCA\OpenRegister\Service\Registry\RegistryUpdateTargetGuard;
use OCA\OpenRegister\Service\Registry\InboundUpdateRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(RegistrySubscriptionService::class)]
#[CoversClass(\OCA\OpenRegister\Service\Registry\RegistryIdentities::class)]
#[UsesClass(RegistryInboundServices::class)]
#[UsesClass(RegistryIdentity::class)]
#[UsesClass(InboundUpdateRun::class)]
#[UsesClass(InboundUpdate::class)]
#[UsesClass(RegistrySubscription::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\BulkBatchDefaults::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\BulkSaveOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Registry\RegistryInboundUpdateApplier::class)]
final class RegistrySubscriptionFailedReasonTest extends TestCase {

	public function testAFailureWithoutAReasonRecordsTheDefaultOne(): void {
		$row = new RegistrySubscription();
		$row->setObjectUuid('o-1');
		$row->setRegistry('brp');
		$row->setState(RegistrySubscription::STATE_REQUESTED);

		$mapper = $this->createMock(RegistrySubscriptionMapperInterface::class);
		$mapper->method('findLiveByIdentity')->willReturn([$row]);
		$mapper->expects($this->once())->method('save')->with($row)->willReturnArgument(0);
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->never())->method('patchObject');

		$notifier = $this->createMock(RegistrySubscriptionNotifier::class);
		$service  = new RegistrySubscriptionService(
			$mapper,
			$notifier,
			new RegistryInboundUpdateApplier($mapper, $notifier, new RegistryInboundServices($objects, $this->createMock(RegistryUpdateTargetGuard::class)), new NullLogger())
		);

		$result = $service->applyInboundUpdate(new InboundUpdate(new RegistryIdentity('brp', '999990019'), [], '', 'failed', ''));

		$this->assertSame(['matched' => 1, 'applied' => [], 'rejected' => []], $result);
		$this->assertSame(RegistrySubscription::STATE_FAILED, $row->getState());
		$this->assertSame('The connector could not subscribe.', $row->getRefusalReason());
	}//end testAFailureWithoutAReasonRecordsTheDefaultOne()
}//end class
