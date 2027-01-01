<?php

/**
 * Unit tests for the controller reply traits: archival, audit and webhook replies.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec exclude reply helpers only: each pins the status and body a controller already sends
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ArchivalRepliesTrait;
use OCA\OpenRegister\Controller\Support\AuditRepliesTrait;
use OCA\OpenRegister\Controller\Support\WebhookRepliesTrait;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;

/**
 * Each reply carries its own status code and body.
 */
#[CoversTrait(\OCA\OpenRegister\Controller\Support\ArchivalRepliesTrait::class)]
#[CoversTrait(\OCA\OpenRegister\Controller\Support\AuditRepliesTrait::class)]
#[CoversTrait(\OCA\OpenRegister\Controller\Support\WebhookRepliesTrait::class)]
final class ControllerRepliesTraitsTest extends TestCase {

	/**
	 * Call a private static reply of a class that uses the trait.
	 *
	 * @param object       $host      An instance of a class using the trait.
	 * @param string       $method    The reply's name.
	 * @param array<mixed> $arguments Its arguments.
	 *
	 * @return JSONResponse The reply.
	 */
	private static function reply(object $host, string $method, array $arguments = []): JSONResponse {
		return (new \ReflectionMethod($host, $method))->invokeArgs(null, $arguments);
	}//end reply()

	/**
	 * The archival replies: not found, not authenticated, and not configured with the caller's empty shape.
	 *
	 * @return void
	 */
	public function testArchivalReplies(): void {
		$host = new class {
			use ArchivalRepliesTrait;
		};

		$notFound = self::reply($host, 'listNotFound');
		self::assertSame(404, $notFound->getStatus());
		self::assertSame(['error' => 'Destruction list not found'], $notFound->getData());

		$anonymous = self::reply($host, 'notAuthenticated');
		self::assertSame(401, $anonymous->getStatus());
		self::assertSame(['error' => 'Not authenticated'], $anonymous->getData());

		$unconfigured = self::reply($host, 'notConfigured', [['results' => [], 'total' => 0]]);
		self::assertSame(200, $unconfigured->getStatus());
		self::assertSame(
			['results' => [], 'total' => 0, 'configured' => false, 'error' => 'No destruction list register and schema are configured'],
			$unconfigured->getData()
		);
	}//end testArchivalReplies()

	/**
	 * The audit reply names the ambiguous identifier with a 409.
	 *
	 * @return void
	 */
	public function testAuditAmbiguousIdentifier(): void {
		$host = new class {
			use AuditRepliesTrait;
		};

		$reply = self::reply($host, 'ambiguousIdentifier', ['abc-1']);

		self::assertSame(409, $reply->getStatus());
		self::assertSame(
			['message' => 'Identifier "abc-1" matches more than one object in this register and schema', 'error' => 'ambiguous-identifier'],
			$reply->getData()
		);
	}//end testAuditAmbiguousIdentifier()

	/**
	 * The webhook replies: a refused owned webhook names the field, forbidden and not found carry their status.
	 *
	 * @return void
	 */
	public function testWebhookReplies(): void {
		$host = new class {
			use WebhookRepliesTrait;
		};

		$refused = self::reply($host, 'ownedWebhookRefused', [['message' => 'Only https targets are allowed', 'field' => 'url']]);
		self::assertSame(422, $refused->getStatus());
		self::assertSame(['error' => 'Only https targets are allowed', 'field' => 'url'], $refused->getData());

		$forbidden = self::reply($host, 'forbiddenResponse');
		self::assertSame(403, $forbidden->getStatus());
		self::assertSame(['error' => 'Administrator privileges are required to manage webhooks'], $forbidden->getData());

		$missing = self::reply($host, 'webhookNotFound');
		self::assertSame(404, $missing->getStatus());
		self::assertSame(['error' => 'Webhook not found'], $missing->getData());
	}//end testWebhookReplies()
}//end class
