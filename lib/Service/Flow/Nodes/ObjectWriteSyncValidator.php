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
	 * Check the sync options: `keep`, `compare`, `lifecycle` and `itemOutcomes`.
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
		$keep = ($config['keep'] ?? []);
		$this->refuseIf(
			broken: is_array($keep) === false || $this->malformedKeep(keep: $keep) === true,
			message: $this->l10n->t('"keep" must be an object with "fields" (a list), "propertiesByName" ({path, names}) and "tagPrefixes" (a list).')
		);
		$this->refuseIf(
			broken: array_key_exists('compare', $config) === true && in_array($config['compare'], ObjectWriteSync::COMPARES, true) === false,
			message: $this->l10n->t('"%1$s" must be one of: %2$s.', ['compare', implode(', ', ObjectWriteSync::COMPARES)])
		);
		$this->refuseIf(
			broken: array_key_exists('lifecycle', $config) === true && in_array($config['lifecycle'], ObjectWriteSync::LIFECYCLES, true) === false,
			message: $this->l10n->t('"%1$s" must be one of: %2$s.', ['lifecycle', implode(', ', ObjectWriteSync::LIFECYCLES)])
		);
		$this->refuseIf(
			broken: array_key_exists('itemOutcomes', $config) === true && is_bool($config['itemOutcomes']) === false,
			message: $this->l10n->t('"itemOutcomes" must be true or false, as a boolean.')
		);

		$shaping = array_intersect(['keep', 'compare', 'lifecycle'], array_keys($config));
		$this->refuseIf(
			broken: $shaping !== [] && $operation === ObjectWriteNode::OP_DELETE,
			message: $this->l10n->t('"keep", "compare" and "lifecycle" have no meaning for a delete step.')
		);
		$this->refuseIf(
			broken: $shaping !== [] && ($config['bulk'] ?? false) === true,
			message: $this->l10n->t('"keep", "compare" and "lifecycle" are not available in bulk mode; the bulk path does not read each stored object.')
		);
	}//end validate()

	/**
	 * Whether a keep rule has a part of the wrong shape.
	 *
	 * @param array $keep The keep rule.
	 *
	 * @return bool
	 */
	private function malformedKeep(array $keep): bool {
		$byName = ($keep['propertiesByName'] ?? []);
		$lists = [($keep['fields'] ?? []), ($keep['tagPrefixes'] ?? [])];
		if (is_array($byName) === true) {
			$lists[] = ($byName['names'] ?? []);
		}

		foreach ($lists as $list) {
			if (is_array($list) === false || array_is_list($list) === false) {
				return true;
			}
		}

		return is_array($byName) === false || (isset($byName['path']) === true && is_string($byName['path']) === false);
	}//end malformedKeep()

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
