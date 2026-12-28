<?php

/**
 * WebhookEventDeclaration carries the parameters of AppWebhookEvents::declare() as one value.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Event
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Event;

use OCA\OpenRegister\Event\WebhookEventDeclaration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The payload method defaults as declare()'s does, and every value given is kept as given.
 *
 * @spec openspec/specs/app-declared-webhook-events/spec.md#requirement-an-app-declares-its-own-event-for-webhook-delivery
 */
#[CoversClass(WebhookEventDeclaration::class)]
final class WebhookEventDeclarationTest extends TestCase {

	/**
	 * Without a payload method the declaration names getPayload.
	 *
	 * @return void
	 */
	public function testThePayloadMethodDefaultsToGetPayload(): void {
		$declaration = new WebhookEventDeclaration(event: 'OCA\\Some\\Event', name: 'n', description: 'd', category: 'c');

		self::assertSame('getPayload', $declaration->payload);
	}//end testThePayloadMethodDefaultsToGetPayload()

	/**
	 * Every value given is kept as given.
	 *
	 * @return void
	 */
	public function testEveryValueGivenIsKept(): void {
		$declaration = new WebhookEventDeclaration(
			event: 'OCA\\Some\\Event', name: 'Signed', description: 'A thing was signed', category: 'Things', payload: 'toArray'
		);

		self::assertSame(
			['OCA\\Some\\Event', 'Signed', 'A thing was signed', 'Things', 'toArray'],
			[$declaration->event, $declaration->name, $declaration->description, $declaration->category, $declaration->payload]
		);
	}//end testEveryValueGivenIsKept()
}//end class
