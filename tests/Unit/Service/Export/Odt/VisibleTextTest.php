<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * VisibleText directly: the text a reader sees in an HTML fragment, whitespace collapsed, script and style left out.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Export\Odt;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DOMDocument;
use DOMNode;
use OCA\OpenRegister\Service\Export\Odt\VisibleText;
use PHPUnit\Framework\TestCase;

class VisibleTextTest extends TestCase
{
    private function body(string $html): DOMNode
    {
        $doc = new DOMDocument();
        $doc->loadHTML('<?xml encoding="utf-8"?><html><body><div id="root">' . $html . '</div></body></html>', LIBXML_NOERROR);

        return $doc->getElementById('root');
    }

    public function testNestedTextIsJoinedAndWhitespaceCollapsed(): void
    {
        $text = (new VisibleText())->read($this->body("  <p>Hallo\n\t <b>wereld</b></p>   <span>en  meer</span> "));

        $this->assertSame('Hallo wereld en meer', $text);
    }

    public function testScriptAndStyleAreLeftOut(): void
    {
        $text = (new VisibleText())->read($this->body('<style>p{color:red}</style>Zichtbaar<script>alert(1)</script> <SCRIPT>x()</SCRIPT>tekst'));

        $this->assertSame('Zichtbaar tekst', $text);
    }

    public function testScriptAndStyleTextNodesBuiltThroughTheDomAreLeftOut(): void
    {
        // The HTML parser stores script/style content as CDATA; a DOM built in code holds plain text nodes.
        $doc  = new DOMDocument();
        $root = $doc->createElement('div');
        foreach (['style' => 'p{color:red}', 'STYLE' => 'x', 'script' => 'alert(1)', 'p' => 'Leesbaar'] as $tag => $content) {
            $element = $doc->createElement($tag);
            $element->appendChild($doc->createTextNode($content));
            $root->appendChild($element);
        }

        $this->assertSame('Leesbaar', (new VisibleText())->read($root));
    }

    public function testEmptyNodeReadsAsEmptyString(): void
    {
        $this->assertSame('', (new VisibleText())->read($this->body('<p>   </p>')));
    }

    public function testNonBreakingAndUnicodeWhitespaceCollapse(): void
    {
        $this->assertSame('één twee', (new VisibleText())->read($this->body("één\u{2003}\u{2003}twee")));
    }
}
