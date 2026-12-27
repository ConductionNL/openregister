<?php

/**
 * FlowReferences: a flow named by uuid or by slug, resolved in an organisation.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md#requirement-a-flow-reference-may-be-a-slug
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\Flow\FlowSelection;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Resolves the flows a flow, a source or a configuration names.
 *
 * A reference is a flow uuid or a flow slug. A slug is looked up in one
 * organisation: first among the flows of the preferred app, then among all
 * the organisation's flows when exactly one holds it. A reference is resolved
 * when it is used, so a flow that is re-imported, or gets a new draft or
 * version, is still found: its slug and uuid do not change.
 *
 * The step config keys that name another flow are listed in NODE_REFERENCES;
 * an export writes them as slugs and the engine resolves them at run time.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) FlowIdentity::slugify() and isUuid() are pure functions.
 *
 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md#requirement-a-flow-reference-may-be-a-slug
 */
class FlowReferences {

	/**
	 * Per step type, the config keys that name another flow.
	 *
	 * @var array<string, list<string>>
	 */
	public const NODE_REFERENCES = [
		'openregister.sub-flow' => ['flowId', 'flow'],
		'openregister.trigger-object' => ['ignoreWritesFrom'],
	];

	/**
	 * The most flows one slug lookup reads.
	 */
	private const LOOKUP_LIMIT = 10;

	/**
	 * Constructor.
	 *
	 * @param FlowMapperInterface $mapper Reads flows by uuid and by slug.
	 */
	public function __construct(
		private readonly FlowMapperInterface $mapper,
	) {
	}//end __construct()

	/**
	 * The uuid a reference names, or null when no single flow answers to it.
	 *
	 * A uuid is answered as it is; a slug is looked up in the organisation.
	 *
	 * @param string      $reference    A flow uuid or slug.
	 * @param string|null $organisation The organisation a slug is looked up in; without one a slug resolves to nothing.
	 * @param string|null $preferApp    The app whose flow wins when several apps' flows hold the slug.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md#requirement-a-flow-reference-may-be-a-slug
	 */
	public function resolve(string $reference, ?string $organisation, ?string $preferApp=null): ?string {
		$reference = trim($reference);
		if (FlowIdentity::isUuid(text: $reference) === true) {
			return strtolower($reference);
		}

		return $this->resolvedSlug(selection: self::selectionFor(reference: $reference, organisation: $organisation), preferApp: $preferApp);
	}//end resolve()

	/**
	 * The lookup of a reference's slug in an organisation, or null when the slug or the organisation is empty.
	 *
	 * @param string      $reference    A flow reference that is not a uuid.
	 * @param string|null $organisation The organisation.
	 *
	 * @return FlowSelection|null
	 */
	private static function selectionFor(string $reference, ?string $organisation): ?FlowSelection {
		$slug = FlowIdentity::slugify(text: $reference);
		if ($slug === '' || trim((string)$organisation) === '') {
			return null;
		}

		return new FlowSelection(organisation: (string)$organisation, slug: $slug);
	}//end selectionFor()

	/**
	 * The uuid of the one flow the lookup finds, or null.
	 *
	 * @param FlowSelection|null $selection The lookup, or null when there is nothing to look up.
	 * @param string|null        $preferApp The app whose flow wins when several apps' flows hold the slug.
	 *
	 * @return string|null
	 */
	private function resolvedSlug(?FlowSelection $selection, ?string $preferApp): ?string {
		if ($selection === null) {
			return null;
		}

		return self::chosen(holders: $this->holders(selection: $selection), preferApp: $preferApp);
	}//end resolvedSlug()

	/**
	 * The flows that hold a slug in an organisation.
	 *
	 * @param FlowSelection $selection The organisation and slug.
	 *
	 * @return array<int, Flow>
	 */
	private function holders(FlowSelection $selection): array {
		return $this->mapper->findAllFlows(selection: $selection, query: new ListQuery(limit: self::LOOKUP_LIMIT, offset: 0));
	}//end holders()

	/**
	 * The uuid a reference names, looked up in the organisation and app of the flow that holds it.
	 *
	 * @param string      $reference  A flow uuid or slug.
	 * @param string|null $fromFlowId The uuid of the flow whose step holds the reference.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md#requirement-a-flow-reference-may-be-a-slug
	 */
	public function resolveFrom(string $reference, ?string $fromFlowId): ?string {
		$from = $this->flow(uuid: (string)$fromFlowId);

		return $this->resolve(reference: $reference, organisation: $from?->getOrganisation(), preferApp: $from?->getApp());
	}//end resolveFrom()

