<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Post;
use App\Models\Series;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TopicFeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_category_feed_lists_only_its_published_main_feed_posts(): void
    {
        $category = Category::create(['name' => 'Retro']);
        $shown = Post::factory()->create(['title' => 'Shown']);
        $hidden = [
            Post::factory()->draft()->create(),
            Post::factory()->create(['published_at' => now()->addDay()]),
            Post::factory()->memes()->create(),
        ];
        foreach ([$shown, ...$hidden] as $post) {
            $post->categories()->attach($category);
        }
        $hidden[] = Post::factory()->create();

        $response = $this->get(route('categories.feed', $category))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/rss+xml; charset=UTF-8');

        $xml = $this->parse($response->getContent());
        $this->assertSame([route('posts.show', $shown)], $this->links($xml));
        $this->assertSame('Retro — '.config('app.name'), (string) $xml->channel->title);
        $this->assertSame(route('categories.show', $category), (string) $xml->channel->link);
        $this->assertSelfLink(route('categories.feed', $category), $xml);
    }

    public function test_series_feed_lists_only_its_published_posts_newest_first(): void
    {
        $series = Series::firstByName('Build log');
        $older = Post::factory()->inSeries($series, 1)->create(['created_at' => now()->subDays(2)]);
        $newer = Post::factory()->inSeries($series, 2)->create(['created_at' => now()->subDay()]);
        Post::factory()->inSeries($series, 3)->draft()->create();
        Post::factory()->inSeries($series, 4)->create(['published_at' => now()->addDay()]);
        Post::factory()->inSeries(Series::firstByName('Other'))->create();
        Post::factory()->create();

        $xml = $this->parse($this->get(route('series.feed', $series))->assertOk()->getContent());

        $this->assertSame([route('posts.show', $newer), route('posts.show', $older)], $this->links($xml));
        $this->assertSame('Build log — '.config('app.name'), (string) $xml->channel->title);
        $this->assertSame(route('series.show', $series), (string) $xml->channel->link);
        $this->assertSelfLink(route('series.feed', $series), $xml);
    }

    public function test_topic_feeds_stay_valid_xml_with_awkward_names(): void
    {
        $name = 'Cats & <Dogs> ]]> more';
        $category = Category::create(['name' => $name]);
        $series = Series::firstByName($name);
        $post = Post::factory()->for(User::factory()->create(['name' => $name]))
            ->inSeries($series)
            ->create(['title' => $name]);
        $post->categories()->attach($category);

        foreach ([route('categories.feed', $category), route('series.feed', $series)] as $url) {
            $xml = $this->parse($this->get($url)->assertOk()->getContent());

            $this->assertSame($name.' — '.config('app.name'), (string) $xml->channel->title);
            $this->assertSame($name, (string) $xml->channel->item->title);
            $this->assertSame($name, (string) $xml->channel->item->category);
            $this->assertSame($name, (string) $xml->channel->item->children('http://purl.org/dc/elements/1.1/')->creator);
        }
    }

    public function test_series_with_nothing_published_has_an_empty_feed_like_its_page(): void
    {
        $series = Series::firstByName('Not started');
        Post::factory()->inSeries($series)->draft()->create();

        $this->get(route('series.show', $series))->assertOk();
        $xml = $this->parse($this->get(route('series.feed', $series))->assertOk()->getContent());

        $this->assertSame([], $this->links($xml));
    }

    public function test_unknown_names_are_not_found(): void
    {
        $this->get('/categories/nope/feed.xml')->assertNotFound();
        $this->get('/series/nope/feed.xml')->assertNotFound();
    }

    public function test_topic_feed_is_cached_for_fifteen_minutes(): void
    {
        $category = Category::create(['name' => 'Cached']);
        $url = route('categories.feed', $category);
        $this->get($url)->assertOk();

        $post = Post::factory()->create();
        $post->categories()->attach($category);
        $this->assertSame([], $this->links($this->parse($this->get($url)->getContent())));

        $this->travel(16)->minutes();
        $this->assertSame([route('posts.show', $post)], $this->links($this->parse($this->get($url)->getContent())));
    }

    public function test_category_and_series_pages_link_to_their_feed(): void
    {
        $category = Category::create(['name' => 'Linked']);
        $series = Series::firstByName('Linked series');

        $pages = [
            [route('categories.show', $category), route('categories.feed', $category), 'Linked'],
            [route('series.show', $series), route('series.feed', $series), 'Linked series'],
        ];

        foreach ($pages as [$page, $feed, $name]) {
            $this->get($page)
                ->assertOk()
                ->assertSee('<link rel="alternate" type="application/rss+xml" title="'.$name.' — '.config('app.name').'" href="'.$feed.'">', false)
                ->assertSee('<link rel="alternate" type="application/rss+xml" title="'.config('app.name').'" href="'.route('feed').'">', false)
                ->assertSee('<a href="'.$feed.'"', false);
        }
    }

    private function parse(string $content): \SimpleXMLElement
    {
        $xml = simplexml_load_string($content);
        $this->assertNotFalse($xml, 'Feed is not valid XML.');

        return $xml;
    }

    private function links(\SimpleXMLElement $xml): array
    {
        $links = [];
        foreach ($xml->channel->item as $item) {
            $links[] = (string) $item->link;
        }

        return $links;
    }

    private function assertSelfLink(string $url, \SimpleXMLElement $xml): void
    {
        $this->assertSame($url, (string) $xml->channel->children('http://www.w3.org/2005/Atom')->link->attributes()->href);
    }
}
