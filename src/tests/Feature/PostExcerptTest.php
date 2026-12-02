<?php

namespace Tests\Feature;

use App\Models\Post;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PostExcerptTest extends TestCase
{
    use RefreshDatabase;

    public function test_excerpt_is_plain_text_capped_and_refreshed_when_the_body_changes(): void
    {
        $post = Post::factory()->create(['body' => '**Bold** start '.str_repeat('word ', 300)]);

        $this->assertStringStartsWith('Bold start word', $post->excerpt);
        $this->assertLessThanOrEqual(Post::EXCERPT_LENGTH, mb_strlen($post->excerpt));

        $post->update(['body' => '_New_ body']);

        $this->assertSame('New body', $post->fresh()->excerpt);
    }

    public function test_saving_a_partially_loaded_post_keeps_its_excerpt(): void
    {
        $post = Post::factory()->create(['body' => 'Original body text']);

        $partial = Post::select(['id', 'title'])->find($post->id);
        $partial->update(['title' => 'Retitled']);

        $this->assertSame('Original body text', $post->fresh()->excerpt);
    }

    public function test_card_text_reads_the_stored_excerpt_without_reparsing(): void
    {
        $post = Post::factory()->create(['body' => '**Bold** '.str_repeat('word ', 100)]);
        $post->body = 'changed in memory only';

        $this->assertStringStartsWith('Bold word', $post->cardText());
    }
}
