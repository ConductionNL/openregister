<?php

/**
 * Unit tests for ToolGrantCodec — the legacy grant grammar, in one place.
 *
 * 🔴 The property these tests exist for: a grant string round-trips through the
 * codec with its MEANING intact. The codec is the only thing that knows the
 * grammar — `{app}.{subject}.{action}`, `{app}.{name}`, and the
 * `?key=value&other=in:a,b` constraints — and every consumer reads coordinates
 * from it instead of splitting an id itself. A constraint lost in that trip does
 * not error; it silently widens a grant from one flow to every flow.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Capability
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/structured-tool-grants/spec.md#requirement-the-legacy-grant-grammar-lives-in-exactly-one-place
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Capability;

use OCA\OpenRegister\Service\Capability\ToolGrantCodec;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the grant grammar codec.
 *
 * @spec openspec/specs/structured-tool-grants/spec.md#requirement-the-legacy-grant-grammar-lives-in-exactly-one-place
 */
class ToolGrantCodecTest extends TestCase {
	/**
	 * A three-segment id is already structured: app, subject, action.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/structured-tool-grants/spec.md#requirement-the-legacy-grant-grammar-lives-in-exactly-one-place
	 */
	public function testDottedIdYieldsItsOwnCoordinates(): void {
		[$app, $subject, $action, $entry] = ToolGrantCodec::coordinatesFor(
			grant: 'pipelinq.lead.search'
		);

		$this->assertSame('pipelinq', $app);
		$this->assertSame('lead', $subject);
		$this->assertSame('search', $action);
		$this->assertSame('pipelinq.lead.search', $entry);
	}//end testDottedIdYieldsItsOwnCoordinates()

	/**
	 * A two-segment id is a CAPABILITY: the name is both subject and action.
	 *
	 * Splitting it into a verb and a noun is what produced subjects like "fetch"
	 * out of `webFetch` — a row named after half a word.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/structured-tool-grants/spec.md#requirement-the-legacy-grant-grammar-lives-in-exactly-one-place
	 */
	public function testHandWrittenIdIsBothSubjectAndAction(): void {
		[$app, $subject, $action, $entry] = ToolGrantCodec::coordinatesFor(
			grant: 'hermiq.listFiles'
		);

		$this->assertSame('hermiq', $app);
		$this->assertSame('listFiles', $subject);
		$this->assertSame('listFiles', $action);

		// 🔴 The id is CARRIED. Rebuilding it from the coordinates above would
		// give `hermiq.listFiles.listFiles`, which is not a tool.
		$this->assertSame('hermiq.listFiles', $entry);
	}//end testHandWrittenIdIsBothSubjectAndAction()

	/**
	 * A deeper id keeps its middle segments in the subject.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/structured-tool-grants/spec.md#requirement-the-legacy-grant-grammar-lives-in-exactly-one-place
	 */
	public function testDeepIdKeepsItsMiddleSegments(): void {
		[$app, $subject, $action] = ToolGrantCodec::coordinatesFor(
			grant: 'openregister.contact.address.update'
		);

		$this->assertSame('openregister', $app);
		$this->assertSame('contact.address', $subject);
		$this->assertSame('update', $action);
	}//end testDeepIdKeepsItsMiddleSegments()

	/**
	 * Constraints survive the split, and the id no longer carries them.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/structured-tool-grants/spec.md#scenario-two-constrained-grants-for-one-tool-both-survive
	 */
	public function testConstraintsAreParsedOffTheId(): void {
		[$app, $subject, $action, $entry] = ToolGrantCodec::coordinatesFor(
			grant: 'hermiq.runFlow?flowId=A'
		);

		$this->assertSame('hermiq', $app);
		$this->assertSame('runFlow', $subject);
		$this->assertSame('runFlow', $action);
		$this->assertSame(['id' => 'hermiq.runFlow', 'args' => ['flowId' => 'A']], $entry);
	}//end testConstraintsAreParsedOffTheId()

	/**
	 * `in:` names a closed value set and reads back as a list.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/structured-tool-grants/spec.md#requirement-the-legacy-grant-grammar-lives-in-exactly-one-place
	 */
	public function testInListConstraintBecomesAnArray(): void {
		$args = ToolGrantCodec::parseConstraints(query: 'status=in:open,won&owner=me');

		$this->assertSame(['status' => ['open', 'won'], 'owner' => 'me'], $args);
	}//end testInListConstraintBecomesAnArray()

	/**
	 * A malformed constraint pair is dropped rather than stored as a key.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/structured-tool-grants/spec.md#requirement-the-legacy-grant-grammar-lives-in-exactly-one-place
	 */
	public function testConstraintWithoutAValueIsDropped(): void {
		$this->assertSame([], ToolGrantCodec::parseConstraints(query: 'flowId'));
		$this->assertSame([], ToolGrantCodec::parseConstraints(query: ''));
		$this->assertSame(
			['flowId' => 'A'],
			ToolGrantCodec::parseConstraints(query: '&flowId=A&')
		);
	}//end testConstraintWithoutAValueIsDropped()

