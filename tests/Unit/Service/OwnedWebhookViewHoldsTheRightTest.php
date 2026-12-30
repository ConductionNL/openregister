<?php

/**
 * Direct tests for OwnedWebhookView::holdsTheRight.
 *
 * Owning a webhook is the `webhook.own` action right, asked of the matrix for
 * the person in question; the answer is passed through as is, and a matrix
 * that cannot be read throws so the caller decides (it is not read as "no").
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author  Conduction Development Team <dev@conduction.nl>
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/changes/webhooks-for-owners/specs/webhook-payload-mapping/spec.md#requirement-a-person-with-the-right-may-own-webhook-subscriptions
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\WebhookMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ActionCheckInterface;
use OCA\OpenRegister\Service\OwnedWebhookView;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\OwnedWebhookView::class)]
#[UsesClass(\OCA\OpenRegister\Service\OwnedWebhookView::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Webhook\OwnedObjectReader::class)]
final class OwnedWebhookViewHoldsTheRightTest extends TestCase {

	/**
	 * A view whose matrix answers with the given callback.
	 *
	 * @param callable $answer Called with (user, action).
	 *
	 * @return OwnedWebhookView
	 */
	private function view(callable $answer): OwnedWebhookView {
		$auth = $this->createMock(ActionCheckInterface::class);
		$auth->method('can')->willReturnCallback(static fn (IUser $user, string $action): bool => $answer($user, $action));

		return new OwnedWebhookView(
			users: $this->createMock(IUserManager::class),
			actionAuth: $auth,
			webhooks: $this->createMock(WebhookMapperInterface::class),
			container: $this->createMock(ContainerInterface::class),
			logger: new NullLogger()
		);
	}//end view()

	/**
	 * The matrix is asked for `webhook.own`, for this very person.
	 *
	 * @return void
	 */
	public function testAsksTheMatrixForTheOwnRightOfThisPerson(): void {
		$sanne = $this->createMock(IUser::class);
		$asked = [];
		$view = $this->view(static function (IUser $user, string $action) use (&$asked): bool {
			$asked[] = [$user, $action];
			return true;
		});

		$this->assertTrue($view->holdsTheRight($sanne));
		$this->assertCount(1, $asked);
		$this->assertSame($sanne, $asked[0][0]);
		$this->assertSame('webhook.own', $asked[0][1]);
		$this->assertSame(OwnedWebhookView::RIGHT, $asked[0][1]);
	}//end testAsksTheMatrixForTheOwnRightOfThisPerson()

	/**
	 * A person the matrix refuses does not hold the right.
	 *
	 * @return void
	 */
	public function testARefusedPersonDoesNotHoldTheRight(): void {
		$this->assertFalse($this->view(static fn (): bool => false)->holdsTheRight($this->createMock(IUser::class)));
	}//end testARefusedPersonDoesNotHoldTheRight()

	/**
	 * An unreadable matrix throws through, it is not read as a refusal.
	 *
	 * @return void
	 */
	public function testAnUnreadableMatrixThrowsThrough(): void {
		$view = $this->view(static function (): bool {
			throw new RuntimeException('matrix unreadable');
		});

		$this->expectException(RuntimeException::class);
		$view->holdsTheRight($this->createMock(IUser::class));
	}//end testAnUnreadableMatrixThrowsThrough()
}//end class
