<?php

/**
 * Unit test for WebhookRefusals.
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

use OCA\OpenRegister\Controller\Support\WebhookRefusals;
use OCA\OpenRegister\Service\Outbound\OutboundAllowlist;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;
use RuntimeException;
use OCA\OpenRegister\Controller\Support\TasksPlatform;
use OCA\OpenRegister\Controller\Support\WebhookAccess;
use OCA\OpenRegister\Controller\Support\WebhookOwnership;
use OCA\OpenRegister\Controller\Support\WebhooksControllerServices;
use OCA\OpenRegister\Controller\Support\WebhooksMappers;
use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Db\WebhookLogMapperInterface;
use OCA\OpenRegister\Db\WebhookMapperInterface;
use OCA\OpenRegister\Service\OwnedWebhookView;
use OCA\OpenRegister\Service\Webhook\OwnedWebhookValidator;
use OCA\OpenRegister\Service\WebhookService;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The refusals of the webhooks controller: a destination off the allowlist, a webhook the caller may not manage, one that is missing.
 */
#[CoversClass(WebhookRefusals::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\TasksPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\WebhookAccess::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\WebhookOwnership::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\WebhooksControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\WebhooksMappers::class)]
#[UsesClass(\OCA\OpenRegister\Db\Webhook::class)]
final class WebhookRefusalsTest extends TestCase {

	/**
	 * Refusals for a caller, with a mapper that answers `$stored` (or throws it).
	 *
	 * @param string|null                  $uid       The signed-in user.
	 * @param bool                         $admin     Whether they are an administrator.
	 * @param bool|null                    $right     Whether they hold the owner right; null for no ownership service.
	 * @param Webhook|\Exception|null      $stored    What the mapper's find() answers or throws.
	 * @param OutboundAllowlist|null       $allowlist The outbound allowlist, if any.
	 *
	 * @return WebhookRefusals
	 */
	private function refusals(
		?string $uid,
		bool $admin=false,
		?bool $right=null,
		Webhook|\Exception|null $stored=null,
		?OutboundAllowlist $allowlist=null
	): WebhookRefusals {
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn($admin);

		$ownership = null;
		if ($right !== null) {
			$view = $this->createMock(OwnedWebhookView::class);
			$view->method('holdsTheRight')->willReturn($right);
			$ownership = new WebhookOwnership($view, $this->createMock(OwnedWebhookValidator::class));
		}

		$mapper = $this->createMock(WebhookMapperInterface::class);
		if ($stored instanceof \Exception) {
			$mapper->method('find')->willThrowException($stored);
		} else if ($stored !== null) {
			$mapper->method('find')->willReturn($stored);
		}

		$mappers  = new WebhooksMappers(
			$mapper,
			$this->createMock(WebhookLogMapperInterface::class),
			$this->createMock(WebhookService::class),
			$this->createMock(LoggerInterface::class)
		);
		$services = new WebhooksControllerServices($mappers, new TasksPlatform($session, $groups), $allowlist, $ownership);

		return new WebhookRefusals(new WebhookAccess($services), $services);
	}//end refusals()

	private static function webhookOwnedBy(string $owner): Webhook {
		$webhook = new Webhook();
		$webhook->setOwner($owner);
		return $webhook;
	}//end webhookOwnedBy()

	private function assertRefused(int $status, array $data, mixed $response): void {
		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame($status, $response->getStatus());
		$this->assertSame($data, $response->getData());
	}//end assertRefused()

	public function testWithoutAnAllowlistEveryDestinationPasses(): void {
		$this->assertNull($this->refusals('admin', admin: true)->destinationRefused('http://10.0.0.1/hook'));
	}

	public function testADestinationTheAllowlistRefusesIsA422OnTheUrlField(): void {
		$allowlist = $this->createMock(OutboundAllowlist::class);
		$allowlist->method('refusal')->willReturnCallback(
			static function (string $url): ?string {
				if ($url === 'https://ok.example/hook') {
					return null;
				}

				return 'host is not on the outbound allowlist';
			}
		);
		$refusals = $this->refusals('admin', admin: true, allowlist: $allowlist);

		$this->assertNull($refusals->destinationRefused('https://ok.example/hook'));
		$this->assertRefused(
			422,
			['error' => 'url: host is not on the outbound allowlist', 'field' => 'url'],
			$refusals->destinationRefused('http://10.0.0.1/hook')
		);
	}

	public function testANonTextDestinationIsCheckedAsEmpty(): void {
		$allowlist = $this->createMock(OutboundAllowlist::class);
		$allowlist->expects($this->once())->method('refusal')->with('')->willReturn('a destination is required');

		$refusals = $this->refusals('admin', admin: true, allowlist: $allowlist);

		$this->assertRefused(422, ['error' => 'url: a destination is required', 'field' => 'url'], $refusals->destinationRefused(['not', 'a', 'url']));
	}

	public function testAnAdministratorIsNeverRefusedAnOwnedWebhook(): void {
		$this->assertNull($this->refusals('admin', admin: true, stored: self::webhookOwnedBy('anna'))->ownedRefusal(1));
	}

	public function testACallerWithoutTheOwnerRightIsForbidden(): void {
		$this->assertRefused(
			403,
			['error' => 'Administrator privileges are required to manage webhooks'],
			$this->refusals('anna', right: false, stored: self::webhookOwnedBy('anna'))->ownedRefusal(1)
		);
	}

	public function testTheOwnerOfTheWebhookIsLetThrough(): void {
		$this->assertNull($this->refusals('anna', right: true, stored: self::webhookOwnedBy('anna'))->ownedRefusal(1));
	}

	public function testSomeoneElsesWebhookAnswersNotFound(): void {
		$refusals = $this->refusals('anna', right: true, stored: self::webhookOwnedBy('bert'));

		$this->assertRefused(404, ['error' => 'Webhook not found'], $refusals->ownedRefusal(1));
	}

	public function testAMissingWebhookAnswersNotFound(): void {
		$refusals = $this->refusals('anna', right: true, stored: new DoesNotExistException('gone'));

		$this->assertRefused(404, ['error' => 'Webhook not found'], $refusals->ownedRefusal(1));
		$this->assertRefused(404, ['error' => 'Webhook not found'], $refusals->webhookOrRefusal(1));
	}

	public function testAFailedLookupAnswers500(): void {
		$refusals = $this->refusals('admin', admin: true, stored: new RuntimeException('db down'));

		$this->assertRefused(500, ['error' => 'Failed to retrieve webhook'], $refusals->webhookOrRefusal(1));
	}

	public function testAStoredWebhookIsAnswered(): void {
		$webhook = self::webhookOwnedBy('anna');

		$this->assertSame($webhook, $this->refusals('admin', admin: true, stored: $webhook)->webhookOrRefusal(1));
	}
}//end class
