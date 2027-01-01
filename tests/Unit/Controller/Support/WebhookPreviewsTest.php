<?php

/**
 * Unit test for WebhookPreviews.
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

use OCA\OpenRegister\Controller\Support\WebhookPreviews;
use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Service\WebhookEvent;
use OCA\OpenRegister\Controller\Support\TasksPlatform;
use OCA\OpenRegister\Controller\Support\WebhooksControllerServices;
use OCA\OpenRegister\Controller\Support\WebhooksMappers;
use OCA\OpenRegister\Db\WebhookLogMapperInterface;
use OCA\OpenRegister\Db\WebhookMapperInterface;
use OCA\OpenRegister\Service\WebhookService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Previewing the payload a webhook would send, from an unsaved draft.
 */
#[CoversClass(WebhookPreviews::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\TasksPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\WebhooksControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\WebhooksMappers::class)]
final class WebhookPreviewsTest extends TestCase {

	/**
	 * What the webhook service was asked to preview.
	 *
	 * @var array<int, array{webhook: Webhook, event: WebhookEvent}>
	 */
	private array $asked = [];

	private function previews(): WebhookPreviews {
		$service = $this->createMock(WebhookService::class);
		$service->method('previewPayload')->willReturnCallback(function (Webhook $webhook, WebhookEvent $event): array {
			$this->asked[] = ['webhook' => $webhook, 'event' => $event];
			return ['payload' => ['mapped' => true]];
		});

		$mappers = new WebhooksMappers(
			$this->createMock(WebhookMapperInterface::class),
			$this->createMock(WebhookLogMapperInterface::class),
			$service,
			$this->createMock(LoggerInterface::class)
		);

		return new WebhookPreviews(new WebhooksControllerServices($mappers, new TasksPlatform()));
	}//end previews()

	public function testTheGivenEventAndPayloadArePreviewedOnTheDraft(): void {
		$response = $this->previews()->preview(
			[
				'event'         => 'OCA\\OpenRegister\\Event\\ObjectUpdatedEvent',
				'payload'       => ['zaak' => 'Z-1'],
				'mapping'       => '12',
				'configuration' => ['payloadAsIs' => true],
			]
		);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['payload' => ['mapped' => true], 'event' => 'OCA\\OpenRegister\\Event\\ObjectUpdatedEvent'], $response->getData());
		$this->assertSame('OCA\\OpenRegister\\Event\\ObjectUpdatedEvent', $this->asked[0]['event']->name);
		$this->assertSame(['zaak' => 'Z-1'], $this->asked[0]['event']->payload);
		$this->assertSame(12, $this->asked[0]['webhook']->getMapping());
		$this->assertSame(['payloadAsIs' => true], $this->asked[0]['webhook']->getConfigurationArray());
		$this->assertNull($this->asked[0]['webhook']->getId(), 'the draft is never stored');
	}

	public function testWithoutAnEventOrPayloadASampleObjectCreationIsPreviewed(): void {
		$response = $this->previews()->preview(['payload' => 'not a map']);

		$this->assertSame('OCA\\OpenRegister\\Event\\ObjectCreatedEvent', $response->getData()['event']);
		$payload = $this->asked[0]['event']->payload;
		$this->assertSame('create', $payload['action']);
		$this->assertSame('00000000-0000-4000-8000-000000000000', $payload['objectUuid']);
		$this->assertSame(['id' => '00000000-0000-4000-8000-000000000000', 'title' => 'Sample object'], $payload['object']);
		$this->assertNull($this->asked[0]['webhook']->getMapping());
	}
}//end class
