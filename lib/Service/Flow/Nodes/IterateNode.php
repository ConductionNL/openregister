<?php

/**
 * Repeats a chain of steps until a source stops producing.
 *
 * The engine could already loop — it is a Petri net, so an edge drawn backwards
 * is a cycle — but that is an execution capability, not an authoring one. A
 * back-edge looks identical to a forward edge, so the most important fact about
 * a graph (that a region repeats) is carried by edge DIRECTION, which is exactly
 * what someone scanning a diagram does not reliably read. Loop membership was
 * inferred by tracing rather than declared, the bound was a whole-run ceiling
 * shared between every loop, and non-convergence was only diagnosed after the
 * side effects had happened.
 *
 * Here the loop OWNS its body. Membership is data, so a builder can draw the
 * region as a container; the bound belongs to the loop that overran, so the
 * error can name it; and each body step runs with its iteration index in scope.
 *
 * Termination is deliberately one rule: the loop stops when `source` returns no
 * items. Pagination falls out of that without a second concept — a page past the
 * end is empty. `context['iteration']` carries the index so the source can ask
 * for the right page.
 *
 * With `paging: cursor` the source reads ONE page per pass from a cursor and
 * says where the next page starts ({@see FlowPageCursor}); the loop then ends
 * when the source says a page was the last, so it spends no request on an
 * empty page past the end. Every pass is recorded as a sub-step of this step,
 * with what the source and the body recorded during it as its children.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-iteration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowPageCursor;
use OCA\OpenRegister\Service\Flow\FlowStepDispatcher;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigForm;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigKeys;
use OCA\OpenRegister\Service\Flow\IFlowNodeTaxonomy;
use Psr\Container\ContainerInterface;
use RuntimeException;
use UnexpectedValueException;

/**
 * A declared loop region: a source, a body, and a bound.
 */
class IterateNode extends LogicNodeBase implements IFlowNode, IterateNodeInterface, IFlowNodeConfigKeys, IFlowNodeConfigForm, IFlowNodeTaxonomy {

	/**
	 * Default ceiling when a flow declares none.
	 *
	 * @var integer
	 */
	public const DEFAULT_MAX_ITERATIONS = 100;

	/**
	 * Overrun ends the run as failed.
	 *
	 * @var string
	 */
	public const ON_LIMIT_FAIL = 'fail';

	/**
	 * Overrun ends the loop and carries on with what was gathered.
	 *
	 * @var string
	 */
	public const ON_LIMIT_STOP = 'stop';

	/**
	 * Each pass asks the source for the page at its iteration index (the default).
	 *
	 * @var string
	 */
	public const PAGING_INDEX = 'index';

	/**
	 * Each pass asks the source for the page at the cursor the previous page named.
	 *
	 * @var string
	 */
	public const PAGING_CURSOR = 'cursor';

	/**
	 * Constructor.
	 *
	 * The dispatcher is resolved from the container at execute time rather than
	 * injected: this node is registered IN the node registry, and the dispatcher
	 * reads from that same registry, so constructor injection would close a
	 * cycle while the registry is still being populated.
	 *
	 * @param FlowNodePresentation $presentation Translations and the palette icon.
	 * @param ContainerInterface   $container    Resolves the step dispatcher lazily.
	 */
	public function __construct(
		FlowNodePresentation $presentation,
		private readonly ContainerInterface $container,
	) {
		parent::__construct(l10n: $presentation->l10n, urls: $presentation->urls);
	}//end __construct()

	/**
	 * The step type.
	 *
	 * @return string The id.
	 *
	 * @spec openspec/specs/flow-iteration/spec.md
	 */
	#[\Override]
	public function getId(): string {
		return 'openregister.iterate';
	}//end getId()

	/**
	 * Palette name.
	 *
	 * @return string The display name.
	 *
	 * @spec openspec/specs/flow-iteration/spec.md
	 */
	#[\Override]
	public function getDisplayName(): string {
		return $this->l10n->t('Repeat until done');
	}//end getDisplayName()

	/**
	 * Palette description.
	 *
	 * @return string The description.
	 *
	 * @spec openspec/specs/flow-iteration/spec.md
	 */
	#[\Override]
	public function getDescription(): string {
		return $this->l10n->t('Run a chain of steps once per batch, until the source runs out.');
	}//end getDescription()

	/**
	 * Palette icon.
	 *
	 * @return string The icon URL.
	 *
	 * @spec openspec/specs/flow-iteration/spec.md
	 */
	#[\Override]
	public function getIcon(): string {
		return $this->urls->imagePath('core', 'actions/history.svg');
	}//end getIcon()

