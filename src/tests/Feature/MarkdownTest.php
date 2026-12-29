<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Support\Markdown;
use Tests\TestCase;

class MarkdownTest extends TestCase
{
    private const TABLE = "| Card | Price |\n| --- | --- |\n| GPU | 500 |";

    public function test_tables_are_rendered(): void
    {
        $html = Markdown::render(self::TABLE);

        $this->assertStringContainsString('<table>', $html);
        $this->assertStringContainsString('<th>Card</th>', $html);
        $this->assertStringContainsString('<td>500</td>', $html);
    }

    public function test_table_cells_stay_separate_words_in_plain_text(): void
    {
        $this->assertSame('Card Price GPU 500', Post::plainText(self::TABLE));
        $this->assertSame('Card Price GPU 500', Markdown::plain(self::TABLE));
    }

    public function test_strikethrough_is_rendered(): void
    {
        $this->assertStringContainsString('<del>gone</del>', Markdown::render('~~gone~~'));
    }

    public function test_bare_urls_become_links(): void
    {
        $this->assertStringContainsString(
            '<a href="https://example.com/a?b=1">https://example.com/a?b=1</a>.',
            Markdown::render('See https://example.com/a?b=1.'),
        );
        $this->assertStringContainsString(
            '<a href="https://www.example.com">www.example.com</a>',
            Markdown::render('See www.example.com'),
        );
    }

    public function test_plain_words_do_not_become_links(): void
    {
        $this->assertStringNotContainsString('<a ', Markdown::render('Edit config.php, then visit example.com or read http and https.'));
    }

    public function test_raw_html_is_still_stripped(): void
    {
        $html = Markdown::render("<script>alert(1)</script>\n\n| a |\n| - |\n| <img src=x onerror=alert(1)> |\n\n~~<b>x</b>~~");

        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringNotContainsString('<b>', $html);
    }

    public function test_javascript_links_are_still_blocked(): void
    {
        $html = Markdown::render("[x](javascript:alert(1))\n\n<javascript:alert(1)>\n\n| a |\n| - |\n| [y](javascript:alert(1)) |\n\njavascript://example.com/%0Aalert(1)");

        $this->assertStringNotContainsString('href="javascript:', $html);
    }
}
