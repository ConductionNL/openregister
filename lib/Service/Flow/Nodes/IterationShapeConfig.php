<?php

/**
 * The save-time checks of a repeat step: a typed source, a non-empty body of typed steps, and usable bounds.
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
 * step to repeat, with a repeated step that has no type, or with a limit, an
 * overrun behaviour, a paging mode or slices it cannot run. IterateNode's
 * validateConfig() runs it.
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
	 * @throws UnexpectedValueException When the source, the body or a bound is unusable.
	 *
	 * @spec openspec/specs/flow-iteration/spec.md
	 */
	public function assert(array $config): void {
		$this->assertSource(source: ($config['source'] ?? null));
		$this->assertBody(body: ($config['body'] ?? null));
		$this->assertBounds(config: $config);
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

	/**
	 * The limit must be positive, and the overrun behaviour, paging and slices must be ones we have.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When a bound is unusable.
	 *
	 * @spec openspec/specs/flow-iteration/spec.md
	 */
	private function assertBounds(array $config): void {
		$max = ($config['maxIterations'] ?? IterateNode::DEFAULT_MAX_ITERATIONS);
		if (is_numeric($max) === false || (int)$max < 1) {
			throw new UnexpectedValueException(
				$this->l10n->t('A repeat step needs a positive iteration limit.')
			);
		}

		$this->assertOnLimit(onLimit: (string)($config['onLimit'] ?? IterateNode::ON_LIMIT_FAIL));
		$this->assertPaging(paging: (string)($config['paging'] ?? IterateNode::PAGING_INDEX));
		(new IterationSliceConfig(l10n: $this->l10n))->assert(config: $config);
	}//end assertBounds()

	/**
	 * The overrun behaviour must be one we have.
	 *
	 * @param string $onLimit The declared behaviour.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When it is neither fail nor stop.
	 *
	 * @spec openspec/specs/flow-iteration/spec.md
	 */
	private function assertOnLimit(string $onLimit): void {
		if (in_array($onLimit, [IterateNode::ON_LIMIT_FAIL, IterateNode::ON_LIMIT_STOP], true) === false) {
			throw new UnexpectedValueException(
				$this->l10n->t('A repeat step must either fail or stop when it hits its limit.')
			);
		}
	}//end assertOnLimit()

	/**
	 * The paging must be one we have.
	 *
	 * @param string $paging The declared paging.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When it is neither index nor cursor.
	 *
	 * @spec openspec/specs/flow-iteration/spec.md
	 */
	private function assertPaging(string $paging): void {
		if (in_array($paging, [IterateNode::PAGING_INDEX, IterateNode::PAGING_CURSOR], true) === false) {
			throw new UnexpectedValueException(
				$this->l10n->t('A repeat step pages by "index" or by "cursor".')
			);
		}
	}//end assertPaging()
}//end class
