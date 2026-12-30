<?php

/**
 * IntegrationProviderCallsTest — what the per-object integrations API asks of a provider.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\IntegrationEntityCall;
use OCA\OpenRegister\Controller\Support\IntegrationProviderCalls;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Integration\DeclaresListExtraKeys;
use OCA\OpenRegister\Service\Integration\IntegrationCreateIdempotency;
use OCA\OpenRegister\Service\Integration\IntegrationCreateRequest;
use OCA\OpenRegister\Service\Integration\RefIntegrationProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The calls answer the canonical envelope and run a create once per key.
 */
final class IntegrationProviderCallsTest extends TestCase {

	/**
	 * The timeline filter.
	 *
	 * @var ObjectTimelineInterface&MockObject
	 */
	private ObjectTimelineInterface $visibility;

	/**
	 * Build the timeline mock.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->visibility = $this->createMock(ObjectTimelineInterface::class);
	}//end setUp()

	/**
	 * The calls under test, with the default idempotency (no store, every create runs).
	 *
	 * @return IntegrationProviderCalls The calls.
	 */
	private function calls(): IntegrationProviderCalls {
		return new IntegrationProviderCalls(visibility: $this->visibility, idempotency: new IntegrationCreateIdempotency());
	}//end calls()

	/**
	 * A provider that lists the given rows and creates the given answer.
	 *
	 * @param array<int,mixed> $rows The rows it lists.
	 *
	 * @return RefIntegrationProvider&MockObject The provider.
	 */
	private function provider(array $rows): RefIntegrationProvider {
		$provider = $this->createMock(RefIntegrationProvider::class);
		$provider->method('list')->willReturn($rows);
		$provider->method('get')->willReturn(['id' => 'e1']);
		$provider->method('create')->willReturn(['id' => 'new']);
		$provider->method('update')->willReturn(['id' => 'e1', 'changed' => true]);

		return $provider;
	}//end provider()

	/**
	 * A reference to some object.
	 *
	 * @return ObjectRef The reference.
	 */
	private function ref(): ObjectRef {
		return new ObjectRef(register: 'r', schema: 's', id: 'u');
	}//end ref()

	/**
	 * The empty list is the canonical envelope with no items.
	 *
	 * @return void
	 */
	public function testEmptyListIsTheEnvelopeWithNoItems(): void {
		$empty = $this->calls()->emptyList();

		$this->assertSame([], $empty['items']);
		$this->assertSame(0, $empty['total']);
		$this->assertNull($empty['nextCursor']);
	}//end testEmptyListIsTheEnvelopeWithNoItems()

	/**
	 * A leaf that is not a timeline leaf is listed unfiltered.
	 *
	 * @return void
	 */
	public function testAPlainLeafIsListedUnfiltered(): void {
		$this->visibility->method('isTimelineIntegration')->willReturn(false);
		$this->visibility->expects($this->never())->method('filterRows');

		$answer = $this->calls()->list(
			provider: $this->provider([['id' => 'a'], ['id' => 'b']]),
			call: ['ref' => $this->ref(), 'integrationId' => 'files', 'filters' => [], 'object' => null, 'requested' => null]
		);

		$this->assertCount(2, $answer['items']);
		$this->assertSame(2, $answer['total']);
	}//end testAPlainLeafIsListedUnfiltered()

	/**
	 * A provider that declares extra keys gets exactly those passed through next to the envelope.
	 *
	 * @return void
	 */
	public function testDeclaredExtraKeysArePassedThrough(): void {
		$this->visibility->method('isTimelineIntegration')->willReturn(false);
		$provider = $this->createMockForIntersectionOfInterfaces([RefIntegrationProvider::class, DeclaresListExtraKeys::class]);
		$provider->method('list')->willReturn(['items' => [['id' => 'a']], 'total' => 1, 'unread' => 3, 'debug' => 'x']);
		$provider->method('listExtraKeys')->willReturn(['unread']);

		$answer = $this->calls()->list(
			provider: $provider,
			call: ['ref' => $this->ref(), 'integrationId' => 'mail', 'filters' => [], 'object' => null, 'requested' => null]
		);

		$this->assertSame(3, $answer['unread']);
		$this->assertArrayNotHasKey('debug', $answer);
		$this->assertSame(1, $answer['total']);
	}//end testDeclaredExtraKeysArePassedThrough()

	/**
	 * A provider that declares no extra keys answers the bare envelope.
	 *
	 * @return void
	 */
	public function testUndeclaredKeysAreDropped(): void {
		$this->visibility->method('isTimelineIntegration')->willReturn(false);

		$answer = $this->calls()->list(
			provider: $this->provider(['items' => [['id' => 'a']], 'total' => 1, 'unread' => 3]),
			call: ['ref' => $this->ref(), 'integrationId' => 'mail', 'filters' => [], 'object' => null, 'requested' => null]
		);

		$this->assertArrayNotHasKey('unread', $answer);
		$this->assertSame(1, $answer['total']);
	}//end testUndeclaredKeysAreDropped()