	/**
	 * A value containing `=` keeps it — only the FIRST `=` separates.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/structured-tool-grants/spec.md#requirement-the-legacy-grant-grammar-lives-in-exactly-one-place
	 */
	public function testOnlyTheFirstEqualsSeparates(): void {
		$this->assertSame(
			['filter' => 'a=b'],
			ToolGrantCodec::parseConstraints(query: 'filter=a=b')
		);
	}//end testOnlyTheFirstEqualsSeparates()

	/**
	 * An unconstrained grant stays a plain string, not a one-key map.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/structured-tool-grants/spec.md#requirement-tool-grants-are-a-structure-in-the-domain-and-a-list-in-storage
	 */
	public function testEntryForKeepsAnUnconstrainedGrantAsAString(): void {
		$this->assertSame('hermiq.listFiles', ToolGrantCodec::entryFor(id: 'hermiq.listFiles', args: []));
		$this->assertSame(
			['id' => 'hermiq.runFlow', 'args' => ['flowId' => 'A']],
			ToolGrantCodec::entryFor(id: 'hermiq.runFlow', args: ['flowId' => 'A'])
		);
	}//end testEntryForKeepsAnUnconstrainedGrantAsAString()

	/**
	 * A constrained entry renders back into the grammar it was read from.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/structured-tool-grants/spec.md#requirement-the-legacy-grant-grammar-lives-in-exactly-one-place
	 */
	public function testGrantStringRendersConstraintsBack(): void {
		$this->assertSame(
			'hermiq.runFlow?flowId=A',
			ToolGrantCodec::grantStringFor(entry: ['id' => 'hermiq.runFlow', 'args' => ['flowId' => 'A']])
		);

		$this->assertSame(
			'pipelinq.lead.search?status=in:open,won',
			ToolGrantCodec::grantStringFor(
				entry: ['id' => 'pipelinq.lead.search', 'args' => ['status' => ['open', 'won']]]
			)
		);
	}//end testGrantStringRendersConstraintsBack()

	/**
	 * Parse then render returns the original grant, constraints included.
	 *
	 * The round trip is the whole contract: the read path and the write path are
	 * different methods, and a constraint that survives one but not the other
	 * widens the grant on the next save.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/structured-tool-grants/spec.md#scenario-a-grant-round-trips-without-losing-its-identity
	 */
	public function testEveryShapeRoundTrips(): void {
		$grants = [
			'hermiq.listFiles',
			'pipelinq.lead.search',
			'openregister.contact.address.update',
			'hermiq.runFlow?flowId=A',
			'pipelinq.lead.search?status=in:open,won',
		];

		foreach ($grants as $grant) {
			[, , , $entry] = ToolGrantCodec::coordinatesFor(grant: $grant);

			$this->assertSame(
				$grant,
				ToolGrantCodec::grantStringFor(entry: $entry),
				"$grant must survive the round trip unchanged"
			);
		}
	}//end testEveryShapeRoundTrips()

	/**
	 * An entry that cannot name its tool is DROPPED, never defaulted.
	 *
	 * Inventing `{app}.{subject}.{action}` for it would resolve to a tool id that
	 * may not exist — or worse, to one that does and was never granted.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/structured-tool-grants/spec.md#requirement-tool-grants-are-a-structure-in-the-domain-and-a-list-in-storage
	 */
	public function testAnEntryWithoutAnIdIsDropped(): void {
		$this->assertNull(ToolGrantCodec::sanitiseEntry(entry: ['args' => ['flowId' => 'A']]));
		$this->assertNull(ToolGrantCodec::sanitiseEntry(entry: ['id' => '']));
		$this->assertNull(ToolGrantCodec::sanitiseEntry(entry: ['id' => 123]));
		$this->assertNull(ToolGrantCodec::sanitiseEntry(entry: ''));
		$this->assertNull(ToolGrantCodec::sanitiseEntry(entry: null));
		$this->assertNull(ToolGrantCodec::sanitiseEntry(entry: 42));
	}//end testAnEntryWithoutAnIdIsDropped()

	/**
	 * A usable entry is normalised: no args means the bare id.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/structured-tool-grants/spec.md#requirement-tool-grants-are-a-structure-in-the-domain-and-a-list-in-storage
	 */
	public function testSanitiseNormalisesAnArgumentlessEntry(): void {
		$this->assertSame('hermiq.listFiles', ToolGrantCodec::sanitiseEntry(entry: 'hermiq.listFiles'));
		$this->assertSame('hermiq.listFiles', ToolGrantCodec::sanitiseEntry(entry: ['id' => 'hermiq.listFiles']));
		$this->assertSame(
			'hermiq.listFiles',
			ToolGrantCodec::sanitiseEntry(entry: ['id' => 'hermiq.listFiles', 'args' => 'not-an-array'])
		);
		$this->assertSame(
			['id' => 'hermiq.runFlow', 'args' => ['flowId' => 'A']],
			ToolGrantCodec::sanitiseEntry(entry: ['id' => 'hermiq.runFlow', 'args' => ['flowId' => 'A']])
		);
	}//end testSanitiseNormalisesAnArgumentlessEntry()

