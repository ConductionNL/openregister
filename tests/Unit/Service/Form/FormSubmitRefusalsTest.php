<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Form;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use Exception;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\DraftAlreadyLeftException;
use OCA\OpenRegister\Exception\FormSubmitRefusedException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\Core\FormPayloadFindingsInterface;
use OCA\OpenRegister\Service\Form\FormSubmitRefusals;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A failed submit is answered with the right refusal: 422, 403, 404 or 503.
 */
#[CoversClass(FormSubmitRefusals::class)]
#[UsesClass(FormSubmitRefusedException::class)]
class FormSubmitRefusalsTest extends TestCase {

	private FormPayloadFindingsInterface&MockObject $findings;

	private LoggerInterface&MockObject $logger;

	private FormSubmitRefusals $refusals;

	protected function setUp(): void {
		parent::setUp();
		$this->findings = $this->createMock(FormPayloadFindingsInterface::class);
		$this->logger   = $this->createMock(LoggerInterface::class);
		$l10n           = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$this->refusals = new FormSubmitRefusals($this->findings, $l10n, $this->logger);
	}

	/**
	 * A plan as the submit builds it.
	 *
	 * @return array<string, mixed>
	 */
	private function plan(bool $named = false, ?string $as = null): array {
		$schema = new Schema();
		$schema->setSlug('requests');

		return ['schema' => $schema, 'named' => $named, 'as' => $as];
	}

	public function testARefusalThatIsAlreadyOneIsReturnedAsItIs(): void {
		$refusal = new FormSubmitRefusedException(message: 'no', status: 409);

		$this->assertSame($refusal, $this->refusals->refusalFor($refusal, $this->plan()));
	}

	public function testALeftDraftAnswersWith404(): void {
		$refusal = $this->refusals->refusalFor(new DraftAlreadyLeftException('left'), $this->plan());

		$this->assertSame(404, $refusal->getStatus());
		$this->assertSame('This draft does not exist.', $refusal->getMessage());
	}

	public function testAPayloadRefusalAnswersWith422AndTheFindingsOfTheNamedWrite(): void {
		$exception = new Exception('invalid');
		$findings  = [['property' => 'name', 'code' => 'required', 'message' => 'Required']];
		$this->findings->method('isPayloadRefusal')->with($exception)->willReturn(true);
		$this->findings->expects($this->once())->method('fromThrowable')->with($exception, 'applicant')->willReturn($findings);

		$refusal = $this->refusals->refusalFor($exception, $this->plan(named: true, as: 'applicant'));

		$this->assertSame(422, $refusal->getStatus());
		$this->assertSame($findings, $refusal->getFindings());
	}

	public function testAPayloadRefusalOfAnUnnamedWriteAsksForNoWriteLabel(): void {
		$exception = new Exception('invalid');
		$this->findings->method('isPayloadRefusal')->willReturn(true);
		$this->findings->expects($this->once())->method('fromThrowable')->with($exception, null)->willReturn([]);

		$this->refusals->refusalFor($exception, $this->plan(named: false, as: 'ignored'));
	}

	public function testAnUnauthorizedWriteAnswersWith403AndANotAllowedFinding(): void {
		$this->findings->method('isPayloadRefusal')->willReturn(false);

		$refusal = $this->refusals->refusalFor(new NotAuthorizedException('nope'), $this->plan());

		$this->assertSame(403, $refusal->getStatus());
		$this->assertSame('not-allowed', $refusal->getFindings()[0]['code']);
		$this->assertSame('You may not send this form.', $refusal->getFindings()[0]['message']);
	}

	public function testAnyOtherFailureAnswersWith503AndIsLogged(): void {
		$this->findings->method('isPayloadRefusal')->willReturn(false);
		$this->logger->expects($this->once())->method('error')->with(
			'[FormSubmitService] A submit could not reach its destination',
			['schema' => 'requests', 'exception' => 'db down']
		);

		$refusal = $this->refusals->refusalFor(new Exception('db down'), $this->plan());

		$this->assertSame(503, $refusal->getStatus());
		$this->assertSame([], $refusal->getFindings());
	}

	public function testPayloadRefusedCarriesTheGivenFindings(): void {
		$findings = [['property' => 'a', 'code' => 'x', 'message' => 'y']];

		$refusal = $this->refusals->payloadRefused($findings);

		$this->assertSame(422, $refusal->getStatus());
		$this->assertSame($findings, $refusal->getFindings());
	}

	public function testTheWriteLabelIsTheNameOnlyForANamedWrite(): void {
		$this->assertSame('applicant', $this->refusals->writeLabelOf($this->plan(named: true, as: 'applicant')));
		$this->assertNull($this->refusals->writeLabelOf($this->plan(named: false, as: 'applicant')));
	}
}
