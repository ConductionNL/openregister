<?php

/**
 * An agent's chat finds only objects inside the views it is granted.
 *
 * Runs the real ContextRetrievalHandler with a real Agent entity and real
 * ObjectEntity rows; the search services are doubles that answer the way the
 * real ones do (vector hits with object metadata, a view-scoped searchObjects).
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Chat
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/agent-tool-governance/spec.md#requirement-an-agent-reads-only-the-views-it-is-granted
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Chat;

use OCA\OpenRegister\Contract\SearchOptions;
use OCA\OpenRegister\Mcp\Db\Agent;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Mcp\Service\Chat\ContextRetrievalHandler;
use OCA\OpenRegister\Kernel\Contracts\Value\ChatMessageRequest;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Search\Service\Vectorization\VectorEmbeddings;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class ContextRetrievalAgentViewsTest extends TestCase {

	/** @var VectorEmbeddings&MockObject */
	private VectorEmbeddings $vectors;

	/** @var ObjectService&MockObject */
	private ObjectService $objects;

	/** @var array<int, array<string, mixed>> The view-scoped searches the handler made. */
	private array $scopedCalls = [];

	protected function setUp(): void {
		$this->vectors = $this->createMock(VectorEmbeddings::class);
		$this->objects = $this->createMock(ObjectService::class);
		$this->objects->method('searchObjectsPaginated')->willReturn(['results' => []]);

		// Two object hits and one file hit, as the vector store returns them.
		$this->vectors->method('semanticSearch')->willReturn(
			[
				$this->hit(uuid: 'in-view', title: 'Open case'),
				$this->hit(uuid: 'outside', title: 'Closed case'),
				['entity_id' => '77', 'entity_type' => 'file', 'chunk_text' => 'a file', 'metadata' => ['file_id' => 77, 'file_name' => 'memo.pdf']],
			]
		);

		// The view `open-cases` holds only the object `in-view`.
		$this->objects->method('searchObjects')->willReturnCallback(
			function (array $query=[], bool $_rbac=true, bool $_multitenancy=true, SearchOptions $options=new SearchOptions()): array {
				[$ids, $views] = [$options->selection->ids, $options->views];
				$this->scopedCalls[] = ['ids' => $ids, 'views' => $views, 'required' => $options->viewScopeRequired, 'rbac' => $_rbac];
				$found = [];
				foreach (($ids ?? []) as $uuid) {
					if ($uuid === 'in-view' && in_array('open-cases', ($views ?? []), true) === true) {
						$entity = new ObjectEntity();
						$entity->setUuid('in-view');
						$found[] = $entity;
					}
				}

				return $found;
			}
		);
	}//end setUp()

	/**
	 * A vector hit for an object.
	 *
	 * @param string $uuid  The object uuid.
	 * @param string $title The object title.
	 *
	 * @return array<string, mixed>
	 */
	private function hit(string $uuid, string $title): array {
		return [
			'entity_id' => $uuid,
			'entity_type' => 'object',
			'chunk_text' => $title,
			'similarity' => 0.9,
			'metadata' => ['uuid' => $uuid, 'object_title' => $title, 'register_id' => 1, 'schema_id' => 2],
		];
	}//end hit()

	/**
	 * An agent searching semantically, with the given views.
	 *
	 * @param array|null $views The agent's views.
	 *
	 * @return Agent
	 */
	private function agent(?array $views): Agent {
		$agent = new Agent();
		$agent->setRagSearchMode('semantic');
		$agent->setRagNumSources(5);
		$agent->setViews($views);

		return $agent;
	}//end agent()

	/**
	 * The object uuids among the retrieved sources.
	 *
	 * @param array $context The handler's answer.
	 *
	 * @return string[]
	 */
	private function objectUuids(array $context): array {
		$uuids = [];
		foreach ($context['sources'] as $source) {
			if ($source['type'] === 'object') {
				$uuids[] = $source['uuid'];
			}
		}

		return $uuids;
	}//end objectUuids()

	/**
	 * Retrieve context for an agent.
	 *
	 * @param Agent $agent         The agent.
	 * @param array $selectedViews Views the user picked in the chat.
	 *
	 * @return array
	 */
	private function retrieve(Agent $agent, array $selectedViews=[]): array {
		$handler = new ContextRetrievalHandler(
			vectorService: $this->vectors,
			objectService: $this->objects,
			logger: $this->createMock(LoggerInterface::class)
		);

		$request = new ChatMessageRequest(conversationId: 0, userId: 'user', userMessage: 'case');
		$request->selectedViews = $selectedViews;

		return $handler->retrieveContext(request: $request, agent: $agent);
	}//end retrieve()

	/**
	 * Scenario: an object outside the agent's views is not found.
	 *
	 * @return void
	 */
	public function testAnObjectOutsideTheAgentsViewsIsNotFound(): void {
		$context = $this->retrieve(agent: $this->agent(views: ['open-cases']));

		$this->assertSame(['in-view'], $this->objectUuids(context: $context));
		$this->assertStringNotContainsString('Closed case', $context['text']);
	}//end testAnObjectOutsideTheAgentsViewsIsNotFound()

	/**
	 * The membership check is the view-scoped search, with RBAC on and the view as a required bound.
	 *
	 * @return void
	 */
	public function testMembershipIsAskedOfTheViewScopedSearch(): void {
		$this->retrieve(agent: $this->agent(views: ['open-cases']));

		$this->assertCount(1, $this->scopedCalls);
		$this->assertSame(['in-view', 'outside'], $this->scopedCalls[0]['ids']);
		$this->assertSame(['open-cases'], $this->scopedCalls[0]['views']);
		$this->assertTrue($this->scopedCalls[0]['required']);
		$this->assertTrue($this->scopedCalls[0]['rbac']);
	}//end testMembershipIsAskedOfTheViewScopedSearch()

	/**
	 * Files are not objects of a view, so the view limit leaves them alone.
	 *
	 * @return void
	 */
	public function testFilesAreNotLimitedByViews(): void {
		$context = $this->retrieve(agent: $this->agent(views: ['open-cases']));

		$types = array_column($context['sources'], 'type');
		$this->assertContains('file', $types);
	}//end testFilesAreNotLimitedByViews()

	/**
	 * An agent without views keeps its user's scope: no view search, both objects found.
	 *
	 * @return void
	 */
	public function testAnAgentWithoutViewsFindsWhatItsUserCanRead(): void {
		$context = $this->retrieve(agent: $this->agent(views: null));

		$this->assertSame(['in-view', 'outside'], $this->objectUuids(context: $context));
		$this->assertSame([], $this->scopedCalls);
	}//end testAnAgentWithoutViewsFindsWhatItsUserCanRead()

	/**
	 * A chat that picks a view the agent is not granted finds no objects, not all of them.
	 *
	 * @return void
	 */
	public function testPickingAViewOutsideTheGrantFindsNoObjects(): void {
		$context = $this->retrieve(agent: $this->agent(views: ['open-cases']), selectedViews: ['other-view']);

		$this->assertSame([], $this->objectUuids(context: $context));
	}//end testPickingAViewOutsideTheGrantFindsNoObjects()

	/**
	 * When the view search fails, the objects are withheld rather than served unscoped.
	 *
	 * @return void
	 */
	public function testAFailingViewSearchWithholdsTheObjects(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('searchObjectsPaginated')->willReturn(['results' => []]);
		$objects->method('searchObjects')->willThrowException(new \Exception('view not found'));
		$this->objects = $objects;

		$context = $this->retrieve(agent: $this->agent(views: ['open-cases']));

		$this->assertSame([], $this->objectUuids(context: $context));
	}//end testAFailingViewSearchWithholdsTheObjects()

	/**
	 * An object hit that names no uuid (none in its metadata, no entity id)
	 * cannot be shown to lie inside a view, so it is withheld rather than
	 * passed through unscoped like a file.
	 *
	 * @return void
	 */
	public function testAnObjectHitWithoutAUuidIsWithheld(): void {
		$vectors = $this->createMock(VectorEmbeddings::class);
		$vectors->method('semanticSearch')->willReturn(
			[
				$this->hit(uuid: 'in-view', title: 'Open case'),
				['entity_type' => 'object', 'chunk_text' => 'Nameless case', 'similarity' => 0.8, 'metadata' => '{"object_title":"Nameless case"}'],
			]
		);
		$this->vectors = $vectors;

		$context = $this->retrieve(agent: $this->agent(views: ['open-cases']));

		$this->assertSame(['in-view'], $this->objectUuids(context: $context));
		$this->assertStringNotContainsString('Nameless case', $context['text']);
		$this->assertSame(['in-view', ''], $this->scopedCalls[0]['ids']);
	}//end testAnObjectHitWithoutAUuidIsWithheld()

	/**
	 * A view search that answers a count instead of a list of objects admits
	 * no object: nothing is known to lie inside the view.
	 *
	 * @return void
	 */
	public function testAViewSearchAnsweringACountAdmitsNoObject(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('searchObjectsPaginated')->willReturn(['results' => []]);
		$objects->expects($this->once())->method('searchObjects')->willReturn(2);
		$this->objects = $objects;

		$context = $this->retrieve(agent: $this->agent(views: ['open-cases']));

		$this->assertSame([], $this->objectUuids(context: $context));
		$this->assertStringContainsString('memo.pdf', json_encode($context['sources']));
	}//end testAViewSearchAnsweringACountAdmitsNoObject()

	/**
	 * An agent without views bounds the search by the views the chat picked.
	 *
	 * @return void
	 */
	public function testAnAgentWithoutViewsUsesTheChatsViews(): void {
		$context = $this->retrieve(agent: $this->agent(views: []), selectedViews: ['open-cases']);

		$this->assertSame(['in-view'], $this->objectUuids(context: $context));
		$this->assertSame(['open-cases'], $this->scopedCalls[0]['views']);
	}//end testAnAgentWithoutViewsUsesTheChatsViews()

	/**
	 * A chat picking views the agent holds narrows the search to the views both name.
	 *
	 * @return void
	 */
	public function testPickedViewsNarrowTheAgentsViews(): void {
		$context = $this->retrieve(agent: $this->agent(views: ['open-cases', 'archive']), selectedViews: ['other-view', 'open-cases']);

		$this->assertSame(['in-view'], $this->objectUuids(context: $context));
		$this->assertSame(['open-cases'], $this->scopedCalls[0]['views']);
	}//end testPickedViewsNarrowTheAgentsViews()

	/**
	 * An agent with views and no pick in the chat searches all of the agent's views, asking once per uuid.
	 *
	 * @return void
	 */
	public function testAnUnpickedChatUsesAllAgentViewsAndAsksEachUuidOnce(): void {
		$vectors = $this->createMock(VectorEmbeddings::class);
		$vectors->method('semanticSearch')->willReturn(
			[
				$this->hit(uuid: 'in-view', title: 'Open case'),
				$this->hit(uuid: 'in-view', title: 'Open case, second chunk'),
			]
		);
		$this->vectors = $vectors;

		$this->retrieve(agent: $this->agent(views: ['open-cases', 'archive']));

		$this->assertSame(['in-view'], $this->scopedCalls[0]['ids']);
		$this->assertSame(['open-cases', 'archive'], $this->scopedCalls[0]['views']);
	}//end testAnUnpickedChatUsesAllAgentViewsAndAsksEachUuidOnce()
}//end class