	/**
	 * A timeline leaf is filtered with the caller's effective filter, not the requested one.
	 *
	 * @return void
	 */
	public function testATimelineLeafIsFilteredWithTheEffectiveFilter(): void {
		$this->visibility->method('isTimelineIntegration')->willReturn(true);
		$this->visibility->expects($this->once())->method('effectiveFilter')->with(null, 'internal')->willReturn('public');
		$this->visibility->expects($this->once())->method('filterRows')->with([['id' => 'a'], ['id' => 'b']], 'public')->willReturn([['id' => 'a']]);

		$answer = $this->calls()->list(
			provider: $this->provider([['id' => 'a'], ['id' => 'b']]),
			call: ['ref' => $this->ref(), 'integrationId' => 'notes', 'filters' => [], 'object' => null, 'requested' => 'internal']
		);

		$this->assertSame([['id' => 'a']], $answer['items']);
	}//end testATimelineLeafIsFilteredWithTheEffectiveFilter()

	/**
	 * Get and update return what the provider answers; delete returns nothing.
	 *
	 * @return void
	 */
	public function testGetUpdateAndDeleteGoToTheProvider(): void {
		$provider = $this->provider([]);
		$provider->expects($this->once())->method('delete');
		$calls = $this->calls();

		$this->assertSame(['id' => 'e1'], $calls->get(provider: $provider, call: new IntegrationEntityCall(ref: $this->ref(), entityId: 'e1')));
		$this->assertSame(['id' => 'e1', 'changed' => true], $calls->update(provider: $provider, call: (new IntegrationEntityCall(ref: $this->ref(), entityId: 'e1'))->withPayload(payload: ['x' => 1])));
		$calls->delete(provider: $provider, call: new IntegrationEntityCall(ref: $this->ref(), entityId: 'e1'));
	}//end testGetUpdateAndDeleteGoToTheProvider()

	/**
	 * A create without a key runs the provider and reports it was not replayed.
	 *
	 * @return void
	 */
	public function testACreateRunsTheProvider(): void {
		$result = $this->calls()->create(
			provider: $this->provider([]),
			request: new IntegrationCreateRequest(key: '', integrationId: 'notes', object: $this->ref(), payload: ['title' => 't'])
		);

		$this->assertSame(['id' => 'new'], $result['answer']);
		$this->assertFalse($result['replayed']);
	}//end testACreateRunsTheProvider()

	/**
	 * The factories build the calls the controller hands back: the entity call and the create request.
	 *
	 * @return void
	 */
	public function testTheFactoriesBuildTheCalls(): void {
		$calls  = $this->calls();
		$entity = $calls->entity(ref: $this->ref(), entityId: 'e1');
		$this->assertSame('u', $entity->ref->id);
		$this->assertSame('e1', $entity->entityId);
		$this->assertSame([], $entity->payload());

		$request = $calls->createRequest(ref: $this->ref(), call: ['integrationId' => 'notes', 'payload' => ['title' => 't'], 'key' => 'k1']);
		$this->assertSame('k1', $request->key);
		$this->assertSame('notes', $request->integrationId);
		$this->assertSame('u', $request->object->id);
		$this->assertSame(['title' => 't'], $request->payload);
	}//end testTheFactoriesBuildTheCalls()

	/**
	 * A create hands the provider the object and the payload of its call, and a list the object and the filters.
	 *
	 * @return void
	 */
	public function testTheCallReachesTheProviderWithItsObjectPayloadAndFilters(): void {
		$ref      = new ObjectRef(register: 'r2', schema: 's2', id: 'u2');
		$provider = $this->createMock(RefIntegrationProvider::class);
		$provider->expects($this->once())->method('create')->with($ref, ['title' => 't'])->willReturn(['id' => 'new']);
		$provider->expects($this->once())->method('list')->with($ref, ['_limit' => 5])->willReturn([]);

		$created = $this->calls()->create(
			provider: $provider,
			request: new IntegrationCreateRequest(key: '', integrationId: 'notes', object: $ref, payload: ['title' => 't'])
		);
		$listed  = $this->calls()->list(
			provider: $provider,
			call: ['ref' => $ref, 'integrationId' => 'files', 'filters' => ['_limit' => 5], 'object' => null, 'requested' => null]
		);

		$this->assertSame(['id' => 'new'], $created['answer']);
		$this->assertSame(0, $listed['total']);
	}//end testTheCallReachesTheProviderWithItsObjectPayloadAndFilters()
}//end class
