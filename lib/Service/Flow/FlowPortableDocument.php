<?php

/**
 * FlowPortableDocument: the shape a flow travels in between instances.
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
 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;
use OCA\OpenRegister\Db\Flow;

/**
 * Builds and reads the portable flow document.
 *
 * The document is `{type, formatVersion, exportedAt, flows: [...]}`. Each flow
 * carries its definition and its identity (uuid, slug, app, configuration),
 * never its instance-bound values: id, owner, organisation, shares, pins, run
 * state, version numbers and webhook address tokens stay where they are.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) FlowIdentity::slugify() and FlowWebhookTokens are pure functions.
 *
 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md
 */
final class FlowPortableDocument {

	/**
	 * The document type marker.
	 */
	public const TYPE = 'openregister.flows';

	/**
	 * The version of this document format.
	 */
	public const FORMAT_VERSION = 1;

	/**
	 * The fields that identify a flow.
	 *
	 * @var list<string>
	 */
	public const IDENTITY_FIELDS = ['uuid', 'slug', 'app', 'configuration'];

	/**
	 * The definition fields that are not part of the graph signature.
	 *
	 * @var list<string>
	 */
	public const METADATA_FIELDS = [
		'name',
		'description',
		'applicationSlug',
		'trigger',
		'triggerRegister',
		'triggerSchema',
		'cron',
		'notes',
		'comment',
		'retentionDays',
		'auditEnabled',
	];

	/**
	 * The graph fields, compared the way {@see FlowGraphDocument::signature()} compares them.
	 *
	 * @var list<string>
	 */
	public const GRAPH_FIELDS = ['nodes', 'edges', 'limits', 'executionMode'];

	/**
	 * A flow in portable form.
	 *
	 * @param Flow $flow The stored flow.
	 *
	 * @return array<string, mixed> Identity, metadata, graph, and the source's version for information.
	 *
	 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md#requirement-an-administrator-exports-flows-through-the-api
	 */
	public static function fromFlow(Flow $flow): array {
		$serialised = $flow->jsonSerialize();
		$portable = [];
		foreach (array_merge(self::IDENTITY_FIELDS, self::METADATA_FIELDS) as $field) {
			$portable[$field] = ($serialised[$field] ?? null);
		}

		if (trim((string)($portable['slug'] ?? '')) === '') {
			$portable['slug'] = FlowIdentity::slugify(text: (string)$flow->getName());
		}

		return array_merge($portable, self::graphOf(flow: $flow));
	}//end fromFlow()

	/**
	 * The graph, enabled state and source version of a flow in portable form, webhook tokens left out.
	 *
	 * @param Flow $flow The stored flow.
	 *
	 * @return array<string, mixed>
	 */
	private static function graphOf(Flow $flow): array {
		return [
			'nodes' => FlowWebhookTokens::withoutTokens(nodes: ($flow->getNodes() ?? [])),
			'edges' => ($flow->getEdges() ?? []),
			'limits' => ($flow->getLimits() ?? []),
			'executionMode' => (string)($flow->getExecutionMode() ?? Flow::MODE_ASYNC),
			'enabled' => ($flow->getEnabled() === true),
			'sourceVersion' => [
				'version' => $flow->getVersion(),
				'semver' => $flow->getSemver(),
				'lifecycleStatus' => $flow->getLifecycleStatus(),
			],
		];
	}//end graphOf()

	/**
	 * The export document around portable flows.
	 *
	 * @param list<array<string, mixed>> $flows The flows in portable form.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md#requirement-an-administrator-exports-flows-through-the-api
	 */
	public static function wrap(array $flows): array {
		return [
			'type' => self::TYPE,
			'formatVersion' => self::FORMAT_VERSION,
			'exportedAt' => (new DateTimeImmutable())->format(DateTimeInterface::ATOM),
			'flows' => $flows,
		];
	}//end wrap()