	/**
	 * An object entry without arguments, or with an empty list of them, renders as its bare id.
	 *
	 * @return void
	 */
	public function testAnEntryWithoutArgumentsRendersAsItsBareId(): void {
		$this->assertSame('hermiq.listFiles', ToolGrantCodec::grantStringFor(entry: ['id' => 'hermiq.listFiles']));
		$this->assertSame('hermiq.listFiles', ToolGrantCodec::grantStringFor(entry: ['id' => 'hermiq.listFiles', 'args' => []]));
	}//end testAnEntryWithoutArgumentsRendersAsItsBareId()

	/**
	 * A derived id yields its action; any other shape yields none.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/structured-tool-grants/spec.md#requirement-the-legacy-grant-grammar-lives-in-exactly-one-place
	 */
	public function testTheDerivedActionIsReadFromAThreeSegmentIdOnly(): void {
		$this->assertSame(expected: 'delete', actual: (new ToolGrantCodec())->derivedActionOf(id: 'openregister.case.delete'));
		$this->assertNull(actual: (new ToolGrantCodec())->derivedActionOf(id: 'hermiq.sendMail'));
		$this->assertNull(actual: (new ToolGrantCodec())->derivedActionOf(id: 'my.app.case.delete'));
		$this->assertSame(expected: ['my', 'app', 'case', 'delete'], actual: (new ToolGrantCodec())->segmentsOf(id: 'my.app.case.delete'));
	}//end testTheDerivedActionIsReadFromAThreeSegmentIdOnly()
	/**
	 * The codec and the resolver read a constrained grant through one parser.
	 *
	 * @spec openspec/specs/structured-tool-grants/spec.md#requirement-the-legacy-grant-grammar-lives-in-exactly-one-place
	 *
	 * @return void
	 */
	public function testTheCodecAndTheResolverReadConstraintsThroughOneParser(): void {
		[, , , $entry] = ToolGrantCodec::coordinatesFor(grant: 'openregister.case.search?status=in:open,won');

		$this->assertSame(expected: ['id' => 'openregister.case.search', 'args' => ['status' => ['open', 'won']]], actual: $entry);
		$this->assertSame(
			expected: ['status' => ['mode' => 'set', 'values' => ['open', 'won']]],
			actual: ToolGrantCodec::parseConstraintSet(query: 'status=in:open,won')
		);
		$this->assertSame(
			expected: ['openregister.case.search', 'status=in:open,won'],
			actual: ToolGrantCodec::splitGrantQuery(grant: 'openregister.case.search?status=in:open,won#noapproval')
		);
	}//end testTheCodecAndTheResolverReadConstraintsThroughOneParser()

	/**
	 * A waived grant's closed set reads without the waiver fragment, and the waiver survives on the entry.
	 *
	 * @spec openspec/specs/structured-tool-grants/spec.md#requirement-the-legacy-grant-grammar-lives-in-exactly-one-place
	 *
	 * @return void
	 */
	public function testAWaivedGrantsClosedSetReadsWithoutTheFragment(): void {
		$grant = 'openregister.case.search?status=in:a,b#noapproval';

		[, , , $entry] = ToolGrantCodec::coordinatesFor(grant: $grant);

		$this->assertSame(expected: ['a', 'b'], actual: $entry['args']['status']);
		$this->assertTrue(condition: $entry['waived']);
		$this->assertSame(expected: $grant, actual: ToolGrantCodec::grantStringFor(entry: $entry));
	}//end testAWaivedGrantsClosedSetReadsWithoutTheFragment()

	/**
	 * A decoded value that holds the grammar's own characters is encoded again when rendered.
	 *
	 * The parser URL-decodes keys and values; rendering them back raw would let
	 * `a%26b` re-read as two pairs, `x%2Cy` as two set members and a pinned
	 * `in%3Ax` as a closed set, so the grant would change on every save.
	 *
	 * @spec openspec/specs/structured-tool-grants/spec.md#scenario-a-grant-round-trips-without-losing-its-identity
	 *
	 * @return void
	 */
	public function testEncodedValuesSurviveTheRoundTrip(): void {
		$grants = [
			'hermiq.sendMail?subject=a%26b',
			'pipelinq.lead.search?status=in:x%2Cy,z',
			'hermiq.runFlow?flowId=in%3Ax',
			'hermiq.runFlow?flowId=100%25#noapproval',
		];

		foreach ($grants as $grant) {
			[, , , $entry] = ToolGrantCodec::coordinatesFor(grant: $grant);
			$rendered      = ToolGrantCodec::grantStringFor(entry: $entry);
			[, , , $again] = ToolGrantCodec::coordinatesFor(grant: $rendered);

			$this->assertSame(expected: $grant, actual: $rendered, message: "$grant must render back unchanged");
			$this->assertSame(expected: $entry, actual: $again, message: "$grant must read back to the same entry");
		}

		[, , , $entry] = ToolGrantCodec::coordinatesFor(grant: 'hermiq.sendMail?subject=a%26b');
		$this->assertSame(expected: ['subject' => 'a&b'], actual: $entry['args']);
	}//end testEncodedValuesSurviveTheRoundTrip()
}//end class
