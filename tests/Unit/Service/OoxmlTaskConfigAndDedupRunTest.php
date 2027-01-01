<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct test of OoxmlElements (children by local name across namespaces,
 * attributes, `val` child values, digit-only integers, relationship
 * attributes), TaskConfigCommon (outcome key, rendered title and values,
 * heartbeat floor, subject anchor, comma lists, representative item) and
 * DedupRun copies with their config, objects and payloads.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use DOMDocument;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Files\Service\TextExtraction\OoxmlElements;
use OCA\OpenRegister\Search\Service\Quality\DedupConfig;
use OCA\OpenRegister\Search\Service\Quality\DedupRun;
use OCA\OpenRegister\Service\Flow\Nodes\TaskConfigCommon;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Files\Service\TextExtraction\OoxmlElements::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\TaskConfigCommon::class)]
#[CoversClass(\OCA\OpenRegister\Search\Service\Quality\DedupRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowValueRenderer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowValueTemplate::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Quality\DedupConfig::class)]
final class OoxmlTaskConfigAndDedupRunTest extends TestCase {

	private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
	private const R = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

	private function document(): DOMDocument {
		$doc = new DOMDocument();
		$doc->loadXML(
			'<w:document xmlns:w="' . self::W . '" xmlns:r="' . self::R . '" xmlns:x="urn:other">'
			. '<w:body><w:p><w:pPr><w:pStyle w:val="Heading1"/></w:pPr><w:r>a</w:r>text<w:r>b</w:r></w:p>'
			. '<w:hyperlink x:id="nope" r:id="rId7" w:anchor="top"/></w:body></w:document>'
		);
		return $doc;
	}//end document()

	public function testChildrenMatchTheLocalNameOnly(): void {
		$el   = new OoxmlElements();
		$doc  = $this->document();
		$para = $el->firstDescendant($doc, 'p');

		$this->assertSame('p', $para->localName);
		$this->assertCount(2, $el->children($para, 'r'));
		$this->assertSame('a', $el->child($para, 'r')->textContent);
		$this->assertSame([], $el->children(null, 'r'));
		$this->assertNull($el->child($para, 'tbl'));
		$this->assertNull($el->firstDescendant($doc, 'tbl'));
		$this->assertSame('body', $el->firstDescendant($doc->documentElement, 'body')->localName);
	}//end testChildrenMatchTheLocalNameOnly()

	public function testAttributesAndValues(): void {
		$el   = new OoxmlElements();
		$doc  = $this->document();
		$pPr  = $el->firstDescendant($doc, 'pPr');
		$link = $el->firstDescendant($doc, 'hyperlink');

		$this->assertSame('Heading1', $el->childValue($pPr, 'pStyle'));
		$this->assertSame('', $el->childValue($pPr, 'jc'));
		$this->assertSame('', $el->childValue(null, 'pStyle'));
		$this->assertSame('top', $el->attribute($link, 'anchor'));
		$this->assertSame('', $el->attribute($link, 'missing'));
		$this->assertSame('', $el->attribute(null, 'anchor'));

		$this->assertSame('rId7', $el->relationshipAttribute($link, ['embed', 'id']));
		$this->assertSame('', $el->relationshipAttribute($link, ['anchor']));
	}//end testAttributesAndValues()

	public function testIntegerTakesDigitsOnly(): void {
		$el = new OoxmlElements();

		$this->assertSame(12, $el->integer('12'));
		$this->assertSame(0, $el->integer('0'));
		$this->assertNull($el->integer(''));
		$this->assertNull($el->integer('-3'));
		$this->assertNull($el->integer('1.5'));
		$this->assertNull($el->integer(' 4'));
	}//end testIntegerTakesDigitsOnly()