	/**
	 * The flows of an import document: a wrapped document, or a bare list of flows.
	 *
	 * @param mixed $document The decoded document.
	 *
	 * @return list<array<string, mixed>> The flow entries, in document order.
	 *
	 * @throws InvalidArgumentException When the document is not a flow document.
	 *
	 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md#requirement-an-administrator-imports-flows-after-a-preview
	 */
	public static function flowsOf(mixed $document): array {
		$document = self::unwrapped(document: $document);
		if (is_array($document) === false || array_is_list($document) === false) {
			throw new InvalidArgumentException('The import must hold a list of flows.');
		}

		$flows = [];
		foreach ($document as $entry) {
			$flows[] = (array)$entry;
		}

		return $flows;
	}//end flowsOf()

	/**
	 * The flows value of a wrapped document, or the document itself when it is a bare list.
	 *
	 * @param mixed $document The decoded document.
	 *
	 * @return mixed
	 *
	 * @throws InvalidArgumentException When the document is not an array, or is another type of document.
	 */
	private static function unwrapped(mixed $document): mixed {
		if (is_array($document) === false) {
			throw new InvalidArgumentException('The import is not a flow document.');
		}

		if (array_key_exists('flows', $document) === false) {
			return $document;
		}

		if (isset($document['type']) === true && $document['type'] !== self::TYPE) {
			throw new InvalidArgumentException('The import is a "' . (string)$document['type'] . '" document, not a flow document.');
		}

		return $document['flows'];
	}//end unwrapped()

	/**
	 * The fields of an imported flow a save may write; instance-bound fields are dropped.
	 *
	 * @param array<string, mixed> $entry The imported flow.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md#requirement-an-administrator-imports-flows-after-a-preview
	 */
	public static function writable(array $entry): array {
		$fields = array_merge(self::IDENTITY_FIELDS, self::METADATA_FIELDS, self::GRAPH_FIELDS);
		$data = array_intersect_key($entry, array_flip($fields));
		if (array_key_exists('nodes', $data) === true) {
			$data['nodes'] = FlowWebhookTokens::withoutTokens(nodes: (array)$data['nodes']);
		}

		return $data;
	}//end writable()

	/**
	 * The graph signature of an imported flow, webhook tokens left out.
	 *
	 * @param array<string, mixed> $entry The imported flow.
	 *
	 * @return string
	 */
	public static function graphSignature(array $entry): string {
		return (string)json_encode([
			'nodes' => FlowWebhookTokens::withoutTokens(nodes: (array)($entry['nodes'] ?? [])),
			'edges' => (array)($entry['edges'] ?? []),
			'limits' => (array)($entry['limits'] ?? []),
			'executionMode' => (string)($entry['executionMode'] ?? Flow::MODE_ASYNC),
		]);
	}//end graphSignature()

	/**
	 * The metadata and identity fields an imported flow would change on the stored one.
	 *
	 * Only fields the import carries are compared; `uuid` and `app` are how the
	 * flow was matched and are never changed.
	 *
	 * @param Flow                 $flow  The stored flow.
	 * @param array<string, mixed> $entry The imported flow.
	 *
	 * @return list<string> The changed field names.
	 */
	public static function changedMetadata(Flow $flow, array $entry): array {
		$stored = self::fromFlow(flow: $flow);
		$changed = [];
		foreach (array_merge(['slug', 'configuration'], self::METADATA_FIELDS) as $field) {
			if (array_key_exists($field, $entry) === false) {
				continue;
			}

			if (self::comparable(value: $entry[$field]) !== self::comparable(value: ($stored[$field] ?? null))) {
				$changed[] = $field;
			}
		}

		return $changed;
	}//end changedMetadata()

	/**
	 * A value as compared: empty strings and null are the same.
	 *
	 * @param mixed $value The value.
	 *
	 * @return mixed
	 */
	private static function comparable(mixed $value): mixed {
		if ($value === '') {
			return null;
		}

		return $value;
	}//end comparable()
}//end class
