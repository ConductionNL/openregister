<?php

/**
 * A run mapper that reads its locked row from memory.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-24-flow-token-semantics/specs/flow-token-semantics/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Harness;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRun\FlowRunMapperSupport;
use OCA\OpenRegister\Db\FlowRunMapper;
use OCA\OpenRegister\Service\Registers\EntityEventPublisher;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IDBConnection;

/**
 * The one run row of a harness run, kept as the database would keep it: a
 * locked read hands out a fresh copy of the last written row, and a write
 * replaces it. The pass's own row object is never the stored one.
 */
class HarnessRunMapper extends FlowRunMapper {
	/**
	 * Constructor.
	 *
	 * @param IDBConnection    $db         The (mocked) connection.
	 * @param IEventDispatcher $dispatcher The (mocked) event dispatcher.
	 * @param FlowRun          $row        The run row.
	 */
	public function __construct(
		IDBConnection $db,
		IEventDispatcher $dispatcher,
		private FlowRun $row,
	) {
		parent::__construct(db: $db, support: new FlowRunMapperSupport(entityEvents: new EntityEventPublisher(dispatcher: $dispatcher)));
		$this->row = clone $row;
	}//end __construct()

	/**
	 * The locked read, from memory.
	 *
	 * @param string $uuid The run uuid.
	 *
	 * @return FlowRun The row.
	 */
	public function lockByUuid(string $uuid): FlowRun {
		return clone $this->row;
	}//end lockByUuid()

	/**
	 * Keep the written row.
	 *
	 * @param \OCP\AppFramework\Db\Entity $entity The run row.
	 *
	 * @return FlowRun The row.
	 */
	public function update(\OCP\AppFramework\Db\Entity $entity): FlowRun {
		\assert($entity instanceof FlowRun);
		$this->row = clone $entity;

		return $entity;
	}//end update()

	/**
	 * The stored row.
	 *
	 * @return FlowRun A copy of it.
	 */
	public function stored(): FlowRun {
		return clone $this->row;
	}//end stored()
}//end class