	/**
	 * The config vocabulary of an iterate step.
	 *
	 * @return array<int, string> The accepted config keys.
	 *
	 * @spec openspec/specs/flow-iteration/spec.md
	 */
	#[\Override]
	public function configKeys(): array {
		return ['source', 'body', 'maxIterations', 'onLimit', 'paging'];
	}//end configKeys()

	/**
	 * The bounds of the repeat; its source and body stay in the JSON pane.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-node-type-declares-its-own-form-and-its-own-run-log-actions
	 */
	#[\Override]
	public function configForm(): array {
		// `source` (a step that produces each batch) and `body` (the chain of
		// steps to repeat) are nested step declarations; they stay in the JSON
		// pane. The form covers the two bounds that keep the loop finite.
		return [
			[
				'key' => 'maxIterations',
				'label' => $this->l10n->t('At most this many passes'),
				'type' => 'number',
				'help' => $this->l10n->t(
					'A loop that never runs dry repeats its side effects until something stops it; this is that '
						. 'something. Defaults to 100. The batch source and the steps to repeat are edited in the JSON pane.'
				),
			],
			[
				'key' => 'onLimit',
				'label' => $this->l10n->t('When the limit is reached'),
				'type' => 'text',
				'help' => $this->l10n->t('"fail" (the default) ends the run as failed; "stop" ends the loop and carries on with what it collected.'),
			],
			[
				'key' => 'paging',
				'label' => $this->l10n->t('How the source pages'),
				'type' => 'text',
				'help' => $this->l10n->t(
					'"index" (the default) tells the source which pass it is on and stops at an empty batch; '
						. '"cursor" has the source read one page per pass and name where the next page starts, '
						. 'and stops after the page the source calls the last.'
				),
			],
		];
	}//end configForm()

	/**
	 * Refuse a loop that cannot converge or has nothing to repeat.
	 *
	 * Validated at SAVE time on purpose. A loop that cannot terminate is the one
	 * authoring mistake whose cost is paid in side effects — by the time a
	 * transition ceiling notices, the body has already written whatever it
	 * writes, however many times it managed.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the loop is unusable.
	 *
	 * @spec openspec/specs/flow-iteration/spec.md
	 */
	#[\Override]
	public function validateConfig(array $config): void {
		$this->assertSource(source: ($config['source'] ?? null));
		$this->assertBody(body: ($config['body'] ?? null));
		$this->assertBounds(config: $config);

	}//end validateConfig()

	/**
	 * What the SOURCE runs against on one pass.
	 *
	 * Two things had to be true for a paging source to work, and neither was:
	 *
	 * ONE ITEM, ALWAYS. A per-item source does its work once per item, so a
	 * pass seeded with zero items does nothing and returns nothing — which the
	 * loop reads as "the source ran out" and stops. Measured: a paging
	 * source-call fetched one page and terminated, so `iterate` could express a
	 * loop that never looped, while reporting success.
	 *
	 * THE ITERATION ON THE ITEM. This class documents `context['iteration']` as
	 * how a source asks for the right page, but a step's templates render
	 * against the ITEM, not the context — so `{{ iteration.index }}` in an
	 * endpoint resolved to nothing and every pass fetched page one. Measured
	 * against a real paging API: identical ids every pass, the source never ran
	 * out, and the loop hit its ceiling and failed with "the source never runs
	 * out" — blaming the API for what the engine had not told it.
	 *
	 * Later passes deliberately do NOT carry the previous pass's output: the
	 * source is paging, not re-filtering what it just produced.
	 *
	 * @param array<int, mixed>    $upstream  The items that entered the loop.
	 * @param array<string, mixed> $iteration The `{index, first}` descriptor; `index` is the pass number.
	 *
	 * @return array<int, mixed> The items the source runs against.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowItems::item is the item
	 * constructor every node in the engine uses. Injecting a factory here would
	 * give the engine two ways to build an item and no way to tell which one a
	 * node used.
	 *
	 * @spec openspec/specs/flow-iteration/spec.md
	 */
	private function seedFor(array $upstream, array $iteration): array {
		if ($iteration['index'] > 0 || $upstream === []) {
			return [FlowItems::item(json: ['iteration' => $iteration])];
		}

		// First pass: whatever entered the loop, each item told which pass it is
		// on, so a source can page from the caller's own data.
		return array_map(
			static function (array $item) use ($iteration): array {
				$item['json'] = array_merge((array)($item['json'] ?? []), ['iteration' => $iteration]);

				return $item;
			},
			$upstream
		);

	}//end seedFor()

	/**
	 * A loop needs something that produces batches.
	 *
	 * @param mixed $source The declared source step.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the source is missing or typeless.
	 *
	 * @spec openspec/specs/flow-iteration/spec.md
	 */
	private function assertSource($source): void {
		if (is_array($source) === false || trim((string)($source['type'] ?? '')) === '') {
			throw new UnexpectedValueException(
				$this->l10n->t('A repeat step needs a source that produces each batch.')
			);
		}

	}//end assertSource()

