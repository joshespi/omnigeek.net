<?php

use App\Http\Controllers\FeedController;
use App\Http\Controllers\SitemapController;
use App\Livewire\AdminActivityLog;
use App\Livewire\AdminCategories;
use App\Livewire\AdminMedia;
use App\Livewire\AdminPosts;
use App\Livewire\AdminRemovalRequests;
use App\Livewire\AdminSeries;
use App\Livewire\AdminUsers;
use App\Livewire\CategoryFeed;
use App\Livewire\Drafts;
use App\Livewire\Feed;
use App\Livewire\GeekProfile;
use App\Livewire\MemeFeed;
use App\Livewire\RequestRemoval;
use App\Livewire\Search;
use App\Livewire\SeriesFeed;
use App\Livewire\ShowPost;
use App\Livewire\Subscribe;
use App\Livewire\TagFeed;
use App\Livewire\TagIndex;
use App\Models\Category;
use App\Models\Series;
use App\Models\Subscription;
use Illuminate\Support\Facades\Route;

Route::get('/', Feed::class)->name('home');
Route::get('memes', MemeFeed::class)->name('memes');
Route::get('search', Search::class)->name('search');
Route::get('post/{post}', ShowPost::class)->name('posts.show');
Route::get('geeks/{user}', GeekProfile::class)->name('geeks.show');

Route::get('sitemap.xml', SitemapController::class)->name('sitemap');
Route::get('feed.xml', FeedController::class)->name('feed');

// A route (not the static public/robots.txt) so the Sitemap: line always
// reflects the current APP_URL, wherever this is deployed.
Route::get('robots.txt', function () {
    return response("User-agent: *\nDisallow: /admin\n\nSitemap: ".route('sitemap')."\n")
        ->header('Content-Type', 'text/plain');
})->name('robots');

Route::get('categories', fn () => view('categories.index', [
    'categories' => Category::withPublishedPostsCount()->orderBy('name')->get(),
]))->name('categories.index');
Route::get('categories/{category}', CategoryFeed::class)->name('categories.show');
Route::get('categories/{category}/feed.xml', [FeedController::class, 'category'])->name('categories.feed');

Route::get('tags', TagIndex::class)->name('tags.index');
Route::get('tags/{tag}', TagFeed::class)->name('tags.show');

// Only series with something published to read; the count is of published parts.
Route::get('series', fn () => view('series.index', [
    'allSeries' => Series::listed()
        ->withPublishedPostsCount()
        ->get(),
]))->name('series.index');
Route::get('series/{series}', SeriesFeed::class)->name('series.show');
Route::get('series/{series}/feed.xml', [FeedController::class, 'series'])->name('series.feed');

Route::get('removal-request', RequestRemoval::class)->name('removal-request');

Route::get('subscribe', Subscribe::class)->name('subscribe');

Route::middleware('throttle:20,1')->group(function () {
    Route::get('subscribe/confirm/{token}', function (string $token) {
        $sub = Subscription::where('token', $token)->firstOrFail();
        $sub->forceFill(['confirmed_at' => $sub->confirmed_at ?? now()])->save();

        return view('subscriptions.confirmed');
    })->name('subscriptions.confirm');

    // GET only shows a confirm page — automated link-prefetchers (Outlook Safe Links
    // and similar) fetch links in mail bodies, and a GET that deletes would silently
    // unsubscribe people who never clicked. The actual delete is the POST below.
    Route::get('subscribe/unsubscribe/{token}', function (string $token) {
        Subscription::where('token', $token)->firstOrFail();

        return view('subscriptions.confirm-unsubscribe', ['token' => $token]);
    })->name('subscriptions.unsubscribe');

    Route::post('subscribe/unsubscribe/{token}', function (string $token) {
        Subscription::where('token', $token)->firstOrFail()->delete();

        return view('subscriptions.unsubscribed');
    })->name('subscriptions.unsubscribe.confirm');
});

Route::middleware(['auth', 'can:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::view('/', 'admin.home')->name('home');
    Route::get('activity', AdminActivityLog::class)->name('activity');
    Route::get('categories', AdminCategories::class)->name('categories');
    Route::get('media', AdminMedia::class)->name('media');
    Route::get('posts', AdminPosts::class)->name('posts');
    Route::get('removal-requests', AdminRemovalRequests::class)->name('removal-requests');
    Route::get('series', AdminSeries::class)->name('series');
    Route::get('users', AdminUsers::class)->name('users');
});

Route::redirect('dashboard', '/')->name('dashboard');

Route::get('drafts', Drafts::class)
    ->middleware(['auth'])
    ->name('drafts.index');

Route::view('profile', 'profile')
    ->middleware(['auth'])
    ->name('profile');

require __DIR__.'/auth.php';
