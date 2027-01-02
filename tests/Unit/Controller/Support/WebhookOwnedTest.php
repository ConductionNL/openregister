<?php

/**
 * Unit test for WebhookOwned.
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

use OCA\OpenRegister\Controller\Support\TasksPlatform;
use OCA\OpenRegister\Controller\Support\WebhookAccess;
use OCA\OpenRegister\Controller\Support\WebhookOwned;
use OCA\OpenRegister\Controller\Support\WebhookOwnership;
use OCA\OpenRegister\Controller\Support\WebhooksControllerServices;
use OCA\OpenRegister\Controller\Support\WebhooksMappers;
use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Db\WebhookLogMapperInterface;
use OCA\OpenRegister\Db\WebhookMapperInterface;
use OCA\OpenRegister\Service\OwnedWebhookView;
use OCA\OpenRegister\Service\Webhook\OwnedWebhookValidator;
use OCA\OpenRegister\Service\WebhookService;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Webhooks a holder of the owner right keeps for themselves: listing, creating and updating them.
 */
#[CoversClass(WebhookOwned::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\TasksPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\WebhookAccess::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\WebhookOwnership::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\WebhooksControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\WebhooksMappers::class)]
#[UsesClass(\OCA\OpenRegister\Db\Webhook::class)]
final class WebhookOwnedTest extends TestCase {

	/**
	 * The webhook mapper.
	 *
	 * @var WebhookMapperInterface&MockObject
	 */
	private WebhookMapperInterface&MockObject $mapper;

	/**
	 * The owned-webhook validator; it scopes the filters to the owner.
	 *
	 * @var OwnedWebhookValidator&MockObject
	 */
	private OwnedWebhookValidator&MockObject $validator;

	/**
	 * What the validator was asked to check.
	 *
	 * @var array<int, array{data: array<string, mixed>, owner: string, creating: bool}>
	 */
	private array $checked = [];

	/**
	 * The refusal the validator answers, or null to pass.
	 *
	 * @var array{field: string, message: string}|null
	 */
	private ?array $refusal = null;

	protected function setUp(): void {
		$this->mapper    = $this->createMock(WebhookMapperInterface::class);
		$this->validator = $this->createMock(OwnedWebhookValidator::class);
		$this->validator->method('checkCreate')->willReturnCallback(
			fn (array $data, string $owner): array => $this->check(data: $data, owner: $owner, creating: true)
		);
		$this->validator->method('checkUpdate')->willReturnCallback(
			fn (array $data, string $owner): array => $this->check(data: $data, owner: $owner, creating: false)
		);
	}//end setUp()

	/**
	 * The validator's answer: record what it was asked, scope the filters to the owner, refuse when set.
	 *
	 * @param array  $data     The webhook data checked.
	 * @param string $owner    The owner it is checked for.
	 * @param bool   $creating Whether this is a create rather than an update.
	 *
	 * @return array{refusal: array{field: string, message: string}|null, data: array}
	 */
	private function check(array $data, string $owner, bool $creating): array {
		$this->checked[] = ['data' => $data, 'owner' => $owner, 'creating' => $creating];
		if (isset($data['filters']) === true && is_array($data['filters']) === true) {
			$data['filters']['_owner_scope'] = $owner;
		}

		return ['refusal' => $this->refusal, 'data' => $data];
	}//end check()

	/**
	 * The owned-webhook helper for a caller.
	 *
	 * @param string|null $uid          The signed-in user.
	 * @param bool        $admin        Whether they are an administrator.
	 * @param bool        $hasOwnership Whether the ownership services are wired.
	 *
	 * @return WebhookOwned
	 */
	private function owned(?string $uid, bool $admin=false, bool $hasOwnership=true): WebhookOwned {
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
		if ($hasOwnership === true) {
			$ownership = new WebhookOwnership($this->createMock(OwnedWebhookView::class), $this->validator);
		}

		$mappers  = new WebhooksMappers(
			$this->mapper,
			$this->createMock(WebhookLogMapperInterface::class),
			$this->createMock(WebhookService::class),
			$this->createMock(LoggerInterface::class)
		);
		$services = new WebhooksControllerServices($mappers, new TasksPlatform($session, $groups), null, $ownership);

		return new WebhookOwned(new WebhookAccess($services), $services);
	}//end owned()

	private static function webhook(int $id, string $owner, array $filters=[]): Webhook {
		$webhook = new Webhook();
		$webhook->setId($id);
		$webhook->setName('hook-'.$id);
		$webhook->setOwner($owner);
		$webhook->setEventsArray(['ObjectCreatedEvent']);
		$webhook->setFiltersArray($filters);
		$webhook->setConfigurationArray([]);
		return $webhook;
	}//end webhook()