	/**
	 * A loop needs something to repeat, and every step in it needs a type.
	 *
	 * @param mixed $body The declared body chain.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the body is empty or malformed.
	 *
	 * @spec openspec/specs/flow-iteration/spec.md
	 */
	private function assertBody($body): void {
		if (is_array($body) === false || $body === []) {
			throw new UnexpectedValueException(
				$this->l10n->t('A repeat step needs at least one step to repeat.')
			);
		}

		foreach ($body as $index => $step) {
			if (is_array($step) === false || trim((string)($step['type'] ?? '')) === '') {
				throw new UnexpectedValueException(
					$this->l10n->t('Step %s inside the repeat has no type.', [(string)$index])
				);
			}
		}

	}//end assertBody()

	/**
	 * The limit must be positive, and the overrun behaviour must be one we have.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the bound is unusable.
	 *
	 * @spec openspec/specs/flow-iteration/spec.md
	 */
	private function assertBounds(array $config): void {
		$max = ($config['maxIterations'] ?? self::DEFAULT_MAX_ITERATIONS);
		if (is_numeric($max) === false || (int)$max < 1) {
			throw new UnexpectedValueException(
				$this->l10n->t('A repeat step needs a positive iteration limit.')
			);
		}

		$onLimit = (string)($config['onLimit'] ?? self::ON_LIMIT_FAIL);
		if (in_array($onLimit, [self::ON_LIMIT_FAIL, self::ON_LIMIT_STOP], true) === false) {
			throw new UnexpectedValueException(
				$this->l10n->t('A repeat step must either fail or stop when it hits its limit.')
			);
		}

		$paging = (string)($config['paging'] ?? self::PAGING_INDEX);
		if (in_array($paging, [self::PAGING_INDEX, self::PAGING_CURSOR], true) === false) {
			throw new UnexpectedValueException(
				$this->l10n->t('A repeat step pages by "index" or by "cursor".')
			);
		}

	}//end assertBounds()

	/**
	 * Run the body once per batch, until the source runs dry.
	 *
	 * Items produced by each pass are ACCUMULATED and returned together, so the
	 * step downstream of a paginating loop sees every record rather than only
	 * the final page. That is what an author expects from "repeat until done",
	 * and getting it wrong would silently discard all but the last batch.
	 *
	 * @param FlowNodeCall $call The input items, the step configuration and the run context.
	 *
	 * @return array Every item produced across all iterations.
	 *
	 * @throws RuntimeException When the loop overruns its declared limit.
	 *
	 * @spec openspec/specs/flow-iteration/spec.md
	 */
	public function execute(FlowNodeCall $call): array {
		$items = $call->items;
		$config = $call->config;
		$context = $call->context;
		return $this->repeat(step: new NodeInvocation(items: $items, config: $config, context: $context));
	}//end execute()

	/**
	 * Run the body once per batch, until the source runs dry; see {@see self::execute()}.
	 *
	 * @param NodeInvocation $step The input items, the step configuration and the run metadata.
	 *
	 * @return array Every item produced across all iterations.
	 *
	 * @throws RuntimeException When the loop overruns its declared limit.
	 *
	 * @spec openspec/specs/flow-iteration/spec.md
	 */
	private function repeat(NodeInvocation $step): array {
		$run = new IterationRun(step: $step, dispatcher: $this->container->get(FlowStepDispatcher::class));
		$max = (int)($step->config['maxIterations'] ?? self::DEFAULT_MAX_ITERATIONS);

		$byCursor = ((string)($step->config['paging'] ?? self::PAGING_INDEX) === self::PAGING_CURSOR);

		$gathered = [];
		$next = null;
		for ($index = 0; $index < $max; $index++) {
			$cursor = null;
			if ($byCursor === true) {
				$cursor = new FlowPageCursor(current: $next);
			}

			$batch = $this->pass(run: $run, index: $index, cursor: $cursor);
			if ($batch === null) {
				return $gathered;
			}

			$gathered = array_merge($gathered, $batch);
			if ($cursor !== null && $cursor->hasNext() === false) {
				return $gathered;
			}

			$next = $cursor?->nextCursor();
		}

		if ((string)($step->config['onLimit'] ?? self::ON_LIMIT_FAIL) === self::ON_LIMIT_STOP) {
			return $gathered;
		}

		throw self::overrun(max: $max);
	}//end repeat()

