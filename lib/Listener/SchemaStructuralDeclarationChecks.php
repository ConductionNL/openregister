<?php
/**
 * The structural declaration checks of the schema save, from dependent values through review.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use Closure;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\AdministeredValidationCheck;
use OCA\OpenRegister\Db\SchemaMapper\NamedConditionCheck;
use OCA\OpenRegister\Db\SchemaMapper\ProcessDeclarationRefusals;
use OCA\OpenRegister\Db\SchemaMapper\ReferenceLoopCheck;
use OCA\OpenRegister\Db\SchemaMapper\RelativeTimeCalendarCheck;
use OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationOrder;
use OCA\OpenRegister\Service\Rules\RelativeTimeEvaluation;
use Psr\Container\ContainerInterface;

/**
 * The dependent-value, reference-loop, named-condition, administered-validation, relative-time, reversibility and review checks.
 *
 * @spec openspec/specs/runtime-schema-api/spec.md
 */
final class SchemaStructuralDeclarationChecks {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves the `$age` evaluation on first use.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * The checks by slot, in slot order.
	 *
	 * @return array<int, Closure>
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public function checks(): array {
		$time     = $this->relativeTime();
		$refusals = new ProcessDeclarationRefusals();
		return [
			SchemaDeclarationOrder::DEPENDENT_VALUES => static fn (Schema $schema) => $refusals->checkDependentValues(schema: $schema),
			SchemaDeclarationOrder::REFERENCE_LOOPS => static fn (Schema $schema) => (new ReferenceLoopCheck())->check(schema: $schema),
			SchemaDeclarationOrder::NAMED_CONDITIONS => static fn (Schema $schema) => (new NamedConditionCheck())->check(schema: $schema),
			SchemaDeclarationOrder::ADMINISTERED_VALIDATIONS => static fn (Schema $schema) => (new AdministeredValidationCheck())->check(schema: $schema),
			SchemaDeclarationOrder::RELATIVE_TIME_CALENDARS => static fn (Schema $schema) => (new RelativeTimeCalendarCheck(
				time: $time
			))->check(schema: $schema),
			SchemaDeclarationOrder::REVERSIBILITY => static fn (Schema $schema) => $refusals->checkReversibility(schema: $schema),
			SchemaDeclarationOrder::REVIEW => static fn (Schema $schema) => $refusals->checkReview(schema: $schema),
		];
	}//end checks()

	/**
	 * The `$age` evaluation, resolved on first use; none when the container cannot build it, which skips the calendar check.
	 *
	 * @return Closure|null
	 *
	 * @spec openspec/changes/rules-compose-read-transitions-and-time/specs/flow-engine/spec.md
	 */
	private function relativeTime(): ?Closure {
		$container = $this->container;
		if ($container->has(RelativeTimeEvaluation::class) === false) {
			return null;
		}

		return static fn (): RelativeTimeEvaluation => $container->get(RelativeTimeEvaluation::class);
	}//end relativeTime()
}//end class
