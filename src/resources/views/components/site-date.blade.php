@props(['date'])

@php($local = \App\Support\SiteTime::local($date))
<time datetime="{{ $local->toAtomString() }}">{{ $local->format('M j, Y') }}</time>
