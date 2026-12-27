<?php

/**
 * The shape checks of a repeat step: a typed source and a non-empty body of typed steps.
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

use OCP\IL10N;
use UnexpectedValueException;

/**
 * Refuses a repeat step without a source that produces each batch, without a
 * step to repeat, or with a repeated step that has no type. IterateNode's
 * validateConfig() runs it before its bounds checks.
 *
 * @spec openspec/specs/flow-iteration/spec.md
 */
final class IterationShapeConfig {

	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n Translations.
	 */
	public function __construct(private readonly IL10N $l10n) {
	}//end __construct()

	/**
	 * Refuse a step whose source or body is unusable.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the source or the body is unusable.
	 *
	 * @spec openspec/specs/flow-iteration/spec.md
	 */
	public function assert(array $config): void {
		$this->assertSource(source: ($config['source'] ?? null));
		$this->assertBody(body: ($config['body'] ?? null));
	}//end assert()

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

		$this->assertStepsTyped(body: $body);
	}//end assertBody()

	/**
	 * Refuse a body in which a step has no type.
	 *
	 * @param array<array-key, mixed> $body The steps to repeat.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When a step has no type.
	 *
	 * @spec openspec/specs/flow-iteration/spec.md
	 */
	private function assertStepsTyped(array $body): void {
		foreach ($body as $index => $step) {
			if (is_array($step) === false || trim((string)($step['type'] ?? '')) === '') {
				throw new UnexpectedValueException(
					$this->l10n->t('Step %s inside the repeat has no type.', [(string)$index])
				);
			}
		}
	}//end assertStepsTyped()
}//end class
