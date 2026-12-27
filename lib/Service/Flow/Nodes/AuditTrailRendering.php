<?php

/**
 * The text side of an audit-trail read: the target rendered from an item's
 * record, and each trail entry turned into a plain record for the item.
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
 * @spec openspec/specs/flow-rule-parity/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use JsonSerializable;
use OCA\OpenRegister\Service\Flow\FlowValueTemplate;
use OCP\IL10N;
use RuntimeException;

/**
 * Renders what an audit-trail step reads, and shapes what it puts on the item.
 *
 * @spec openspec/specs/flow-rule-parity/spec.md
 */
final class AuditTrailRendering
{

	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n Translations for the failures.
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The object, and the entry if one is configured, rendered against one item.
	 *
	 * @param array $config The step configuration.
	 * @param array $json   The item's record.
	 *
	 * @return AuditTrailTarget The target of the read.
	 *
	 * @throws RuntimeException When a configured template renders empty or leaves a placeholder unresolved.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md
	 */
	public function target(array $config, array $json): AuditTrailTarget {
		$object = $this->render(template: (string)$config['object'], json: $json, key: 'object');
		if (trim((string)($config['entry'] ?? '')) === '') {
			return new AuditTrailTarget(object: $object);
		}

		return new AuditTrailTarget(
			object: $object,
			entry: $this->render(template: (string)$config['entry'], json: $json, key: 'entry')
		);
	}//end target()

	/**
	 * One audit-trail entry as a plain record.
	 *
	 * @param mixed $log The entry as the read returned it.
	 *
	 * @return array The record.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md
	 */
	public function record(mixed $log): array {
		if ($log instanceof JsonSerializable) {
			return (array)$log->jsonSerialize();
		}

		return (array)$log;
	}//end record()

	/**
	 * Render a config template against the item, refusing an empty result.
	 *
	 * An identifier that renders empty would read a different object than the
	 * author meant — or none — and report success either way.
	 *
	 * @param string $template The template.
	 * @param array  $json     The item's record.
	 * @param string $key      The config key, for the message.
	 *
	 * @return string The rendered identifier.
	 *
	 * @throws RuntimeException When the template renders empty or leaves a placeholder unresolved.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess)
	 */
	private function render(string $template, array $json, string $key): string {
		$rendered = FlowValueTemplate::renderTracked(value: $template, json: $json);
		$value    = trim((string)$rendered['value']);
		if ($rendered['unresolved'] !== [] || $value === '') {
			throw new RuntimeException(
				$this->l10n->t(
					'The audit-trail step\'s %s could not be rendered from this item.',
					[$key]
				)
			);
		}

		return $value;
	}//end render()
}//end class
