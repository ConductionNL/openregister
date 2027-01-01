<?php

/**
 * An object's notes are a leaf: registered as-is, listed and appended through the leaf path, never through a reference provider.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/leaf-reference-boundary/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration;

use OCA\OpenRegister\Event\RegisterLeafProvidersEvent;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Integration\AbstractIntegrationProvider;
use OCA\OpenRegister\Service\Integration\IntegrationProviderInvoker;
use OCA\OpenRegister\Service\Integration\IntegrationRegistry;
use OCA\OpenRegister\Service\Integration\LeafAvailability;
use OCA\OpenRegister\Service\Integration\LeafDescriptor;
use OCA\OpenRegister\Service\Integration\LeafIdentity;
use OCA\OpenRegister\Service\Integration\LeafRegistry;
use OCP\App\IAppManager;
use OCP\Collaboration\Reference\IReferenceProvider;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionClass;
use ReflectionMethod;

/**
 * An app-local notes leaf: lists and appends the notes it keeps per object, and is no reference provider.
 */
class _BoundaryNotesLeaf extends AbstractIntegrationProvider {

	/**
	 * Notes per object id.
	 *
	 * @var array<string, array<int, array<string, string>>>
	 */
	public array $store = [];

	public function getId(): string {
		return 'acme-notes';
	}//end getId()

	public function getLabel(): string {
		return 'Notes';
	}//end getLabel()

	public function getIcon(): string {
		return 'NoteText';
	}//end getIcon()

	public function getRequiredApp(): ?string {
		return 'acme';
	}//end getRequiredApp()

	public function getStorageStrategy(): string {
		return 'app-local';
	}//end getStorageStrategy()

	public function isEnabled(): bool {
		return true;
	}//end isEnabled()

	public function list(ObjectRef $ref, array $filters = []): array {
		return ($this->store[$ref->id] ?? []);
	}//end list()

	public function create(ObjectRef $ref, array $payload): array {
		$note = ['id' => (string)(count(($this->store[$ref->id] ?? [])) + 1), 'body' => (string)($payload['body'] ?? '')];
		$this->store[$ref->id][] = $note;

		return $note;
	}//end create()
}//end class

#[CoversClass(\OCA\OpenRegister\Service\Integration\LeafRegistry::class)]
#[CoversClass(\OCA\OpenRegister\Event\RegisterLeafProvidersEvent::class)]
#[CoversClass(\OCA\OpenRegister\Service\Integration\IntegrationProviderInvoker::class)]
#[UsesClass(\OCA\OpenRegister\Service\Integration\IntegrationRegistry::class)]
#[UsesClass(\OCA\OpenRegister\Service\Integration\AbstractIntegrationProvider::class)]
#[UsesClass(\OCA\OpenRegister\Service\Integration\LeafDescriptor::class)]
#[UsesClass(\OCA\OpenRegister\Service\Integration\LeafIdentity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Integration\LeafAvailability::class)]
#[UsesClass(\OCA\OpenRegister\Service\Integration\LeafRendering::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ObjectRef::class)]
class LeafReferenceBoundaryLeafTest extends TestCase {

	/**
	 * The integration registry the leaf catalogue fills.
	 */
	private IntegrationRegistry $integrations;

	/**
	 * The notes leaf, as the sibling app's listener built it.
	 */
	private _BoundaryNotesLeaf $notes;

	protected function setUp(): void {
		$this->notes = new _BoundaryNotesLeaf();
		$this->integrations = new IntegrationRegistry(new NullLogger());

		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			function (object $event): object {
				$this->assertInstanceOf(RegisterLeafProvidersEvent::class, $event);
				$event->registerLeaf(
					new LeafDescriptor(
						identity: new LeafIdentity(id: 'acme-notes', label: 'Notes', icon: 'NoteText'),
						kinds: [LeafDescriptor::KIND_DATA_PROVIDER],
						availability: new LeafAvailability(requiredApp: 'acme'),
					),
					$this->notes
				);

				return $event;
			}
		);

		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isEnabledForUser')->willReturn(true);

		$leaves = new LeafRegistry(
			eventDispatcher: $dispatcher,
			integrationRegistry: $this->integrations,
			appManager: $appManager,
			logger: new NullLogger()
		);
		$this->integrations->setLeafLoader(fn (): array => $leaves->getDescriptors());
	}//end setUp()

	/**
	 * Spec scenario: a notes leaf registered through RegisterLeafProvidersEvent is valid as-is, and is no IReferenceProvider.
	 *
	 * @spec openspec/specs/leaf-reference-boundary/spec.md#scenario-a-leaf-is-not-required-to-become-a-reference-provider
	 */
	public function testANotesLeafIsValidAsIsWithoutBeingAReferenceProvider(): void {
		$this->assertNotInstanceOf(IReferenceProvider::class, $this->notes);

		$this->assertContains('acme-notes', $this->integrations->listIds(), 'the leaf is accepted without a reference-provider side');
		$this->assertSame($this->notes, $this->integrations->get('acme-notes'));
	}//end testANotesLeafIsValidAsIsWithoutBeingAReferenceProvider()

	/**
	 * Spec scenario: an object's notes are listed and appended through the data-provider leaf, not a reference provider.
	 *
	 * @spec openspec/specs/leaf-reference-boundary/spec.md#scenario-listing-an-objects-notes-is-a-leaf
	 */
	public function testListingAndAppendingAnObjectsNotesGoesThroughTheLeaf(): void {
		$invoker = new IntegrationProviderInvoker();
		$provider = $this->integrations->get('acme-notes');
		$ref = new ObjectRef(register: 'r', schema: 's', id: 'object-1');

		$this->assertSame([], $invoker->list(provider: $provider, ref: $ref));
		$invoker->create(provider: $provider, ref: $ref, payload: ['body' => 'Gebeld met aanvrager']);

		$this->assertSame([['id' => '1', 'body' => 'Gebeld met aanvrager']], $invoker->list(provider: $provider, ref: $ref));
		$this->assertSame([], $invoker->list(provider: $provider, ref: new ObjectRef(register: 'r', schema: 's', id: 'object-2')), 'notes are per object');
	}//end testListingAndAppendingAnObjectsNotesGoesThroughTheLeaf()

	/**
	 * Spec scenario: append is never a reference. IReferenceProvider only matches, resolves and caches; the leaf create path writes.
	 *
	 * @spec openspec/specs/leaf-reference-boundary/spec.md#scenario-append-is-never-expressed-as-a-reference
	 */
	public function testAppendIsTheLeafCreatePathBecauseAReferenceProviderHasNoWrite(): void {
		$methods = array_map(
			static fn (ReflectionMethod $method): string => $method->getName(),
			(new ReflectionClass(IReferenceProvider::class))->getMethods()
		);
		sort($methods);
		$this->assertSame(['getCacheKey', 'getCachePrefix', 'matchReference', 'resolveReference'], $methods, 'a reference provider offers no write');

		$this->assertTrue(method_exists(IntegrationProviderInvoker::class, 'create'), 'the leaf path offers the write');
		(new IntegrationProviderInvoker())->create(
			provider: $this->notes,
			ref: new ObjectRef(register: 'r', schema: 's', id: 'object-1'),
			payload: ['body' => 'Aanvulling ontvangen']
		);
		$this->assertSame('Aanvulling ontvangen', $this->notes->store['object-1'][0]['body']);
	}//end testAppendIsTheLeafCreatePathBecauseAReferenceProviderHasNoWrite()
}//end class
