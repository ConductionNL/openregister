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

use OCA\OpenRegister\Event\WebhookCatalogueEntry;
use OCA\OpenRegister\Event\WebhookEventDeclaration;
use OCA\OpenRegister\Event\WebhookEventLabel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The payload method defaults as declare()'s does, withPayload() changes only a copy, and the entry is kept as given.
 *
 * @spec openspec/specs/app-declared-webhook-events/spec.md#requirement-an-app-declares-its-own-event-for-webhook-delivery
 */
#[CoversClass(WebhookEventDeclaration::class)]
#[CoversClass(WebhookCatalogueEntry::class)]
#[CoversClass(WebhookEventLabel::class)]
final class WebhookEventDeclarationTest extends TestCase {

	/**
	 * A declaration of the given payload-less event.
	 *
	 * @return WebhookEventDeclaration
	 */
	private static function declaration(): WebhookEventDeclaration {
		return new WebhookEventDeclaration(
			event: 'OCA\\Some\\Event',
			entry: new WebhookCatalogueEntry(category: 'Things', label: new WebhookEventLabel(name: 'Signed', description: 'A thing was signed'))
		);
	}//end declaration()

	/**
	 * Without withPayload() the declaration names getPayload, and the entry is kept as given.
	 *
	 * @return void
	 */
	public function testThePayloadMethodDefaultsToGetPayload(): void {
		$declaration = self::declaration();

		self::assertSame(expected: 'getPayload', actual: $declaration->payload());
		self::assertSame(
			expected: ['OCA\\Some\\Event', 'Things', 'Signed', 'A thing was signed'],
			actual: [$declaration->event, $declaration->entry->category, $declaration->entry->label->name, $declaration->entry->label->description]
		);
	}//end testThePayloadMethodDefaultsToGetPayload()

	/**
	 * WithPayload() names another method on a copy and leaves the original as it was.
	 *
	 * @return void
	 */
	public function testWithPayloadChangesOnlyACopy(): void {
		$declaration = self::declaration();
		$other       = $declaration->withPayload(payload: 'toArray');

		self::assertSame(expected: 'toArray', actual: $other->payload());
		self::assertSame(expected: 'getPayload', actual: $declaration->payload());
		self::assertSame(expected: $declaration->entry, actual: $other->entry);
	}//end testWithPayloadChangesOnlyACopy()
}//end class
