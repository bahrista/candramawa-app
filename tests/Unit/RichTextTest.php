<?php

namespace Tests\Unit;

use App\Support\RichText;
use Tests\TestCase;

class RichTextTest extends TestCase
{
    public function test_formatting_is_kept(): void
    {
        $html = '<h2>Tone</h2><p>Be <strong>warm</strong> and <em>clear</em>.</p><ul><li>One</li><li>Two</li></ul><blockquote>Quote</blockquote>';

        $this->assertSame($html, RichText::clean($html));
    }

    public function test_scripts_handlers_and_unsafe_links_are_removed(): void
    {
        $clean = RichText::clean('<p onclick="x()">Hi <script>alert(1)</script><a href="javascript:alert(1)">bad</a> <a href="https://example.com">ok</a> <iframe src="https://evil.test"></iframe><style>p{}</style></p>');

        $this->assertStringNotContainsString('script', $clean);
        $this->assertStringNotContainsString('onclick', $clean);
        $this->assertStringNotContainsString('javascript:', $clean);
        $this->assertStringNotContainsString('iframe', $clean);
        $this->assertStringContainsString('href="https://example.com"', $clean);
    }

    public function test_only_pictures_uploaded_through_the_editor_survive(): void
    {
        $own = '/editor-images/'.str_repeat('a', 40).'.png';
        $clean = RichText::clean('<p>x</p><img src="'.$own.'" alt="a"><img src="https://evil.test/track.png" alt="b"><img src="data:image/png;base64,AAAA" alt="c">');

        $this->assertStringContainsString($own, $clean);
        $this->assertStringNotContainsString('evil.test', $clean);
        $this->assertStringNotContainsString('data:', $clean);
    }

    public function test_an_empty_editor_is_nothing(): void
    {
        $this->assertNull(RichText::clean('<p></p>'));
        $this->assertNull(RichText::clean('  '));
        $this->assertNull(RichText::clean(null));
    }

    public function test_old_plain_text_becomes_paragraphs_and_is_escaped(): void
    {
        $this->assertSame('<p>First line<br>second line</p><p>New paragraph &lt;b&gt;</p>', RichText::toEditable("First line\nsecond line\n\nNew paragraph <b>"));
        $this->assertNull(RichText::toEditable(''));
    }

    public function test_text_excerpt_and_length_rule(): void
    {
        $this->assertSame('One Two', RichText::excerpt('<p>One</p><p>Two</p>'));
        $this->assertSame('Hi there', RichText::excerpt("Hi\nthere"));

        $messages = [];
        RichText::maxLength(5)('brief', '<p>123456</p>', function (string $m) use (&$messages) {
            $messages[] = $m;
        });
        RichText::maxLength(5)('brief', '<p>12345</p>', function (string $m) use (&$messages) {
            $messages[] = $m;
        });
        $this->assertCount(1, $messages);
    }

    public function test_kreata_formatting_colors_highlights_alignment_and_tables_survive_while_unsafe_css_is_stripped(): void
    {
        $html = '<h4>Sub</h4><p style="text-align:center;"><s>Old</s> <span style="color:#f6821f;">Orange</span> <mark style="background-color:#fef08a;">Hi</mark></p><table><thead><tr><th>Col</th></tr></thead><tbody><tr><td>Val</td></tr></tbody></table><hr />';
        $clean = RichText::clean($html);

        $this->assertStringContainsString('<h4>Sub</h4>', $clean);
        $this->assertStringContainsString('text-align:center', $clean);
        $this->assertStringContainsString('<s>Old</s>', $clean);
        $this->assertStringContainsString('color:#f6821f', $clean);
        $this->assertStringContainsString('<mark style="background-color:#fef08a;">Hi</mark>', $clean);
        $this->assertStringContainsString('<table><thead><tr><th>Col</th></tr></thead><tbody><tr><td>Val</td></tr></tbody></table>', $clean);
        $this->assertStringContainsString('<hr', $clean);

        $unsafe = RichText::clean('<p style="position:fixed;background-image:url(https://evil.test/x.png);color:#111111;">Safe</p>');
        $this->assertStringNotContainsString('position', $unsafe);
        $this->assertStringNotContainsString('background-image', $unsafe);
        $this->assertStringContainsString('color:#111111', $unsafe);
    }
}
