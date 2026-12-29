@include('partials.xml-declaration')
@php($cdata = fn (string $text) => '<![CDATA['.str_replace(']]>', ']]]]><![CDATA[>', $text).']]>')
<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom" xmlns:dc="http://purl.org/dc/elements/1.1/">
    <channel>
        <title>{{ $title }}</title>
        <link>{{ $link }}</link>
        <atom:link href="{{ $selfUrl }}" rel="self" type="application/rss+xml" />
        <description>{{ config('app.name') }} — a small mini-blog for geeks.</description>
        <language>en-us</language>
        <lastBuildDate>{{ ($posts->first()?->displayDate() ?? now())->toRssString() }}</lastBuildDate>
@foreach ($posts as $post)
        <item>
            <title>{!! $cdata($post->displayTitle()) !!}</title>
            <link>{{ route('posts.show', $post) }}</link>
            {{-- Frozen at the pre-title URL: a changed guid makes readers show every post as new. --}}
            <guid isPermaLink="false">{{ url('/post/'.$post->id) }}</guid>
            <pubDate>{{ $post->displayDate()->toRssString() }}</pubDate>
            <dc:creator>{!! $cdata($post->user->name) !!}</dc:creator>
            @foreach ($post->categories as $category)
            <category>{!! $cdata($category->name) !!}</category>
            @endforeach
            <description>{!! $cdata(\App\Support\Markdown::render($post->body ?? '')) !!}</description>
        </item>
@endforeach
    </channel>
</rss>