	public function testOutcomeKeyTitleAndRenderedValues(): void {
		$common = new TaskConfigCommon('decision');
		$items  = ['skip', ['json' => ['name' => 'Anna']], ['json' => ['name' => 'Bo']]];

		$this->assertSame('decision', $common->outcomeKey([]));
		$this->assertSame('decision', $common->outcomeKey(['outcomeKey' => '  ']));
		$this->assertSame('verdict', $common->outcomeKey(['outcomeKey' => ' verdict ']));

		$this->assertSame('Review Anna', $common->renderedTitle(['title' => ' Review {{name}} '], $items));
		$this->assertSame('', $common->renderedTitle([], $items));
		$this->assertSame(['name' => 'Anna'], $common->representativeJson($items));
		$this->assertSame([], $common->representativeJson(['a', 3]));
		$this->assertSame([], $common->representativeJson([['other' => 1]]));

		$json = ['name' => 'Anna', 'tags' => ['a'], 'blank' => '  '];
		$this->assertNull($common->renderedOrNull(null, $json));
		$this->assertSame('Anna', $common->renderedOrNull(' {{name}} ', $json));
		$this->assertNull($common->renderedOrNull('{{tags}}', $json));
		$this->assertNull($common->renderedOrNull('{{blank}}', $json));
		$this->assertSame('7', $common->renderedOrNull(7, $json));
	}//end testOutcomeKeyTitleAndRenderedValues()

	public function testHeartbeatHasAFloorOfFiveMinutes(): void {
		$common = new TaskConfigCommon('decision');
		$minutesFromNow = static fn (DateTime $at): int => (int) round(($at->getTimestamp() - time()) / 60);

		$this->assertSame(15, $minutesFromNow($common->heartbeatAt([])));
		$this->assertSame(5, $minutesFromNow($common->heartbeatAt(['heartbeatMinutes' => 1])));
		$this->assertSame(5, $minutesFromNow($common->heartbeatAt(['heartbeatMinutes' => 5])));
		$this->assertSame(30, $minutesFromNow($common->heartbeatAt(['heartbeatMinutes' => '30'])));
	}//end testHeartbeatHasAFloorOfFiveMinutes()

	public function testSubjectAnchorAndLists(): void {
		$common = new TaskConfigCommon('decision');

		$this->assertSame([], $common->subjectAnchor([]));
		$this->assertSame(
			['objectUuid' => 'u-1', 'registerId' => 3, 'schemaId' => 4],
			$common->subjectAnchor(['uuid' => 'top', '@self' => ['uuid' => ' u-1 ', 'id' => 'i', 'register' => '3', 'schema' => 4]])
		);
		$this->assertSame(
			['objectUuid' => 'top'],
			$common->subjectAnchor(['uuid' => 'top', '@self' => ['id' => 'i', 'register' => 'r']])
		);
		$this->assertSame(['objectUuid' => 'i'], $common->subjectAnchor(['@self' => ['id' => 'i', 'schema' => 'person']]));
		$this->assertSame([], $common->subjectAnchor(['@self' => ['uuid' => '  ']]));

		$this->assertSame(['a', 'b'], $common->listOf(' a, ,b '));
		$this->assertSame(['a', '3'], $common->listOf(['a', ['x'], 3, ' ', null]));
		$this->assertSame([], $common->listOf(5));
	}//end testSubjectAnchorAndLists()

	public function testDedupRunCopiesCarryConfigObjectsAndPayloads(): void {
		$run = new DedupRun('r', 's', null, 0.8);
		$this->assertSame([[], [], 0.0], [$run->getRules(), $run->getBlockingKeys(), $run->getCutOff()]);
		$this->assertSame([[], []], [$run->getObjects(), $run->getPayloads()]);

		$config     = new DedupConfig(['name' => 1.0], ['postcode'], 0.75);
		$configured = $run->withConfig($config);
		$this->assertNotSame($run, $configured);
		$this->assertSame(['name' => 1.0], $configured->getRules());
		$this->assertSame([['postcode'], 0.75], [$configured->getBlockingKeys(), $configured->getCutOff()]);
		$this->assertSame([], $run->getRules());

		$first = new ObjectEntity();
		$first->setUuid('u-1');
		$first->setObject(['name' => 'Anna']);
		$second = new ObjectEntity();
		$second->setUuid('u-2');

		$loaded = $configured->withObjects([$first, $second]);
		$this->assertSame([$first, $second], $loaded->getObjects());
		$this->assertSame(['u-1' => $first->getObject(), 'u-2' => $second->getObject()], $loaded->getPayloads());
		$this->assertSame('Anna', $loaded->getPayloads()['u-1']['name']);
		$this->assertSame(0.75, $loaded->getCutOff());
		$this->assertSame([], $configured->getObjects());
		$this->assertSame(['u-2'], array_keys($loaded->withObjects([$second])->getPayloads()));
		$this->assertSame(['r', 's', null, 0.8], [$loaded->register, $loaded->schema, $loaded->matchRules, $loaded->threshold]);
	}//end testDedupRunCopiesCarryConfigObjectsAndPayloads()
}//end class
