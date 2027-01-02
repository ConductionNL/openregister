<?php

/**
 * Tail test for ObjectTextExtractionChunkJob: an unreadable objectManagement setting leaves extraction on.
 *
 * The setting is read the way ObjectTextExtractionJob reads it: a value that
 * does not decode to an object switches nothing off, so the chunk is extracted.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-object-text-extraction-in-background-mode-is-deferred-in-chunks
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\BackgroundJob\ObjectTextExtractionChunkJob;
use OCA\OpenRegister\BackgroundJob\Support\ActorForwardingServices;
use OCA\OpenRegister\Kernel\Contracts\TextExtractionServiceInterface;
use OCA\OpenRegister\Service\Deferral\DeferredListenerContext;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(ObjectTextExtractionChunkJob::class)]
#[UsesClass(ActorForwardingServices::class)]
#[UsesClass(DeferredListenerContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\BackgroundJob\ActorForwardedJob::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deferral\DeferredEntryStore::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\BackgroundJob\Support\OrganisationDriftLog::class)]
final class ObjectTextExtractionChunkJobTailTest extends TestCase {

	public function testASettingThatIsNotAnObjectLeavesExtractionOn(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('not json');
		$extractor = $this->createMock(TextExtractionServiceInterface::class);
		$extractor->expects($this->exactly(2))->method('extractObject');

		$job = new ObjectTextExtractionChunkJob(
			time: $this->createMock(ITimeFactory::class),
			actor: new ActorForwardingServices(
				users: new \OCA\OpenRegister\BackgroundJob\Support\ActorUsers(session: $this->createMock(IUserSession::class), manager: $this->createMock(IUserManager::class)),
				organisation: $this->createMock(OrganisationServiceInterface::class),
				logger: new NullLogger()
			),
			config: $config,
			textExtractor: $extractor,
		);

		$argument = (new DeferredListenerContext(userId: null, orgUuid: null, entries: [['id' => 4], ['id' => 5]]))->toJobArguments();
		(new \ReflectionClass(objectOrClass: $job))->getMethod('run')->invoke($job, $argument);
	}
}