	/**
	 * Whether one of the references names the given flow.
	 *
	 * @param string      $flowUuid   The flow to look for.
	 * @param array       $references Flow uuids or slugs.
	 * @param string|null $fromFlowId The uuid of the flow whose step holds the references.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md#requirement-a-flow-reference-may-be-a-slug
	 */
	public function refersTo(string $flowUuid, array $references, ?string $fromFlowId): bool {
		$flowUuid = strtolower(trim($flowUuid));
		if ($flowUuid === '') {
			return false;
		}

		foreach (array_filter($references, 'is_scalar') as $reference) {
			if ($this->resolveFrom(reference: (string)$reference, fromFlowId: $fromFlowId) === $flowUuid) {
				return true;
			}
		}

		return false;
	}//end refersTo()

	/**
	 * The nodes with every flow reference written as the referenced flow's slug, for an export.
	 *
	 * A reference to a flow outside the holder's organisation, or to no flow, is kept as it is.
	 *
	 * @param array<int, mixed> $nodes The holder's nodes.
	 * @param Flow              $from  The flow that holds them.
	 *
	 * @return array<int, mixed>
	 *
	 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md#requirement-a-flow-reference-may-be-a-slug
	 */
	public function asSlugs(array $nodes, Flow $from): array {
		foreach ($nodes as $position => $node) {
			$nodes[$position] = $this->nodeAsSlugs(node: $node, from: $from);
		}

		return $nodes;
	}//end asSlugs()

	/**
	 * One node with its flow references written as slugs; a node without any is returned as it is.
	 *
	 * @param mixed $node The node.
	 * @param Flow  $from The flow that holds it.
	 *
	 * @return mixed
	 */
	private function nodeAsSlugs(mixed $node, Flow $from): mixed {
		foreach (self::referenceKeys(node: $node) as $key) {
			if (array_key_exists($key, $node['config']) === true) {
				$node['config'][$key] = $this->slugged(value: $node['config'][$key], from: $from);
			}
		}

		return $node;
	}//end nodeAsSlugs()

	/**
	 * The config keys of a node that hold flow references; none when the node has no config.
	 *
	 * @param mixed $node The node.
	 *
	 * @return list<string>
	 */
	private static function referenceKeys(mixed $node): array {
		if (is_array($node) === false || is_array($node['config'] ?? null) === false) {
			return [];
		}

		return (self::NODE_REFERENCES[(string)($node['type'] ?? '')] ?? []);
	}//end referenceKeys()

	/**
	 * A reference value (one, or a list) with every uuid of a flow in the holder's organisation replaced by its slug.
	 *
	 * @param mixed $value The reference value.
	 * @param Flow  $from  The holder.
	 *
	 * @return mixed
	 */
	private function slugged(mixed $value, Flow $from): mixed {
		if (is_array($value) === true) {
			return array_map(fn (mixed $item): mixed => $this->slugged(value: $item, from: $from), $value);
		}

		if (is_string($value) === false || FlowIdentity::isUuid(text: trim($value)) === false) {
			return $value;
		}

		$slug = self::slugIn(target: $this->flow(uuid: trim($value)), from: $from);

		if ($slug === '') {
			return $value;
		}

		return $slug;
	}//end slugged()

	/**
	 * The target's slug when it is a flow of the holder's organisation that has one, or an empty string.
	 *
	 * @param Flow|null $target The referenced flow.
	 * @param Flow      $from   The holder.
	 *
	 * @return string
	 */
	private static function slugIn(?Flow $target, Flow $from): string {
		if ($target === null || $target->getOrganisation() !== $from->getOrganisation() || trim((string)$target->getSlug()) === '') {
			return '';
		}

		return (string)$target->getSlug();
	}//end slugIn()

	/**
	 * The one flow a slug names: the preferred app's, or the only holder.
	 *
	 * @param array<int, Flow> $holders   The flows holding the slug in the organisation.
	 * @param string|null      $preferApp The preferred app.
	 *
	 * @return string|null The uuid, or null when none or several answer.
	 */
	private static function chosen(array $holders, ?string $preferApp): ?string {
		$candidates = self::preferredOrAll(holders: $holders, preferApp: $preferApp);
		if (count($candidates) !== 1) {
			return null;
		}

		return strtolower((string)$candidates[0]->getUuid());
	}//end chosen()

	/**
	 * The first holder of the preferred app alone, or every holder when none is the preferred app's.
	 *
	 * @param array<int, Flow> $holders   The flows holding the slug in the organisation.
	 * @param string|null      $preferApp The preferred app.
	 *
	 * @return array<int, Flow>
	 */
	private static function preferredOrAll(array $holders, ?string $preferApp): array {
		if ($preferApp === null) {
			return $holders;
		}

		foreach ($holders as $holder) {
			if ($holder->getApp() === $preferApp) {
				return [$holder];
			}
		}

		return $holders;
	}//end preferredOrAll()

	/**
	 * The flow with this uuid, or null.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return Flow|null
	 */
	private function flow(string $uuid): ?Flow {
		if (trim($uuid) === '') {
			return null;
		}

		try {
			return $this->mapper->findByUuid($uuid);
		} catch (DoesNotExistException) {
			return null;
		}
	}//end flow()
}//end class