	public function testTheOwnedPageListsOnlyTheCallersWebhooksPaged(): void {
		$this->mapper->expects($this->once())->method('findOwnedBy')->with('anna')->willReturn(
			[self::webhook(1, 'anna'), self::webhook(2, 'anna'), self::webhook(3, 'anna')]
		);

		$page = $this->owned('anna')->ownedPage(['_limit' => '1', '_page' => '2']);

		$this->assertSame(3, $page['total']);
		$this->assertCount(1, $page['results']);
		$this->assertSame(2, $page['results'][0]['id']);
	}

	public function testWithoutPagingTheWholeOwnedListIsAnswered(): void {
		$this->mapper->method('findOwnedBy')->willReturn([self::webhook(1, 'anna'), self::webhook(2, 'anna')]);

		$page = $this->owned('anna')->ownedPage([]);

		$this->assertSame(2, $page['total']);
		$this->assertSame([1, 2], array_column($page['results'], 'id'));
	}

	public function testACreatedWebhookIsOwnedByTheCallerWhateverTheBodySays(): void {
		$created = self::webhook(7, 'anna');
		$this->mapper->expects($this->once())->method('createOwnedFromArray')
			->with(['name' => 'Mijn hook', 'filters' => ['_owner_scope' => 'anna']], 'anna')
			->willReturn($created);

		$response = $this->owned('anna')->createOwned(['name' => 'Mijn hook', 'owner' => 'bert', 'filters' => []]);

		$this->assertSame(201, $response->getStatus());
		$this->assertSame($created, $response->getData());
		$this->assertSame('anna', $this->checked[0]['owner']);
		$this->assertTrue($this->checked[0]['creating']);
		$this->assertArrayNotHasKey('owner', $this->checked[0]['data'], 'the posted owner never reaches the check');
	}

	public function testACreateTheValidatorRefusesIsA422AndStoresNothing(): void {
		$this->refusal = ['field' => 'events', 'message' => 'Only object events may be subscribed to'];
		$this->mapper->expects($this->never())->method('createOwnedFromArray');

		$response = $this->owned('anna')->createOwned(['name' => 'Mijn hook', 'events' => ['UserLoggedInEvent']]);

		$this->assertSame(422, $response->getStatus());
		$this->assertSame(['error' => 'Only object events may be subscribed to', 'field' => 'events'], $response->getData());
	}

	public function testCreatingWithoutASignedInUserOrOwnershipIsForbidden(): void {
		$this->mapper->expects($this->never())->method('createOwnedFromArray');

		$this->assertSame(403, $this->owned(null)->createOwned(['name' => 'x'])->getStatus());
		$this->assertSame(403, $this->owned('anna', hasOwnership: false)->createOwned(['name' => 'x'])->getStatus());
	}

	public function testANonAdminCannotChangeTheOwnerOrOrganisationOfAnUnownedWebhook(): void {
		$this->mapper->method('find')->willReturn(self::webhook(5, ''));

		$data = $this->owned('anna')->ownedUpdate(5, ['name' => 'nieuw', 'owner' => 'anna', 'organisation' => 'org-2']);

		$this->assertSame(['name' => 'nieuw'], $data);
		$this->assertSame([], $this->checked, 'a webhook without an owner is not checked as an owned one');
	}

	public function testAnAdminKeepsTheOrganisationButNeverTheOwner(): void {
		$data = $this->owned('admin', admin: true, hasOwnership: false)->ownedUpdate(5, ['organisation' => 'org-2', 'owner' => 'bert']);

		$this->assertSame(['organisation' => 'org-2'], $data);
	}

	public function testAnOwnedWebhooksUpdateIsCheckedAsItsOwnerAndGetsTheCheckedFilters(): void {
		$this->mapper->method('find')->willReturn(self::webhook(5, ' anna ', ['status' => 'open']));

		$data = $this->owned('anna')->ownedUpdate(5, ['name' => 'nieuw']);

		$this->assertSame(['name' => 'nieuw', 'filters' => ['status' => 'open', '_owner_scope' => 'anna']], $data);
		$this->assertSame('anna', $this->checked[0]['owner']);
		$this->assertFalse($this->checked[0]['creating']);
		$this->assertSame(['ObjectCreatedEvent'], $this->checked[0]['data']['events'], 'the stored events are checked when the body names none');
	}

	public function testAnOwnedUpdateTheValidatorRefusesIsA422(): void {
		$this->refusal = ['field' => 'configuration', 'message' => 'A custom header is not allowed'];
		$this->mapper->method('find')->willReturn(self::webhook(5, 'anna'));

		$response = $this->owned('anna')->ownedUpdate(5, ['configuration' => ['headers' => ['X-Secret' => '1']]]);

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(422, $response->getStatus());
		$this->assertSame(['headers' => ['X-Secret' => '1']], $this->checked[0]['data']['configuration'], 'the posted configuration is what is checked');
	}
}//end class
