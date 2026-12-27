<?php

declare(strict_types=1);

/**
 * The reading side of the "Invite to a survey" step: rendered config values, durations and the request it sends.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 *
 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-004-an-invitation-is-fired-by-a-rule-with-a-delay-and-a-fatigue-limit
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\Nodes\SurveyInviteRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * SurveyInviteRequest on its own.
 */
#[CoversClass(SurveyInviteRequest::class)]
#[UsesClass(FlowNodeCall::class)]
class SurveyInviteRequestTest extends TestCase {

	/**
	 * A bare number is seconds from now; text that does not read as a duration is null.
	 *
	 * @return void
	 */
	public function testAfterReadsSecondsAndRefusesNonsense(): void {
		$requests = new SurveyInviteRequest();

		$moment = $requests->after(duration: '3600');
		$this->assertNotNull($moment);
		$this->assertEqualsWithDelta(time() + 3600, $moment->getTimestamp(), 5);
		$this->assertNotNull($requests->after(duration: '3 days'));
		$this->assertNull($requests->after(duration: 'whenever'));
	}//end testAfterReadsSecondsAndRefusesNonsense()

	/**
	 * Without a configured subject the record's own id is the subject, and the default expiry applies.
	 *
	 * @return void
	 */
	public function testForRecordFallsBackToTheRecordIdAndDefaultExpiry(): void {
		$call = new FlowNodeCall(
			items: [],
			config: ['register' => 'zaken', 'survey' => 'tevredenheid', 'respondent' => '{{email}}'],
			context: ['triggeredBy' => 'admin']
		);

		$request = (new SurveyInviteRequest())->forRecord(json: ['id' => 'rec-1', 'email' => 'jan@example.org'], call: $call);

		$this->assertSame('zaken', $request->register);
		$this->assertSame('tevredenheid', $request->survey);
		$this->assertSame('rec-1', $request->subjectObject);
		$this->assertSame('jan@example.org', $request->respondent);
		$this->assertSame('admin', $request->minter);
		$this->assertNotSame('', $request->expiresAt);
	}//end testForRecordFallsBackToTheRecordIdAndDefaultExpiry()
}//end class
