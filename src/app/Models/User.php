<?php

namespace App\Models;

use App\Models\Concerns\FlushesNavigationData;
use App\Models\Concerns\HasPublishedPosts;
use App\Support\ImageProcessor;
use App\Support\OwnedFile;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

#[Fillable(['name', 'email', 'password', 'email_verified_at', 'avatar_path', 'bio', 'is_admin'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use FlushesNavigationData, HasFactory, HasPublishedPosts, Notifiable;

    public const AVATAR_DIRECTORY = 'avatars';

    protected static function booted(): void
    {
        // Delete posts in PHP (not DB FK cascade) so Post/PostMedia deleting events
        // fire and remove their stored files. anyFeed()
        // bypasses MainFeedScope — the plain posts() relation would skip memes, leaving
        // them to the FK cascade, which deletes the rows without firing those events.
        static::deleting(fn (User $user) => $user->posts()->anyFeed()->get()->each->delete());

        // The one place that deletes an avatar file, once no row points at it.
        static::updated(function (User $user) {
            if ($user->wasChanged('avatar_path')) {
                self::deleteAvatarAfterCommit($user->getOriginal('avatar_path'));
            }
        });
        static::deleted(fn (User $user) => self::deleteAvatarAfterCommit($user->avatar_path));
    }

    // Waits for the commit, so a rollback never leaves a row without its file.
    private static function deleteAvatarAfterCommit(?string $path): void
    {
        DB::afterCommit(function () use ($path) {
            if (OwnedFile::isOwned(self::AVATAR_DIRECTORY, $path)) {
                OwnedFile::deleteOrLog(self::AVATAR_DIRECTORY, $path);
            }
        });
    }

    // All or nothing: the deleting hook above removes the posts before the user's own row.
    public function delete()
    {
        return DB::transaction(fn () => parent::delete());
    }

    // Only the name and avatar show in the nav; skip flushing on logins (remember token).
    protected function changesNavigation(): bool
    {
        return $this->wasChanged(['name', 'avatar_path']);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
        ];
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function isAdmin(): bool
    {
        return (bool) $this->is_admin;
    }

    protected function avatarUrl(): Attribute
    {
        return Attribute::get(fn () => $this->avatar_path
            ? Storage::disk('public')->url($this->avatar_path)
            : null);
    }

    // Compress the new file first, so a failure here leaves the old avatar intact.
    public function setAvatar(UploadedFile $file): void
    {
        $newPath = ImageProcessor::compress($file, self::AVATAR_DIRECTORY, 512);

        $this->forceFill(['avatar_path' => $newPath])->save();
    }

    public function clearAvatar(): void
    {
        $this->forceFill(['avatar_path' => null])->save();
    }

    public function initials(): string
    {
        return collect(explode(' ', $this->name))
            ->map(fn ($part) => mb_substr($part, 0, 1))
            ->take(2)
            ->implode('');
    }
}
