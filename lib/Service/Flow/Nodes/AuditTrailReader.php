<?php

/**
 * Reads the audit trail of the object an audit-trail step names, as the run's acting identity.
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
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Flow\FlowValueTemplate;
use OCP\IUser;
use RuntimeException;
use Throwable;

/**
 * The trail read of the audit-trail step.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) FlowValueTemplate::renderTracked() is the stateless renderer every node uses.
 */
class AuditTrailReader {

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objects      The RBAC-enforcing object read and the trail read.
	 * @param FlowNodePresentation      $presentation Translations for the step's refusals.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly FlowNodePresentation $presentation,
	) {
	}//end __construct()

	/**
	 * The trail, or the one configured entry, of the object an item names, read as the acting identity.
	 *
	 * @param IUser $owner The acting identity.
	 * @param array $call  `config`: the step configuration; `json`: the item's record.
	 *
	 * @return array The trail as a list of entries, or the one entry.
	 *
	 * @throws RuntimeException When a template does not render, or the object or entry does not resolve.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md
	 */
	public function trailOf(IUser $owner, array $call): array {
		return $this->trailFor(owner: $owner, target: $this->target(config: $call['config'], json: $call['json']));
	}//end trailOf()

	/**
	 * The object, and the entry if one is configured, rendered against one item.
	 *
	 * @param array $config The step configuration.
	 * @param array $json   The item's record.
	 *
	 * @return AuditTrailTarget The target of the read.
	 *
	 * @throws RuntimeException When a configured template renders empty or leaves a placeholder unresolved.
	 */
	private function target(array $config, array $json): AuditTrailTarget {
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
				$this->presentation->l10n->t(
					'The audit-trail step\'s %s could not be rendered from this item.',
					[$key]
				)
			);
		}

		return $value;
	}//end render()

	/**
	 * The trail of one object, or one entry of it, read as the acting identity.
	 *
	 * @param IUser            $owner  The acting identity.
	 * @param AuditTrailTarget $target The object and, optionally, the one entry.
	 *
	 * @return array The trail as a list of entries, or the one entry.
	 *
	 * @throws RuntimeException When the object cannot be read or the entry does not exist.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md
	 */
	private function trailFor(IUser $owner, AuditTrailTarget $target): array {
		$entries = $this->readEntries(owner: $owner, target: $target);
		if ($target->entry === null) {
			return $entries;
		}

		if (count($entries) !== 1) {
			throw new RuntimeException(
				$this->presentation->l10n->t('Object "%s" has no audit-trail entry "%s".', [$target->object, $target->entry])
			);
		}

		return $entries[0];
	}//end trailFor()

	/**
	 * The object's trail entries, as plain records, read as the acting identity.
	 *
	 * The object is read through the RBAC-enforcing find first: the trail read
	 * itself does not check access, so without this a flow could read the
	 * history of an object its acting identity may not see.
	 *
	 * @param IUser            $owner  The acting identity.
	 * @param AuditTrailTarget $target The object and the entry filter.
	 *
	 * @return array<int, array> The entries.
	 *
	 * @throws RuntimeException When the object cannot be read.
	 */
	private function readEntries(IUser $owner, AuditTrailTarget $target): array {
		try {
			$logs = $this->objects->runAs(
				$owner,
				function () use ($target): array {
					// A lookup, not a person opening the record: read without an audit row.
					$found = $this->objects->findSilent(id: $target->object);

					return $this->objects->getLogs(uuid: (string)$found->getUuid(), filters: $target->filters());
				}
			);
		} catch (Throwable $e) {
			throw $this->unreadable(object: $target->object, cause: $e);
		}

		return array_values(array_map(static fn ($log): array => self::plain(log: $log), (array)$logs));
	}//end readEntries()

	/**
	 * The failure for an object whose trail could not be read.
	 *
	 * @param string    $object The object uuid or id.
	 * @param Throwable $cause  Why the read failed.
	 *
	 * @return RuntimeException The failure.
	 */
	private function unreadable(string $object, Throwable $cause): RuntimeException {
		return new RuntimeException(
			$this->presentation->l10n->t('The audit-trail step could not read object "%s": %s', [$object, $cause->getMessage()]),
			0,
			$cause
		);
	}//end unreadable()

	/**
	 * One audit-trail entry as a plain record.
	 *
	 * @param mixed $log The entry as the read returned it.
	 *
	 * @return array The record.
	 */
	private static function plain(mixed $log): array {
		if ($log instanceof JsonSerializable) {
			return (array)$log->jsonSerialize();
		}

		return (array)$log;
	}//end plain()
}//end class
