<?php

/**
 * Seven refusals that list or name what they refused: a hardening floor, a
 * quality audit, an owned decision, an OAS validation failure, portal
 * properties, a manual entity and an unresolved resolver value
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Exception
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Exception;

use OCA\OpenRegister\Exception\ManualEntityException;
use OCA\OpenRegister\Exception\PortalPropertyRefusedException;
use OCA\OpenRegister\Middleware\OasValidationFailureException;
use OCA\OpenRegister\Service\Decision\DecisionOwnedException;
use OCA\OpenRegister\Service\Hardening\FloorBreach;
use OCA\OpenRegister\Service\Hardening\HardeningFloorException;
use OCA\OpenRegister\Service\Quality\QualityAuditRefusedException;
use OCA\OpenRegister\Service\Resolver\Exception\PropertyNotFoundException;
use OCA\OpenRegister\Service\Resolver\Exception\ResolverConfigKey;
use OCA\OpenRegister\Service\Resolver\Exception\UnresolvedValueException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Each refusal's sentence and listed detail, tested on the exception itself
 * rather than through the callers that throw it.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
final class ListingRefusalsTest extends TestCase {

	/**
	 * A hardening floor breach copies the breach onto the refusal and
	 * answers it with the message in front.
	 *
	 * @return void
	 */
	public function testAFloorBreachAnswersTheBreach(): void {
		$exception = new HardeningFloorException(new FloorBreach('session_lifetime', 900, 3600, 'max'), 'Session lifetime may not exceed 900 seconds.');

		$this->assertSame('session_lifetime', $exception->control);
		$this->assertSame(900, $exception->floor);
		$this->assertSame(3600, $exception->proposed);
		$this->assertSame('max', $exception->comparator);
		$this->assertSame(
			['error' => 'Session lifetime may not exceed 900 seconds.', 'control' => 'session_lifetime', 'floor' => 900, 'proposed' => 3600, 'comparator' => 'max'],
			$exception->toArray()
		);
	}//end testAFloorBreachAnswersTheBreach()

	/**
	 * A refused quality audit joins its faults behind one sentence.
	 *
	 * @return void
	 */
	public function testARefusedAuditJoinsItsFaults(): void {
		$exception = new QualityAuditRefusedException(['No dimension chosen.', 'The sample is empty.']);

		$this->assertSame('The quality audit cannot be saved: No dimension chosen. The sample is empty.', $exception->getMessage());
		$this->assertSame(['No dimension chosen.', 'The sample is empty.'], $exception->faults());
	}//end testARefusedAuditJoinsItsFaults()

	/**
	 * An owned decision names who decided it, "another reviewer" when the
	 * refusal does not say.
	 *
	 * @return void
	 */
	public function testAnOwnedDecisionNamesItsReviewer(): void {
		$refusal   = ['decidedBy' => 'anneli', 'decidedAt' => '2026-12-05T10:00:00Z'];
		$exception = new DecisionOwnedException($refusal);

		$this->assertSame('This decision belongs to anneli.', $exception->getMessage());
		$this->assertSame($refusal, $exception->getRefusal());
		$this->assertSame('This decision belongs to another reviewer.', (new DecisionOwnedException([]))->getMessage());
	}//end testAnOwnedDecisionNamesItsReviewer()

	/**
	 * An OAS validation failure keeps its errors under one fixed sentence.
	 *
	 * @return void
	 */
	public function testAnOasFailureKeepsItsErrors(): void {
		$errors    = [['path' => '/titel', 'message' => 'must be a string']];
		$exception = new OasValidationFailureException($errors);

		$this->assertSame('OAS request validation failed', $exception->getMessage());
		$this->assertSame($errors, $exception->getErrors());
	}//end testAnOasFailureKeepsItsErrors()

	/**
	 * A portal property refusal names every property and that nothing was
	 * written.
	 *
	 * @return void
	 */
	public function testAPortalPropertyRefusalNamesTheProperties(): void {
		$exception = new PortalPropertyRefusedException(['status', 'behandelaar']);

		$this->assertSame('The portal may not change status, behandelaar; nothing was written.', $exception->getMessage());
		$this->assertSame(['status', 'behandelaar'], $exception->getProperties());
	}//end testAPortalPropertyRefusalNamesTheProperties()

	/**
	 * A manual entity refusal keeps its reason, its message empty unless
	 * given.
	 *
	 * @return void
	 */
	public function testAManualEntityRefusalKeepsItsReason(): void {
		$previous  = new RuntimeException('preg');
		$exception = new ManualEntityException(ManualEntityException::REASON_REGEX_COMPILE_FAILURE, 'The pattern does not compile.', $previous);

		$this->assertSame('regex_compile_failure', $exception->getReason());
		$this->assertSame('The pattern does not compile.', $exception->getMessage());
		$this->assertSame($previous, $exception->getPrevious());
		$this->assertSame('', (new ManualEntityException(ManualEntityException::REASON_FORBIDDEN))->getMessage());
	}//end testAManualEntityRefusalKeepsItsReason()

	/**
	 * An unresolved resolver value is a 404 keeping the value it resolved to.
	 *
	 * @return void
	 */
	public function testAnUnresolvedValueIsA404(): void {
		$previous  = new \Exception('lookup');
		$exception = new PropertyNotFoundException(new ResolverConfigKey('dossiq', 'title_property'), 'titel', 'zaak', $previous);

		$this->assertInstanceOf(UnresolvedValueException::class, $exception);
		$this->assertSame(404, $exception->getCode());
		$this->assertSame('titel', $exception->getResolvedValue());
		$this->assertSame($previous, $exception->getPrevious());
	}//end testAnUnresolvedValueIsA404()
}//end class
