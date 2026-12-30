<?php

/**
 * SchemaDeclarationChecksEvent: collects the schema declaration checks other areas contribute.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\SchemaMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\SchemaMapper;

use Closure;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaDeclarationCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaDeclarationChecksInterface;
use OCP\EventDispatcher\Event;
use Psr\Log\LoggerInterface;

/**
 * Dispatched once by the schema mapper; each listener adds the checks of its area.
 *
 * @spec openspec/specs/runtime-schema-api/spec.md
 */
final class SchemaDeclarationChecksEvent extends Event implements SchemaDeclarationChecksInterface {

	/**
	 * The contributed checks, in the order they were added.
	 *
	 * @var array<int, SchemaDeclarationCheckInterface>
	 */
	private array $checks = [];

	/**
	 * Constructor.
	 *
	 * @param Closure|null $warnsOnUnlinkable Answers, when a check runs, whether the save only warns about an unlinkable notification action.
	 * @param Closure|null $storedSchema      Answers, when a check runs, the stored row of the schema an update is checking.
	 */
	public function __construct(
		private readonly ?Closure $warnsOnUnlinkable = null,
		private readonly ?Closure $storedSchema = null,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * The stored row of the schema being checked: null on a create.
	 *
	 * Read when a check runs, not when it is contributed.
	 *
	 * @return Schema|null
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-with-a-restricted-step-is-saved-only-by-someone-who-holds-its-right
	 */
	#[\Override]
	public function storedSchema(): ?Schema {
		if ($this->storedSchema === null) {
			return null;
		}

		$stored = ($this->storedSchema)();
		if ($stored instanceof Schema) {
			return $stored;
		}

		return null;
	}//end storedSchema()

	/**
	 * Whether the save being checked only warns about a notification url action that cannot be linked to.
	 *
	 * A configuration import, and a save that keeps the stored notification block, set
	 * this on the mapper; a check reads it when it runs, not when it is contributed.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	#[\Override]
	public function warnsOnUnlinkableNotificationActions(): bool {
		if ($this->warnsOnUnlinkable === null) {
			return false;
		}

		return ($this->warnsOnUnlinkable)() === true;
	}//end warnsOnUnlinkableNotificationActions()

	/**
	 * Contribute one check.
	 *
	 * @param SchemaDeclarationCheckInterface $check The check.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public function add(SchemaDeclarationCheckInterface $check): void {
		$this->checks[] = $check;
	}//end add()

	/**
	 * Contribute one check in a slot of SchemaDeclarationOrder.
	 *
	 * @param int     $position The slot.
	 * @param Closure $check    Called with the schema and the discarded-annotations collector.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	#[\Override]
	public function addAt(int $position, Closure $check): void {
		$this->add(check: new PositionedDeclarationCheck(position: $position, check: $check));
	}//end addAt()

	/**
	 * Contribute the advisory check of an annotation another area owns, in a slot of SchemaDeclarationOrder.
	 *
	 * @param int                    $position The slot.
	 * @param AdvisoryAnnotationRule $rule     The annotation key, its validation and what an ignored block means.
	 * @param LoggerInterface        $logger   Receives the warning for an invalid block.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	#[\Override]
	public function addContributedAt(int $position, AdvisoryAnnotationRule $rule, LoggerInterface $logger): void {
		$this->addAt(
			position: $position,
			check: static fn (Schema $schema, DiscardedAnnotations $discarded) => (new AdvisoryAnnotationChecks(
				logger: $logger,
				discarded: $discarded
			))->checkContributed(schema: $schema, rule: $rule)
		);
	}//end addContributedAt()

	/**
	 * The contributed checks.
	 *
	 * @return array<int, SchemaDeclarationCheckInterface>
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public function checks(): array {
		return $this->checks;
	}//end checks()
}//end class
