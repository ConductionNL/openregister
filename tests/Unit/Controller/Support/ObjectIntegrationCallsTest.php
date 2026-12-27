<?php

/**
 * Unit test for ObjectIntegrationCalls.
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
// phpcs:disable Squiz.Commenting.VariableComment.Missing -- PHPUnit fixture properties are named by their type.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ObjectIntegrationCalls;
use OCA\OpenRegister\Controller\Support\ObjectIntegrationGuard;
use OCA\OpenRegister\Controller\Support\ObjectIntegrationRoute;
use OCA\OpenRegister\Controller\Support\ObjectLinkRoute;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Integration\AbstractIntegrationProvider;
use OCA\OpenRegister\Service\Integration\DeclaresListExtraKeys;
use OCA\OpenRegister\Service\Integration\IntegrationCreateIdempotency;
use PHPUnit\Framework\TestCase;

/**
 * A provider that records the object reference each call received.
 */
class _CallsStubProvider extends AbstractIntegrationProvider {
	public array $seen = [];

	public function __construct(private mixed $listAnswer = [['id' => 'a', 'visibility' => 'public'], ['id' => 'b', 'visibility' => 'internal']]) {
	}//end __construct()

	public function getId(): string {
		return 'stub';
	}//end getId()

	public function getLabel(): string {
		return 'Stub';
	}//end getLabel()

	public function getIcon(): string {
		return 'Cube';
	}//end getIcon()

	public function getRequiredApp(): ?string {
		return null;
	}//end getRequiredApp()

	public function getStorageStrategy(): string {
		return 'magic-column';
	}//end getStorageStrategy()

	public function isEnabled(): bool {
		return true;
	}//end isEnabled()

	public function list(ObjectRef $ref, array $filters = []): array {
		$this->seen[] = ['list', $ref->id, $filters];
		return $this->listAnswer;
	}//end list()

	public function get(ObjectRef $ref, string $entityId): array {
		$this->seen[] = ['get', $ref->id, $entityId];
		return ['id' => $entityId];
	}//end get()

	public function create(ObjectRef $ref, array $payload): array {
		$this->seen[] = ['create', $ref->id, $payload];
		return ['id' => 'new'];
	}//end create()

	public function update(ObjectRef $ref, string $entityId, array $payload): array {
		$this->seen[] = ['update', $ref->id, $entityId, $payload];
		return ['id' => $entityId, 'changed' => true];
	}//end update()

	public function delete(ObjectRef $ref, string $entityId): void {
		$this->seen[] = ['delete', $ref->id, $entityId];
	}//end delete()
}//end class

/**
 * A provider whose list answer carries a declared extra key.
 */
class _CallsExtraKeysProvider extends _CallsStubProvider implements DeclaresListExtraKeys {
	public function listExtraKeys(): array {
		return ['layout'];
	}//end listExtraKeys()
}//end class

/**
 * The provider calls key on the guarded object, filter timeline rows by
 * visibility and keep a provider's declared extra keys.
 */
final class ObjectIntegrationCallsTest extends TestCase {

	private ObjectIntegrationRoute $route;

	protected function setUp(): void {
		$this->route = new ObjectIntegrationRoute(register: 'r', schema: 's', id: 'a-slug', integrationId: 'stub');
	}//end setUp()

	private function guard(): ObjectIntegrationGuard {
		$object = new ObjectEntity();
		$object->setUuid('o-uuid');
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('getObject')->willReturn($object);
		$objects->method('getCurrentSchemaEntity')->willReturn(new Schema());

		$guard = new ObjectIntegrationGuard(
			objectService: $objects,
			schemaMapper: $this->createMock(SchemaMapperInterface::class),
			permissions: $this->createMock(ObjectAccessInterface::class)
		);
		$guard->access(new ObjectLinkRoute(register: 'r', schema: 's', id: 'a-slug'));
		return $guard;
	}//end guard()

	private function calls(?ObjectTimelineInterface $visibility = null): ObjectIntegrationCalls {
		if ($visibility === null) {
			$visibility = $this->createMock(ObjectTimelineInterface::class);
			$visibility->method('isTimelineIntegration')->willReturn(false);
		}

		return new ObjectIntegrationCalls(guard: $this->guard(), visibility: $visibility, idempotency: new IntegrationCreateIdempotency());
	}//end calls()

