<?php
/**
 * The annotation checks of the schema save that report discarded annotations.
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
use OCA\OpenRegister\Db\SchemaMapper\AdvisoryAnnotationChecks;
use OCA\OpenRegister\Db\SchemaMapper\CalculationAnnotationCheck;
use OCA\OpenRegister\Db\SchemaMapper\DiscardedAnnotations;
use OCA\OpenRegister\Db\SchemaMapper\LifecycleAnnotationCheck;
use Psr\Log\LoggerInterface;

/**
 * The lifecycle, calculation and party annotation checks, each taking the schema and the discarded annotations.
 *
 * @spec openspec/specs/runtime-schema-api/spec.md
 */
final class SchemaAnnotatedDeclarationChecks {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Logger the checks report discarded annotations to.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The lifecycle annotation check.
	 *
	 * @return Closure
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public function lifecycle(): Closure {
		$logger = $this->logger;
		return static fn (Schema $schema, DiscardedAnnotations $discarded) => (new LifecycleAnnotationCheck(
			logger: $logger,
			discarded: $discarded
		))->check(schema: $schema);
	}//end lifecycle()

	/**
	 * The calculation annotation check.
	 *
	 * @return Closure
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public function calculations(): Closure {
		$logger = $this->logger;
		return static fn (Schema $schema, DiscardedAnnotations $discarded) => (new CalculationAnnotationCheck(
			logger: $logger,
			discarded: $discarded
		))->check(schema: $schema);
	}//end calculations()

	/**
	 * The advisory party annotation check.
	 *
	 * @return Closure
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-without-an-account-carries-its-own-fields-and-is-reachable-req-prm-002
	 */
	public function party(): Closure {
		$logger = $this->logger;
		$rule   = (new PartyAnnotationRule())->rule();
		return static fn (Schema $schema, DiscardedAnnotations $discarded) => (new AdvisoryAnnotationChecks(
			logger: $logger,
			discarded: $discarded
		))->checkContributed(schema: $schema, rule: $rule);
	}//end party()
}//end class
