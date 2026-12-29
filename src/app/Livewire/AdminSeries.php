<?php

namespace App\Livewire;

use App\Models\ActivityLog;
use App\Models\Series;
use App\Rules\UploadedImage;
use App\Support\ImageProcessor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use League\Flysystem\UnableToWriteFile;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

class AdminSeries extends Component
{
    use WithFileUploads;

    public ?int $editingId = null;

    public string $editingName = '';

    public string $editingDescription = '';

    public $editingCover = null;

    public bool $removeCover = false;

    // Ids, not model binding: Series resolves route bindings by slug, and the buttons pass ids.
    public function edit(int $id): void
    {
        $this->authorize('admin');

        $series = Series::findOrFail($id);

        $this->editingId = $series->id;
        $this->editingName = $series->name;
        $this->editingDescription = $series->description ?? '';
        $this->reset('editingCover', 'removeCover');
    }

    public function update(): void
    {
        $this->authorize('admin');

        $series = Series::findOrFail($this->editingId);

        $this->validate([
            'editingName' => ['required', 'string', 'max:255'],
            'editingDescription' => ['nullable', 'string', 'max:5000'],
            'editingCover' => ['nullable', 'bail', 'image', 'max:51200', UploadedImage::Processable, 'dimensions:max_width=4096,max_height=4096'],
        ]);

        // The slug is derived from the name, so two names that slugify the same would
        // collide on the unique index. Catch it here with a readable message.
        $slug = Str::slug($this->editingName);

        if ($slug === '' || Series::where('slug', $slug)->whereKeyNot($series->id)->exists()) {
            $this->addError('editingName', 'Another series already uses that name.');

            return;
        }

        // Compress before taking the row lock so the lock is held only for the write.
        try {
            $newCover = $this->editingCover
                ? ImageProcessor::compress($this->editingCover, Series::COVER_DIRECTORY, 1600)
                : null;
        } catch (UnableToWriteFile $e) {
            report($e);
            $this->addError('editingCover', 'The cover could not be saved. Please try again.');

            return;
        }

        // Reload under a row lock so concurrent edits see each other's cover path.
        // Series::updated drops the retired cover file after commit.
        try {
            $series = DB::transaction(function () use ($series, $newCover) {
                $locked = Series::lockedOrFail($series->id);

                $locked->update([
                    'name' => trim($this->editingName),
                    'description' => trim($this->editingDescription) ?: null,
                    'cover_path' => $locked->nextCoverPath($newCover, $this->removeCover),
                ]);

                return $locked;
            });
        } catch (\Throwable $e) {
            // Don't orphan a freshly compressed upload if the save fails.
            Series::discardUnsavedCover($newCover);

            throw $e;
        }

        ActivityLog::record('series.update', 'series', $series->id, $series->name);

        $this->reset('editingId', 'editingName', 'editingDescription', 'editingCover', 'removeCover');
    }

    public function delete(int $id): void
    {
        $this->authorize('admin');

        DB::transaction(function () use ($id) {
            $series = Series::lockedOrFail($id);

            ActivityLog::record('series.delete', 'series', $series->id, $series->name);

            // posts.series_id is nullOnDelete: the posts stay, they just leave the series.
            // Series::deleted drops the cover file after commit.
            $series->delete();
        });
    }

    #[Layout('layouts.app')]
    public function render()
    {
        $this->authorize('admin');

        return view('livewire.admin-series', [
            'allSeries' => Series::withCount('posts')->orderBy('name')->get(),
        ]);
    }
}
