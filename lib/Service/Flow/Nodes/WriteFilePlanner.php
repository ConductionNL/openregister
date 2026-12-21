<?php

/**
 * Plans every write of a write-file step before the first file is written.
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
 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowValueTemplate;
use OCP\IL10N;
use RuntimeException;

/**
 * Plans every write of a write-file step before the first file is written.
 *
 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
 */
final class WriteFilePlanner {
	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n Translations for the refusals.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * Plan every item before the first write, so one bad item writes nothing.
	 *
	 * @param array<int, mixed>    $items  The items.
	 * @param array<string, mixed> $config The node config.
	 *
	 * @return array<int|string, array{uuid: string, name: string, content: string, share: bool}>
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
	 */
	public function planAll(array $items, array $config): array {
		$writes = [];
		foreach ($items as $index => $item) {
			$writes[$index] = $this->planFor(index: (string)$index, json: self::jsonOf(item: $item), config: $config);
		}

		return $writes;
	}//end planAll()
	/**
	 * The json of one item, or an empty array when it has none.
	 *
	 * @param mixed $item The item.
	 *
	 * @return array<string, mixed>
	 */
	private static function jsonOf(mixed $item): array {
		if (is_array($item) === true && is_array($item[FlowItems::JSON] ?? null) === true) {
			return $item[FlowItems::JSON];
		}

		return [];
	}//end jsonOf()
	/**
	 * What one item writes: the object, the file name, the decoded content and whether a new file is shared.
	 *
	 * @param string               $index  The item's position, for messages.
	 * @param array<string, mixed> $json   The item's json.
	 * @param array<string, mixed> $config The node config.
	 *
	 * @return array{uuid: string, name: string, content: string, share: bool}
	 *
	 * @throws RuntimeException When the item names no object, the name or content is empty, or base64 is invalid.
	 */
	private function planFor(string $index, array $json, array $config): array {
		$uuid = self::targetOf(json: $json, configured: ($config['uuid'] ?? null));
		if ($uuid === '') {
			throw new RuntimeException(
				$this->l10n->t('Item %s names no object to write the file on: it has no uuid and the step names none.', [$index])
			);
		}

		$name = trim(basename(str_replace('\\', '/', (string)FlowValueTemplate::render((string)$config['fileName'], $json))));
		if ($name === '' || $name === '.' || $name === '..') {
			throw new RuntimeException($this->l10n->t('The file name is empty for object %s.', [$uuid]));
		}

		$content = $this->contentFor(json: $json, config: $config, name: $name, uuid: $uuid);

		return ['uuid' => $uuid, 'name' => $name, 'content' => $content, 'share' => (($config['share'] ?? false) === true)];
	}//end planFor()
	/**
	 * The content one item writes: the step's content template, else the item's `content`, base64-decoded when the step says so.
	 *
	 * @param array<string, mixed> $json   The item's JSON.
	 * @param array<string, mixed> $config The node config.
	 * @param string               $name   The file name, for messages.
	 * @param string               $uuid   The object's uuid, for messages.
	 *
	 * @return string
	 *
	 * @throws RuntimeException When there is no content or base64 is invalid.
	 */
	private function contentFor(array $json, array $config, string $name, string $uuid): string {
		$content = self::rawContent(json: $json, config: $config);
		if (is_scalar($content) === false || (string)$content === '') {
			throw new RuntimeException($this->l10n->t('There is no content to write as "%s" on object %s.', [$name, $uuid]));
		}

		if (($config['encoding'] ?? WriteFileNode::ENCODING_TEXT) === WriteFileNode::ENCODING_BASE64) {
			return $this->decodedBase64(content: (string)$content, name: $name);
		}

		return (string)$content;
	}//end contentFor()
	/**
	 * The step's content template rendered against the item, else the item's own `content`.
	 *
	 * @param array<string, mixed> $json   The item's JSON.
	 * @param array<string, mixed> $config The node config.
	 *
	 * @return mixed
	 */
	private static function rawContent(array $json, array $config): mixed {
		if (is_string($config['content'] ?? null) === true && trim($config['content']) !== '') {
			return FlowValueTemplate::render($config['content'], $json);
		}

		return $json['content'] ?? null;
	}//end rawContent()
	/**
	 * Strictly decoded base64 content.
	 *
	 * @param string $content The base64 text.
	 * @param string $name    The file name, for messages.
	 *
	 * @return string
	 *
	 * @throws RuntimeException When the content is not valid base64 or decodes to nothing.
	 */
	private function decodedBase64(string $content, string $name): string {
		$decoded = base64_decode($content, true);
		if ($decoded === false || $decoded === '') {
			throw new RuntimeException($this->l10n->t('The content for "%s" is not valid base64.', [$name]));
		}

		return $decoded;
	}//end decodedBase64()
	/**
	 * The object an item points at: the configured template, else its uuid, else its `@self.id`.
	 *
	 * @param array<string, mixed> $json       The item's json.
	 * @param mixed                $configured The step's `uuid` config.
	 *
	 * @return string The uuid, or '' when there is none.
	 */
	private static function targetOf(array $json, mixed $configured): string {
		if (is_string($configured) === true && trim($configured) !== '') {
			return trim((string)FlowValueTemplate::render($configured, $json));
		}

		$own = trim((string)($json['uuid'] ?? ''));
		if ($own !== '') {
			return $own;
		}

		$envelope = ($json['@self'] ?? null);
		if (is_array($envelope) === true && is_scalar($envelope['id'] ?? null) === true) {
			return trim((string)$envelope['id']);
		}

		return '';
	}//end targetOf()
}//end class
