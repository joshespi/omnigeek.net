<?php

namespace Tests\Feature;

use App\Livewire\ComposePost;
use App\Livewire\PostEditor;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// The server side of js/unsaved-text.js: the storage key and the events that clear it.
class UnsavedTextTest extends TestCase
{
    use RefreshDatabase;

    public function test_forms_key_unsaved_text_by_user_and_post(): void
    {
        $post = Post::factory()->create();
        $user = $post->user;

        Livewire::actingAs($user)->test(ComposePost::class)
            ->assertSeeHtml("unsavedText({$user->id}, 'new')")
            ->assertSee('Attached files were not kept.');

        Livewire::actingAs($user)->test(PostEditor::class, ['post' => $post])
            ->assertDontSeeHtml('unsavedText(')
            ->call('startEditing')
            ->assertSeeHtml("unsavedText({$user->id}, {$post->id})")
            ->assertSee('Attached files were not kept.');
    }

    #[DataProvider('composeActions')]
    public function test_composing_clears_unsaved_text_only_once_saved(string $action): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)->test(ComposePost::class)
            ->call($action)
            ->assertHasErrors('form.body')
            ->assertNotDispatched('text-saved')
            ->set('form.body', 'Hello')
            ->call($action)
            ->assertHasNoErrors()
            ->assertDispatched('text-saved', user: $user->id, post: 'new');
    }

    public static function composeActions(): array
    {
        return [['save'], ['saveDraft']];
    }

    #[DataProvider('editorActions')]
    public function test_editing_clears_unsaved_text_only_once_saved(string $action, bool $draft): void
    {
        $post = Post::factory()->create(['is_draft' => $draft]);

        Livewire::actingAs($post->user)->test(PostEditor::class, ['post' => $post])
            ->call('startEditing')
            ->set('form.youtube', 'not a video')
            ->call($action)
            ->assertHasErrors('form.youtube')
            ->assertNotDispatched('text-saved')
            ->set('form.youtube', '')
            ->call($action)
            ->assertHasNoErrors()
            ->assertDispatched('text-saved', user: $post->user_id, post: $post->id);
    }

    public static function editorActions(): array
    {
        return [['save', false], ['saveDraft', true], ['publish', true]];
    }

    public function test_cancelling_an_edit_keeps_unsaved_text(): void
    {
        $post = Post::factory()->create();

        Livewire::actingAs($post->user)->test(PostEditor::class, ['post' => $post])
            ->call('startEditing')
            ->call('cancelEditing')
            ->assertNotDispatched('text-saved');
    }

    public function test_every_way_of_logging_out_clears_that_users_unsaved_text(): void
    {
        foreach (['layout.navigation', 'pages.auth.verify-email'] as $component) {
            $user = User::factory()->create();
            $this->actingAs($user);

            Volt::test($component)->call('logout')->assertDispatched('logged-out', user: $user->id);
            $this->assertGuest();
        }

        $user = User::factory()->create();
        $this->actingAs($user);

        Volt::test('profile.delete-user-form')
            ->set('password', 'wrong-password')
            ->call('deleteUser')
            ->assertNotDispatched('logged-out')
            ->set('password', 'password')
            ->call('deleteUser')
            ->assertDispatched('logged-out', user: $user->id);
    }
}
