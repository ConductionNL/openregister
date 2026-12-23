<?php

/**
 * Checks the sync options of an object-write step.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCP\IL10N;
use UnexpectedValueException;

/**
 * The save-time check of `keep`, `compare`, `lifecycle` and `itemOutcomes`.
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md
 */
final class ObjectWriteSyncValidator {

	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n Translations.
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * Check the sync options: `keep`, `compare`, `lifecycle`, `itemOutcomes` and `inputs`.
	 *
	 * `keep`, `compare` and `lifecycle` decide what a save writes, so a delete
	 * refuses them, and the bulk path, which writes a page in one call without
	 * reading each stored object, refuses them too.
	 *
	 * @param array $config The step configuration.
	 * @param string $operation The configured operation.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When an option is malformed or has no meaning here.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md
	 */
	public function validate(array $config, string $operation): void {
		$this->refuseMalformedShapes(config: $config);
		$this->refuseOutOfVocabulary(config: $config, key: 'compare');
		$this->refuseOutOfVocabulary(config: $config, key: 'lifecycle');
		$this->refuseIf(
			broken: array_key_exists('itemOutcomes', $config) === true && is_bool($config['itemOutcomes']) === false,
			message: $this->l10n->t('"itemOutcomes" must be true or false, as a boolean.')
		);
		$this->refuseOutOfScope(config: $config, operation: $operation);
	}//end validate()

	/**
	 * Refuse a `keep` rule or an `inputs` mapping of the wrong shape.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When either is malformed.
	 */
	private function refuseMalformedShapes(array $config): void {
		$this->refuseIf(
			broken: $this->malformedKeep(keep: ($config['keep'] ?? [])) === true,
			message: $this->l10n->t('"keep" must be an object with "fields" (a list), "propertiesByName" ({path, names}) and "tagPrefixes" (a list).')
		);
		$this->refuseIf(
			broken: $this->malformedInputs(config: $config) === true,
			message: $this->l10n->t('"inputs" must be an object that maps each input name to a value.')
		);
	}//end refuseMalformedShapes()

	/**
	 * Whether `inputs` is set and is not an object of names to values.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return bool
	 */
	private function malformedInputs(array $config): bool {
		if (array_key_exists('inputs', $config) === false) {
			return false;
		}

		$inputs = $config['inputs'];

		return is_array($inputs) === false || ($inputs !== [] && array_is_list($inputs) === true);
	}//end malformedInputs()

	/**
	 * Refuse a `compare` or `lifecycle` value outside its vocabulary.
	 *
	 * @param array $config The step configuration.
	 * @param string $key `compare` or `lifecycle`.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the value is unknown.
	 */
	private function refuseOutOfVocabulary(array $config, string $key): void {
		$allowed = ['compare' => ObjectWriteSync::COMPARES, 'lifecycle' => ObjectWriteSync::LIFECYCLES][$key];
		$this->refuseIf(
			broken: array_key_exists($key, $config) === true && in_array($config[$key], $allowed, true) === false,
			message: $this->l10n->t('"%1$s" must be one of: %2$s.', [$key, implode(', ', $allowed)])
		);
	}//end refuseOutOfVocabulary()

	/**
	 * Refuse `keep`, `compare` and `lifecycle` on a delete and in bulk mode.
	 *
	 * @param array $config The step configuration.
	 * @param string $operation The configured operation.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When they have no meaning here.
	 */
	private function refuseOutOfScope(array $config, string $operation): void {
		$shaping = array_intersect(['keep', 'compare', 'lifecycle', 'inputs'], array_keys($config));
		$this->refuseIf(
			broken: $shaping !== [] && $operation === ObjectWriteNode::OP_DELETE,
			message: $this->l10n->t('"keep", "compare", "lifecycle" and "inputs" have no meaning for a delete step.')
		);
		$this->refuseIf(
			broken: $shaping !== [] && ($config['bulk'] ?? false) === true,
			message: $this->l10n->t(
				'"keep", "compare", "lifecycle" and "inputs" are not available in bulk mode; the bulk path does not read each stored object.'
			)
		);
	}//end refuseOutOfScope()

	/**
	 * Whether a keep rule has a part of the wrong shape.
	 *
	 * @param mixed $keep The keep rule.
	 *
	 * @return bool
	 */
	private function malformedKeep(mixed $keep): bool {
		if (is_array($keep) === false || is_array($keep['propertiesByName'] ?? []) === false) {
			return true;
		}

		return $this->brokenLists(keep: $keep) === true || $this->brokenScalars(keep: $keep) === true;
	}//end malformedKeep()

	/**
	 * Whether a keep rule's `propertiesByName.path` is not a string, or its `unmapped` not a boolean.
	 *
	 * @param array $keep The keep rule.
	 *
	 * @return bool
	 */
	private function brokenScalars(array $keep): bool {
		$path = ($keep['propertiesByName']['path'] ?? '');
		$unmapped = ($keep['unmapped'] ?? false);

		return is_string($path) === false || is_bool($unmapped) === false;
	}//end brokenScalars()

	/**
	 * Whether one of a keep rule's name lists is not a list.
	 *
	 * @param array $keep The keep rule.
	 *
	 * @return bool
	 */
	private function brokenLists(array $keep): bool {
		$lists = [($keep['fields'] ?? []), ($keep['tagPrefixes'] ?? []), (($keep['propertiesByName'] ?? [])['names'] ?? [])];
		$broken = array_filter($lists, static fn (mixed $list): bool => is_array($list) === false || array_is_list($list) === false);

		return $broken !== [];
	}//end brokenLists()

	/**
	 * Throw when a check fails.
	 *
	 * @param bool $broken Whether the check failed.
	 * @param string $message The refusal.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When it failed.
	 */
	private function refuseIf(bool $broken, string $message): void {
		if ($broken === true) {
			throw new UnexpectedValueException($message);
		}
	}//end refuseIf()
}//end class
