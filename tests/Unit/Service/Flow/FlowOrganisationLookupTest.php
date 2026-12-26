<?php

/**
 * FlowOrganisationLookupTest.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Service\Flow\FlowOrganisationLookup;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;

/**
 * A background caller finds a flow in a named organisation, and only there.
 *
 * @spec openspec/changes/archive/2026-12-24-flow-lookup-without-session/specs/flow-engine/spec.md#requirement-a-flow-is-found-in-an-organisation-without-a-session
 */
class FlowOrganisationLookupTest extends TestCase {

	/**
	 * The flow is answered in its own organisation.
	 *
	 * @return void
	 */
	public function testAFlowIsFoundInItsOrganisation(): void {
		$flow = self::flow();

		self::assertSame(expected: $flow, actual: $this->lookup(flow: $flow)->findInOrganisation(uuid: 'flow-1', organisation: 'org-a'));
	}//end testAFlowIsFoundInItsOrganisation()

	/**
	 * Another organisation gets the same answer as a missing flow.
	 *
	 * @return void
	 */
	public function testAnotherOrganisationGetsNoSuchFlow(): void {
		$this->expectException(exception: DoesNotExistException::class);
		$this->expectExceptionMessage(message: 'No such flow');

		$this->lookup(flow: self::flow())->findInOrganisation(uuid: 'flow-1', organisation: 'org-b');
	}//end testAnotherOrganisationGetsNoSuchFlow()

	/**
	 * An empty organisation finds nothing.
	 *
	 * @return void
	 */
	public function testNoOrganisationFindsNothing(): void {
		$this->expectException(exception: DoesNotExistException::class);

		$this->lookup(flow: self::flow())->findInOrganisation(uuid: 'flow-1', organisation: '');
	}//end testNoOrganisationFindsNothing()

	/**
	 * A missing flow stays "No such flow".
	 *
	 * @return void
	 */
	public function testAMissingFlowIsNoSuchFlow(): void {
		$mapper = $this->createMock(originalClassName: FlowMapperInterface::class);
		$mapper->method('findByUuid')->willThrowException(new DoesNotExistException('No such flow'));

		$this->expectException(exception: DoesNotExistException::class);

		(new FlowOrganisationLookup(mapper: $mapper))->findInOrganisation(uuid: 'gone', organisation: 'org-a');
	}//end testAMissingFlowIsNoSuchFlow()

	/**
	 * A flow of organisation org-a.
	 *
	 * @return Flow
	 */
	private static function flow(): Flow {
		$flow = new Flow();
		$flow->setUuid('flow-1');
		$flow->setOrganisation('org-a');
		return $flow;
	}//end flow()

	/**
	 * The lookup over a mapper that holds the flow.
	 *
	 * @param Flow $flow The stored flow.
	 *
	 * @return FlowOrganisationLookup
	 */
	private function lookup(Flow $flow): FlowOrganisationLookup {
		$mapper = $this->createMock(originalClassName: FlowMapperInterface::class);
		$mapper->method('findByUuid')->with('flow-1')->willReturn($flow);
		return new FlowOrganisationLookup(mapper: $mapper);
	}//end lookup()
}//end class