	public function testEmptyListingIsTheEmptyEnvelope(): void {
		$answer = $this->calls()->emptyListing();

		$this->assertSame([], $answer['items']);
		$this->assertSame(0, $answer['total']);
		$this->assertNull($answer['nextCursor']);
	}//end testEmptyListingIsTheEmptyEnvelope()

	public function testListWrapsTheRowsAndAsksAboutTheGuardedUuid(): void {
		$provider = new _CallsStubProvider();

		$answer = $this->calls()->list($provider, $this->route, ['q' => 'x'], null);

		$this->assertSame(2, $answer['total']);
		$this->assertSame(['list', 'o-uuid', ['q' => 'x']], $provider->seen[0]);
	}//end testListWrapsTheRowsAndAsksAboutTheGuardedUuid()

	public function testListFiltersTimelineRowsByTheEffectiveVisibility(): void {
		$visibility = $this->createMock(ObjectTimelineInterface::class);
		$visibility->method('isTimelineIntegration')->willReturn(true);
		$visibility->expects($this->once())->method('effectiveFilter')
			->with($this->isInstanceOf(ObjectEntity::class), 'public')->willReturn('public');
		$visibility->method('filterRows')->willReturnCallback(
			fn (array $rows, ?string $filter): array => array_values(array_filter($rows, fn (array $row): bool => $row['visibility'] === $filter))
		);

		$answer = $this->calls($visibility)->list(new _CallsStubProvider(), $this->route, [], 'public');

		$this->assertSame(1, $answer['total']);
		$this->assertSame('a', $answer['items'][0]['id']);
	}//end testListFiltersTimelineRowsByTheEffectiveVisibility()

	public function testListTreatsANonStringVisibilityAsNotRequested(): void {
		$visibility = $this->createMock(ObjectTimelineInterface::class);
		$visibility->method('isTimelineIntegration')->willReturn(true);
		$visibility->expects($this->once())->method('effectiveFilter')
			->with($this->anything(), null)->willReturn(null);
		$visibility->method('filterRows')->willReturnArgument(0);

		$answer = $this->calls($visibility)->list(new _CallsStubProvider(), $this->route, [], ['public']);

		$this->assertSame(2, $answer['total']);
	}//end testListTreatsANonStringVisibilityAsNotRequested()

	public function testListKeepsTheDeclaredExtraKeys(): void {
		$provider = new _CallsExtraKeysProvider(['items' => [['id' => 'a']], 'total' => 1, 'nextCursor' => null, 'layout' => 'grid', 'other' => 'dropped']);

		$answer = $this->calls()->list($provider, $this->route, [], null);

		$this->assertSame('grid', $answer['layout']);
		$this->assertArrayNotHasKey('other', $answer);
	}//end testListKeepsTheDeclaredExtraKeys()

	public function testGetUpdateAndDeleteKeyOnTheGuardedUuid(): void {
		$provider = new _CallsStubProvider();
		$calls = $this->calls();

		$this->assertSame(['id' => 'e1'], $calls->get($provider, $this->route, 'e1'));
		$this->assertSame(['id' => 'e1', 'changed' => true], $calls->update($provider, $this->route, 'e1', ['title' => 't']));
		$calls->delete($provider, $this->route, 'e1');

		$this->assertSame(
			[['get', 'o-uuid', 'e1'], ['update', 'o-uuid', 'e1', ['title' => 't']], ['delete', 'o-uuid', 'e1']],
			$provider->seen
		);
	}//end testGetUpdateAndDeleteKeyOnTheGuardedUuid()

	public function testCreateWithoutAKeyCreatesAndIsNotReplayed(): void {
		$provider = new _CallsStubProvider();

		$result = $this->calls()->create($provider, $this->route, ['title' => 't'], '');

		$this->assertSame(['answer' => ['id' => 'new'], 'replayed' => false], $result);
		$this->assertSame(['create', 'o-uuid', ['title' => 't']], $provider->seen[0]);
	}//end testCreateWithoutAKeyCreatesAndIsNotReplayed()
}//end class