	/**
	 * One pass, recorded as a sub-step: the source produces a batch, the body runs over it.
	 *
	 * @param IterationRun        $run    The repeat step's run.
	 * @param int                 $index  The pass number.
	 * @param FlowPageCursor|null $cursor The page this pass reads, when paging by cursor.
	 *
	 * @return array|null The batch the body produced, or null when the source ran dry.
	 *
	 * @throws RuntimeException What the source or the body threw, after the pass is recorded as failed.
	 *
	 * @spec openspec/specs/flow-iteration/spec.md
	 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-iteration/spec.md#requirement-every-pass-is-a-sub-step-req-frsp-005
	 */
	private function pass(IterationRun $run, int $index, ?FlowPageCursor $cursor): ?array {
		$scoped = $run->step->context;
		$scoped['iteration'] = [
			'index' => $index,
			'first' => ($index === 0),
		];
		if ($cursor !== null) {
			$scoped['iteration']['cursor'] = $cursor->current();
		}

		$trace = new IterationPassTrace(context: $scoped);

		return $trace->record(
			index: $index,
			cursor: $cursor,
			pass: function () use ($run, $scoped, $cursor, $trace): ?array {
				$batch = $this->sourced(run: $run, scoped: $scoped, cursor: $cursor);
				$sourced = count($batch);

				// The one termination rule when paging by index. A source with
				// nothing left returns nothing, which is exactly what a page past
				// the end looks like. Paging by cursor, the source says so itself,
				// and an empty page that names a next one does not end the loop.
				if ($sourced === 0) {
					$trace->close(sourced: 0, returned: null, cursor: $cursor);
					return $this->emptyPass(cursor: $cursor);
				}

				foreach ($run->body() as $step) {
					$batch = $run->dispatcher->dispatch(step: $step, items: $batch, context: $scoped);
				}

				$trace->close(sourced: $sourced, returned: count($batch), cursor: $cursor);

				return $batch;
			}
		);
	}//end pass()

	/**
	 * What an empty batch means: the source ran dry when paging by index, an empty page when paging by cursor.
	 *
	 * @param FlowPageCursor|null $cursor The page cursor, when paging by cursor.
	 *
	 * @return array|null Null when the loop ends, else no items.
	 */
	private function emptyPass(?FlowPageCursor $cursor): ?array {
		if ($cursor === null) {
			return null;
		}

		return [];
	}//end emptyPass()

	/**
	 * Run the source of one pass; paging by cursor, the source alone gets the cursor and must answer it.
	 *
	 * @param IterationRun        $run    The repeat step's run.
	 * @param array               $scoped The pass's context.
	 * @param FlowPageCursor|null $cursor The page this pass reads, when paging by cursor.
	 *
	 * @return array The batch the source produced.
	 *
	 * @throws RuntimeException When a source paged by cursor says nothing about the next page.
	 *
	 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-iteration/spec.md#requirement-a-loop-can-page-by-cursor-req-frsp-004
	 */
	private function sourced(IterationRun $run, array $scoped, ?FlowPageCursor $cursor): array {
		$seed = $this->seedFor(upstream: $run->step->items, iteration: $scoped['iteration']);
		if ($cursor === null) {
			return (array)$run->dispatcher->dispatch(step: $run->source(), items: $seed, context: $scoped);
		}

		$scoped[FlowPageCursor::CONTEXT_KEY] = $cursor;
		$batch = (array)$run->dispatcher->dispatch(step: $run->source(), items: $seed, context: $scoped);
		if ($cursor->answered() === false) {
			// Without an answer the next pass would read this same page again, until the limit.
			throw new RuntimeException(
				sprintf(
					'The source of this repeat step (%s) does not page by cursor: it read a page but did not say '
					. 'where the next page starts or that this page was the last. Use "paging": "index" for this source.',
					(string)($run->source()['type'] ?? '')
				)
			);
		}

		return $batch;
	}//end sourced()

	/**
	 * The failure of a loop that hit its limit while the source still produced.
	 *
	 * @param int $max The declared limit.
	 *
	 * @return RuntimeException The failure.
	 */
	private static function overrun(int $max): RuntimeException {
		return new RuntimeException(
			sprintf(
				'Repeat step did not finish within %d iterations. Its source is still producing, '
				. 'so either the limit is too low or the source never runs out.',
				$max
			)
		);
	}//end overrun()

	/**
	 * What kind of step this is. Reshapes the item stream by running per item.
	 *
	 * @return string The BPMN kind.
	 *
	 * @spec openspec/specs/flow-node-taxonomy/spec.md#requirement-a-node-declares-a-semantic-kind-drawn-from-bpmn
	 */
	#[\Override]
	public function getKind(): string {
		return IFlowNodeTaxonomy::KIND_SCRIPT_TASK;

	}//end getKind()
}//end class
