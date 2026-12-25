<?php
/**
 * Contributes the process declaration checks to the schema save.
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

use OCA\OpenRegister\Db\SchemaMapper\AdvisoryAnnotationRule;
use OCA\OpenRegister\Db\SchemaMapper\PositionedDeclarationCheck;
use OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationChecksEvent;
use OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationOrder;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Adds the lifecycle, action, calculation, rule, administered-validation, relative-time, reversibility and review checks.
 *
 * Each runs in its slot of SchemaDeclarationOrder, so the schema save keeps
 * the order it had when the mapper ran these checks itself.
 *
 * @template-implements IEventListener<SchemaDeclarationChecksEvent>
 *
 * @spec openspec/specs/runtime-schema-api/spec.md
 */
final class SchemaDeclarationChecksListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface    $logger    Logger the checks report discarded annotations to.
	 * @param ContainerInterface $container Resolves the action validator on first use, which breaks the construction cycle through the flow services.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Contribute the checks.
	 *
	 * @param Event $event The collection event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	#[\Override]
	public function handle(Event $event): void {
		if (($event instanceof SchemaDeclarationChecksEvent) === false) {
			return;
		}

		foreach ($this->checks(event: $event) as $position => $check) {
			$event->add(check: new PositionedDeclarationCheck(position: $position, check: $check));
		}
	}//end handle()

	/**
	 * The checks by slot, each taking the schema and the discarded annotations.
	 *
	 * @param SchemaDeclarationChecksEvent|null $event The collection event, which answers the stored row when a check runs.
	 *
	 * @return array<int, callable>
	 */
	private function checks(?SchemaDeclarationChecksEvent $event=null): array {
		$annotated = new SchemaAnnotatedDeclarationChecks(logger: $this->logger);
		$actions   = new SchemaActionStepDeclarationCheck(logger: $this->logger, container: $this->container);
		return [
			SchemaDeclarationOrder::LIFECYCLE        => $annotated->lifecycle(),
			SchemaDeclarationOrder::DECLARED_ACTIONS => $actions->check(event: $event),
			SchemaDeclarationOrder::CALCULATIONS     => $annotated->calculations(),
		] + (new SchemaStructuralDeclarationChecks(container: $this->container))->checks() + [
			SchemaDeclarationOrder::PARTY => $annotated->party(),
		];
	}//end checks()

	/**
	 * The `x-openregister-party` annotation: advisory, validated by the party validator.
	 *
	 * @return AdvisoryAnnotationRule
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-without-an-account-carries-its-own-fields-and-is-reachable-req-prm-002
	 */
	public static function partyRule(): AdvisoryAnnotationRule {
		return (new PartyAnnotationRule())->rule();
	}//end partyRule()
}//end class
