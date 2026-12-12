<?php

namespace App\Livewire;

use App\Models\ActivityLog;
use App\Models\Series;
use App\Support\ImageProcessor;
use Illuminate\Support\Facades\Storage;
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
            'editingCover' => ['nullable', 'image', 'max:51200', 'dimensions:max_width=4096,max_height=4096'],
        ]);

        // The slug is derived from the name, so two names that slugify the same would
        // collide on the unique index. Catch it here with a readable message.
        $slug = Str::slug($this->editingName);

        if ($slug === '' || Series::where('slug', $slug)->whereKeyNot($series->id)->exists()) {
            $this->addError('editingName', 'Another series already uses that name.');

            return;
        }

        try {
            $coverPath = match (true) {
                (bool) $this->editingCover => ImageProcessor::compress($this->editingCover, 'series', 1600, requireWrite: true),
                $this->removeCover => null,
                default => $series->cover_path,
            };
        } catch (UnableToWriteFile $e) {
            report($e);
            $this->addError('editingCover', 'The cover could not be saved. Please try again.');

            return;
        }

        // Series::updated drops the old cover file once the new path is saved.
        try {
            $series->update([
                'name' => trim($this->editingName),
                'description' => trim($this->editingDescription) ?: null,
                'cover_path' => $coverPath,
            ]);
        } catch (\Throwable $e) {
            // Don't orphan a freshly compressed upload if the save fails.
            if ($coverPath && $coverPath !== $series->getOriginal('cover_path')) {
                Storage::disk('public')->delete($coverPath);
            }

            throw $e;
        }

        ActivityLog::record('series.update', 'series', $series->id, $series->name);

        $this->reset('editingId', 'editingName', 'editingDescription', 'editingCover', 'removeCover');
    }

    public function delete(int $id): void
    {
        $this->authorize('admin');

        $series = Series::findOrFail($id);

        ActivityLog::record('series.delete', 'series', $series->id, $series->name);

        // posts.series_id is nullOnDelete: the posts stay, they just leave the series.
        $series->delete();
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
