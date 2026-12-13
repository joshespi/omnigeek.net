<?php

namespace Tests\Feature;

use App\Support\OwnedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OwnedFileTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::disk('public')->put('uploads/a.png', 'x');
        Storage::disk('public')->put('avatars/b.png', 'x');
    }

    public function test_deletes_a_file_inside_the_directory(): void
    {
        $this->assertTrue(OwnedFile::delete('uploads', 'uploads/a.png'));

        Storage::disk('public')->assertMissing('uploads/a.png');
    }

    public function test_refuses_paths_that_escape_with_dot_segments(): void
    {
        foreach (['uploads/../avatars/b.png', 'uploads/./a.png', 'uploads//a.png', '/uploads/a.png', 'uploads\\a.png', 'uploads/'] as $path) {
            $this->assertFalse(OwnedFile::delete('uploads', $path), $path);
        }

        Storage::disk('public')->assertExists('uploads/a.png');
        Storage::disk('public')->assertExists('avatars/b.png');
    }

    public function test_refuses_a_file_in_another_directory(): void
    {
        $this->assertFalse(OwnedFile::delete('uploads', 'avatars/b.png'));
        $this->assertFalse(OwnedFile::delete('upload', 'uploads/a.png'));

        Storage::disk('public')->assertExists('avatars/b.png');
        Storage::disk('public')->assertExists('uploads/a.png');
    }

    public function test_null_and_empty_paths_are_a_no_op(): void
    {
        $this->assertFalse(OwnedFile::delete('uploads', null));
        $this->assertFalse(OwnedFile::delete('uploads', ''));

        Storage::disk('public')->assertExists('uploads/a.png');
    }
}
