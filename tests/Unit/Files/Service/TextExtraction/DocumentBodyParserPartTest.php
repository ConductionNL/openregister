<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

use DOMDocument;
use OCA\OpenRegister\Files\Service\TextExtraction\DocumentBodyParser;
use OCA\OpenRegister\Files\Service\TextExtraction\DocumentPart;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * DocumentBodyParser::parsePart called directly, one parser for several parts.
 *
 * A part without a body answers null; every call starts from a clean title, section list
 * and truncation flag, so a parser reused across parts never carries one into the next.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Files\Service\TextExtraction\DocumentBodyParser::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\DocumentPart::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\DocumentContentReader::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\DocumentStyleMap::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\OoxmlElements::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\InlineReadRun::class)]
class DocumentBodyParserPartTest extends TestCase {

	private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

	public function testTitleHeadingAndParagraphAreRead(): void {
		$result = (new DocumentBodyParser())->parsePart($this->part($this->titled()));

		$this->assertSame(
			[
				'title'     => 'Besluit',
				'sections'  => [['heading' => 'Aanleiding', 'level' => 1, 'blocks' => [['type' => 'paragraph', 'text' => 'Tekst een.']]]],
				'truncated' => false,
			],
			$result
		);
	}

	public function testAReusedParserStartsEveryPartFresh(): void {
		$parser = new DocumentBodyParser();
		$parser->parsePart($this->part($this->titled()));

		$result = $parser->parsePart($this->part('<w:p><w:r><w:t>Alleen tekst.</w:t></w:r></w:p>'));

		$this->assertSame(
			[
				'title'     => '',
				'sections'  => [['heading' => '', 'level' => 0, 'blocks' => [['type' => 'paragraph', 'text' => 'Alleen tekst.']]]],
				'truncated' => false,
			],
			$result
		);
	}

	public function testAReusedParserTakesTheNextPartsTitleToo(): void {
		$parser = new DocumentBodyParser();
		$parser->parsePart($this->part($this->titled()));

		$this->assertSame('Besluit', $parser->parsePart($this->part($this->titled()))['title']);
	}

	public function testAnEmptyBodyHasNoSections(): void {
		$this->assertSame(
			['title' => '', 'sections' => [], 'truncated' => false],
			(new DocumentBodyParser())->parsePart($this->part(''))
		);
	}

	public function testAPartWithoutABodyIsNull(): void {
		$dom = new DOMDocument();
		$dom->loadXML('<w:document xmlns:w="' . self::W . '"/>');

		$this->assertNull((new DocumentBodyParser())->parsePart(new DocumentPart($dom, null, null, [])));
	}

	/**
	 * A body with a title, a level-1 heading and a paragraph.
	 *
	 * @return string The body XML.
	 */
	private function titled(): string {
		return '<w:p><w:pPr><w:pStyle w:val="Title"/></w:pPr><w:r><w:t>Besluit</w:t></w:r></w:p>'
			. '<w:p><w:pPr><w:pStyle w:val="Heading1"/></w:pPr><w:r><w:t>Aanleiding</w:t></w:r></w:p>'
			. '<w:p><w:r><w:t>Tekst een.</w:t></w:r></w:p>';
	}

	/**
	 * A document part with the given body content.
	 *
	 * @param string $body The body's inner XML.
	 *
	 * @return DocumentPart
	 */
	private function part(string $body): DocumentPart {
		$dom = new DOMDocument();
		$dom->loadXML('<w:document xmlns:w="' . self::W . '"><w:body>' . $body . '</w:body></w:document>');
		return new DocumentPart($dom, null, null, []);
	}
}
