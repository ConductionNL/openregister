<?php

/**
 * The fixed replies the archival, audit and webhook controller traits give.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ArchivalRepliesTrait;
use OCA\OpenRegister\Controller\Support\AuditRepliesTrait;
use OCA\OpenRegister\Controller\Support\WebhookRepliesTrait;
use PHPUnit\Framework\TestCase;

/**
 * Each reply carries its status and the body a client relies on.
 */
final class ControllerReplyTraitsTest extends TestCase {

	/**
	 * A holder that opens the archival replies.
	 *
	 * @return object The holder.
	 */
	private function archival(): object {
		return new class {
			use ArchivalRepliesTrait;

			/**
			 * Call a reply by name.
			 *
			 * @param string $name The reply.
			 * @param array  $args Its arguments.
			 *
			 * @return mixed The reply.
			 */
			public function call(string $name, array $args=[]): mixed {
				return self::$name(...$args);
			}
		};
	}//end archival()

	/**
	 * A holder that opens the webhook replies.
	 *
	 * @return object The holder.
	 */
	private function webhook(): object {
		return new class {
			use WebhookRepliesTrait;

			/**
			 * Call a reply by name.
			 *
			 * @param string $name The reply.
			 * @param array  $args Its arguments.
			 *
			 * @return mixed The reply.
			 */
			public function call(string $name, array $args=[]): mixed {
				return self::$name(...$args);
			}
		};
	}//end webhook()

	/**
	 * An unknown destruction list is a 404 with its message.
	 *
	 * @return void
	 */
	public function testAMissingDestructionListIsNotFound(): void {
		$response = $this->archival()->call('listNotFound');

		$this->assertSame(expected: 404, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Destruction list not found'], actual: $response->getData());
	}//end testAMissingDestructionListIsNotFound()

	/**
	 * A caller without a session is a 401.
	 *
	 * @return void
	 */
	public function testAnAnonymousCallerIsNotAuthenticated(): void {
		$response = $this->archival()->call('notAuthenticated');

		$this->assertSame(expected: 401, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Not authenticated'], actual: $response->getData());
	}//end testAnAnonymousCallerIsNotAuthenticated()

	/**
	 * An unconfigured archive answers 200 with the empty shape and configured=false, never an error status.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredArchiveKeepsTheEmptyShapeAndSaysSo(): void {
		$response = $this->archival()->call('notConfigured', [['items' => [], 'total' => 0]]);

		$this->assertSame(expected: 200, actual: $response->getStatus());
		$data = $response->getData();
		$this->assertSame(expected: [], actual: $data['items']);
		$this->assertSame(expected: 0, actual: $data['total']);
		$this->assertFalse(condition: $data['configured']);
		$this->assertSame(expected: 'No destruction list register and schema are configured', actual: $data['error']);
	}//end testAnUnconfiguredArchiveKeepsTheEmptyShapeAndSaysSo()

	/**
	 * The fixed fields of the reply win over a caller's empty shape that reuses the same keys.
	 *
	 * @return void
	 */
	public function testTheConfiguredFlagCannotBeOverriddenByTheEmptyShape(): void {
		$response = $this->archival()->call('notConfigured', [['configured' => true, 'error' => 'x']]);

		$this->assertFalse(condition: $response->getData()['configured']);
		$this->assertNotSame(expected: 'x', actual: $response->getData()['error']);
	}//end testTheConfiguredFlagCannotBeOverriddenByTheEmptyShape()

	/**
	 * An identifier that matches several objects is a 409 that names it.
	 *
	 * @return void
	 */
	public function testAnAmbiguousIdentifierIsAConflictNamingTheIdentifier(): void {
		$holder = new class {
			use AuditRepliesTrait;

			/**
			 * Open the reply.
			 *
			 * @param string $id The identifier.
			 *
			 * @return mixed The reply.
			 */
			public function call(string $id): mixed {
				return self::ambiguousIdentifier(id: $id);
			}
		};

		$response = $holder->call('abc-123');

		$this->assertSame(expected: 409, actual: $response->getStatus());
		$this->assertSame(expected: 'ambiguous-identifier', actual: $response->getData()['error']);
		$this->assertStringContainsString(needle: '"abc-123"', haystack: $response->getData()['message']);
	}//end testAnAmbiguousIdentifierIsAConflictNamingTheIdentifier()

	/**
	 * A refused owned webhook is a 422 carrying the message and the field.
	 *
	 * @return void
	 */
	public function testARefusedOwnedWebhookIsUnprocessableWithItsField(): void {
		$response = $this->webhook()->call('ownedWebhookRefused', [['message' => 'Url is required', 'field' => 'url']]);

		$this->assertSame(expected: 422, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Url is required', 'field' => 'url'], actual: $response->getData());
	}//end testARefusedOwnedWebhookIsUnprocessableWithItsField()

	/**
	 * A non-admin managing webhooks is a 403; an unknown webhook is a 404.
	 *
	 * @return void
	 */
	public function testWebhookManagementIsForbiddenAndAMissingWebhookIsNotFound(): void {
		$forbidden = $this->webhook()->call('forbiddenResponse');
		$missing   = $this->webhook()->call('webhookNotFound');

		$this->assertSame(expected: 403, actual: $forbidden->getStatus());
		$this->assertSame(expected: 'Administrator privileges are required to manage webhooks', actual: $forbidden->getData()['error']);
		$this->assertSame(expected: 404, actual: $missing->getStatus());
		$this->assertSame(expected: ['error' => 'Webhook not found'], actual: $missing->getData());
	}//end testWebhookManagementIsForbiddenAndAMissingWebhookIsNotFound()
}//end class
